<?php
// Erzeugt eine Demo-Installation mit erfundenen Daten für die Bilder der Anleitung.
// Aufruf: php tools/doku-bilder/seed.php /pfad/zur/demo   (legt dort inst/ und data/ an, überschreibt alles)
declare(strict_types=1);
$dst = rtrim($argv[1] ?? '/tmp/gk-demo', '/');
$app = dirname(__DIR__, 2) . '/getraenkekasse';
function rrm(string $d): void { if (!is_dir($d)) return; foreach (scandir($d) as $f) { if ($f === '.' || $f === '..') continue; is_dir("$d/$f") ? rrm("$d/$f") : unlink("$d/$f"); } rmdir($d); }
function cp(string $a, string $b): void { @mkdir($b, 0777, true); foreach (scandir($a) as $f) { if ($f === '.' || $f === '..') continue; is_dir("$a/$f") ? cp("$a/$f", "$b/$f") : copy("$a/$f", "$b/$f"); } }
rrm($dst); mkdir($dst . '/data', 0777, true); cp($app, $dst . '/inst');
file_put_contents($dst . '/inst/config.php', "<?php return ['db_path' => '$dst/data/demo.sqlite', 'backup_dir' => '$dst/data/backups', 'timezone' => 'Europe/Berlin', 'session_days' => 30, 'canonical_url' => 'https://kasse.musterverein.example/', 'default_app_name' => 'Getränkekasse Musterverein', 'default_plopp_url' => 'https://plopp.musterverein.example'];");
require $dst . '/inst/lib/core.php'; require $dst . '/inst/lib/booking.php'; require $dst . '/inst/lib/terminal.php'; require $dst . '/inst/lib/backup.php';
mt_srand(42);
$pdo = db(); $ts = fn(string $d) => $d . ' 18:' . sprintf('%02d', mt_rand(0, 59)) . ':00';
$mk = function (string $user, string $name, string $role, int $member = 1, string $pw = 'demo1234') use ($pdo): int {
    $pdo->prepare('INSERT INTO users(username,display_name,pw_hash,role,is_member,active,created_at,last_login) VALUES(?,?,?,?,?,1,?,?)')
        ->execute([$user, $name, pw_hash($pw), $role, $member, now(), now()]);
    return (int)$pdo->lastInsertId();
};
$admin = $mk('admin', 'Anna Admin', 'admin');
$kasse = $mk('kasse', 'Karl Kassenwart', 'kassenwart');
$verw = $mk('verwalter', 'Vera Verwalter', 'verwalter');
$names = ['Lena Muster', 'Jonas Beispiel', 'Mia Probe', 'Paul Demo', 'Sophie Test', 'Felix Vorlage', 'Hanna Muster', 'Leon Beispiel', 'Emma Probe', 'Noah Demo', 'Clara Test', 'Ben Vorlage', 'Lisa Muster', 'Tim Beispiel', 'Nele Probe', 'Ole Demo'];
$ids = [$admin, $kasse];
foreach ($names as $i => $n) $ids[] = $mk(strtolower(strtok($n, ' ')) . $i, $n, 'user');
$guest = $mk('gast', '_Gastbuchung', 'user'); $pdo->prepare('UPDATE users SET no_charge=1 WHERE id=?')->execute([$guest]);
$test = $mk('debug', '_Testbenutzer', 'user'); $pdo->prepare('UPDATE users SET test_user=1 WHERE id=?')->execute([$test]);
$pdo->prepare('UPDATE users SET must_change_pw=1 WHERE id=?')->execute([end($ids)]);
// zweites Getränk
$pdo->prepare('INSERT INTO drinks(name,price_cents,icon,active,sort) VALUES(?,?,?,?,?)')->execute(['Cola', 100, 'bottle', 1, 2]);
// Striche der letzten ~100 Tage (ohne Freibier-Abzug, damit die Daten stabil sind)
$n = 0;
for ($d = 100; $d >= 0; $d--) {
    $day = date('Y-m-d', strtotime("-$d days"));
    if (in_array((int)date('N', strtotime($day)), [2, 4, 5, 6], true) || mt_rand(0, 4) === 0) {
        foreach ($ids as $k => $m) {
            if (mt_rand(0, 100) < 6 + ($k % 5) * 3) {
                entry_create($pdo, $m, mt_rand(0, 5) === 0 ? 2 : 1, mt_rand(1, 3), $day, 'demo-' . (++$n), $m, true);
            }
        }
    }
}
// Zahlungen
foreach ($ids as $k => $m) if ($k % 4 !== 3) {
    $pdo->prepare('INSERT INTO payments(member_id,paid_on,amount_cents,strokes,note,created_at,created_by,client_id) VALUES(?,?,?,?,?,?,?,?)')
        ->execute([$m, date('Y-m-d', strtotime('-' . mt_rand(5, 60) . ' days')), 500 * mt_rand(2, 5), null, $k % 2 ? 'bar' : 'Überweisung', now(), $kasse, 'pay-' . $m]);
}
// Einkauf und Inventur
$cols = array_column($pdo->query('PRAGMA table_info(purchases)')->fetchAll(), 'name'); // Spaltennamen je nach Version
if (in_array('drink_id', $cols, true)) {
    try { $pdo->prepare('INSERT INTO purchases(drink_id,qty,total_cents,bought_on,note,created_at,created_by) VALUES(?,?,?,?,?,?,?)')->execute([1, 120, 9600, date('Y-m-d', strtotime('-50 days')), 'Getränkemarkt', now(), $kasse]); } catch (Throwable $e) { }
}
free_set(14, 24);
set_setting('print_contact', 'Fragen? Kassenwart Karl Kassenwart');
// Terminal und Chips
terminal_add('Vereinsheim', $admin);
$pdo->prepare("UPDATE terminal_devices SET last_seen=?, ip='192.168.1.57', fw='2.0.0-pre13' WHERE name='Vereinsheim'")->execute([now()]);
foreach ([[$ids[2], 'B9A6183A'], [$ids[3], '36002CDF9F'], [$ids[4], '080A6A78'], [$ids[5], '085BED0F']] as [$u, $uid]) nfc_assign($uid, $u, $admin);
$pdo->prepare("INSERT INTO nfc_seen(uid,first_seen,last_seen,cnt,device) VALUES(?,?,?,?,?)")->execute(['2D1E1BF9', now(), now(), 2, 'Vereinsheim']);
backup_create('manuell'); backup_create('automatisch');
echo "Demo fertig: $dst  (Anmeldung admin / kasse / verwalter, Passwort demo1234)\n";
