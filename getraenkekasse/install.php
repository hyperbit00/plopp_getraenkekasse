<?php
// Einrichtung: legt die Datenbank an und erstellt den ersten Server-Admin.
// Funktioniert nur, solange noch KEIN Benutzer existiert. Danach gesperrt.
declare(strict_types=1);
require __DIR__ . '/lib/core.php';
header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex');

$problems = [];
if (PHP_VERSION_ID < 80000) $problems[] = 'PHP 8.0 oder neuer wird benötigt (aktuell ' . PHP_VERSION . ').';
if (!extension_loaded('pdo_sqlite')) $problems[] = 'PHP-Erweiterung pdo_sqlite fehlt (im Hosting-Panel aktivieren).';
$dir = dirname(cfg('db_path'));
if (!is_dir($dir)) @mkdir($dir, 0750, true);
if (!is_writable($dir)) $problems[] = 'Ordner "' . htmlspecialchars($dir) . '" ist nicht beschreibbar (Rechte 750/755 setzen).';

$locked = false; $msg = ''; $done = false;
if (!$problems) {
    try {
        // Gesperrt, sobald irgendein Benutzer existiert (auch wenn der Admin später deaktiviert wird, bleibt die Einrichtung zu)
        $count = (int)db()->query("SELECT COUNT(*) FROM users")->fetchColumn();
        $locked = $count > 0;
    } catch (Throwable $e) { $problems[] = 'Datenbankfehler: ' . htmlspecialchars($e->getMessage()); }
}
if (!$problems && !$locked && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $u = trim((string)($_POST['username'] ?? '')); $dn = trim((string)($_POST['display_name'] ?? '')); $pw = (string)($_POST['password'] ?? '');
    if (!preg_match('/^[\p{L}\p{N}._-]{2,32}$/u', $u)) $msg = 'Benutzername: 2–32 Zeichen (Buchstaben, Zahlen, . _ -).';
    elseif (strlen($pw) < 8) $msg = 'Passwort: mindestens 8 Zeichen für den Admin.';
    else {
        db()->prepare("INSERT INTO users(username,display_name,pw_hash,role,is_member,created_at) VALUES(?,?,?,'admin',1,?)")
            ->execute([$u, $dn ?: $u, pw_hash($pw), now()]);
        $done = true; $locked = true;
    }
}
?><!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Einrichtung – Getränkekasse</title>
<style>body{font-family:system-ui,sans-serif;background:#1b1b1f;color:#eee;display:grid;place-items:center;min-height:100vh;margin:0}
.c{background:#26262c;padding:28px;border-radius:14px;max-width:420px;width:92%}h1{margin-top:0;font-size:1.3rem}
input{width:100%;padding:12px;margin:6px 0 14px;border-radius:8px;border:1px solid #444;background:#15151a;color:#fff;box-sizing:border-box;font-size:1rem}
button{background:#c0392b;color:#fff;border:0;padding:13px;border-radius:8px;width:100%;font-size:1rem;cursor:pointer}
.e{background:#5a1f1f;padding:10px;border-radius:8px;margin-bottom:12px}.ok{background:#1f4d2b;padding:10px;border-radius:8px}a{color:#ff8a7a}</style></head><body><div class="c">
<h1>🍺 Getränkekasse einrichten</h1>
<?php if ($problems): foreach ($problems as $p): ?><div class="e"><?= $p ?></div><?php endforeach;
elseif ($done): ?><div class="ok">Admin angelegt. Bitte <strong>install.php jetzt vom Server löschen</strong> (sie ist ohnehin gesperrt).<br><br><strong>Wichtig:</strong> Rufe zur Kontrolle <code>/getraenkekasse/data/</code> im Browser auf – es muss „Verboten/403“ erscheinen. Sonst Datenbank außerhalb des Web-Roots ablegen (siehe docs/HANDBUCH.md).</div><p><a href="./">Zur Anmeldung →</a></p>
<?php elseif ($locked): ?><div class="e">Die Einrichtung wurde bereits durchgeführt (es existiert schon ein Admin) und ist gesperrt. Diese Datei kann gelöscht werden.<br><br><small>Falls du die Einrichtung noch nicht durchgeführt hast: Im Ordner <code>data/</code> liegt eine alte Datenbank (<code>getraenkekasse.sqlite</code>). Lösche sie per FTP und lade diese Seite neu.</small></div><p><a href="./">Zur App →</a></p>
<?php else: ?>
<p>Lege den ersten Server-Admin an. Weitere Benutzer legst du danach in der App an.</p>
<?php if ($msg): ?><div class="e"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<form method="post" autocomplete="off">
<label>Benutzername (Login)</label><input name="username" required>
<label>Anzeigename</label><input name="display_name" placeholder="z. B. Max Mustermann">
<label>Passwort (mind. 8 Zeichen)</label><input name="password" type="password" required>
<button>Admin anlegen</button></form>
<?php endif; ?></div></body></html>
