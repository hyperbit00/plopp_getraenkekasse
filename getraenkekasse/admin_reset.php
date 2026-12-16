<?php
// Notfall: Passwort eines Server-Admins zurücksetzen, ohne Daten zu verlieren.
// Nur aktiv, wenn per FTP/Dateimanager die Datei data/admin-reset.key angelegt wurde (Inhalt: ein selbst gewähltes Geheimwort,
// mind. 8 Zeichen). Die Datei gilt 60 Minuten und wird nach erfolgreicher Nutzung automatisch gelöscht.
declare(strict_types=1);
require __DIR__ . '/lib/core.php';
header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');

$keyFile = dirname(cfg('db_path')) . '/admin-reset.key';
$state = 'off'; $secret = '';
if (is_file($keyFile)) {
    $secret = trim((string)@file_get_contents($keyFile));
    if (time() - (int)@filemtime($keyFile) > 3600) $state = 'expired';
    elseif (strlen($secret) < 8) $state = 'short';
    else $state = 'on';
}
$msg = ''; $done = false;
if ($state === 'on' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $u = trim((string)($_POST['username'] ?? '')); $k = trim((string)($_POST['key'] ?? '')); $pw = (string)($_POST['password'] ?? '');
    if (login_blocked('__admin_reset__', true)) {
        $msg = 'Zu viele Fehlversuche. Bitte in 15 Minuten erneut versuchen.';
    } elseif (!hash_equals($secret, $k)) {
        login_failed('__admin_reset__'); $msg = 'Geheimwort oder Benutzername stimmen nicht.';
    } elseif (strlen($pw) < 8) {
        $msg = 'Neues Passwort: mindestens 8 Zeichen.';
    } else {
        $st = db()->prepare("SELECT id FROM users WHERE username = ? COLLATE NOCASE AND role = 'admin'");
        $st->execute([$u]); $id = $st->fetchColumn();
        if ($id === false) { login_failed('__admin_reset__'); $msg = 'Geheimwort oder Benutzername stimmen nicht.'; }
        else {
            $id = (int)$id; $pdo = db();
            try {
                $pdo->exec('BEGIN IMMEDIATE');
                $pdo->prepare("UPDATE users SET pw_hash=?, must_change_pw=1, login_method='password', active=1 WHERE id=?")->execute([pw_hash($pw), $id]);
                $pdo->prepare('DELETE FROM sessions WHERE user_id=?')->execute([$id]);
                $pdo->prepare('DELETE FROM passkeys WHERE user_id=?')->execute([$id]);
                $pdo->prepare('DELETE FROM login_attempts WHERE username = ? COLLATE NOCASE OR username = ?')->execute([$u, '__admin_reset__']);
                audit($id, 'admin_emergency_reset', $id, 'Notfall-Zurücksetzen per admin_reset.php');
                if (!@unlink($keyFile)) throw new RuntimeException('keyfile');   // Notfall-Datei muss weg, sonst alles zurückrollen
                $pdo->exec('COMMIT'); $done = true;
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) $pdo->exec('ROLLBACK');
                $msg = $ex->getMessage() === 'keyfile' ? 'Die Datei data/admin-reset.key konnte nicht gelöscht werden. Bitte Dateirechte prüfen. Es wurde nichts geändert.' : 'Fehler beim Speichern. Bitte erneut versuchen.';
            }
        }
    }
}
$e = fn(string $s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
?><!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Admin-Notfallzugang – Getränkekasse</title>
<style>body{font-family:system-ui,sans-serif;background:#1b1b1f;color:#eee;display:grid;place-items:center;min-height:100vh;margin:0}
.c{background:#26262c;padding:28px;border-radius:14px;max-width:440px;width:92%}h1{margin-top:0;font-size:1.3rem}
input{width:100%;padding:12px;margin:6px 0 14px;border-radius:8px;border:1px solid #444;background:#15151a;color:#fff;box-sizing:border-box;font-size:1rem}
button{background:#c0392b;color:#fff;border:0;padding:13px;border-radius:8px;width:100%;font-size:1rem;cursor:pointer}
.e{background:#5a1f1f;padding:10px;border-radius:8px;margin-bottom:12px}.ok{background:#1f4d2b;padding:10px;border-radius:8px}a{color:#ff8a7a}code{background:#15151a;padding:1px 5px;border-radius:4px}p,li{line-height:1.5}</style></head><body><div class="c">
<h1>🔑 Admin-Notfallzugang</h1>
<?php if ($done): ?>
  <div class="ok">✓ Das Passwort wurde gesetzt. Die Notfall-Datei wurde gelöscht. Melde dich jetzt mit dem neuen Passwort an – du wirst direkt aufgefordert, ein eigenes Passwort, eine PIN oder ein Wischmuster festzulegen.</div>
  <p><a href="./">Zur Anmeldung</a></p>
  <p style="color:#aaa;font-size:.9rem">Zur Sicherheit: <code>admin_reset.php</code> kann auf dem Server gelöscht werden, wenn du sie nicht mehr brauchst. Alle bisherigen Anmeldungen des Admins wurden beendet.</p>
<?php elseif ($state === 'on'): ?>
  <?php if ($msg): ?><div class="e"><?= $e($msg) ?></div><?php endif; ?>
  <form method="post" autocomplete="off">
    <label>Benutzername des Admins</label><input name="username" required autocapitalize="none" autocorrect="off" value="<?= $e((string)($_POST['username'] ?? '')) ?>">
    <label>Geheimwort (Inhalt der Datei <code>admin-reset.key</code>)</label><input name="key" type="password" required>
    <label>Neues Passwort (mind. 8 Zeichen)</label><input name="password" type="password" required minlength="8">
    <button>Passwort setzen</button>
  </form>
<?php else: ?>
  <p>Der Notfallzugang ist <b>nicht aktiv</b>.<?php if ($state === 'expired'): ?> Die Datei <code>admin-reset.key</code> ist älter als 60 Minuten und wird ignoriert. Bitte löschen und neu anlegen.<?php elseif ($state === 'short'): ?> Das Geheimwort in der Datei ist zu kurz (mind. 8 Zeichen).<?php endif; ?></p>
  <p>So geht's, wenn der Admin sein Passwort vergessen hat:</p>
  <ol>
    <li>Per FTP/Dateimanager im Ordner <code>data</code> eine Textdatei <code>admin-reset.key</code> anlegen. Als Inhalt ein selbst gewähltes Geheimwort (mind. 8 Zeichen).</li>
    <li>Diese Seite neu laden und das Formular ausfüllen.</li>
  </ol>
  <p style="color:#aaa;font-size:.9rem">Alle Benutzer, Striche und Zahlungen bleiben erhalten.</p>
<?php endif; ?>
</div></body></html>
