<?php
// JSON-API der Getränkekasse. Aufruf: api.php?a=<aktion>
declare(strict_types=1);
require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/backup.php';
require __DIR__ . '/lib/version.php';
require __DIR__ . '/lib/webauthn.php';
require __DIR__ . '/lib/userimport.php';
require __DIR__ . '/lib/booking.php';
require __DIR__ . '/lib/update.php';
require __DIR__ . '/lib/terminal.php';

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

$a = (string)($_GET['a'] ?? '');
$method = $_SERVER['REQUEST_METHOD'];
$in = [];
if ($method === 'POST') {
    $raw = file_get_contents('php://input');
    $in = json_decode($raw ?: '[]', true);
    if (!is_array($in)) fail('Ungültige Anfrage');
}
$pdo = db();

// ---------- Anmeldung (ohne Session) ----------
// Welche Eingabe soll angezeigt werden (Passwort, PIN-Feld oder Wischmuster)? Unbekannte Benutzer: Passwort.
if ($a === 'login_method' && $method === 'POST') {
    $username = trim((string)($in['username'] ?? ''));
    $st = $pdo->prepare('SELECT login_method FROM users WHERE username = ? COLLATE NOCASE'); $st->execute([$username]);
    $m = $st->fetchColumn();
    out(['ok' => true, 'method' => in_array($m, ['pin', 'pattern'], true) ? $m : 'password']);
}

if ($a === 'login' && $method === 'POST') {
    $username = trim((string)($in['username'] ?? ''));
    $pw = (string)($in['password'] ?? '');
    if ($username === '' || $pw === '') fail('Bitte Zugangsdaten eingeben');
    $st = $pdo->prepare('SELECT * FROM users WHERE username = ? COLLATE NOCASE');
    $st->execute([$username]);
    $u = $st->fetch();
    $strict = $u && in_array($u['login_method'], ['pin', 'pattern'], true);
    if (login_blocked($username, (bool)$strict)) fail('Zu viele Fehlversuche. Bitte später erneut versuchen.', 429);
    // Auch bei unbekanntem Benutzer hashen, um Timing-Unterschiede zu verringern
    $ok = $u ? password_verify($pw, $u['pw_hash']) : password_verify($pw, '$2y$10$usesomesillystringforsalt$');
    if (!$u || !$ok || !(int)$u['active'] || (int)$u['test_user']) { // Testbenutzer haben keinen Login
        login_failed($username);
        fail('Zugangsdaten falsch' . ($u && $ok && !(int)$u['active'] ? ' (Benutzer deaktiviert)' : ''), 401);
    }
    login_ok($username);
    if (password_needs_rehash($u['pw_hash'], PASSWORD_DEFAULT)) {
        $pdo->prepare('UPDATE users SET pw_hash=? WHERE id=?')->execute([pw_hash($pw), $u['id']]);
    }
    $pdo->prepare('UPDATE users SET last_login=? WHERE id=?')->execute([now(), $u['id']]);
    create_session((int)$u['id']);
    audit((int)$u['id'], 'login', (int)$u['id']);
    maybe_auto_backup(); // 1x pro Woche, falls noch keine Sicherung existiert
    out(['ok' => true]);
}

// ---------- Anmeldung mit Passkey (Fingerabdruck / Gesicht / Geräte-PIN) ----------
$pkKey = '__passkey__' . ($_SERVER['REMOTE_ADDR'] ?? ''); // Fehlversuche je IP, damit niemand anderen die Anmeldung sperren kann
if ($a === 'passkey_login_options' && $method === 'POST') {
    if (login_blocked($pkKey, true)) fail('Zu viele Fehlversuche. Bitte später erneut versuchen.', 429);
    [$token, $challenge] = wa_new_challenge('login', null);
    out(['ok' => true, 'token' => $token, 'publicKey' => ['challenge' => $challenge, 'rpId' => wa_rp_id(), 'timeout' => 60000, 'userVerification' => 'required', 'allowCredentials' => []]]);
}
if ($a === 'passkey_login_finish' && $method === 'POST') {
    if (login_blocked($pkKey, true)) fail('Zu viele Fehlversuche. Bitte später erneut versuchen.', 429);
    $bad = function (string $why = "") use ($pkKey) { login_failed($pkKey); fail('Anmeldung mit Fingerabdruck / Face ID fehlgeschlagen' . ($why ? ': ' . $why : ''), 401); };
    try {
        $challenge = wa_take_challenge((string)($in['token'] ?? ''), 'login', null);
        $st = $pdo->prepare('SELECT p.*, u.active uactive FROM passkeys p JOIN users u ON u.id=p.user_id WHERE p.cred_id=?');
        $st->execute([(string)($in['id'] ?? '')]); $pk = $st->fetch();
        if (!$pk) $bad('Dieses Gerät ist nicht eingerichtet');
        $count = wa_verify_assertion((string)($in['clientDataJSON'] ?? ''), (string)($in['authenticatorData'] ?? ''), (string)($in['signature'] ?? ''), $challenge, $pk['public_key']);
    } catch (RuntimeException $e) { $bad($e->getMessage()); }
    if (!(int)$pk['uactive']) fail('Benutzer deaktiviert', 401);
    // Zähler: nur prüfen, wenn das Gerät einen zählt (Klon-Erkennung)
    if (($count > 0 || (int)$pk['sign_count'] > 0) && $count <= (int)$pk['sign_count']) $bad('Zähler ungültig');
    $uid = (int)$pk['user_id'];
    $pdo->prepare('UPDATE passkeys SET sign_count=?, last_used=? WHERE id=?')->execute([$count, now(), $pk['id']]);
    $pdo->prepare('UPDATE users SET last_login=? WHERE id=?')->execute([now(), $uid]);
    login_ok($pkKey);
    $un = $pdo->prepare('SELECT username FROM users WHERE id=?'); $un->execute([$uid]); $uname = (string)$un->fetchColumn();
    login_ok($uname);
    create_session($uid);
    audit($uid, 'login', $uid, 'Passkey');
    maybe_auto_backup();
    out(['ok' => true, 'username' => $uname]);
}

$me = current_user();

if ($a === 'me') {
    if (!$me) out(['ok' => true, 'user' => null, 'settings' => ['app_name' => setting('app_name')], 'version' => APP_VERSION, 'version_date' => APP_DATE]);
    maybe_auto_backup(); // auch beim App-Start (Anmeldungen bleiben ja dauerhaft bestehen)
    $drinks = $pdo->query('SELECT id,name,price_cents,icon FROM drinks WHERE active=1 ORDER BY sort,id')->fetchAll();
    out(['ok' => true, 'user' => public_user($me), 'csrf' => $me['csrf'],
         'settings' => [
             'app_name' => setting('app_name'), 'plopp_url' => setting('plopp_url'),
             'overview_public' => (int)setting('overview_public'), 'undo_minutes' => (int)setting('undo_minutes'),
             'print_contact' => setting('print_contact'), 'print_price' => (int)setting('print_price'), 'sound_enabled' => (int)setting('sound_enabled'),
         ] + (is_admin($me) ? ['canonical_url' => setting('canonical_url'), 'session_days' => (int)setting('session_days'), 'timezone' => setting('timezone')] : []),
         'drinks' => $drinks, 'today' => today(), 'free' => free_get(), 'version' => APP_VERSION, 'version_date' => APP_DATE,
         'pending_requests' => is_kw($me) ? (int)$pdo->query("SELECT COUNT(*) FROM user_requests WHERE status='pending'")->fetchColumn() : 0]);
}

if (!$me) fail('Nicht angemeldet', 401, 'auth');

if ($a === 'logout' && $method === 'POST') {
    if (!hash_equals($me['csrf'], $_SERVER['HTTP_X_CSRF'] ?? '')) fail('CSRF', 403);
    destroy_current_session();
    out(['ok' => true]);
}

// Schreibzugriffe nur mit CSRF-Token
if ($method === 'POST' && !hash_equals($me['csrf'], $_SERVER['HTTP_X_CSRF'] ?? '')) fail('Sitzung ungültig, bitte Seite neu laden', 403, 'csrf');

// Erzwungener Passwortwechsel: sonst nichts erlaubt
if ((int)$me['must_change_pw'] && $a !== 'change_password') fail('Bitte zuerst das Passwort ändern', 403, 'must_change');

$uid = (int)$me['id'];
$KW = is_kw($me);
$ADMIN = is_admin($me);
$UM = is_um($me);
const HINT_ASK = 'Bitte einen Admin oder Kassenwart fragen.';
function need_kw(): void { global $KW; if (!$KW) fail('Keine Berechtigung', 403, 'forbidden'); }
function need_um(): void { global $UM; if (!$UM) fail('Keine Berechtigung', 403, 'forbidden'); }
function need_admin(): void { global $ADMIN; if (!$ADMIN) fail('Nur für Server-Admins', 403, 'forbidden'); }
function no_test_user(PDO $pdo, int $id): void { $t = $pdo->prepare('SELECT test_user FROM users WHERE id=?'); $t->execute([$id]); if ((int)$t->fetchColumn() === 1) fail('Für den Testbenutzer gibt es keine Zahlungen oder Altschulden.'); }
function int_in(array $in, string $k, int $def = 0): int { return isset($in[$k]) ? (int)$in[$k] : $def; }
function euro_to_cents($v): int { // "1,50" | 1.5 | "1.50" -> 150
    $s = str_replace(',', '.', trim((string)$v));
    if (!is_numeric($s)) fail('Ungültiger Betrag');
    return (int)round(((float)$s) * 100);
}
function tx(callable $fn) {
    $pdo = db();
    $pdo->exec('BEGIN IMMEDIATE'); // Schreibsperre sofort holen: serialisiert parallele Schreibvorgänge sauber
    try { $r = $fn(); $pdo->exec('COMMIT'); return $r; }
    catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->exec('ROLLBACK'); throw $e; }
}
function entry_row(array $r, array $me, int $undoMin): array {
    $uid = (int)$me['id'];
    $canVoid = !$r['voided_at'] && (is_kw($me) || ((int)$r['created_by'] === $uid
        && time() - strtotime($r['created_at']) <= $undoMin * 60));
    return [
        'id' => (int)$r['id'], 'member_id' => (int)$r['member_id'], 'member_name' => $r['member_name'] ?? null,
        'drink' => $r['drink_name'], 'qty' => (int)$r['qty'], 'price_cents' => (int)$r['price_cents'],
        'consumed_on' => $r['consumed_on'], 'created_at' => $r['created_at'],
        'created_by' => (int)$r['created_by'], 'created_by_name' => $r['creator_name'],
        'by_other' => (int)$r['created_by'] !== (int)$r['member_id'],
        'voided' => $r['voided_at'] ? 1 : 0, 'void_reason' => $r['void_reason'] ?? null,
        'voided_at' => $r['voided_at'] ?? null, 'voided_by_name' => $r['voider_name'] ?? null,
        'open_qty' => isset($r['open_qty']) ? (int)$r['open_qty'] : null,
        'can_void' => $canVoid ? 1 : 0, 'free' => (int)($r['free'] ?? 0),
    ];
}
const ENTRY_SELECT = 'SELECT e.*, d.name drink_name, m.display_name member_name, c.display_name creator_name, v.display_name voider_name
    FROM entries e JOIN drinks d ON d.id=e.drink_id JOIN users m ON m.id=e.member_id JOIN users c ON c.id=e.created_by LEFT JOIN users v ON v.id=e.voided_by';

try {
switch ($a) {

// ===== Passwort =====
case 'change_password': // Passwort, PIN oder Wischmuster ändern
    if (!(int)$me['can_change_pw'] && !(int)$me['must_change_pw']) fail('Du darfst deine Anmeldung nicht selbst ändern. Bitte den Kassenwart oder Admin fragen.', 403);
    $cur = (string)($in['current'] ?? ''); $new = (string)($in['new'] ?? ''); $newMethod = (string)($in['method'] ?? 'password');
    if (!in_array($newMethod, ['password', 'pin', 'pattern'], true)) fail('Unbekannte Anmeldeart');
    $forced = (int)$me['must_change_pw'] === 1; // erste Anmeldung: das vorläufige Passwort wurde gerade beim Login eingegeben, hier nicht noch einmal nötig
    if (!$forced && !password_verify($cur, $me['pw_hash'])) fail('Die aktuelle Anmeldung (Passwort/PIN/Muster) ist falsch');
    if ($err = secret_error($newMethod, $new)) fail($err);
    if ($forced ? password_verify($new, $me['pw_hash']) : ($new === $cur && $newMethod === $me['login_method'])) fail('Die neue Anmeldung muss sich von der bisherigen unterscheiden');
    $pdo->prepare('UPDATE users SET pw_hash=?, login_method=?, must_change_pw=0 WHERE id=?')->execute([pw_hash($new), $newMethod, $uid]);
    // alle anderen Geräte abmelden
    $tok = hash('sha256', (string)($_COOKIE[COOKIE] ?? ''));
    $pdo->prepare('DELETE FROM sessions WHERE user_id=? AND token_hash<>?')->execute([$uid, $tok]);
    audit($uid, 'credential_changed', $uid, "method=$newMethod");
    out(['ok' => true, 'method' => $newMethod]);

case 'change_username': // Login-Namen ändern (der in der Liste angezeigte Name bleibt unverändert und ist nur durch den Admin änderbar)
    if (!(int)$me['can_change_pw']) fail('Du darfst deine Zugangsdaten nicht selbst ändern. Bitte den Kassenwart oder Admin fragen.', 403);
    $newName = trim((string)($in['username'] ?? '')); $cur = (string)($in['current'] ?? '');
    if (!preg_match('/^[\p{L}\p{N}._-]{2,32}$/u', $newName)) fail('Benutzername: 2–32 Zeichen (Buchstaben, Zahlen, . _ -)');
    if (!password_verify($cur, $me['pw_hash'])) fail('Die aktuelle Anmeldung (Passwort/PIN/Muster) ist falsch');
    if ($newName === $me['username']) fail('Das ist bereits dein Benutzername');
    tx(function () use ($pdo, $newName, $uid, $me) {
        $d = $pdo->prepare('SELECT id FROM users WHERE username=? COLLATE NOCASE AND id<>?'); $d->execute([$newName, $uid]);
        if ($d->fetchColumn()) fail('Dieser Benutzername ist bereits vergeben');
        $pdo->prepare('UPDATE users SET username=? WHERE id=?')->execute([$newName, $uid]);
        audit($uid, 'username_changed', $uid, $me['username'] . ' -> ' . $newName);
    });
    out(['ok' => true, 'username' => $newName]);

case 'changelog': // Änderungsprotokoll, passend zur Rolle
    out(['ok' => true, 'version' => APP_VERSION, 'date' => APP_DATE, 'releases' => app_changelog_for((string)$me['role'])]);

// ===== Mitglieder / Auswahl =====
case 'members':
    $rows = $pdo->query('SELECT id, display_name FROM users WHERE active=1 AND is_member=1 AND (test_user=0 OR test_web=1) ORDER BY display_name COLLATE NOCASE')->fetchAll();
    out(['ok' => true, 'members' => $rows]);

// ===== Strich machen =====
case 'entry_add':
    $member = int_in($in, 'member_id', $uid);
    $drink = int_in($in, 'drink_id', 0);
    $qty = max(1, min(50, int_in($in, 'qty', 1)));
    $date = (string)($in['date'] ?? today());
    $cid = isset($in['client_id']) ? substr(preg_replace('/[^A-Za-z0-9_-]/', '', (string)$in['client_id']), 0, 64) : '';
    if (!valid_date($date)) fail('Ungültiges Datum');
    if ($date > today()) fail('Datum liegt in der Zukunft');
    if ($date < date('Y-m-d', strtotime('-3 years'))) fail('Datum liegt zu weit in der Vergangenheit');
    $noFree = !empty($in['no_free']); // bewusst bezahlen, obwohl Freibier da ist (Freibier bleibt für andere übrig)
    $res = tx(fn() => entry_create($pdo, $member, $drink, $qty, $date, $cid, $uid, $noFree, 'web')); // Logik (inkl. Freibier) in lib/booking.php
    $l = member_ledger($member);
    out(['ok' => true, 'id' => $res['id'], 'ids' => $res['ids'], 'duplicate' => $res['dup'], 'free_used' => $res['free'], 'free' => free_get(),
         'member_open_strokes' => $l['open_strokes'], 'member_open_cents' => $l['balance_cents']]);

case 'entry_void':
    $id = int_in($in, 'id');
    if ($id < 0) out(['ok' => true]); // simulierter Strich eines Testbenutzers: es gibt nichts zurückzunehmen
    $reason = mb_substr(trim((string)($in['reason'] ?? '')), 0, 200);
    tx(function () use ($pdo, $id, $me, $uid, $reason) {
        $st = $pdo->prepare('SELECT * FROM entries WHERE id=?'); $st->execute([$id]);
        $e = $st->fetch();
        if (!$e) fail('Strich nicht gefunden', 404);
        if ($e['voided_at']) return;
        $okSelf = (int)$e['created_by'] === $uid && time() - strtotime($e['created_at']) <= (int)setting('undo_minutes') * 60;
        if (!is_kw($me) && !$okSelf) fail('Zurücknehmen nicht mehr möglich. Bitte den Kassenwart fragen.', 403);
        entry_void_core($pdo, $e, $uid, $reason);
    });
    out(['ok' => true]);

// ===== Historie =====
case 'history':
    $member = int_in($_GET, 'member_id', $uid);
    if ($member !== $uid) need_kw();
    $limit = max(1, min(500, int_in($_GET, 'limit', 100)));
    $l = member_ledger($member);
    $openMap = []; foreach ($l['entries'] as $e) $openMap[$e['id']] = $e['open_qty'];
    $st = $pdo->prepare(ENTRY_SELECT . ' WHERE e.member_id=? ORDER BY e.consumed_on DESC, e.id DESC LIMIT ?');
    $st->bindValue(1, $member, PDO::PARAM_INT); $st->bindValue(2, $limit, PDO::PARAM_INT); $st->execute();
    $undo = (int)setting('undo_minutes');
    $rows = [];
    foreach ($st->fetchAll() as $r) { $r['open_qty'] = $openMap[$r['id']] ?? null; $rows[] = entry_row($r, $me, $undo); }
    $st = $pdo->prepare('SELECT p.*, c.display_name creator_name, v.display_name voider_name FROM payments p JOIN users c ON c.id=p.created_by LEFT JOIN users v ON v.id=p.voided_by WHERE p.member_id=? ORDER BY p.paid_on DESC, p.id DESC LIMIT 100');
    $st->execute([$member]);
    $pays = array_map(fn($p) => ['id' => (int)$p['id'], 'paid_on' => $p['paid_on'], 'amount_cents' => (int)$p['amount_cents'],
        'strokes' => $p['strokes'] !== null ? (int)$p['strokes'] : null, 'note' => $p['note'], 'by' => $p['creator_name'], 'voided' => $p['voided_at'] ? 1 : 0, 'voided_at' => $p['voided_at'], 'voided_by_name' => $p['voider_name']], $st->fetchAll());
    $st = $pdo->prepare('SELECT o.*, c.display_name creator_name, v.display_name voider_name FROM old_debts o JOIN users c ON c.id=o.created_by LEFT JOIN users v ON v.id=o.voided_by WHERE o.member_id=? ORDER BY o.booked_on DESC, o.id DESC');
    $st->execute([$member]);
    $olds = array_map(fn($o) => ['id' => (int)$o['id'], 'booked_on' => $o['booked_on'], 'amount_cents' => (int)$o['amount_cents'], 'note' => $o['note'], 'by' => $o['creator_name'],
        'voided' => $o['voided_at'] ? 1 : 0, 'voided_at' => $o['voided_at'], 'voided_by_name' => $o['voider_name'], 'void_reason' => $o['void_reason']], $st->fetchAll());
    out(['ok' => true, 'entries' => $rows, 'payments' => $pays, 'old_debts' => $olds, 'summary' => [
        'old_cents' => $l['old_cents'], 'old_open_cents' => $l['old_open_cents'],
        'total_strokes' => $l['total_strokes'], 'open_strokes' => $l['open_strokes'],
        'charged_cents' => $l['charged_cents'], 'paid_cents' => $l['paid_cents'], 'open_cents' => $l['balance_cents']]]);

case 'overview':
    $all = all_balances();
    if (!$KW && !(int)setting('overview_public')) $all = array_values(array_filter($all, fn($r) => $r['id'] === $uid));
    if (!$KW) foreach ($all as &$r) { unset($r['charged_cents'], $r['paid_cents'], $r['last_payment']); }
    out(['ok' => true, 'members' => $all, 'full' => $KW ? 1 : 0]);

// ===== Kassenwart: Zahlungen =====
case 'payment_add':
    need_kw();
    $member = int_in($in, 'member_id');
    no_test_user($pdo, $member);
    $date = (string)($in['date'] ?? today());
    $cents = euro_to_cents($in['amount'] ?? 0);
    $strokes = isset($in['strokes']) && $in['strokes'] !== '' && $in['strokes'] !== null ? max(0, (int)$in['strokes']) : null;
    $note = mb_substr(trim((string)($in['note'] ?? '')), 0, 200);
    $cid = substr(preg_replace('/[^A-Za-z0-9_-]/', '', (string)($in['client_id'] ?? '')), 0, 64);
    if (!valid_date($date) || $date > today()) fail('Ungültiges Zahlungsdatum');
    if ($cents <= 0) fail('Betrag muss größer 0 sein');
    tx(function () use ($pdo, $member, $date, $cents, $strokes, $note, $cid, $uid) {
        if ($cid !== '') { $s = $pdo->prepare('SELECT id FROM payments WHERE client_id=?'); $s->execute([$cid]); if ($s->fetchColumn()) return; }
        $m = $pdo->prepare('SELECT id FROM users WHERE id=?'); $m->execute([$member]);
        if (!$m->fetchColumn()) fail('Mitglied nicht gefunden');
        $pdo->prepare('INSERT INTO payments(member_id,paid_on,amount_cents,strokes,note,created_at,created_by,client_id) VALUES(?,?,?,?,?,?,?,?)')
            ->execute([$member, $date, $cents, $strokes, $note, now(), $uid, $cid !== '' ? $cid : null]);
        audit($uid, 'payment_add', (int)$pdo->lastInsertId(), "member=$member cents=$cents");
    });
    $l = member_ledger($member);
    out(['ok' => true, 'open_strokes' => $l['open_strokes'], 'open_cents' => $l['balance_cents']]);

case 'old_debt_add': // Altschuld buchen (z. B. aus einer früheren Kasse): Eurobetrag + Notiz, zählt als offener Betrag
    need_kw();
    $member = int_in($in, 'member_id');
    no_test_user($pdo, $member);
    $date = (string)($in['date'] ?? today());
    $cents = euro_to_cents($in['amount'] ?? 0);
    $note = mb_substr(trim((string)($in['note'] ?? '')), 0, 200);
    $cid = substr(preg_replace('/[^A-Za-z0-9_-]/', '', (string)($in['client_id'] ?? '')), 0, 64);
    if (!valid_date($date) || $date > today() || $date < '2000-01-01') fail('Ungültiges Datum');
    if ($cents <= 0) fail('Betrag muss größer 0 sein');
    if ($cents > 1000000) fail('Betrag zu hoch (max. 10.000 €)');
    if ($note === '') fail('Bitte eine Notiz angeben (z. B. „aus alter Bierkasse 2025“)');
    tx(function () use ($pdo, $member, $date, $cents, $note, $cid, $uid) {
        if ($cid !== '') { $s = $pdo->prepare('SELECT id FROM old_debts WHERE client_id=?'); $s->execute([$cid]); if ($s->fetchColumn()) return; }
        $m = $pdo->prepare('SELECT id FROM users WHERE id=? AND deleted_at IS NULL'); $m->execute([$member]);
        if (!$m->fetchColumn()) fail('Mitglied nicht gefunden');
        $pdo->prepare('INSERT INTO old_debts(member_id,booked_on,amount_cents,note,created_at,created_by,client_id) VALUES(?,?,?,?,?,?,?)')
            ->execute([$member, $date, $cents, $note, now(), $uid, $cid !== '' ? $cid : null]);
        audit($uid, 'old_debt_add', (int)$pdo->lastInsertId(), "member=$member cents=$cents note=$note");
    });
    $l = member_ledger($member);
    out(['ok' => true, 'open_strokes' => $l['open_strokes'], 'open_cents' => $l['balance_cents']]);

case 'old_debt_void':
    need_kw();
    $id = int_in($in, 'id');
    $reason = mb_substr(trim((string)($in['reason'] ?? '')), 0, 200);
    tx(function () use ($pdo, $id, $uid, $reason) {
        $st = $pdo->prepare('SELECT member_id, amount_cents FROM old_debts WHERE id=? AND voided_at IS NULL'); $st->execute([$id]); $o = $st->fetch();
        if (!$o) fail('Altschuld nicht gefunden', 404);
        $pdo->prepare('UPDATE old_debts SET voided_at=?, voided_by=?, void_reason=? WHERE id=?')->execute([now(), $uid, $reason, $id]);
        audit($uid, 'old_debt_void', $id, "member={$o['member_id']} cents={$o['amount_cents']}");
    });
    out(['ok' => true]);

case 'payment_void':
    need_kw();
    $id = int_in($in, 'id');
    tx(function () use ($pdo, $id, $uid) {
        $pdo->prepare('UPDATE payments SET voided_at=?, voided_by=? WHERE id=? AND voided_at IS NULL')->execute([now(), $uid, $id]);
        audit($uid, 'payment_void', $id);
    });
    out(['ok' => true]);

// ===== Kassenwart: Getränke / Preise =====
case 'drinks_all':
    need_kw();
    out(['ok' => true, 'drinks' => $pdo->query('SELECT d.*, (SELECT COUNT(*) FROM entries e WHERE e.drink_id=d.id) + (SELECT COUNT(*) FROM purchases p WHERE p.drink_id=d.id) + (SELECT COUNT(*) FROM stocktakes s WHERE s.drink_id=d.id) used FROM drinks d ORDER BY d.active DESC, d.sort, d.id')->fetchAll()]);

case 'drink_delete': // nur Getränke ohne jeden Strich (auch ohne stornierte), damit alte Abrechnungen vollständig bleiben
    need_kw();
    $id = int_in($in, 'id');
    tx(function () use ($pdo, $id, $uid) {
        $st = $pdo->prepare('SELECT name, active FROM drinks WHERE id=?'); $st->execute([$id]);
        $d = $st->fetch(); if (!$d) fail('Getränk nicht gefunden', 404);
        $n = $pdo->prepare('SELECT (SELECT COUNT(*) FROM entries WHERE drink_id=?) + (SELECT COUNT(*) FROM purchases WHERE drink_id=?) + (SELECT COUNT(*) FROM stocktakes WHERE drink_id=?)'); $n->execute([$id, $id, $id]);
        if ((int)$n->fetchColumn() > 0) fail('Dieses Getränk hat bereits Striche, Einkäufe oder Inventuren und kann nur deaktiviert werden.');
        $left = $pdo->prepare('SELECT COUNT(*) FROM drinks WHERE active=1 AND id<>?'); $left->execute([$id]);
        if (!(int)$left->fetchColumn()) fail('Mindestens ein Getränk muss aktiv bleiben');
        $pdo->prepare('DELETE FROM drinks WHERE id=?')->execute([$id]);
        audit($uid, 'drink_delete', $id, (string)$d['name']);
    });
    out(['ok' => true]);

case 'drink_save':
    need_kw();
    $id = int_in($in, 'id');
    $name = mb_substr(trim((string)($in['name'] ?? '')), 0, 40);
    if ($name === '') fail('Name fehlt');
    $price = euro_to_cents($in['price'] ?? 0);
    if ($price < 0 || $price > 100000) fail('Ungültiger Preis');
    $active = !empty($in['active']) ? 1 : 0;
    $icon = (string)($in['icon'] ?? 'bottle'); if (!in_array($icon, ['bottle', 'glass', 'can', 'cup'], true)) $icon = 'bottle';
    tx(function () use ($pdo, $id, $name, $price, $active, $icon, $uid) {
        if ($id) {
            $old = $pdo->prepare('SELECT price_cents FROM drinks WHERE id=?'); $old->execute([$id]);
            $o = $old->fetchColumn(); if ($o === false) fail('Getränk nicht gefunden', 404);
            $pdo->prepare('UPDATE drinks SET name=?, price_cents=?, icon=?, active=? WHERE id=?')->execute([$name, $price, $icon, $active, $id]);
            if ((int)$o !== $price) audit($uid, 'price_change', $id, "$o -> $price");
        } else {
            $sort = (int)$pdo->query('SELECT COALESCE(MAX(sort),0)+1 FROM drinks')->fetchColumn();
            $pdo->prepare('INSERT INTO drinks(name,price_cents,icon,active,sort) VALUES(?,?,?,?,?)')->execute([$name, $price, $icon, $active, $sort]);
            audit($uid, 'drink_add', (int)$pdo->lastInsertId(), "$name $price");
        }
        if (!(int)$pdo->query('SELECT COUNT(*) FROM drinks WHERE active=1')->fetchColumn()) fail('Mindestens ein Getränk muss aktiv bleiben');
    });
    out(['ok' => true]);

// ===== Kassenwart: Auswertungen =====
// ===== Einkauf & Bestand (Kassenwart/Admin) =====
case 'stock_overview':
    need_kw();
    $rows = [];
    foreach ($pdo->query('SELECT id,name,price_cents,active FROM drinks ORDER BY active DESC, sort, id')->fetchAll() as $d) {
        $c = stock_calc((int)$d['id']);
        $a = $pdo->prepare('SELECT COALESCE(SUM(qty),0) q, COALESCE(SUM(total_cents),0) c, COALESCE(SUM(CASE WHEN donated=1 THEN qty END),0) dq FROM purchases WHERE drink_id=? AND voided_at IS NULL'); $a->execute([$d['id']]); $t = $a->fetch(); $a->closeCursor();
        $nSt = $pdo->prepare('SELECT COUNT(*) FROM stocktakes WHERE drink_id=? AND voided_at IS NULL'); $nSt->execute([$d['id']]); $nst = (int)$nSt->fetchColumn(); $nSt->closeCursor();
        if (!(int)$d['active'] && (int)$t['q'] === 0 && $nst === 0) continue; // inaktive Getränke ohne Einkauf/Inventur ausblenden
        $rows[] = ['id' => (int)$d['id'], 'name' => $d['name'], 'active' => (int)$d['active'], 'price_cents' => (int)$d['price_cents'],
                   'bought_qty' => (int)$t['q'], 'bought_cents' => (int)$t['c'], 'donated_qty' => (int)$t['dq'],
                   'avg_cost_cents' => (int)$t['q'] - (int)$t['dq'] > 0 ? (int)round($t['c'] / ((int)$t['q'] - (int)$t['dq'])) : null,
                   'expected' => $c['expected'], 'purchased_since' => $c['purchased'], 'consumed_since' => $c['consumed'],
                   'counted_qty' => $c['base'] ? (int)$c['base']['counted_qty'] : null, 'counted_on' => $c['base'] ? $c['base']['counted_on'] : null];
    }
    $spent = (int)$pdo->query('SELECT COALESCE(SUM(total_cents),0) FROM purchases WHERE voided_at IS NULL')->fetchColumn();
    $paid = (int)$pdo->query('SELECT COALESCE(SUM(amount_cents),0) FROM payments WHERE voided_at IS NULL')->fetchColumn();
    $charged = (int)$pdo->query('SELECT COALESCE(SUM(qty*price_cents),0) FROM entries WHERE voided_at IS NULL')->fetchColumn();
    $abs = $pdo->query('SELECT COALESCE(SUM(qty),0) q, COALESCE(SUM(qty*cost_cents),0) c FROM entries WHERE free=2 AND voided_at IS NULL')->fetch();   // von der Kasse übernommen (Gäste)
    $pur = $pdo->query('SELECT p.id,p.drink_id,d.name drink,p.bought_on,p.qty,p.total_cents,p.donated,p.note,p.created_at,p.voided_at,p.void_reason,u.display_name by_name FROM purchases p JOIN drinks d ON d.id=p.drink_id LEFT JOIN users u ON u.id=p.created_by ORDER BY p.bought_on DESC, p.id DESC LIMIT 40')->fetchAll();
    $stk = $pdo->query('SELECT s.id,s.drink_id,d.name drink,s.counted_on,s.counted_qty,s.expected_qty,s.note,s.created_at,s.voided_at,s.void_reason,u.display_name by_name FROM stocktakes s JOIN drinks d ON d.id=s.drink_id LEFT JOIN users u ON u.id=s.created_by ORDER BY s.created_at DESC, s.id DESC LIMIT 40')->fetchAll();
    out(['ok' => true, 'drinks' => $rows, 'spent_cents' => $spent, 'paid_cents' => $paid, 'charged_cents' => $charged, 'absorbed_qty' => (int)$abs['q'], 'absorbed_cents' => (int)$abs['c'], 'purchases' => $pur, 'stocktakes' => $stk]);

case 'purchase_add':
    need_kw();
    $drink = int_in($in, 'drink_id'); $qty = int_in($in, 'qty');
    $date = (string)($in['date'] ?? today());
    $donated = !empty($in['donated']); // mitgebracht/gespendet: kostet die Kasse nichts, zählt aber zum Bestand
    $toFree = $donated && !empty($in['to_free']);
    $cents = $donated ? 0 : euro_to_cents($in['total'] ?? 0);
    $note = mb_substr(trim((string)($in['note'] ?? '')), 0, 200);
    $cid = substr(preg_replace('/[^A-Za-z0-9_-]/', '', (string)($in['client_id'] ?? '')), 0, 64);
    if (!valid_date($date) || $date > today() || $date < '2000-01-01') fail('Ungültiges Datum');
    if ($qty < 1 || $qty > 10000) fail('Anzahl muss zwischen 1 und 10.000 liegen');
    if (!$donated && $cents <= 0) fail('Gesamtpreis muss größer 0 sein');
    if ($cents > 1000000) fail('Gesamtpreis zu hoch (max. 10.000 €)');
    if ($donated && $note === '') fail('Bitte eintragen, wer das Getränk mitgebracht hat');
    tx(function () use ($pdo, $drink, $qty, $date, $cents, $note, $cid, $uid, $donated, $toFree) {
        if ($cid !== '') { $s = $pdo->prepare('SELECT id FROM purchases WHERE client_id=?'); $s->execute([$cid]); if ($s->fetchColumn()) return; }
        $d = $pdo->prepare('SELECT id FROM drinks WHERE id=?'); $d->execute([$drink]);
        if (!$d->fetchColumn()) fail('Getränk nicht gefunden');
        $pdo->prepare('INSERT INTO purchases(drink_id,bought_on,qty,total_cents,donated,note,created_at,created_by,client_id) VALUES(?,?,?,?,?,?,?,?,?)')
            ->execute([$drink, $date, $qty, $cents, $donated ? 1 : 0, $note, now(), $uid, $cid !== '' ? $cid : null]);
        $pid = (int)$pdo->lastInsertId();
        if ($toFree) { $f = free_get(); free_set($f['left'] + $qty, $f['total'] + $qty); } // optional: gleich als Freibier zum Verschenken freigeben
        audit($uid, $donated ? 'purchase_donated' : 'purchase_add', $pid, "drink=$drink qty=$qty cents=$cents" . ($toFree ? ' freibier+' . $qty : ''));
    });
    out(['ok' => true]);

case 'purchase_void':
    need_kw();
    $id = int_in($in, 'id'); $reason = mb_substr(trim((string)($in['reason'] ?? '')), 0, 200);
    tx(function () use ($pdo, $id, $uid, $reason) {
        $st = $pdo->prepare('SELECT drink_id, qty, total_cents FROM purchases WHERE id=? AND voided_at IS NULL'); $st->execute([$id]); $o = $st->fetch(); $st->closeCursor();
        if (!$o) fail('Einkauf nicht gefunden', 404);
        $pdo->prepare('UPDATE purchases SET voided_at=?, voided_by=?, void_reason=? WHERE id=?')->execute([now(), $uid, $reason, $id]);
        audit($uid, 'purchase_void', $id, "drink={$o['drink_id']} qty={$o['qty']} cents={$o['total_cents']}");
    });
    out(['ok' => true]);

case 'stocktake_add': // Inventur: gezählter Bestand. Merkt sich den Soll-Bestand zum Zeitpunkt der Zählung (Differenz = Schwund oder Überschuss)
    need_kw();
    $drink = int_in($in, 'drink_id'); $counted = int_in($in, 'counted', -1);
    $note = mb_substr(trim((string)($in['note'] ?? '')), 0, 200);
    $cid = substr(preg_replace('/[^A-Za-z0-9_-]/', '', (string)($in['client_id'] ?? '')), 0, 64);
    if ($counted < 0 || $counted > 100000) fail('Gezählter Bestand ungültig (0 bis 100.000)');
    $res = tx(function () use ($pdo, $drink, $counted, $note, $cid, $uid) {
        if ($cid !== '') { $s = $pdo->prepare('SELECT expected_qty FROM stocktakes WHERE client_id=?'); $s->execute([$cid]); $x = $s->fetch(); $s->closeCursor(); if ($x) return ['expected' => $x['expected_qty'] === null ? null : (int)$x['expected_qty']]; }
        $d = $pdo->prepare('SELECT id FROM drinks WHERE id=?'); $d->execute([$drink]);
        if (!$d->fetchColumn()) fail('Getränk nicht gefunden');
        $c = stock_calc($drink);
        $pdo->prepare('INSERT INTO stocktakes(drink_id,counted_on,counted_qty,expected_qty,note,created_at,created_by,client_id) VALUES(?,?,?,?,?,?,?,?)')
            ->execute([$drink, today(), $counted, $c['expected'], $note, now(), $uid, $cid !== '' ? $cid : null]);
        audit($uid, 'stocktake_add', (int)$pdo->lastInsertId(), "drink=$drink counted=$counted expected=" . ($c['expected'] === null ? '-' : $c['expected']));
        return ['expected' => $c['expected']];
    });
    out(['ok' => true, 'expected' => $res['expected'], 'diff' => $res['expected'] === null ? null : $counted - $res['expected']]);

case 'stocktake_void':
    need_kw();
    $id = int_in($in, 'id'); $reason = mb_substr(trim((string)($in['reason'] ?? '')), 0, 200);
    tx(function () use ($pdo, $id, $uid, $reason) {
        $st = $pdo->prepare('SELECT drink_id, counted_qty FROM stocktakes WHERE id=? AND voided_at IS NULL'); $st->execute([$id]); $o = $st->fetch(); $st->closeCursor();
        if (!$o) fail('Inventur nicht gefunden', 404);
        $pdo->prepare('UPDATE stocktakes SET voided_at=?, voided_by=?, void_reason=? WHERE id=?')->execute([now(), $uid, $reason, $id]);
        audit($uid, 'stocktake_void', $id, "drink={$o['drink_id']} counted={$o['counted_qty']}");
    });
    out(['ok' => true]);

case 'all_entries':
    need_kw();
    $w = []; $p = [];
    if (($m = int_in($_GET, 'member_id')) > 0) { $w[] = 'e.member_id=?'; $p[] = $m; }
    if (!empty($_GET['from']) && valid_date($_GET['from'])) { $w[] = 'e.consumed_on>=?'; $p[] = $_GET['from']; }
    if (!empty($_GET['to']) && valid_date($_GET['to'])) { $w[] = 'e.consumed_on<=?'; $p[] = $_GET['to']; }
    if (empty($_GET['voided'])) $w[] = 'e.voided_at IS NULL';
    $limit = max(1, min(1000, int_in($_GET, 'limit', 300))); $off = max(0, int_in($_GET, 'offset', 0));
    $sql = ENTRY_SELECT . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY e.consumed_on DESC, e.id DESC LIMIT ' . $limit . ' OFFSET ' . $off;
    $st = $pdo->prepare($sql); $st->execute($p);
    $undo = (int)setting('undo_minutes');
    $rows = array_map(fn($r) => entry_row($r, $me, $undo), $st->fetchAll());
    $cs = $pdo->prepare('SELECT COUNT(*) c, COALESCE(SUM(e.qty),0) q, COALESCE(SUM(e.qty*e.price_cents),0) s FROM entries e' . ($w ? ' WHERE ' . implode(' AND ', $w) : ''));
    $cs->execute($p); $tot = $cs->fetch();
    out(['ok' => true, 'entries' => $rows, 'count' => (int)$tot['c'], 'sum_strokes' => (int)$tot['q'], 'sum_cents' => (int)$tot['s']]);

case 'stats':
    need_kw();
    $tot = $pdo->query('SELECT COALESCE(SUM(qty),0) q, COALESCE(SUM(qty*price_cents),0) s FROM entries WHERE voided_at IS NULL')->fetch();
    $paid = (int)$pdo->query('SELECT COALESCE(SUM(amount_cents),0) FROM payments WHERE voided_at IS NULL')->fetchColumn();
    $bal = all_balances();
    $openStrokes = 0; $openCents = 0; $debtors = 0;
    foreach ($bal as $b) { $openStrokes += $b['open_strokes']; $openCents += max(0, $b['open_cents']); if ($b['open_cents'] > 0) $debtors++; }
    $months = [];
    for ($i = 11; $i >= 0; $i--) $months[date('Y-m', strtotime("first day of -$i month"))] = 0;
    foreach ($pdo->query("SELECT substr(consumed_on,1,7) m, SUM(qty) q FROM entries WHERE voided_at IS NULL GROUP BY m") as $r)
        if (isset($months[$r['m']])) $months[$r['m']] = (int)$r['q'];
    $wd = array_fill(0, 7, 0); // 0=Mo
    foreach ($pdo->query('SELECT consumed_on d, qty FROM entries WHERE voided_at IS NULL') as $r) $wd[(int)date('N', strtotime($r['d'])) - 1] += (int)$r['qty'];
    $top = $bal; usort($top, fn($x, $y) => $y['total_strokes'] <=> $x['total_strokes']);
    $top = array_map(fn($b) => ['name' => $b['display_name'], 'strokes' => $b['total_strokes']], array_slice($top, 0, 10));
    $debt = array_values(array_filter($bal, fn($b) => $b['open_cents'] > 0));
    usort($debt, fn($x, $y) => $y['open_cents'] <=> $x['open_cents']);
    $firstDate = $pdo->query('SELECT MIN(consumed_on) FROM entries WHERE voided_at IS NULL')->fetchColumn();
    $oldSum = (int)$pdo->query('SELECT COALESCE(SUM(amount_cents),0) FROM old_debts WHERE voided_at IS NULL')->fetchColumn();
    $pu = $pdo->query('SELECT COALESCE(SUM(total_cents),0) c, COALESCE(SUM(qty),0) q, COALESCE(SUM(CASE WHEN donated=1 THEN qty END),0) dq FROM purchases WHERE voided_at IS NULL')->fetch();
    $spendM = []; for ($i = 11; $i >= 0; $i--) $spendM[date('Y-m', strtotime("first day of -$i month"))] = 0;
    foreach ($pdo->query("SELECT substr(bought_on,1,7) m, SUM(total_cents) c FROM purchases WHERE voided_at IS NULL GROUP BY m") as $r) if (isset($spendM[$r['m']])) $spendM[$r['m']] = (int)$r['c'];
    $shrink = 0; $shrinkCents = 0; // Summe der Inventur-Differenzen (negativ = Fehlbestand), bewertet mit dem heutigen Verkaufspreis
    foreach ($pdo->query('SELECT s.counted_qty - s.expected_qty diff, d.price_cents p FROM stocktakes s JOIN drinks d ON d.id=s.drink_id WHERE s.voided_at IS NULL AND s.expected_qty IS NOT NULL') as $r) { $shrink += (int)$r['diff']; $shrinkCents += (int)$r['diff'] * (int)$r['p']; }
    out(['ok' => true, 'spent_cents' => (int)$pu['c'], 'bought_qty' => (int)$pu['q'], 'donated_qty' => (int)$pu['dq'], 'spend_months' => $spendM, 'shrink_qty' => $shrink, 'shrink_cents' => $shrinkCents, 'total_strokes' => (int)$tot['q'], 'charged_cents' => (int)$tot['s'], 'old_cents' => $oldSum, 'paid_cents' => $paid,
         'open_cents' => $openCents, 'open_strokes' => $openStrokes, 'debtors' => $debtors, 'since' => $firstDate ?: null,
         'months' => $months, 'weekdays' => $wd, 'top' => $top,
         'top_debt' => array_map(fn($b) => ['name' => $b['display_name'], 'cents' => $b['open_cents'], 'strokes' => $b['open_strokes']], array_slice($debt, 0, 10))]);

case 'statement': // Abrechnung für eine Person
    need_kw();
    $member = int_in($_GET, 'member_id');
    $st = $pdo->prepare('SELECT id, display_name FROM users WHERE id=?'); $st->execute([$member]);
    $u = $st->fetch(); if (!$u) fail('Mitglied nicht gefunden', 404);
    $l = member_ledger($member);
    $open = [];
    foreach ($l['entries'] as $e) if ($e['open_qty'] > 0) $open[] = ['date' => $e['consumed_on'], 'qty' => (int)$e['open_qty'], 'price_cents' => (int)$e['price_cents'], 'drink' => $e['drink_name']];
    $st = $pdo->prepare('SELECT paid_on, amount_cents, strokes, note FROM payments WHERE member_id=? AND voided_at IS NULL ORDER BY paid_on DESC, id DESC LIMIT 10');
    $st->execute([$member]);
    out(['ok' => true, 'member' => $u, 'open_entries' => $open, 'open_strokes' => $l['open_strokes'], 'open_cents' => $l['balance_cents'],
         'total_strokes' => $l['total_strokes'], 'paid_cents' => $l['paid_cents'], 'charged_cents' => $l['charged_cents'], 'old_cents' => $l['old_cents'], 'old_open_cents' => $l['old_open_cents'],
         'last_payments' => $st->fetchAll(), 'app_name' => setting('app_name'), 'date' => today()]);

case 'export': // CSV-Download (GET)
    need_kw();
    $type = $_GET['type'] ?? 'entries';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="getraenkekasse_' . preg_replace('/[^a-z]/', '', $type) . '_' . today() . '.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    $csv = function (array $row) use ($o) { fputcsv($o, $row, ';', '"', ''); };
    $eur = fn($c) => number_format($c / 100, 2, ',', '');
    if ($type === 'payments') {
        $csv(['Datum', 'Mitglied', 'Betrag EUR', 'Striche', 'Notiz', 'Erfasst von', 'Erfasst am', 'Storniert', 'Storniert von']);
        foreach ($pdo->query('SELECT p.*, m.display_name mn, c.display_name cn, v.display_name vn FROM payments p JOIN users m ON m.id=p.member_id JOIN users c ON c.id=p.created_by LEFT JOIN users v ON v.id=p.voided_by ORDER BY p.paid_on, p.id') as $r)
            $csv([$r['paid_on'], $r['mn'], $eur((int)$r['amount_cents']), $r['strokes'], $r['note'], $r['cn'], $r['created_at'], $r['voided_at'], $r['vn']]);
    } elseif ($type === 'balances') {
        $csv(['Mitglied', 'Striche gesamt', 'Offene Striche', 'Gesamtbetrag EUR', 'Altschuld EUR', 'Bezahlt EUR', 'Offen EUR', 'Letzter Strich', 'Letzte Zahlung']);
        foreach (all_balances() as $b) $csv([$b['display_name'], $b['total_strokes'], $b['open_strokes'], $eur($b['charged_cents']), $eur($b['old_cents']), $eur($b['paid_cents']), $eur($b['open_cents']), $b['last_entry'], $b['last_payment']]);
    } else {
        $csv(['Datum', 'Mitglied', 'Getränk', 'Anzahl', 'Einzelpreis EUR', 'Erfasst von', 'Erfasst am', 'Storniert', 'Storniert von', 'Freibier']);
        foreach ($pdo->query(ENTRY_SELECT . ' ORDER BY e.consumed_on, e.id') as $r)
            $csv([$r['consumed_on'], $r['member_name'], $r['drink_name'], $r['qty'], $eur((int)$r['price_cents']), $r['creator_name'], $r['created_at'], $r['voided_at'], $r['voider_name'], (int)$r['free'] ? 'ja' : '']);
    }
    fclose($o); exit;

// ===== Benutzerverwaltung =====
case 'users_list':
    need_um(); // Benutzerverwalter, Kassenwart, Admin
    $rows = $pdo->query("SELECT id,username,display_name,role,is_member,no_charge,test_user,test_terminal,test_web,must_change_pw,can_change_pw,active,created_at,last_login,login_method,(SELECT COUNT(*) FROM passkeys p WHERE p.user_id=users.id) passkeys,(SELECT COUNT(*) FROM user_requests r WHERE r.target_id=users.id AND r.status='pending') pending_delete FROM users WHERE deleted_at IS NULL AND id NOT IN (SELECT user_id FROM terminal_devices) ORDER BY active DESC, display_name COLLATE NOCASE")->fetchAll();
    if ($KW) { $bal = []; foreach (all_balances() as $b) $bal[$b['id']] = $b['open_cents']; foreach ($rows as &$r) $r['open_cents'] = (int)($bal[$r['id']] ?? 0); unset($r); } // Kassenwart/Admin: für „Benutzer löschen“
    out(['ok' => true, 'users' => $rows]);

case 'user_save':
    need_um(); // Admin: alles. Kassenwart: Benutzer/Benutzerverwalter anlegen und bearbeiten. Benutzerverwalter: nur neue Benutzer anlegen.
    $id = int_in($in, 'id');
    $username = trim((string)($in['username'] ?? ''));
    $dn = mb_substr(trim((string)($in['display_name'] ?? '')), 0, 60);
    $role = (string)($in['role'] ?? 'user'); if (!in_array($role, ['user', 'verwalter', 'kassenwart', 'admin'], true)) $role = 'user';
    $isMember = array_key_exists('is_member', $in) ? (!empty($in['is_member']) ? 1 : 0) : 1;
    $must = !empty($in['must_change_pw']) ? 1 : 0;
    $canChange = array_key_exists('can_change_pw', $in) ? (!empty($in['can_change_pw']) ? 1 : 0) : 1;
    $active = array_key_exists('active', $in) ? (!empty($in['active']) ? 1 : 0) : 1;
    $pw = (string)($in['password'] ?? '');
    $noCharge = !empty($in['no_charge']) ? 1 : 0;   // Gast/Kostenstelle: Kasse übernimmt die Striche (nur Kassenwart/Admin)
    $testUser = ($KW && !empty($in['test_user'])) ? 1 : 0;   // Testbenutzer (Debug), nur Kassenwart/Admin
    $testTerm = array_key_exists('test_terminal', $in) ? (!empty($in['test_terminal']) ? 1 : 0) : 1;
    $testWeb = array_key_exists('test_web', $in) ? (!empty($in['test_web']) ? 1 : 0) : 1;
    if ($testUser) { $noCharge = 0; $isMember = 1; $role = 'user'; if ($pw === '') $pw = bin2hex(random_bytes(12)); }   // ohne Login, kein Gast, immer Mitglied
    if (!preg_match('/^[\p{L}\p{N}._-]{2,32}$/u', $username)) fail('Benutzername: 2–32 Zeichen (Buchstaben, Zahlen, . _ -)');
    if ($dn === '') $dn = $username;
    if (!$ADMIN) {
        if ($id) {
            if (!$KW) fail('Bestehende Benutzer ändern darf nur ein Admin oder Kassenwart. ' . HINT_ASK, 403, 'forbidden');
            $t = $pdo->prepare('SELECT role FROM users WHERE id=?'); $t->execute([$id]); $tr = $t->fetchColumn();
            if ($tr === false) fail('Benutzer nicht gefunden', 404);
            if (!in_array($tr, ['user', 'verwalter'], true)) fail('Admins und Kassenwarte kann nur ein Server-Admin ändern', 403, 'forbidden');
            if (!in_array($role, ['user', 'verwalter'], true)) $role = $tr;   // Kassenwart: nur zwischen Benutzer und Benutzerverwalter wechseln
        } else {
            $role = ($KW && $role === 'verwalter') ? 'verwalter' : 'user';    // Benutzerverwalter legen nur normale Benutzer an
            $active = 1;
        }
    }
    tx(function () use ($pdo, $id, $username, $dn, $role, $isMember, $must, $canChange, $active, $pw, $uid, $noCharge, $KW, $testUser, $testTerm, $testWeb) {
        $dupe = $pdo->prepare('SELECT id FROM users WHERE username=? COLLATE NOCASE AND id<>?'); $dupe->execute([$username, $id]);
        if ($dupe->fetchColumn()) fail('Benutzername ist bereits vergeben');
        if ($id) {
            $old = $pdo->prepare('SELECT * FROM users WHERE id=?'); $old->execute([$id]); $o = $old->fetch();
            if (!$o || $o['deleted_at'] !== null) fail('Benutzer nicht gefunden', 404);
            $pdo->prepare('UPDATE users SET username=?, display_name=?, role=?, is_member=?, must_change_pw=?, can_change_pw=?, active=? WHERE id=?')
                ->execute([$username, $dn, $role, $isMember, $must, $canChange, $active, $id]);
            if ($KW && (int)$o['no_charge'] !== $noCharge) {
                $pdo->prepare('UPDATE users SET no_charge=? WHERE id=?')->execute([$noCharge, $id]);
                audit($uid, 'user_no_charge', $id, 'Kasse übernimmt: ' . ($noCharge ? 'ja' : 'nein'));
            }
            if ($KW && ((int)$o['test_user'] !== $testUser || (int)$o['test_terminal'] !== $testTerm || (int)$o['test_web'] !== $testWeb)) {
                if ($testUser && !(int)$o['test_user'] && (int)$pdo->query('SELECT COUNT(*) FROM entries WHERE member_id=' . (int)$id)->fetchColumn() > 0) fail('Dieser Benutzer hat schon Striche und kann kein Testbenutzer werden.');
                $pdo->prepare('UPDATE users SET test_user=?, test_terminal=?, test_web=? WHERE id=?')->execute([$testUser, $testTerm, $testWeb, $id]);
                if ($testUser) { $pdo->prepare('UPDATE users SET no_charge=0, is_member=1 WHERE id=?')->execute([$id]); $pdo->prepare('DELETE FROM sessions WHERE user_id=?')->execute([$id]); }
                audit($uid, 'user_test', $id, "Testbenutzer: $testUser Terminal: $testTerm App: $testWeb");
            }
            if ($pw !== '') {
                if (strlen($pw) < 6) fail('Passwort: mindestens 6 Zeichen');
                $pdo->prepare("UPDATE users SET pw_hash=?, login_method='password' WHERE id=?")->execute([pw_hash($pw), $id]);
                $pdo->prepare('DELETE FROM sessions WHERE user_id=?')->execute([$id]);
            }
            if (!$active) $pdo->prepare('DELETE FROM sessions WHERE user_id=?')->execute([$id]);
            audit($uid, 'user_update', $id, "role={$o['role']}->$role active={$o['active']}->$active");
        } else {
            if (strlen($pw) < 6) fail('Passwort: mindestens 6 Zeichen');
            $pdo->prepare('INSERT INTO users(username,display_name,pw_hash,role,is_member,must_change_pw,can_change_pw,active,no_charge,test_user,test_terminal,test_web,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([$username, $dn, pw_hash($pw), $role, $isMember, $must, $canChange, $active, $KW ? $noCharge : 0, $KW ? $testUser : 0, $testTerm, $testWeb, now()]);
            audit($uid, 'user_create', (int)$pdo->lastInsertId(), "$username role=$role");
        }
        // Es muss immer mindestens ein aktiver Admin existieren
        if (!(int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='admin' AND active=1")->fetchColumn()) fail('Es muss mindestens ein aktiver Admin bleiben');
    });
    out(['ok' => true]);

// ===== Benutzer endgültig entfernen (Kassenwart/Admin; nur wenn nichts mehr offen ist) =====
case 'user_delete':
    need_kw();
    $id = int_in($in, 'id');
    if ($id === $uid) fail('Du kannst nicht dein eigenes Konto löschen.');
    tx(function () use ($pdo, $id, $uid, $ADMIN) {
        $st = $pdo->prepare('SELECT * FROM users WHERE id=?'); $st->execute([$id]); $u = $st->fetch();
        if (!$u || $u['deleted_at'] !== null) fail('Benutzer nicht gefunden', 404);
        if (!$ADMIN && !in_array($u['role'], ['user', 'verwalter'], true)) fail('Admins und Kassenwarte kann nur ein Server-Admin löschen', 403, 'forbidden');
        // Saldo erst innerhalb der Transaktion prüfen (Schreibsperre) – offene Beträge und Guthaben verhindern das Löschen
        $open = 0; foreach (all_balances() as $b) if ($b['id'] === $id) $open = (int)$b['open_cents'];
        if ($open > 0) fail('Es sind noch ' . number_format($open / 100, 2, ',', '.') . ' € offen. Erst Zahlung erfassen, dann löschen.');
        if ($open < 0) fail('Die Person hat ein Guthaben von ' . number_format(-$open / 100, 2, ',', '.') . ' €. Erst auszahlen bzw. verrechnen (Zahlung stornieren oder korrigieren), dann löschen.');
        // Anonymisieren: Striche und Zahlungen bleiben für Kassenabschluss und Statistik, die Person ist aber nicht mehr erkennbar und nicht mehr anmeldbar
        $pdo->prepare("UPDATE users SET username=?, display_name='Gelöschter Benutzer', pw_hash=?, login_method='password', role='user', active=0, is_member=0, must_change_pw=0, deleted_at=? WHERE id=?")
            ->execute(['geloescht-' . $id, pw_hash(bin2hex(random_bytes(16))), now(), $id]);
        $pdo->prepare('DELETE FROM sessions WHERE user_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM passkeys WHERE user_id=?')->execute([$id]);
        $pdo->prepare("UPDATE user_requests SET status='rejected', decided_by=?, decided_at=?, decision_note='Benutzer wurde gelöscht' WHERE target_id=? AND status='pending'")->execute([$uid, now(), $id]);
        if (!(int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='admin' AND active=1")->fetchColumn()) fail('Es muss mindestens ein aktiver Admin bleiben');
        audit($uid, 'user_delete', $id, $u['display_name'] . ' (@' . $u['username'] . ', ' . $u['role'] . ')');
    });
    out(['ok' => true]);

// ===== Löschanträge (Benutzerverwalter -> Kassenwart/Admin) =====
case 'delete_request_create':
    if ($me['role'] !== 'verwalter') fail('Löschanträge stellen Benutzerverwalter. Admin und Kassenwart können Benutzer selbst unter „Benutzer verwalten“ deaktivieren.', 403, 'forbidden');
    $id = int_in($in, 'id'); $reason = mb_substr(trim((string)($in['reason'] ?? '')), 0, 300);
    if ($id === $uid) fail('Du kannst nicht deine eigene Löschung beantragen.');
    $t = $pdo->prepare('SELECT role,active,display_name FROM users WHERE id=?'); $t->execute([$id]); $tu = $t->fetch();
    if (!$tu) fail('Benutzer nicht gefunden', 404);
    if ($tu['role'] !== 'user') fail('Dieser Benutzer hat selbst Verwaltungsrechte und kann nur von einem Admin oder Kassenwart entfernt werden. ' . HINT_ASK, 403, 'forbidden');
    if (!(int)$tu['active']) fail('Dieser Benutzer ist bereits deaktiviert.');
    try {
        $pdo->prepare("INSERT INTO user_requests(kind,target_id,requested_by,reason,created_at) VALUES('delete',?,?,?,?)")->execute([$id, $uid, $reason, now()]);
    } catch (PDOException $e) { fail('Für diesen Benutzer liegt bereits ein offener Antrag vor.'); }
    audit($uid, 'delete_request', $id, $reason);
    out(['ok' => true]);

case 'delete_requests': // Kassenwart/Admin: alle; Benutzerverwalter: die eigenen
    need_um();
    $base = "SELECT r.id,r.target_id,r.reason,r.status,r.created_at,r.decided_at,r.decision_note,t.display_name target_name,t.username target_username,t.role target_role,q.display_name requested_by_name,d.display_name decided_by_name
             FROM user_requests r JOIN users t ON t.id=r.target_id JOIN users q ON q.id=r.requested_by LEFT JOIN users d ON d.id=r.decided_by WHERE r.kind='delete'";
    if ($KW) { $pending = $pdo->query($base . " AND r.status='pending' ORDER BY r.id")->fetchAll(); $done = $pdo->query($base . " AND r.status<>'pending' ORDER BY r.decided_at DESC, r.id DESC LIMIT 30")->fetchAll(); }
    else { $st = $pdo->prepare($base . ' AND r.requested_by=? ORDER BY r.id DESC LIMIT 30'); $st->execute([$uid]); $all = $st->fetchAll();
           $pending = array_values(array_filter($all, fn($r) => $r['status'] === 'pending')); $done = array_values(array_filter($all, fn($r) => $r['status'] !== 'pending')); }
    if ($KW && $pending) { $bal = []; foreach (all_balances() as $b) $bal[$b['id']] = $b; foreach ($pending as &$r) { $r['open_cents'] = $bal[$r['target_id']]['open_cents'] ?? 0; $r['open_strokes'] = $bal[$r['target_id']]['open_strokes'] ?? 0; } unset($r); }
    out(['ok' => true, 'pending' => $pending, 'done' => $done, 'can_decide' => $KW ? 1 : 0]);

case 'delete_request_decide':
    need_kw();
    $id = int_in($in, 'id'); $approve = !empty($in['approve']); $note = mb_substr(trim((string)($in['note'] ?? '')), 0, 300);
    tx(function () use ($pdo, $id, $approve, $note, $uid, $ADMIN) {
        $st = $pdo->prepare("SELECT * FROM user_requests WHERE id=? AND kind='delete'"); $st->execute([$id]); $r = $st->fetch();
        if (!$r) fail('Antrag nicht gefunden', 404);
        if ($r['status'] !== 'pending') fail('Dieser Antrag wurde bereits bearbeitet.');
        if ($approve) {
            $t = $pdo->prepare('SELECT role FROM users WHERE id=?'); $t->execute([$r['target_id']]); $tr = $t->fetchColumn();
            if ($tr === 'admin' && !$ADMIN) fail('Admins kann nur ein Server-Admin entfernen', 403, 'forbidden');
            if ((int)$r['target_id'] === $uid) fail('Du kannst nicht dein eigenes Konto entfernen.');
            // Entfernen = Konto deaktivieren (Striche/Zahlungen bleiben für Abrechnung und Statistik erhalten)
            $pdo->prepare('UPDATE users SET active=0, is_member=0 WHERE id=?')->execute([$r['target_id']]);
            $pdo->prepare('DELETE FROM sessions WHERE user_id=?')->execute([$r['target_id']]);
            $pdo->prepare('DELETE FROM passkeys WHERE user_id=?')->execute([$r['target_id']]);
            if (!(int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='admin' AND active=1")->fetchColumn()) fail('Es muss mindestens ein aktiver Admin bleiben');
        }
        $pdo->prepare('UPDATE user_requests SET status=?, decided_by=?, decided_at=?, decision_note=? WHERE id=?')->execute([$approve ? 'approved' : 'rejected', $uid, now(), $note, $id]);
        audit($uid, $approve ? 'delete_approved' : 'delete_rejected', (int)$r['target_id'], $note);
    });
    out(['ok' => true]);

case 'entries_delete_info': // Admin: Umfang für die Sicherheitsabfrage
    need_admin();
    $e = $pdo->query('SELECT COUNT(*) c, COALESCE(SUM(CASE WHEN voided_at IS NULL THEN qty END),0) q, COALESCE(SUM(CASE WHEN voided_at IS NULL THEN qty*price_cents END),0) s FROM entries')->fetch();
    $p = $pdo->query('SELECT COUNT(*) c, COALESCE(SUM(CASE WHEN voided_at IS NULL THEN amount_cents END),0) s FROM payments')->fetch();
    $od = $pdo->query('SELECT COUNT(*) c, COALESCE(SUM(CASE WHEN voided_at IS NULL THEN amount_cents END),0) s FROM old_debts')->fetch();
    out(['ok' => true, 'rows' => (int)$e['c'], 'strokes' => (int)$e['q'], 'charged_cents' => (int)$e['s'], 'payments' => (int)$p['c'], 'paid_cents' => (int)$p['s'], 'old_debts' => (int)$od['c'], 'old_cents' => (int)$od['s']]);

case 'entries_delete_all': // Admin: alle Striche (optional auch Zahlungen) endgültig löschen. Passwort + automatische Sicherung vorab.
    need_admin();
    if (empty($in['confirm'])) fail('Bitte die Sicherheitsabfrage bestätigen');
    $key = '__delall__' . $uid;
    if (login_blocked($key, true)) fail('Zu viele Fehlversuche. Bitte später erneut versuchen.', 429);
    $st = $pdo->prepare('SELECT pw_hash FROM users WHERE id=?'); $st->execute([$uid]); $hash = (string)$st->fetchColumn(); $st->closeCursor(); $st = null; // Abfrage schließen: eine offene Leseabfrage würde die Sicherung (Dateikopie/WAL) blockieren
    if (!password_verify((string)($in['password'] ?? ''), $hash)) { login_failed($key); fail('Passwort falsch. Es wurde nichts gelöscht.', 403); }
    login_ok($key);
    $withPay = !empty($in['include_payments']);
    try { $backup = backup_create('vor-loeschen'); } catch (Throwable $e) { fail('Die Sicherung vor dem Löschen ist fehlgeschlagen. Es wurde nichts gelöscht.', 500); }
    $res = tx(function () use ($pdo, $withPay, $uid, $backup) {
        $n = (int)$pdo->query('SELECT COUNT(*) FROM entries')->fetchColumn(); $np = (int)$pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn();
        $nod = (int)$pdo->query('SELECT COUNT(*) FROM old_debts')->fetchColumn();
        $pdo->exec('DELETE FROM entries');
        if ($withPay) { $pdo->exec('DELETE FROM payments'); $pdo->exec('DELETE FROM old_debts'); } // Altschulden gehören zu den Zahlungen: sonst stimmen die Salden nicht mehr
        audit($uid, 'entries_delete_all', null, "entries=$n" . ($withPay ? " payments=$np old_debts=$nod" : '') . " backup=$backup");
        return ['entries' => $n, 'payments' => $withPay ? $np : 0];
    });
    backup_prune();
    out(['ok' => true, 'deleted_entries' => $res['entries'], 'deleted_payments' => $res['payments'], 'backup' => $backup]);

case 'reset_info': // Admin: Umfang für den Reset der Bierliste
    need_admin();
    $e = $pdo->query('SELECT COUNT(*) c, COALESCE(SUM(CASE WHEN voided_at IS NULL THEN qty END),0) q, COALESCE(SUM(CASE WHEN voided_at IS NULL THEN qty*price_cents END),0) s FROM entries')->fetch();
    $p = $pdo->query('SELECT COUNT(*) c, COALESCE(SUM(CASE WHEN voided_at IS NULL THEN amount_cents END),0) s FROM payments')->fetch();
    $open = 0; foreach (all_balances() as $b) if ($b['open_cents'] > 0) $open += $b['open_cents'];
    $f = free_get();
    $od = $pdo->query('SELECT COUNT(*) c, COALESCE(SUM(CASE WHEN voided_at IS NULL THEN amount_cents END),0) s FROM old_debts')->fetch();
    $pu = $pdo->query('SELECT COUNT(*) c, COALESCE(SUM(CASE WHEN voided_at IS NULL THEN total_cents END),0) s FROM purchases')->fetch();
    out(['ok' => true, 'purchases' => (int)$pu['c'], 'purchase_cents' => (int)$pu['s'], 'stocktakes' => (int)$pdo->query('SELECT COUNT(*) FROM stocktakes')->fetchColumn(), 'old_debts' => (int)$od['c'], 'old_cents' => (int)$od['s'], 'rows' => (int)$e['c'], 'strokes' => (int)$e['q'], 'charged_cents' => (int)$e['s'], 'payments' => (int)$p['c'], 'paid_cents' => (int)$p['s'],
         'open_cents' => $open, 'free_left' => (int)$f['left'], 'free_total' => (int)$f['total'],
         'anon_users' => (int)$pdo->query('SELECT COUNT(*) FROM users WHERE deleted_at IS NOT NULL')->fetchColumn(),
         'users' => (int)$pdo->query('SELECT COUNT(*) FROM users WHERE deleted_at IS NULL')->fetchColumn(),
         'audit' => (int)$pdo->query('SELECT COUNT(*) FROM audit')->fetchColumn()]);

case 'bierliste_reset': // Admin: Striche, Zahlungen, Freibier auf null, anonymisierte Benutzer entfernen. Passwort + Tippbestätigung + automatische Sicherung vorab.
    need_admin();
    if (empty($in['confirm']) || (string)($in['word'] ?? '') !== 'ZURÜCKSETZEN') fail('Bitte beide Sicherheitsabfragen bestätigen. Es wurde nichts verändert.');
    $key = '__reset__' . $uid;
    if (login_blocked($key, true)) fail('Zu viele Fehlversuche. Bitte später erneut versuchen.', 429);
    $st = $pdo->prepare('SELECT pw_hash FROM users WHERE id=?'); $st->execute([$uid]); $hash = (string)$st->fetchColumn(); $st->closeCursor(); $st = null; // Abfrage schließen: eine offene Leseabfrage würde die Sicherung (Dateikopie/WAL) blockieren
    if (!password_verify((string)($in['password'] ?? ''), $hash)) { login_failed($key); fail('Passwort falsch. Es wurde nichts verändert.', 403); }
    login_ok($key);
    $clearLog = !empty($in['clear_log']);
    try { $backup = backup_create('vor-loeschen'); } catch (Throwable $e) { fail('Die Sicherung vor dem Zurücksetzen ist fehlgeschlagen. Es wurde nichts verändert.', 500); }
    $res = tx(function () use ($pdo, $uid, $backup, $clearLog) {
        $n = (int)$pdo->query('SELECT COUNT(*) FROM entries')->fetchColumn(); $np = (int)$pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn();
        $nod = (int)$pdo->query('SELECT COUNT(*) FROM old_debts')->fetchColumn();
        $pdo->exec('DELETE FROM entries');
        $pdo->exec('DELETE FROM payments');
        $pdo->exec('DELETE FROM old_debts');
        $pdo->exec('DELETE FROM purchases'); $pdo->exec('DELETE FROM stocktakes');
        free_set(0, 0);
        // Anonymisierte (gelöschte) Benutzer verschwinden jetzt vollständig; ihre Daten sind oben schon entfernt
        $gone = $pdo->query('SELECT id FROM users WHERE deleted_at IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN);
        foreach ($gone as $gid) {
            $pdo->prepare('DELETE FROM sessions WHERE user_id=?')->execute([$gid]);
            $pdo->prepare('DELETE FROM passkeys WHERE user_id=?')->execute([$gid]);
            $pdo->prepare('DELETE FROM user_requests WHERE target_id=? OR requested_by=?')->execute([$gid, $gid]);
            $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$gid]);
        }
        $pdo->exec("DELETE FROM user_requests WHERE status<>'pending'"); // abgeschlossene Löschanträge gehören zur alten Liste
        if ($clearLog) $pdo->exec('DELETE FROM audit');
        audit($uid, 'bierliste_reset', null, "entries=$n payments=$np old_debts=$nod anonymisierte_entfernt=" . count($gone) . ($clearLog ? ' protokoll_geleert' : '') . " backup=$backup");
        return ['entries' => $n, 'payments' => $np, 'users_removed' => count($gone)];
    });
    backup_prune();
    out(['ok' => true, 'deleted_entries' => $res['entries'], 'deleted_payments' => $res['payments'], 'removed_users' => $res['users_removed'], 'backup' => $backup]);

case 'free_status':
    out(['ok' => true, 'free' => free_get()]);

case 'free_admin': // Kassenwart/Admin: Bestand und letzte Einlösungen
    need_kw();
    $rows = $pdo->query("SELECT e.id,e.qty,e.consumed_on,e.created_at,e.voided_at,m.display_name member_name,c.display_name creator_name FROM entries e JOIN users m ON m.id=e.member_id JOIN users c ON c.id=e.created_by WHERE e.free=1 ORDER BY e.id DESC LIMIT 40")->fetchAll();
    $used = (int)$pdo->query('SELECT COALESCE(SUM(qty),0) FROM entries WHERE free=1 AND voided_at IS NULL')->fetchColumn();
    out(['ok' => true, 'free' => free_get(), 'used_total' => $used, 'log' => $rows]);

case 'free_set': // mode: new (Bestand neu setzen) | add (aufstocken) | end (beenden)
    need_kw();
    $mode = (string)($in['mode'] ?? ''); $n = max(0, min(9999, int_in($in, 'count')));
    tx(function () use ($mode, $n, $uid) {
        $f = free_get();
        if ($mode === 'new') { if ($n < 1) fail('Bitte eine Anzahl ab 1 eingeben'); free_set($n, $n); }
        elseif ($mode === 'add') { if ($n < 1) fail('Bitte eine Anzahl ab 1 eingeben'); free_set($f['left'] + $n, $f['total'] + $n); }
        elseif ($mode === 'end') free_set(0, 0);
        else fail('Ungültige Aktion');
        $nf = free_get();
        audit($uid, 'free_' . $mode, null, "n=$n bestand={$nf['left']}/{$nf['total']}");
    });
    out(['ok' => true, 'free' => free_get()]);

case 'set_sound':
    $on = !empty($in['on']) ? 1 : 0;
    $pdo->prepare('UPDATE users SET sound_on=? WHERE id=?')->execute([$on, $uid]);
    out(['ok' => true, 'sound_on' => $on]);

case 'requests_count': // leichtgewichtig, für den Hinweis-Punkt am Menü
    out(['ok' => true, 'pending' => $KW ? (int)$pdo->query("SELECT COUNT(*) FROM user_requests WHERE status='pending'")->fetchColumn() : 0]);

case 'passkeys_list':
    $st = $pdo->prepare('SELECT id,name,created_at,last_used FROM passkeys WHERE user_id=? ORDER BY id'); $st->execute([$uid]);
    out(['ok' => true, 'passkeys' => $st->fetchAll(), 'allowed' => (int)$me['can_change_pw']]);

case 'passkey_reg_options':
    if (!(int)$me['can_change_pw']) fail('Du darfst deine Anmeldung nicht selbst ändern. Bitte den Kassenwart oder Admin fragen.', 403);
    $st = $pdo->prepare('SELECT cred_id FROM passkeys WHERE user_id=?'); $st->execute([$uid]);
    [$token, $challenge] = wa_new_challenge('register', $uid);
    out(['ok' => true, 'token' => $token, 'publicKey' => [
        'challenge' => $challenge, 'rp' => ['name' => (string)setting('app_name'), 'id' => wa_rp_id()],
        'user' => ['id' => b64u_enc(hash('sha256', 'gk-user-' . $uid, true)), 'name' => $me['username'], 'displayName' => $me['display_name']],
        'pubKeyCredParams' => [['type' => 'public-key', 'alg' => -7], ['type' => 'public-key', 'alg' => -257]],
        'timeout' => 60000, 'attestation' => 'none',
        'authenticatorSelection' => ['residentKey' => 'required', 'requireResidentKey' => true, 'userVerification' => 'required'],
        'excludeCredentials' => array_map(fn($c) => ['type' => 'public-key', 'id' => $c], $st->fetchAll(PDO::FETCH_COLUMN)),
    ]]);

case 'passkey_reg_finish':
    if (!(int)$me['can_change_pw']) fail('Du darfst deine Anmeldung nicht selbst ändern.', 403);
    try {
        $challenge = wa_take_challenge((string)($in['token'] ?? ''), 'register', $uid);
        $r = wa_verify_registration((string)($in['clientDataJSON'] ?? ''), (string)($in['attestationObject'] ?? ''), $challenge);
    } catch (RuntimeException $e) { fail('Einrichtung fehlgeschlagen: ' . $e->getMessage()); }
    $name = trim((string)($in['name'] ?? '')); $name = mb_substr($name !== '' ? $name : 'Mein Gerät', 0, 40);
    if ((int)$pdo->query('SELECT COUNT(*) FROM passkeys WHERE user_id=' . $uid)->fetchColumn() >= 10) fail('Maximal 10 Geräte pro Benutzer');
    try {
        $pdo->prepare('INSERT INTO passkeys(user_id,cred_id,public_key,alg,sign_count,name,created_at) VALUES(?,?,?,?,?,?,?)')
            ->execute([$uid, $r['cred_id'], $r['pem'], $r['alg'], $r['count'], $name, now()]);
    } catch (PDOException $e) { fail('Dieses Gerät ist bereits eingerichtet'); }
    audit($uid, 'passkey_add', $uid, $name);
    out(['ok' => true]);

case 'passkey_delete':
    $id = int_in($in, 'id');
    $n = $pdo->prepare('DELETE FROM passkeys WHERE id=? AND user_id=?'); $n->execute([$id, $uid]);
    if (!$n->rowCount()) fail('Nicht gefunden', 404);
    audit($uid, 'passkey_remove', $uid);
    out(['ok' => true]);

case 'passkey_reset_user': // Kassenwart (nur normale Benutzer) / Admin: alle Passkeys eines Benutzers entfernen
    need_kw();
    $id = int_in($in, 'id');
    $st = $pdo->prepare('SELECT role FROM users WHERE id=?'); $st->execute([$id]);
    $role = $st->fetchColumn(); if ($role === false) fail('Benutzer nicht gefunden', 404);
    if ($role !== 'user' && !$ADMIN) fail('Nur der Admin darf das bei Admins und Kassenwarten', 403);
    $n = $pdo->prepare('DELETE FROM passkeys WHERE user_id=?'); $n->execute([$id]);
    audit($uid, 'passkey_reset', $id, $n->rowCount() . ' entfernt');
    out(['ok' => true, 'removed' => $n->rowCount()]);

// ===== Benutzer-Import (CSV) =====
case 'users_import_preview':
    need_kw();
    try { $rows = ui_input($in); } catch (RuntimeException $e) { fail($e->getMessage()); }
    $plan = ui_plan($pdo, $rows, (array)($in['skip'] ?? []));
    out(['ok' => true, 'rows' => $plan]);

case 'users_import':
    need_kw();
    if (empty($in['confirm'])) fail('Bitte den Import bestätigen');
    try { $rows = ui_input($in); } catch (RuntimeException $e) { fail($e->getMessage()); }
    $expect = array_map('strval', (array)($in['expect'] ?? []));
    $mustChange = array_key_exists('must_change', $in) ? (!empty($in['must_change']) ? 1 : 0) : 1;
    $hashes = [];
    foreach (ui_plan($pdo, $rows, (array)($in['skip'] ?? [])) as $r) { // Passwörter vor der Transaktion hashen (dauert, hält sonst die Schreibsperre)
        if ($r['status'] !== 'neu' || $r['skipped']) continue;
        if (strlen($r['password']) < 4 || strlen($r['password']) > 72) fail('Passwort für ' . $r['display_name'] . ': 4 bis 72 Zeichen nötig');
        $hashes[$r['idx']] = pw_hash($r['password']);
    }
    $created = tx(function () use ($pdo, $rows, $in, $expect, $hashes, $uid, $mustChange) {
        $plan = array_values(array_filter(ui_plan($pdo, $rows, (array)($in['skip'] ?? [])), fn($r) => $r['status'] === 'neu' && !$r['skipped']));
        if (!$plan) fail('Es gibt keine Benutzer zum Importieren');
        if (array_map(fn($r) => $r['username'], $plan) !== $expect) fail('Die Vorschau ist nicht mehr aktuell (inzwischen wurden Benutzer geändert). Bitte die Vorschau neu laden.');
        $ins = $pdo->prepare('INSERT INTO users(username,display_name,pw_hash,role,is_member,must_change_pw,can_change_pw,active,created_at) VALUES(?,?,?,?,1,?,1,1,?)');
        $res = [];
        foreach ($plan as $r) {
            $ins->execute([$r['username'], $r['display_name'], $hashes[$r['idx']], 'user', $mustChange, now()]);
            audit($uid, 'user_create', (int)$pdo->lastInsertId(), $r['username'] . ' role=user import');
            $res[] = ['first' => $r['first'], 'last' => $r['last'], 'display_name' => $r['display_name'], 'username' => $r['username']];
        }
        audit($uid, 'users_import', null, count($res) . ' Benutzer');
        return $res;
    });
    out(['ok' => true, 'created' => $created]);

case 'user_reset_pw':
    need_um(); // Admin, Kassenwart; Benutzerverwalter nur für normale Benutzer
    $id = int_in($in, 'id'); $pw = (string)($in['password'] ?? '');
    $must = !array_key_exists('must_change_pw', $in) || !empty($in['must_change_pw']) ? 1 : 0;
    if (strlen($pw) < 6) fail('Passwort: mindestens 6 Zeichen');
    $st = $pdo->prepare('SELECT role FROM users WHERE id=?'); $st->execute([$id]);
    $role = $st->fetchColumn(); if ($role === false) fail('Benutzer nicht gefunden', 404);
    if (!$KW && $role !== 'user') fail('Das Passwort dieses Benutzers kann nur ein Admin oder Kassenwart zurücksetzen. ' . HINT_ASK, 403, 'forbidden');
    if ($role === 'admin' && !$ADMIN) fail('Admin-Passwörter kann nur ein Admin zurücksetzen', 403);
    tx(function () use ($pdo, $id, $pw, $must, $uid) {
        $pdo->prepare("UPDATE users SET pw_hash=?, must_change_pw=?, login_method='password' WHERE id=?")->execute([pw_hash($pw), $must, $id]);
        $pdo->prepare('DELETE FROM sessions WHERE user_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM passkeys WHERE user_id=?')->execute([$id]); // z. B. Handy verloren: Passkeys ungültig machen
        audit($uid, 'password_reset', $id);
    });
    out(['ok' => true]);

case 'settings_save':
    need_admin();
    tx(function () use ($in) {
        if (isset($in['app_name'])) set_setting('app_name', mb_substr(trim((string)$in['app_name']), 0, 60) ?: 'Getränkekasse');
        if (isset($in['plopp_url'])) {
            $u = trim((string)$in['plopp_url']);
            if ($u !== '' && !preg_match('#^https?://[^\s]+$#i', $u)) fail('Plopp-Link muss mit http(s):// beginnen');
            set_setting('plopp_url', $u);
        }
        if (isset($in['sound_enabled'])) set_setting('sound_enabled', !empty($in['sound_enabled']) ? '1' : '0');
        if (isset($in['overview_public'])) set_setting('overview_public', !empty($in['overview_public']) ? '1' : '0');
        if (isset($in['undo_minutes'])) set_setting('undo_minutes', (string)max(0, min(1440, (int)$in['undo_minutes'])));
        if (isset($in['session_days'])) set_setting('session_days', (string)max(30, min(3650, (int)$in['session_days'])));
        if (isset($in['timezone'])) {
            $tz = trim((string)$in['timezone']);
            if (!in_array($tz, DateTimeZone::listIdentifiers(), true)) fail('Unbekannte Zeitzone (z. B. Europe/Berlin)');
            set_setting('timezone', $tz);
        }
        if (isset($in['canonical_url'])) {
            $c = trim((string)$in['canonical_url']);
            if ($c !== '') {
                if (!preg_match('~^https?://[^\s/]+(/[^\s?#]*)?$~i', $c)) fail('Hauptadresse muss mit http(s):// beginnen, z. B. https://example.org/getraenkekasse/');
                $cHost = strtolower((string)parse_url($c, PHP_URL_HOST));
                $reqHost = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
                // Sicherung: Die Hauptadresse muss die Adresse sein, unter der du gerade angemeldet bist, sonst sperrst du dich/die Weiterleitung aus.
                if ($cHost !== $reqHost) fail("Die Hauptadresse muss zur aktuell genutzten Adresse passen ($reqHost).");
                $c = rtrim($c, '/') . '/';
            }
            set_setting('canonical_url', $c);
        }
        if (isset($in['print_contact'])) set_setting('print_contact', mb_substr(trim((string)$in['print_contact']), 0, 120));
        if (isset($in['print_price'])) set_setting('print_price', !empty($in['print_price']) ? '1' : '0');
    });
    out(['ok' => true]);

case 'audit_list':
    need_admin();
    $rows = $pdo->query('SELECT a.ts, a.action, a.target_id, a.detail, u.display_name actor FROM audit a LEFT JOIN users u ON u.id=a.user_id ORDER BY a.id DESC LIMIT 200')->fetchAll();
    out(['ok' => true, 'log' => $rows]);

// ===== Backup-Verwaltung (nur Admin) =====
case 'backups_list':
    need_admin();
    try { $list = backup_list(); } catch (RuntimeException $e) { fail($e->getMessage(), 500); }
    $lastAuto = null; foreach ($list as $b) if ($b['kind'] === 'auto') { $lastAuto = $b['created']; break; }
    out(['ok' => true, 'backups' => $list, 'auto' => (int)setting('backup_auto'), 'keep' => (int)setting('backup_keep'),
         'week' => date('o-\WW'), 'done_week' => setting('backup_week'), 'last_auto' => $lastAuto]);

// ---- Plopp-Terminal (nur Server-Admin) ----
case 'terminal_list':
    need_admin();
    out(['ok' => true] + terminal_overview());

case 'terminal_add':
    need_admin();
    $key = tx(fn() => terminal_add((string)($in['name'] ?? ''), $uid));
    out(['ok' => true, 'key' => $key] + terminal_overview());

case 'terminal_pair_code':
    need_admin();
    $pc = tx(fn() => terminal_pair_create(int_in($in, 'id'), $uid));
    out(['ok' => true, 'pair' => $pc] + terminal_overview());

case 'terminal_cfg':
    need_admin();
    tx(fn() => terminal_cfg_set(int_in($in, 'id'), $in, $uid));
    out(['ok' => true] + terminal_overview());

case 'terminal_maint':
    need_admin();
    tx(fn() => terminal_maint_set(int_in($in, 'id'), !empty($in['on']), $uid));
    out(['ok' => true] + terminal_overview());

case 'terminal_test':
    need_admin();
    tx(fn() => terminal_test_sound(int_in($in, 'id'), $in, $uid));
    out(['ok' => true] + terminal_overview());

case 'terminal_delete':
    need_admin();
    tx(fn() => terminal_delete(int_in($in, 'id'), $uid));
    out(['ok' => true] + terminal_overview());

case 'terminal_toggle':
    need_admin();
    tx(fn() => terminal_set_active(int_in($in, 'id'), !empty($in['active']), $uid));
    out(['ok' => true]);

case 'terminal_fw_install':
    need_admin();
    $fv = tx(fn() => terminal_fw_install(int_in($in, 'id'), $uid));
    out(['ok' => true, 'version' => $fv] + terminal_overview());

case 'terminal_fw_cancel':
    need_admin();
    tx(fn() => terminal_fw_cancel(int_in($in, 'id'), $uid));
    out(['ok' => true] + terminal_overview());

// ---- Updates über GitHub-Releases (nur Server-Admin) ----
case 'update_status':
    need_admin();
    out(['ok' => true] + upd_status());

case 'update_check':
    need_admin();
    try { upd_check(true); } catch (RuntimeException $e) { fail($e->getMessage(), 502); }
    out(['ok' => true] + upd_status());

case 'update_settings': {
    need_admin();
    $repo = trim((string)($in['repo'] ?? ''));
    if ($repo !== '' && !preg_match('#^[A-Za-z0-9._-]{1,60}/[A-Za-z0-9._-]{1,100}$#', $repo)) fail('Repository im Format Besitzer/Name angeben');
    tx(function () use ($repo, $in, $uid) {
        set_setting('update_repo', $repo);
        set_setting('update_pre', !empty($in['pre']) ? '1' : '0');
        set_setting('update_info', ''); set_setting('update_checked', '0');
        audit($uid, 'update_settings', null, $repo . (!empty($in['pre']) ? ' (mit Vorabversionen)' : ''));
    });
    out(['ok' => true] + upd_status());
}

case 'update_app_install':
    need_admin();
    @set_time_limit(180);
    try { $res = upd_install_app($uid); } catch (RuntimeException $e) { fail($e->getMessage(), 502); }
    out(['ok' => true] + $res);

case 'terminal_pin':
    need_admin();
    tx(fn() => terminal_set_pin((string)($in['pin'] ?? ''), $uid));
    out(['ok' => true]);

case 'terminal_token_del':
    need_admin();
    tx(fn() => terminal_token_delete((string)($in['uid'] ?? ''), $uid, (int)($in['user_id'] ?? 0)));
    out(['ok' => true]);

// ---- NFC-Chips verwalten (Kassenwart/Admin): Übersicht, zuordnen, ändern, entfernen ----
case 'nfc_list':
    need_kw();
    out(['ok' => true] + nfc_overview());

case 'nfc_assign':
    need_kw();
    tx(fn() => nfc_assign((string)($in['uid'] ?? ''), int_in($in, 'user_id'), $uid));
    out(['ok' => true] + nfc_overview());

case 'nfc_replace':
    need_kw();
    tx(fn() => nfc_replace(int_in($in, 'user_id'), (string)($in['old'] ?? ''), (string)($in['new'] ?? ''), $uid));
    out(['ok' => true] + nfc_overview());

case 'nfc_remove':
    need_kw();
    tx(fn() => terminal_token_delete((string)($in['uid'] ?? ''), $uid, int_in($in, 'user_id')));
    out(['ok' => true] + nfc_overview());

case 'nfc_seen_del':
    need_kw();
    db()->prepare('DELETE FROM nfc_seen WHERE uid=?')->execute([strtoupper(trim((string)($in['uid'] ?? '')))]);
    out(['ok' => true] + nfc_overview());

case 'backup_create':
    need_admin();
    try { $name = backup_create('manuell'); audit($uid, 'backup_manual', null, $name); } catch (Throwable $e) { fail('Sicherung fehlgeschlagen: ' . $e->getMessage(), 500); }
    out(['ok' => true, 'name' => $name]);

case 'backup_settings':
    need_admin();
    tx(function () use ($in) {
        if (isset($in['auto'])) set_setting('backup_auto', !empty($in['auto']) ? '1' : '0');
        if (isset($in['keep'])) set_setting('backup_keep', (string)max(1, min(100, (int)$in['keep'])));
    });
    out(['ok' => true]);

case 'backup_download':
    need_admin();
    try { $path = backup_path((string)($_GET['file'] ?? '')); } catch (RuntimeException $e) { fail($e->getMessage(), 404); }
    audit($uid, 'backup_download', null, basename($path));
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . basename($path) . '"');
    header('Content-Length: ' . filesize($path));
    readfile($path); exit;

case 'backup_delete':
    need_admin();
    try { $path = backup_path((string)($in['file'] ?? '')); } catch (RuntimeException $e) { fail($e->getMessage(), 404); }
    if (!@unlink($path)) fail('Löschen nicht möglich (Dateirechte)', 500);
    audit($uid, 'backup_delete', null, basename($path));
    out(['ok' => true]);

case 'backup_restore':
    need_admin();
    if (($in['confirm'] ?? '') !== 'WIEDERHERSTELLEN') fail('Bestätigung fehlt');
    try { $safety = backup_restore((string)($in['file'] ?? '')); }
    catch (RuntimeException $e) { fail($e->getMessage(), 400); }
    catch (Throwable $e) { error_log('Restore: ' . $e->getMessage()); fail('Wiederherstellung fehlgeschlagen: ' . $e->getMessage(), 500); }
    audit($uid, 'backup_restore', null, (string)$in['file'] . ' (Sicherheitskopie: ' . $safety . ')');
    out(['ok' => true, 'safety' => $safety]);

case 'backup': // Download der Datenbank (nur Admin)
    need_admin();
    $tmp = tempnam(sys_get_temp_dir(), 'gk');
    $pdo->exec("VACUUM INTO " . $pdo->quote($tmp . '.db'));
    audit($uid, 'backup');
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="getraenkekasse_backup_' . date('Y-m-d_His') . '.sqlite"');
    readfile($tmp . '.db'); @unlink($tmp . '.db'); @unlink($tmp); exit;

default:
    fail('Unbekannte Aktion', 404);
}
} catch (PDOException $e) {
    error_log('Getraenkekasse DB: ' . $e->getMessage());
    fail('Datenbankfehler – bitte kurz warten und erneut versuchen.' . (!empty($ADMIN) ? ' (Technisch: ' . mb_substr($e->getMessage(), 0, 160) . ')' : ''), 503, 'db'); // Details nur für Server-Admins
}
