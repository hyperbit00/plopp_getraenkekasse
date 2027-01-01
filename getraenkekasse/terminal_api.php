<?php
// Schnelle JSON-API für das Plopp-Terminal (ESP32). Aufruf: terminal_api.php?a=<aktion>, Header X-Terminal-Key.
// Die Fachlogik (Strich, Freibier, Storno) kommt aus lib/booking.php, also exakt dieselbe wie in der App.
declare(strict_types=1);
require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/booking.php';
require __DIR__ . '/lib/update.php';
require __DIR__ . '/lib/terminal.php';

header('X-Content-Type-Options: nosniff');
$a = (string)($_GET['a'] ?? '');
$method = $_SERVER['REQUEST_METHOD'];
$pdo = db();

// Kopplung (ohne Schlüssel): Terminal löst den Code aus der Getränkekasse ein und erhält Name und Geräteschlüssel
if ($a === 'pair') {
    if ($method !== 'POST') fail('Nur POST', 405);
    $raw = file_get_contents('php://input');
    $pin = json_decode((string)$raw, true);
    if (!is_array($pin) || strlen((string)$raw) > 1024) fail('Ungültiges JSON');
    out(['ok' => true] + terminal_pair_redeem((string)($pin['code'] ?? '')));
}

$key = (string)($_SERVER['HTTP_X_TERMINAL_KEY'] ?? '');
$st = $pdo->prepare('SELECT * FROM terminal_devices WHERE key_hash=? AND active=1');
$st->execute([hash('sha256', $key)]);
$dev = $key !== '' ? $st->fetch() : false;
if (!$dev) fail('Gerät nicht berechtigt', 401, 'key');
$devUid = (int)$dev['user_id'];
// Lebenszeichen, lokale IP und Firmware-Stand (für den Link in der Terminal-Verwaltung); r = Stand der Einstellungen am Terminal
$ip = (string)($_GET['ip'] ?? ''); $ip = filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '';
$fwv = substr(preg_replace('/[^A-Za-z0-9._-]/', '', (string)($_GET['fw'] ?? '')), 0, 16);
$rev = (int)($_GET['r'] ?? -1);
$fwErr = substr(preg_replace('/[^A-Za-z0-9._ -]/', '', (string)($_GET['fe'] ?? '')), 0, 40);   // Fehlergrund eines gescheiterten Firmware-Updates
$pdo->prepare('UPDATE terminal_devices SET last_seen=?, ip=CASE WHEN ?<>\'\' THEN ? ELSE ip END, fw=CASE WHEN ?<>\'\' THEN ? ELSE fw END, applied_rev=CASE WHEN ?>=0 THEN ? ELSE applied_rev END WHERE id=?')
    ->execute([now(), $ip, $ip, $fwv, $fwv, $rev, $rev, $dev['id']]);
// Firmware-Update: Ziel erreicht -> Freigabe löschen; Fehler -> merken (Anzeige in der Verwaltung)
if ((string)$dev['fw_want'] !== '') {
    if ($fwv !== '' && $fwv === (string)$dev['fw_want']) { $pdo->prepare("UPDATE terminal_devices SET fw_want = '', fw_err = '' WHERE id = ?")->execute([$dev['id']]); $dev['fw_want'] = ''; }
    elseif ($fwErr !== '') $pdo->prepare('UPDATE terminal_devices SET fw_err = ? WHERE id = ?')->execute([$fwErr, $dev['id']]);
}
// Gewünschte Einstellungen: nur mitschicken, wenn das Terminal einen anderen Stand hat
function t_cfg(array $dev, int $rev): array {
    // q = Plopp-Link für den QR-Code auf dem Startbildschirm (Einstellung "Plopp-Link"), geht bei jedem Abgleich mit
    $o = ['q' => (string)setting('plopp_url', '')];
    // fu = freigegebenes Firmware-Update {v: Version, s: SHA-256, n: Größe}; das Terminal lädt es über ?a=fw
    $want = (string)$dev['fw_want'];
    if ($want !== '' && is_file(upd_fw_path($want))) $o['fu'] = ['v' => $want, 's' => upd_sha_file(upd_fw_path($want)), 'n' => (int)filesize(upd_fw_path($want))];
    if ((int)$dev['cfg_rev'] !== 0 && $rev !== (int)$dev['cfg_rev']) $o['c'] = ['rev' => (int)$dev['cfg_rev']] + terminal_cfg_decode((string)$dev['cfg']);
    return $o;
}

$in = [];
if ($method === 'POST') {
    $raw = file_get_contents('php://input');
    if (strlen((string)$raw) > 65536) fail('Zu groß', 413);
    $in = json_decode($raw ?: '[]', true);
    if (!is_array($in)) fail('Ungültiges JSON');
}

function t_open_map(array $ids): array {
    $all = []; foreach (all_balances() as $r) $all[$r['id']] = $r['open_strokes'];
    $o = []; foreach ($ids as $i) $o[$i] = (int)($all[$i] ?? 0);
    return $o;
}
function t_member(PDO $pdo, int $id): ?array {
    $s = $pdo->prepare('SELECT id, display_name, role FROM users WHERE id=? AND active=1 AND is_member=1 AND deleted_at IS NULL AND (test_user=0 OR test_terminal=1)'); $s->execute([$id]);
    return $s->fetch() ?: null;
}
function t_is_test(PDO $pdo, int $id): bool { // Testbenutzer: Buchungen sind nur simuliert, Storno/Rückgängig sind dann immer "erfolgreich"
    $s = $pdo->prepare('SELECT test_user FROM users WHERE id=?'); $s->execute([$id]);
    return (int)$s->fetchColumn() === 1;
}
function t_by(PDO $pdo, int $by): string { // Wer hat am Terminal gehandelt? 0 = Admin-PIN
    if ($by <= 0) return 'Admin-PIN';
    $s = $pdo->prepare("SELECT display_name, role FROM users WHERE id=? AND active=1"); $s->execute([$by]);
    $r = $s->fetch();
    if (!$r || !in_array($r['role'], ['kassenwart', 'admin'], true)) fail('Keine Berechtigung', 403, 'forbidden');
    return $r['display_name'];
}

switch ($a) {
case 'sync': {
    if (isset($_GET['mt']) && $rev >= 0) {                       // Wartungsmodus am Gerät geändert?
        $dev['cfg_rev'] = $dev['cfg_rev'] ?? 0;
        $rev = terminal_maint_report($dev, $rev, (int)$_GET['mt'] ? 1 : 0);
        if ($rev !== (int)($_GET['r'] ?? -1)) { $q = $pdo->prepare('SELECT * FROM terminal_devices WHERE id=?'); $q->execute([$dev['id']]); $dev = $q->fetch(); }
    }
    $toks = [];
    foreach ($pdo->query('SELECT uid, user_id FROM nfc_tokens') as $r) $toks[(int)$r['user_id']][] = $r['uid'];
    $bal = []; foreach (all_balances() as $r) $bal[$r['id']] = $r['open_strokes'];
    $u = [];
    foreach ($pdo->query('SELECT id, display_name, role FROM users WHERE active=1 AND is_member=1 AND deleted_at IS NULL AND (test_user=0 OR test_terminal=1) ORDER BY display_name COLLATE NOCASE') as $r) {
        $id = (int)$r['id'];
        $u[] = [$id, $r['display_name'], (int)($bal[$id] ?? 0), in_array($r['role'], ['kassenwart', 'admin'], true) ? 1 : 0, $toks[$id] ?? []];
    }
    $f = free_get();
    $data = ['ps' => (string)setting('terminal_pin_salt', ''), 'ph' => (string)setting('terminal_pin_hash', ''), 'fl' => $f['left'], 'ft' => $f['total'], 'u' => $u];
    $h = substr(hash('sha256', json_encode($data, JSON_UNESCAPED_UNICODE)), 0, 16);
    if (($_GET['h'] ?? '') === $h) out(['nc' => 1, 'n' => time()] + t_cfg($dev, $rev));
    out(['h' => $h, 'n' => time()] + t_cfg($dev, $rev) + $data);
}
case 'fw': { // Firmware-Datei für ein freigegebenes Update (Binärdaten)
    $want = (string)$dev['fw_want'];
    if ($want === '' || !upd_valid_version($want) || !is_file(upd_fw_path($want))) fail('Kein Update freigegeben', 404);
    $file = upd_fw_path($want);
    @set_time_limit(120);
    header('Content-Type: application/octet-stream');
    header('Content-Length: ' . filesize($file));
    header('Cache-Control: no-store');
    readfile($file);
    exit;
}
case 'book': { // {b:[{c:Client-ID,u:Nutzer,a:Alter in s,s:Quelle}]} -> {r:[[c,"ok|dup|err",offene,freibier]]}
    if ($method !== 'POST') fail('POST nötig', 405);
    $items = array_slice(is_array($in['b'] ?? null) ? $in['b'] : [], 0, 50);
    $res = []; $users = [];
    foreach ($items as $it) {
        $cid = substr(preg_replace('/[^A-Za-z0-9_-]/', '', (string)($it['c'] ?? '')), 0, 64);
        $mid = (int)($it['u'] ?? 0); $age = max(0, min(86400 * 365, (int)($it['a'] ?? 0)));
        if ($cid === '' || !t_member($pdo, $mid)) { $res[] = [$cid, 'err', 0, 0]; continue; }
        $date = date('Y-m-d', time() - $age);
        $r = bk_tx(fn() => entry_create($pdo, $mid, 0, 1, $date, $cid, $devUid, false, 'terminal'));
        $users[$mid] = true;
        $res[] = [$cid, $r['dup'] ? 'dup' : 'ok', $mid, (int)$r['free']];
    }
    $open = t_open_map(array_keys($users));
    foreach ($res as &$r) { if ($r[1] !== 'err') $r[2] = $open[$r[2]] ?? 0; } unset($r);
    $f = free_get();
    out(['r' => $res, 'fl' => $f['left']]);
}
case 'storno': { // letzten gültigen Strich des Mitglieds stornieren
    if ($method !== 'POST') fail('POST nötig', 405);
    $mid = (int)($in['u'] ?? 0); $by = t_by($pdo, (int)($in['by'] ?? 0));
    if (!t_member($pdo, $mid)) out(['ok' => 0, 'e' => 'unknown']);
    if (t_is_test($pdo, $mid)) out(['ok' => 1, 'open' => 0, 'fl' => free_get()['left']]);
    $done = bk_tx(function () use ($pdo, $mid, $devUid, $by) {
        $s = $pdo->prepare('SELECT * FROM entries WHERE member_id=? AND voided_at IS NULL ORDER BY consumed_on DESC, id DESC LIMIT 1'); $s->execute([$mid]);
        $e = $s->fetch(); if (!$e) return false;
        entry_void_core($pdo, $e, $devUid, 'Storno am Terminal durch ' . $by);
        return true;
    });
    if (!$done) out(['ok' => 0, 'e' => 'none']);
    $f = free_get();
    out(['ok' => 1, 'open' => t_open_map([$mid])[$mid], 'fl' => $f['left']]);
}
case 'undo': { // Fehlbuchung zurücknehmen: Strich dieses Terminals über die Client-ID, nur kurz nach dem Buchen, ohne PIN
    if ($method !== 'POST') fail('POST nötig', 405);
    $cid = substr(preg_replace('/[^A-Za-z0-9_-]/', '', (string)($in['c'] ?? '')), 0, 64);
    $mid = (int)($in['u'] ?? 0);
    if ($cid === '' || !t_member($pdo, $mid)) out(['ok' => 0, 'e' => 'none']);
    if (t_is_test($pdo, $mid)) out(['ok' => 1, 'open' => 0, 'fl' => free_get()['left']]);
    $res = bk_tx(function () use ($pdo, $cid, $mid, $devUid) {
        $s = $pdo->prepare('SELECT * FROM entries WHERE member_id=? AND created_by=? AND voided_at IS NULL AND (client_id=? OR client_id=?)');
        $s->execute([$mid, $devUid, $cid, $cid . '-p']);
        $rows = $s->fetchAll();
        if (!$rows) return 'none';
        foreach ($rows as $e) if (strtotime((string)$e['created_at']) < time() - 600) return 'late';
        foreach ($rows as $e) entry_void_core($pdo, $e, $devUid, 'Am Terminal zurückgenommen (Fehlbuchung)');
        return 'ok';
    });
    if ($res !== 'ok') out(['ok' => 0, 'e' => $res]);
    $f = free_get();
    out(['ok' => 1, 'open' => t_open_map([$mid])[$mid], 'fl' => $f['left']]);
}
case 'freeadd': // Freibier aufstocken (n>0) oder beenden (n=0, end=1)
    if ($method !== 'POST') fail('POST nötig', 405);
    $by = t_by($pdo, (int)($in['by'] ?? 0));
    $n = max(0, min(9999, (int)($in['n'] ?? 0)));
    bk_tx(function () use ($in, $n, $devUid, $by) {
        $f = free_get();
        if (!empty($in['end'])) { free_set(0, 0); audit($devUid, 'free_end', null, "Terminal, $by"); }
        elseif ($n >= 1) { free_set($f['left'] + $n, $f['total'] + $n); audit($devUid, 'free_add', null, "n=$n Terminal, $by"); }
        else fail('Anzahl fehlt');
    });
    $f = free_get();
    out(['ok' => 1, 'fl' => $f['left'], 'ft' => $f['total']]);
case 'assign': { // NFC-Chip einem Benutzer zuweisen
    if ($method !== 'POST') fail('POST nötig', 405);
    $by = t_by($pdo, (int)($in['by'] ?? 0));
    $mid = (int)($in['u'] ?? 0); $uid = strtoupper((string)($in['uid'] ?? ''));
    if (!preg_match('/^[0-9A-F]{8,20}$/', $uid)) out(['ok' => 0, 'e' => 'uid']);
    if (!t_member($pdo, $mid)) out(['ok' => 0, 'e' => 'unknown']);
    $s = $pdo->prepare('SELECT user_id FROM nfc_tokens WHERE uid=? AND user_id<>? LIMIT 1'); $s->execute([$uid, $mid]);
    $ex = $s->fetchColumn();
    // Am Terminal bleibt ein Chip einer Person vorbehalten; für mehrere Personen ordnet man ihn in der Weboberfläche zu
    if ($ex !== false) { $m = t_member($pdo, (int)$ex); out(['ok' => 0, 'e' => 'taken', 'u' => $m['display_name'] ?? '?']); }
    $pdo->prepare('INSERT OR IGNORE INTO nfc_tokens(uid,user_id,created_at,created_by) VALUES(?,?,?,?)')->execute([$uid, $mid, now(), $devUid]);
    $pdo->prepare('DELETE FROM nfc_seen WHERE uid=?')->execute([$uid]);
    audit($devUid, 'nfc_assign', $mid, "uid=$uid durch $by");
    out(['ok' => 1]);
}
case 'seen': { // unbekannter Chip am Terminal aufgelegt: merken, damit man ihn in der Weboberfläche zuordnen kann
    if ($method !== 'POST') fail('POST nötig', 405);
    $uid = strtoupper((string)($in['uid'] ?? ''));
    if (!preg_match('/^[0-9A-F]{8,20}$/', $uid)) out(['ok' => 0]);
    $s = $pdo->prepare('SELECT 1 FROM nfc_tokens WHERE uid=?'); $s->execute([$uid]);
    if ($s->fetchColumn()) out(['ok' => 1]);
    $pdo->prepare('INSERT INTO nfc_seen(uid,first_seen,last_seen,cnt,device) VALUES(?,?,?,1,?) ON CONFLICT(uid) DO UPDATE SET last_seen=excluded.last_seen, cnt=cnt+1, device=excluded.device')
        ->execute([$uid, now(), now(), $dev['name']]);
    $pdo->exec("DELETE FROM nfc_seen WHERE uid NOT IN (SELECT uid FROM nfc_seen ORDER BY last_seen DESC LIMIT 200)");
    out(['ok' => 1]);
}
case 'authcheck': { // Einmal-Token der Anmeldung an der Terminal-Weboberfläche einlösen
    if ($method !== 'POST') fail('POST nötig', 405);
    $th = hash('sha256', (string)($in['t'] ?? ''));
    $pdo->prepare('DELETE FROM terminal_auth WHERE expires < ?')->execute([time()]);
    $s = $pdo->prepare('SELECT t.user_id, u.display_name, u.role FROM terminal_auth t JOIN users u ON u.id=t.user_id WHERE t.token_hash=? AND t.device_id=? AND t.expires>=?');
    $s->execute([$th, $dev['id'], time()]);
    $r = $s->fetch();
    $pdo->prepare('DELETE FROM terminal_auth WHERE token_hash=?')->execute([$th]); // nur einmal gültig
    if (!$r) out(['ok' => 0]);
    audit((int)$r['user_id'], 'terminal_web_login', null, 'Gerät ' . $dev['name']);
    out(['ok' => 1, 'name' => $r['display_name'], 'role' => $r['role']]);
}
default:
    fail('Unbekannte Aktion', 404);
}
