<?php
// Test des Wartungsmodus am Terminal (Server und Gerät ändern abwechselnd).  php tests/maint_test.php
declare(strict_types=1);
$app = dirname(__DIR__) . '/getraenkekasse';
$tmp = sys_get_temp_dir() . '/gk-mt-test-' . bin2hex(random_bytes(3));
mkdir($tmp . '/data', 0777, true);
function cp(string $a, string $b): void { @mkdir($b, 0777, true); foreach (scandir($a) as $f) { if ($f === '.' || $f === '..') continue; is_dir("$a/$f") ? cp("$a/$f", "$b/$f") : copy("$a/$f", "$b/$f"); } }
cp($app, $tmp . '/inst');
file_put_contents($tmp . '/inst/config.php', "<?php return ['db_path' => '" . $tmp . "/data/t.sqlite', 'timezone' => 'Europe/Berlin', 'session_days' => 30, 'canonical_url' => '', 'default_app_name' => 'T', 'default_plopp_url' => ''];");
require $tmp . '/inst/lib/core.php'; require $tmp . '/inst/lib/booking.php'; require $tmp . '/inst/lib/terminal.php';
$pdo = db();
$fail = 0;
function ok(bool $c, string $m): void { global $fail; echo ($c ? '  ok   ' : '  FAIL ') . $m . "\n"; if (!$c) $fail++; }
terminal_add('T1', 0);
$dev = fn() => $pdo->query('SELECT * FROM terminal_devices ORDER BY id LIMIT 1')->fetch();
$mt = fn() => terminal_cfg_decode((string)$dev()['cfg'])['mt'];
ok($mt() === 0, 'Standard: Wartungsmodus aus');

terminal_maint_set((int)$dev()['id'], true, 0);
ok($mt() === 1 && (int)$dev()['cfg_rev'] === 1, 'Server schaltet ein, Einstellungsstand steigt');

$rev = terminal_maint_report($dev(), 0, 0);        // Gerät kennt den neuen Stand noch nicht und meldet "aus": Server gewinnt
ok($mt() === 1 && $rev === 0, 'altes Gerät überschreibt den Server nicht');

$rev = terminal_maint_report($dev(), 1, 1);        // Gerät im Stand und meldet "an": nichts zu tun
ok($mt() === 1 && (int)$dev()['cfg_rev'] === 1 && $rev === 1, 'gleiche Meldung ändert nichts');

$rev = terminal_maint_report($dev(), 1, 0);        // Gerät im Stand und schaltet am Admin-Menü aus: wird übernommen
ok($mt() === 0 && (int)$dev()['cfg_rev'] === 2 && (int)$dev()['applied_rev'] === 2 && $rev === 2, 'Änderung am Gerät wird übernommen');

$c = terminal_cfg_decode((string)$dev()['cfg']); $c['mt'] = 1;
$pdo->prepare('UPDATE terminal_devices SET cfg = ? WHERE id = ?')->execute([json_encode($c), $dev()['id']]);
$pdo->prepare('UPDATE terminal_devices SET last_seen = ? WHERE id = ?')->execute([now(), $dev()['id']]);
terminal_cfg_set((int)$dev()['id'], ['idle' => 10, 'res' => 2.5, 'sync' => 3, 'qr' => 1, 'swap' => 5, 'dim' => 3, 'dl' => 15, 'snd' => 1, 'vol' => 5, 'st' => 0], 0);
ok($mt() === 1, 'Einstellungen speichern lässt den Wartungsmodus unverändert');
echo $fail ? "\n$fail Fehler\n" : "\nAlle Tests bestanden\n";
exit($fail ? 1 : 0);
