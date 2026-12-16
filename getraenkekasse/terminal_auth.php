<?php
// Anmeldung an der Weboberfläche eines Plopp-Terminals mit dem Konto der Getränkekasse (nur Kassenwart/Admin).
// Ablauf: Terminal leitet hierher (?d=Gerätename&h=Terminal-Adresse) -> bereits angemeldet? -> Bestätigen -> Rücksprung mit Einmal-Token,
// den das Terminal per terminal_api.php?a=authcheck einlöst. Passwörter laufen nie über das Terminal.
declare(strict_types=1);
require __DIR__ . '/lib/core.php';
header('Cache-Control: no-store'); header('X-Frame-Options: DENY');

function page(string $body) {
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Plopp-Terminal</title>'
       . '<style>body{font:16px system-ui;max-width:28rem;margin:3rem auto;padding:0 1rem}button,a.b{font:inherit;padding:.7rem 1.2rem;border:0;border-radius:.5rem;background:#c62828;color:#fff;text-decoration:none;display:inline-block}</style>' . $body;
    exit;
}
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$name = (string)($_REQUEST['d'] ?? ''); $host = strtolower((string)($_REQUEST['h'] ?? ''));
// Nur Adressen im lokalen Netz zulassen (Terminal im WLAN), nie ins Internet weiterleiten
$okHost = preg_match('/^(10\.\d+\.\d+\.\d+|192\.168\.\d+\.\d+|172\.(1[6-9]|2\d|3[01])\.\d+\.\d+|[a-z0-9-]+(\.local|\.fritz\.box)?)$/', $host) === 1;
$st = db()->prepare('SELECT * FROM terminal_devices WHERE name=? AND active=1'); $st->execute([$name]);
$dev = $st->fetch();
if (!$dev || !$okHost) page('<h2>Ungültiger Aufruf</h2><p>Bitte die Anmeldung am Terminal erneut starten.</p>');
$me = current_user();
if (!$me) page('<h2>Bitte zuerst anmelden</h2><p>Melde dich in der Getränkekasse an und rufe danach die Terminal-Seite erneut auf.</p><p><a class="b" href="./">Zur Getränkekasse</a></p>');
if (!is_kw($me)) page('<h2>Keine Berechtigung</h2><p>Die Terminal-Einstellungen sind nur für Kassenwart und Admin.</p>');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($me['csrf'], (string)($_POST['csrf'] ?? ''))) page('<h2>Sitzung ungültig</h2><p>Bitte erneut versuchen.</p>');
    $tok = bin2hex(random_bytes(24));
    db()->prepare('INSERT INTO terminal_auth(token_hash,user_id,device_id,expires) VALUES(?,?,?,?)')->execute([hash('sha256', $tok), $me['id'], $dev['id'], time() + 120]);
    header('Location: http://' . $host . '/auth?t=' . $tok, true, 303);
    exit;
}
page('<h2>Terminal „' . $e($dev['name']) . '“ freigeben?</h2><p>Angemeldet als <b>' . $e($me['display_name']) . '</b>. Das Terminal erhält für wenige Minuten Zugriff auf seine Einstellungen.</p>'
   . '<form method="post"><input type="hidden" name="csrf" value="' . $e($me['csrf']) . '"><input type="hidden" name="d" value="' . $e($dev['name']) . '"><input type="hidden" name="h" value="' . $e($host) . '"><button>Ja, anmelden</button></form>');
