<?php
// Test des Testbenutzers (Debug): bucht nichts, je Weg abschaltbar.  php tests/testuser_test.php
declare(strict_types=1);
$app = dirname(__DIR__) . '/getraenkekasse';
$tmp = sys_get_temp_dir() . '/gk-tu-test-' . bin2hex(random_bytes(3));
mkdir($tmp . '/data', 0777, true);
function cp(string $a, string $b): void { @mkdir($b, 0777, true); foreach (scandir($a) as $f) { if ($f === '.' || $f === '..') continue; is_dir("$a/$f") ? cp("$a/$f", "$b/$f") : copy("$a/$f", "$b/$f"); } }
cp($app, $tmp . '/inst');
file_put_contents($tmp . '/inst/config.php', "<?php return ['db_path' => '" . $tmp . "/data/t.sqlite', 'timezone' => 'Europe/Berlin', 'session_days' => 30, 'canonical_url' => '', 'default_app_name' => 'T', 'default_plopp_url' => ''];");
require $tmp . '/inst/lib/core.php'; require $tmp . '/inst/lib/booking.php'; require $tmp . '/inst/lib/terminal.php';
$pdo = db();
$fail = 0;
function ok(bool $c, string $m): void { global $fail; echo ($c ? '  ok   ' : '  FAIL ') . $m . "\n"; if (!$c) $fail++; }
function mk(PDO $p, string $name, int $test, int $term = 1, int $web = 1): int {
    $p->prepare("INSERT INTO users(username,display_name,pw_hash,role,is_member,active,test_user,test_terminal,test_web,created_at) VALUES(?,?,?,?,1,1,?,?,?,?)")->execute([$name, $name, 'x', 'user', $test, $term, $web, now()]);
    return (int)$p->lastInsertId();
}

// fail() beendet das Skript (gibt JSON aus): Fehlerfälle laufen deshalb in einem eigenen PHP-Prozess
function rejected(string $tmp, int $member, string $channel, int $by): bool {
    $code = 'require ' . var_export($tmp . '/inst/lib/core.php', true) . '; require ' . var_export($tmp . '/inst/lib/booking.php', true)
          . '; entry_create(db(), ' . $member . ', 0, 1, today(), "x' . random_int(1, 1000000000) . '", ' . $by . ', false, ' . var_export($channel, true) . '); echo "BOOKED";';
    $out = (string)shell_exec('php -r ' . escapeshellarg($code) . ' 2>/dev/null');
    return strpos($out, '"ok":false') !== false && strpos($out, 'BOOKED') === false;
}
$real = mk($pdo, 'echt', 0); $test = mk($pdo, 'test', 1, 1, 1); $adm = mk($pdo, 'adm', 0);
free_set(5, 5);
$cnt = fn() => (int)$pdo->query('SELECT COUNT(*) FROM entries')->fetchColumn();

echo "Testbenutzer bucht, ohne etwas zu verändern\n";
$r = entry_create($pdo, $test, 0, 3, today(), 'c1', $adm, false, 'web');
ok(!empty($r['test']) && $r['id'] === -1, 'Buchung (App) wird simuliert');
$r = entry_create($pdo, $test, 0, 1, today(), 'c2', $adm, false, 'terminal');
ok(!empty($r['test']), 'Buchung (Terminal) wird simuliert');
ok($cnt() === 0, 'kein Strich gespeichert');
ok(free_get()['left'] === 5, 'Freibier unverändert');
ok(count(array_filter(all_balances(), fn($b) => $b['id'] === $test)) === 0, 'nicht in Abrechnung/Übersicht');

echo "Normale Benutzer unverändert\n";
$r = entry_create($pdo, $real, 0, 2, today(), 'c3', $adm, false, 'terminal');
ok(empty($r['test']) && $cnt() >= 1 && free_get()['left'] === 3, 'echte Buchung zieht Freibier ab');

echo "Wege abschalten\n";
$pdo->prepare('UPDATE users SET test_terminal=0 WHERE id=?')->execute([$test]);
$t = rejected($tmp, $test, 'terminal', $adm);
ok($t, 'Terminal abgeschaltet: abgelehnt');
$r = entry_create($pdo, $test, 0, 1, today(), 'c5', $adm, false, 'web'); ok(!empty($r['test']), 'App weiterhin möglich');
$pdo->prepare('UPDATE users SET test_web=0 WHERE id=?')->execute([$test]);
$t = rejected($tmp, $test, 'web', $adm);
ok($t, 'App abgeschaltet: abgelehnt');
$pdo->prepare('UPDATE users SET active=0, test_web=1, test_terminal=1 WHERE id=?')->execute([$test]);
$t = rejected($tmp, $test, 'web', $adm);
ok($t, 'deaktiviert: abgelehnt');

echo "Dienstkonto eines Terminals\n";
$list = fn() => array_column($pdo->query("SELECT username FROM users WHERE deleted_at IS NULL AND id NOT IN (SELECT user_id FROM terminal_devices)")->fetchAll(), 'username');
terminal_add('kasse1', $adm);
ok(!in_array('terminal-kasse1', $list(), true), 'Dienstkonto steht nicht in der Benutzerliste');
$did = (int)$pdo->query("SELECT id FROM terminal_devices WHERE name='kasse1'")->fetchColumn();
terminal_delete($did, $adm);
$row = $pdo->query("SELECT deleted_at, display_name FROM users WHERE username='terminal-kasse1'")->fetch();
ok($row && $row['deleted_at'] !== null && $row['display_name'] === 'Plopp-Terminal kasse1', 'gelöschtes Terminal: Konto entfernt, Name für die Historie behalten');
ok(!in_array('terminal-kasse1', $list(), true), 'und nicht in der Liste');
terminal_add('kasse1', $adm);
ok($pdo->query("SELECT deleted_at FROM users WHERE username='terminal-kasse1'")->fetchColumn() === null, 'gleicher Name später: Konto wird wiederverwendet');
$pdo->exec("INSERT INTO users(username,display_name,pw_hash,role,is_member,active,created_at) VALUES('terminal-alt','Plopp-Terminal alt','x','user',0,0,'2026-01-01 00:00:00')");
$pdo->exec('PRAGMA user_version = 0'); init_schema($pdo);
ok($pdo->query("SELECT deleted_at FROM users WHERE username='terminal-alt'")->fetchColumn() !== null, 'Altlast (Konto ohne Terminal) wird beim Update bereinigt');
ok($pdo->query("SELECT deleted_at FROM users WHERE username='terminal-kasse1'")->fetchColumn() === null, 'Konto eines vorhandenen Terminals bleibt');

function rr(string $d): void { foreach (scandir($d) as $f) { if ($f === '.' || $f === '..') continue; is_dir("$d/$f") ? rr("$d/$f") : unlink("$d/$f"); } rmdir($d); }
rr($tmp);
echo $fail ? "\n$fail Test(s) FEHLGESCHLAGEN\n" : "\nAlle Tests bestanden\n";
exit($fail ? 1 : 0);
