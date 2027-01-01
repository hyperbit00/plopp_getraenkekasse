<?php
// Verwaltung der Plopp-Terminals (ESP32): Geräte, Admin-PIN, NFC-Chips. Nur für Server-Admins, genutzt von api.php (terminal_*).
// Die Terminal-Schnittstelle selbst liegt in terminal_api.php, die Buchungslogik in lib/booking.php.
declare(strict_types=1);

function terminal_overview(): array {
    $pdo = db();
    $dev = $pdo->query('SELECT id, name, active, created_at, last_seen, ip, fw, cfg, cfg_rev, applied_rev, fw_want, fw_err FROM terminal_devices ORDER BY name COLLATE NOCASE')->fetchAll();
    $tok = $pdo->query('SELECT n.uid, n.user_id, u.display_name AS name, n.created_at FROM nfc_tokens n JOIN users u ON u.id = n.user_id ORDER BY u.display_name COLLATE NOCASE, n.created_at')->fetchAll();
    return [
        'devices' => array_map(fn($d) => [
            'id' => (int)$d['id'], 'name' => $d['name'], 'active' => (int)$d['active'], 'created_at' => $d['created_at'], 'last_seen' => $d['last_seen'],
            'online' => terminal_online($d['last_seen']), 'ip' => $d['ip'], 'fw' => $d['fw'], 'fw_want' => $d['fw_want'], 'fw_err' => $d['fw_err'],
            'cfg' => terminal_cfg_decode($d['cfg']), 'pending' => (int)$d['cfg_rev'] !== (int)$d['applied_rev'],
        ], $dev),
        'fw_latest' => upd_status()['fw_latest'],
        'pin_set' => (string)setting('terminal_pin_hash', '') !== '',
        'tokens' => array_map(fn($t) => ['uid' => $t['uid'], 'user_id' => (int)$t['user_id'], 'name' => $t['name'], 'created_at' => $t['created_at']], $tok),
    ];
}

/** Neues Gerät samt Dienstkonto anlegen (innerhalb einer Transaktion aufrufen). Gibt den Schlüssel zurück, der nur jetzt sichtbar ist. */
function terminal_add(string $name, int $by): string {
    $name = trim($name);
    if (!preg_match('/^[A-Za-z0-9-]{2,24}$/', $name)) fail('Name: 2 bis 24 Zeichen (Buchstaben, Ziffern, Bindestrich)');
    $pdo = db();
    $st = $pdo->prepare('SELECT 1 FROM terminal_devices WHERE name = ? COLLATE NOCASE'); $st->execute([$name]);
    if ($st->fetchColumn()) fail('Dieser Gerätename ist schon vergeben');
    $key = bin2hex(random_bytes(16));
    // Dienstkonto: deaktiviert, kein Mitglied – erscheint in der Historie als "Plopp-Terminal <Name>"
    // (das eines früher gelöschten Terminals gleichen Namens wird wiederverwendet, damit die Historie erhalten bleibt)
    $ex = $pdo->prepare('SELECT id FROM users WHERE username = ? COLLATE NOCASE'); $ex->execute(['terminal-' . strtolower($name)]);
    $uid = (int)$ex->fetchColumn();
    if ($uid) $pdo->prepare('UPDATE users SET deleted_at=NULL WHERE id=?')->execute([$uid]);   // Konto eines früher gelöschten Terminals wieder nutzen
    if (!$uid) {
        $pdo->prepare('INSERT INTO users(username,display_name,pw_hash,role,is_member,active,created_at) VALUES(?,?,?,?,0,0,?)')
            ->execute(['terminal-' . strtolower($name), 'Plopp-Terminal ' . $name, pw_hash(bin2hex(random_bytes(24))), 'user', now()]);
        $uid = (int)$pdo->lastInsertId();
    }
    $pdo->prepare('INSERT INTO terminal_devices(name,key_hash,user_id,created_at) VALUES(?,?,?,?)')->execute([$name, hash('sha256', $key), $uid, now()]);
    audit($by, 'terminal_add', $uid, $name);
    return $key;
}

/** Terminal gilt als online, wenn es sich in den letzten 2 Minuten gemeldet hat (es gleicht alle paar Sekunden ab). */
function terminal_online(?string $lastSeen): bool {
    if (!$lastSeen) return false;
    $t = strtotime($lastSeen);
    return $t !== false && time() - $t <= 120;
}

/** Einstellungen eines Terminals mit Standardwerten (Sekunden). idle = zurück zur Flasche, res = Anzeige "+1 Strich", sync = Abgleich. */
function terminal_cfg_decode(string $json): array {
    $c = json_decode($json, true);
    $c = is_array($c) ? $c : [];
    return ['idle' => (int)($c['idle'] ?? 10), 'res' => (float)($c['res'] ?? 2.5), 'sync' => (int)($c['sync'] ?? 3),
        'qr' => (int)($c['qr'] ?? 1) ? 1 : 0, 'swap' => (int)($c['swap'] ?? 5),
        'dim' => (int)($c['dim'] ?? 3), 'dl' => (int)($c['dl'] ?? 15),
        'snd' => (int)($c['snd'] ?? 1) ? 1 : 0, 'vol' => (int)($c['vol'] ?? 5), 'st' => (int)($c['st'] ?? 0),
        'mt' => (int)($c['mt'] ?? 0) ? 1 : 0,
        'tst' => (int)($c['tst'] ?? 0), 'tt' => (int)($c['tt'] ?? 0), 'tv' => (int)($c['tv'] ?? 5), 'tk' => (int)($c['tk'] ?? 0)];
}

/** Einstellungen setzen. Nur möglich, solange das Terminal online ist; es holt sie beim nächsten Abgleich ab. */
function terminal_cfg_set(int $id, array $in, int $by): void {
    $q = db()->prepare('SELECT name, last_seen, cfg FROM terminal_devices WHERE id = ?'); $q->execute([$id]);
    $d = $q->fetch(); $old = $d['cfg'] ?? '{}';
    if (!$d) fail('Gerät nicht gefunden', 404);
    if (!terminal_online($d['last_seen'])) fail('Das Terminal ist offline. Einstellungen sind nur möglich, solange es online ist.');
    $idle = (int)($in['idle'] ?? 10); $res = round((float)($in['res'] ?? 2.5), 1); $sync = (int)($in['sync'] ?? 3);
    $qr = (int)($in['qr'] ?? 1) ? 1 : 0; $swap = (int)($in['swap'] ?? 5);
    $dim = (int)($in['dim'] ?? 3); $dl = (int)($in['dl'] ?? 15);
    $snd = (int)($in['snd'] ?? 1) ? 1 : 0; $vol = (int)($in['vol'] ?? 5);
    $st = (int)($in['st'] ?? 0);
    if ($vol < 1 || $vol > 10) fail('Lautstärke: 1 bis 10');
    if ($st < 0 || $st >= TERMINAL_SOUND_STYLES) fail('Klangart unbekannt');
    if ($dim < 0 || $dim > 60) fail('Abdunkeln: 0 bis 60 Minuten (0 = nie)');
    if ($dl < 5 || $dl > 60) fail('Helligkeit beim Abdunkeln: 5 bis 60 Prozent');
    if ($swap < 0 || $swap > 60) fail('Seitenwechsel: 0 bis 60 Minuten (0 = nie)');
    if ($idle < 5 || $idle > 120) fail('Rückkehr zur Flasche: 5 bis 120 Sekunden');
    if ($res < 1 || $res > 10) fail('Anzeige „+1 Strich“: 1 bis 10 Sekunden');
    if ($sync < 2 || $sync > 60) fail('Abgleich: 2 bis 60 Sekunden');
    db()->prepare('UPDATE terminal_devices SET cfg = ?, cfg_rev = cfg_rev + 1 WHERE id = ?')
        ->execute([json_encode(['idle' => $idle, 'res' => $res, 'sync' => $sync, 'qr' => $qr, 'swap' => $swap, 'dim' => $dim, 'dl' => $dl, 'snd' => $snd, 'vol' => $vol, 'st' => $st] + terminal_test_part(terminal_cfg_decode((string)$old))), $id]);
    audit($by, 'terminal_cfg', $id, $d['name'] . " idle=$idle res=$res sync=$sync qr=$qr swap=$swap dim=$dim dl=$dl snd=$snd vol=$vol st=$st");
}

const TERMINAL_SOUND_STYLES = 6;   // 0 Plopp, 1 Einfach, 2 Glocke, 3 Klick, 4 Melodie, 5 Zwitschern

/** Wartungsmodus eines Terminals ein- oder ausschalten (auch offline möglich: das Terminal holt es beim nächsten Abgleich). Am Terminal sind dann keine Buchungen möglich. */
function terminal_maint_set(int $id, bool $on, int $by): void {
    $q = db()->prepare('SELECT name, cfg FROM terminal_devices WHERE id = ?'); $q->execute([$id]);
    $d = $q->fetch();
    if (!$d) fail('Gerät nicht gefunden', 404);
    $c = terminal_cfg_decode((string)$d['cfg']);
    $c['mt'] = $on ? 1 : 0;
    db()->prepare('UPDATE terminal_devices SET cfg = ?, cfg_rev = cfg_rev + 1 WHERE id = ?')->execute([json_encode($c), $id]);
    audit($by, 'terminal_maint', $id, $d['name'] . ($on ? ' Wartungsmodus an' : ' Wartungsmodus aus'));
}

/** Das Terminal meldet seinen Wartungsmodus beim Abgleich. Stimmt sein Einstellungsstand mit dem Server überein, war es eine Änderung am Gerät
 *  (Admin-Menü oder Weboberfläche) und wird übernommen; sonst gewinnt der Server. Gibt den neuen Stand der Einstellungen zurück. */
function terminal_maint_report(array $dev, int $rev, int $mt): int {
    $cur = (int)$dev['cfg_rev'];
    $c = terminal_cfg_decode((string)$dev['cfg']);
    if ($rev !== $cur || $c['mt'] === ($mt ? 1 : 0)) return $rev;
    $c['mt'] = $mt ? 1 : 0;
    $new = $cur + 1;
    db()->prepare('UPDATE terminal_devices SET cfg = ?, cfg_rev = ?, applied_rev = ? WHERE id = ?')->execute([json_encode($c), $new, $new, $dev['id']]);
    audit((int)$dev['user_id'], 'terminal_maint', (int)$dev['id'], $dev['name'] . ($mt ? ' Wartungsmodus an (am Gerät)' : ' Wartungsmodus aus (am Gerät)'));
    return $new;
}

/** Die Testton-Felder einer Einstellung (bleiben beim Speichern erhalten). */
function terminal_test_part(array $c): array {
    return ['tst' => $c['tst'], 'tt' => $c['tt'], 'tv' => $c['tv'], 'tk' => $c['tk'], 'mt' => $c['mt']];
}

/** Testton auf dem Lautsprecher: Klangart, Lautstärke und Art (0 Buchung, 1 Fehler, 2 Rückgängig) wie im Formular, ohne zu speichern. */
function terminal_test_sound(int $id, array $in, int $by): void {
    $q = db()->prepare('SELECT name, last_seen, active, cfg FROM terminal_devices WHERE id = ?'); $q->execute([$id]);
    $d = $q->fetch();
    if (!$d) fail('Gerät nicht gefunden', 404);
    if (!(int)$d['active']) fail('Gesperrte Terminals spielen keinen Testton.');
    if (!terminal_online($d['last_seen'])) fail('Das Terminal ist offline.');
    $type = (int)($in['type'] ?? 0); $vol = (int)($in['vol'] ?? 5); $kind = (int)($in['kind'] ?? 0);
    if ($type < 0 || $type >= TERMINAL_SOUND_STYLES) fail('Klangart unbekannt');
    if ($vol < 1 || $vol > 10) fail('Lautstärke: 1 bis 10');
    if ($kind < 0 || $kind > 2) fail('Art unbekannt');
    $c = terminal_cfg_decode((string)$d['cfg']);
    $c['tst'] = $c['tst'] + 1; $c['tt'] = $type; $c['tv'] = $vol; $c['tk'] = $kind;
    db()->prepare('UPDATE terminal_devices SET cfg = ?, cfg_rev = cfg_rev + 1 WHERE id = ?')->execute([json_encode($c), $id]);
    audit($by, 'terminal_test', $id, $d['name'] . " type=$type vol=$vol kind=$kind");
}

/** Terminal aus der Verwaltung entfernen. Das Dienstkonto bleibt (inaktiv), damit bereits gebuchte Striche ihre Herkunft behalten. */
function terminal_delete(int $id, int $by): void {
    $pdo = db();
    $st = $pdo->prepare('SELECT name, last_seen, active, user_id FROM terminal_devices WHERE id = ?'); $st->execute([$id]);
    $d = $st->fetch();
    if (!$d) fail('Gerät nicht gefunden', 404);
    if ((int)$d['active'] && terminal_online($d['last_seen'])) fail('Dieses Terminal ist online. Bitte zuerst sperren, dann löschen.');
    $pdo->prepare('DELETE FROM terminal_pair WHERE device_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM terminal_auth WHERE device_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM terminal_devices WHERE id = ?')->execute([$id]);
    // Dienstkonto aus der Benutzerliste nehmen; die Zeile bleibt, damit die Historie weiter "Plopp-Terminal <Name>" zeigt
    $pdo->prepare('UPDATE users SET deleted_at=?, active=0 WHERE id=? AND is_member=0 AND deleted_at IS NULL')->execute([now(), (int)$d['user_id']]);
    audit($by, 'terminal_delete', $id, $d['name']);
}

function terminal_set_active(int $id, bool $on, int $by): void {
    $st = db()->prepare('UPDATE terminal_devices SET active = ? WHERE id = ?'); $st->execute([$on ? 1 : 0, $id]);
    if (!$st->rowCount()) fail('Gerät nicht gefunden', 404);
    audit($by, $on ? 'terminal_on' : 'terminal_off', $id, '');
}

/** Admin-PIN setzen (Salt + SHA-256 geht beim Abgleich ans Terminal, damit die PIN auch offline geprüft werden kann). Leer = entfernen. */
function terminal_set_pin(string $pin, int $by): void {
    if ($pin === '') { set_setting('terminal_pin_salt', ''); set_setting('terminal_pin_hash', ''); audit($by, 'terminal_pin_off', null, ''); return; }
    if (!preg_match('/^[0-9]{4,8}$/', $pin)) fail('Die PIN besteht aus 4 bis 8 Ziffern');
    $salt = bin2hex(random_bytes(6));
    set_setting('terminal_pin_salt', $salt);
    set_setting('terminal_pin_hash', hash('sha256', $salt . $pin));
    audit($by, 'terminal_pin', null, '');
}

function terminal_token_delete(string $uid, int $by, int $userId = 0): void {
    $uid = strtoupper(trim($uid));
    if ($userId > 0) { $st = db()->prepare('DELETE FROM nfc_tokens WHERE uid = ? AND user_id = ?'); $st->execute([$uid, $userId]); }
    else { $st = db()->prepare('DELETE FROM nfc_tokens WHERE uid = ?'); $st->execute([$uid]); }
    if (!$st->rowCount()) fail('Chip nicht gefunden', 404);
    audit($by, 'nfc_remove', $userId > 0 ? $userId : null, 'uid=' . $uid);
}

// ---- NFC-Chips in der Weboberfläche (Kassenwart/Admin) ----
function nfc_norm_uid(string $uid): string {
    $uid = strtoupper(preg_replace('/[\s:-]/', '', $uid));
    if (!preg_match('/^[0-9A-F]{8,20}$/', $uid)) fail('Chipkennung: 8 bis 20 Zeichen aus 0-9 und A-F (z. B. 04A1B2C3)');
    return $uid;
}

/** Alle bekannten Chips: zugeordnete (mit allen Personen) und am Terminal gesehene, noch nicht zugeordnete. */
function nfc_overview(): array {
    $pdo = db(); $chips = [];
    $q = $pdo->query('SELECT n.uid, n.user_id, n.created_at, u.display_name FROM nfc_tokens n JOIN users u ON u.id = n.user_id WHERE u.deleted_at IS NULL ORDER BY n.uid, u.display_name COLLATE NOCASE');
    foreach ($q as $r) {
        $chips[$r['uid']]['uid'] = $r['uid'];
        $chips[$r['uid']]['users'][] = ['id' => (int)$r['user_id'], 'name' => $r['display_name'], 'created_at' => $r['created_at']];
    }
    $seen = [];
    foreach ($pdo->query('SELECT uid, first_seen, last_seen, cnt, device FROM nfc_seen ORDER BY last_seen DESC') as $r) $seen[$r['uid']] = $r;
    foreach ($seen as $uid => $s) {
        if (!isset($chips[$uid])) $chips[$uid] = ['uid' => $uid, 'users' => []];
        $chips[$uid]['seen'] = ['last_seen' => $s['last_seen'], 'first_seen' => $s['first_seen'], 'cnt' => (int)$s['cnt'], 'device' => $s['device']];
    }
    foreach ($chips as &$c) { $c['users'] = $c['users'] ?? []; $c['seen'] = $c['seen'] ?? null; } unset($c);
    // unzugeordnete (neu gesehene) zuerst, dann nach Kennung
    $list = array_values($chips);
    usort($list, fn($a, $b) => [count($a['users']) > 0, $a['uid']] <=> [count($b['users']) > 0, $b['uid']]);
    $members = array_map(fn($u) => ['id' => (int)$u['id'], 'name' => $u['display_name']],
        $pdo->query('SELECT id, display_name FROM users WHERE active=1 AND is_member=1 AND deleted_at IS NULL ORDER BY display_name COLLATE NOCASE')->fetchAll());
    return ['chips' => $list, 'members' => $members];
}

function nfc_assign(string $uid, int $userId, int $by): void {
    $uid = nfc_norm_uid($uid);
    $st = db()->prepare('SELECT 1 FROM users WHERE id=? AND active=1 AND is_member=1 AND deleted_at IS NULL'); $st->execute([$userId]);
    if (!$st->fetchColumn()) fail('Benutzer nicht gefunden oder kein aktives Mitglied', 404);
    db()->prepare('INSERT OR IGNORE INTO nfc_tokens(uid,user_id,created_at,created_by) VALUES(?,?,?,?)')->execute([$uid, $userId, now(), $by]);
    db()->prepare('DELETE FROM nfc_seen WHERE uid=?')->execute([$uid]);
    audit($by, 'nfc_assign', $userId, "uid=$uid (Weboberfläche)");
}

/** Chipkennung eines Benutzers ändern (z. B. Tippfehler oder neuer Chip an Stelle des alten). */
function nfc_replace(int $userId, string $old, string $new, int $by): void {
    $old = nfc_norm_uid($old); $new = nfc_norm_uid($new);
    $st = db()->prepare('SELECT 1 FROM nfc_tokens WHERE uid=? AND user_id=?'); $st->execute([$old, $userId]);
    if (!$st->fetchColumn()) fail('Chip nicht gefunden', 404);
    if ($old === $new) return;
    db()->prepare('DELETE FROM nfc_tokens WHERE uid=? AND user_id=?')->execute([$old, $userId]);
    db()->prepare('INSERT OR IGNORE INTO nfc_tokens(uid,user_id,created_at,created_by) VALUES(?,?,?,?)')->execute([$new, $userId, now(), $by]);
    db()->prepare('DELETE FROM nfc_seen WHERE uid=?')->execute([$new]);
    audit($by, 'nfc_change', $userId, "uid=$old -> $new");
}

// ---- Kopplung: neues Terminal per Code einrichten (statt Schlüssel abzutippen) ----
const TERMINAL_PAIR_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';   // ohne 0/O/1/I
const TERMINAL_PAIR_MINUTES = 15;

function terminal_pair_norm(string $code): string {
    return preg_replace('/[^A-Z0-9]/', '', strtoupper($code));
}

/** Kopplungscode für ein Gerät erzeugen (ersetzt frühere Codes). Gibt "XXXX-XXXX" zurück, nur jetzt sichtbar. */
function terminal_pair_create(int $id, int $by): array {
    $st = db()->prepare('SELECT name, active FROM terminal_devices WHERE id = ?'); $st->execute([$id]);
    $d = $st->fetch();
    if (!$d) fail('Gerät nicht gefunden', 404);
    if (!(int)$d['active']) fail('Gesperrte Terminals können nicht gekoppelt werden.');
    db()->prepare('DELETE FROM terminal_pair WHERE device_id = ? OR expires < ?')->execute([$id, time()]);
    $n = strlen(TERMINAL_PAIR_ALPHABET); $code = '';
    for ($i = 0; $i < 8; $i++) $code .= TERMINAL_PAIR_ALPHABET[random_int(0, $n - 1)];
    db()->prepare('INSERT INTO terminal_pair(code_hash, device_id, expires) VALUES(?,?,?)')
        ->execute([hash('sha256', $code), $id, time() + TERMINAL_PAIR_MINUTES * 60]);
    audit($by, 'terminal_pair_code', $id, $d['name']);
    return ['code' => substr($code, 0, 4) . '-' . substr($code, 4), 'minutes' => TERMINAL_PAIR_MINUTES, 'name' => $d['name']];
}

/** Code einlösen (vom Terminal, ohne Schlüssel): erzeugt einen neuen Geräteschlüssel, der alte wird ungültig. */
function terminal_pair_redeem(string $code): array {
    $who = 'terminal-pair';
    if (login_blocked($who)) fail('Zu viele Versuche. Bitte in 15 Minuten erneut versuchen.', 429, 'rate');
    $code = terminal_pair_norm($code);
    $pdo = db();
    $st = $pdo->prepare('SELECT p.device_id, d.name FROM terminal_pair p JOIN terminal_devices d ON d.id = p.device_id WHERE p.code_hash = ? AND p.expires >= ? AND d.active = 1');
    $st->execute([hash('sha256', $code), time()]);
    $r = strlen($code) === 8 ? $st->fetch() : false;
    if (!$r) { login_failed($who); fail('Code ungültig oder abgelaufen', 403, 'code'); }
    $key = bin2hex(random_bytes(16));
    $pdo->prepare('UPDATE terminal_devices SET key_hash = ?, last_seen = NULL WHERE id = ?')->execute([hash('sha256', $key), $r['device_id']]);
    $pdo->prepare('DELETE FROM terminal_pair WHERE device_id = ?')->execute([$r['device_id']]);
    audit(null, 'terminal_paired', (int)$r['device_id'], $r['name']);
    return ['name' => $r['name'], 'key' => $key];
}

/** Firmware-Update für ein Terminal freigeben: Server holt die Datei (geprüft), das Terminal installiert sie beim nächsten Abgleich. */
function terminal_fw_install(int $id, int $by): string {
    $pdo = db();
    $st = $pdo->prepare('SELECT name, active FROM terminal_devices WHERE id = ?'); $st->execute([$id]);
    $d = $st->fetch();
    if (!$d) fail('Terminal nicht gefunden', 404);
    if (!(int)$d['active']) fail('Gesperrte Terminals können nicht aktualisiert werden');
    try { [$v] = upd_fw_prepare(); } catch (RuntimeException $e) { fail($e->getMessage(), 502); }
    $pdo->prepare("UPDATE terminal_devices SET fw_want = ?, fw_err = '' WHERE id = ?")->execute([$v, $id]);
    audit($by, 'terminal_fw_install', $id, $d['name'] . ' -> ' . $v);
    return $v;
}

function terminal_fw_cancel(int $id, int $by): void {
    db()->prepare("UPDATE terminal_devices SET fw_want = '', fw_err = '' WHERE id = ?")->execute([$id]);
    audit($by, 'terminal_fw_cancel', $id, '');
}
