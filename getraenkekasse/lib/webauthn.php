<?php
// Minimale WebAuthn-/Passkey-Prüfung ohne externe Bibliotheken (Anmeldung per Fingerabdruck / Gesichtserkennung / Geräte-PIN).
// Unterstützt ES256 (Android, iPhone, Chrome) und RS256 (Windows Hello). Attestation wird nicht ausgewertet ("none"):
// die Sicherheit beruht auf der Signaturprüfung mit dem beim Einrichten gespeicherten öffentlichen Schlüssel.
declare(strict_types=1);

function b64u_enc(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function b64u_dec(string $s): string { $r = base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true); if ($r === false) throw new RuntimeException('Ungültige Daten'); return $r; }

// ---------- CBOR (nur das, was WebAuthn braucht) ----------
function cbor_decode(string $d, int &$o = 0, int $depth = 0) {
    if ($depth > 8 || $o >= strlen($d)) throw new RuntimeException('CBOR');
    $b = ord($d[$o++]); $mt = $b >> 5; $ai = $b & 31;
    $len = function () use ($d, &$o, $ai): int {
        if ($ai < 24) return $ai;
        $n = [24 => 1, 25 => 2, 26 => 4][$ai] ?? throw new RuntimeException('CBOR-Länge');
        if ($o + $n > strlen($d)) throw new RuntimeException('CBOR');
        $v = 0; for ($i = 0; $i < $n; $i++) $v = $v * 256 + ord($d[$o++]);
        return $v;
    };
    switch ($mt) {
        case 0: return $len();
        case 1: return -1 - $len();
        case 2: case 3:
            $l = $len(); if ($o + $l > strlen($d)) throw new RuntimeException('CBOR'); $s = substr($d, $o, $l); $o += $l; return $s;
        case 4: $n = $len(); if ($n > 64) throw new RuntimeException('CBOR'); $a = []; for ($i = 0; $i < $n; $i++) $a[] = cbor_decode($d, $o, $depth + 1); return $a;
        case 5: $n = $len(); if ($n > 64) throw new RuntimeException('CBOR'); $m = []; for ($i = 0; $i < $n; $i++) { $k = cbor_decode($d, $o, $depth + 1); $m[$k] = cbor_decode($d, $o, $depth + 1); } return $m;
        case 7: if ($ai === 20) return false; if ($ai === 21) return true; if ($ai === 22) return null; throw new RuntimeException('CBOR-Typ');
    }
    throw new RuntimeException('CBOR-Typ');
}

// ---------- Öffentlicher Schlüssel (COSE) -> PEM ----------
function der_len(int $n): string { return $n < 128 ? chr($n) : ($n < 256 ? "\x81" . chr($n) : "\x82" . chr($n >> 8) . chr($n & 255)); }
function der(int $tag, string $c): string { return chr($tag) . der_len(strlen($c)) . $c; }
function der_int(string $b): string { $b = ltrim($b, "\x00"); if ($b === '' || ord($b[0]) > 127) $b = "\x00" . $b; return der(0x02, $b); }
function pem_wrap(string $spki): string { return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n"; }
function cose_to_pem(array $k): array {
    $kty = $k[1] ?? null; $alg = $k[3] ?? null;
    if ($kty === 2 && $alg === -7 && ($k[-1] ?? null) === 1) {                       // EC P-256
        $x = $k[-2] ?? ''; $y = $k[-3] ?? '';
        if (strlen($x) !== 32 || strlen($y) !== 32) throw new RuntimeException('Schlüssel ungültig');
        $spki = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . "\x04" . $x . $y;
        return [pem_wrap($spki), -7];
    }
    if ($kty === 3 && $alg === -257) {                                                  // RSA
        $n = $k[-1] ?? ''; $e = $k[-2] ?? '';
        if (strlen($n) < 128 || $e === '') throw new RuntimeException('Schlüssel ungültig');
        $rsa = der(0x30, der_int($n) . der_int($e));
        $spki = der(0x30, der(0x30, hex2bin('06092a864886f70d010101') . "\x05\x00") . der(0x03, "\x00" . $rsa));
        return [pem_wrap($spki), -257];
    }
    throw new RuntimeException('Dieses Gerät nutzt ein nicht unterstütztes Schlüsselverfahren');
}

// ---------- Umgebung ----------
function wa_rp_id(): string { return strtolower(preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? ''))); }
function wa_origin(): string { return (is_https() ? 'https' : 'http') . '://' . strtolower((string)($_SERVER['HTTP_HOST'] ?? '')); }

function wa_new_challenge(string $purpose, ?int $uid): array {
    $pdo = db();
    $pdo->prepare('DELETE FROM webauthn_challenges WHERE ts < ?')->execute([time() - 300]);
    $token = b64u_enc(random_bytes(18)); $ch = random_bytes(32);
    $pdo->prepare('INSERT INTO webauthn_challenges(token,challenge,purpose,user_id,ts) VALUES(?,?,?,?,?)')->execute([$token, b64u_enc($ch), $purpose, $uid, time()]);
    return [$token, b64u_enc($ch)];
}
/** Einmal verwendbar: holt und löscht die Challenge. */
function wa_take_challenge(string $token, string $purpose, ?int $uid): string {
    $pdo = db();
    $st = $pdo->prepare('SELECT challenge,purpose,user_id,ts FROM webauthn_challenges WHERE token=?'); $st->execute([$token]); $r = $st->fetch();
    $pdo->prepare('DELETE FROM webauthn_challenges WHERE token=?')->execute([$token]);
    if (!$r || $r['purpose'] !== $purpose || time() - (int)$r['ts'] > 300 || ($uid !== null && (int)$r['user_id'] !== $uid)) throw new RuntimeException('Anfrage abgelaufen, bitte erneut versuchen');
    return $r['challenge'];
}

function wa_check_client(string $clientDataB64, string $type, string $challenge): string {
    $raw = b64u_dec($clientDataB64); $c = json_decode($raw, true);
    if (!is_array($c) || ($c['type'] ?? '') !== $type) throw new RuntimeException('Ungültige Antwort');
    if (!hash_equals($challenge, (string)($c['challenge'] ?? ''))) throw new RuntimeException('Ungültige Antwort (Challenge)');
    if (($c['origin'] ?? '') !== wa_origin()) throw new RuntimeException('Falsche Adresse (Origin)');
    if (!empty($c['crossOrigin'])) throw new RuntimeException('Ungültige Antwort');
    return $raw;
}
function wa_check_authdata(string $ad, bool $needAttested): array {
    if (strlen($ad) < 37) throw new RuntimeException('Ungültige Antwort');
    if (!hash_equals(hash('sha256', wa_rp_id(), true), substr($ad, 0, 32))) throw new RuntimeException('Falsche Domain (RP-ID)');
    $flags = ord($ad[32]);
    if (!($flags & 0x01)) throw new RuntimeException('Keine Nutzerpräsenz');
    if (!($flags & 0x04)) throw new RuntimeException('Fingerabdruck / Gesicht / Geräte-PIN wurde nicht bestätigt');
    if ($needAttested && !($flags & 0x40)) throw new RuntimeException('Ungültige Antwort');
    return ['flags' => $flags, 'count' => unpack('N', substr($ad, 33, 4))[1]];
}

/** Prüft die Registrierung und liefert Credential-ID, PEM-Schlüssel, Algorithmus und Zähler. */
function wa_verify_registration(string $clientDataB64, string $attObjB64, string $challenge): array {
    wa_check_client($clientDataB64, 'webauthn.create', $challenge);
    $o = 0; $att = cbor_decode(b64u_dec($attObjB64), $o);
    $ad = $att['authData'] ?? null; if (!is_array($att) || !is_string($ad)) throw new RuntimeException('Ungültige Antwort');
    $info = wa_check_authdata($ad, true);
    $p = 37 + 16; if (strlen($ad) < $p + 2) throw new RuntimeException('Ungültige Antwort');
    $idLen = unpack('n', substr($ad, $p, 2))[1]; $p += 2;
    if ($idLen < 16 || $idLen > 1024 || strlen($ad) < $p + $idLen) throw new RuntimeException('Ungültige Antwort');
    $credId = substr($ad, $p, $idLen); $p += $idLen;
    $o = 0; $cose = cbor_decode(substr($ad, $p), $o);
    if (!is_array($cose)) throw new RuntimeException('Ungültige Antwort');
    [$pem, $alg] = cose_to_pem($cose);
    return ['cred_id' => b64u_enc($credId), 'pem' => $pem, 'alg' => $alg, 'count' => $info['count']];
}

/** Prüft die Anmeldung (Signatur über authData || SHA-256(clientDataJSON)). Gibt den neuen Zähler zurück. */
function wa_verify_assertion(string $clientDataB64, string $authDataB64, string $sigB64, string $challenge, string $pem): int {
    $raw = wa_check_client($clientDataB64, 'webauthn.get', $challenge);
    $ad = b64u_dec($authDataB64); $info = wa_check_authdata($ad, false);
    $ok = openssl_verify($ad . hash('sha256', $raw, true), b64u_dec($sigB64), $pem, OPENSSL_ALGO_SHA256);
    if ($ok !== 1) throw new RuntimeException('Signatur ungültig');
    return $info['count'];
}
