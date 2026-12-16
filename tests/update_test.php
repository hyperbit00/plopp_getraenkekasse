<?php
// Test der Update-Logik (ohne Netz): php tests/update_test.php
declare(strict_types=1);
$app = dirname(__DIR__) . '/getraenkekasse';
$tmp = sys_get_temp_dir() . '/gk-upd-test-' . bin2hex(random_bytes(3));
mkdir($tmp . '/data', 0777, true);
file_put_contents($tmp . '/config.php', "<?php return ['db_path' => '" . $tmp . "/data/t.sqlite', 'timezone' => 'Europe/Berlin', 'session_days' => 30, 'canonical_url' => '', 'default_app_name' => 'T', 'default_plopp_url' => ''];");
// config.php per Konstante: cfg() liest ../config.php relativ zu lib/, deshalb eine Kopie der App als "installierte" App anlegen
$inst = $tmp . '/inst';
function cp(string $a, string $b): void { @mkdir($b, 0777, true); foreach (scandir($a) as $f) { if ($f === '.' || $f === '..') continue; is_dir("$a/$f") ? cp("$a/$f", "$b/$f") : copy("$a/$f", "$b/$f"); } }
cp($app, $inst);
copy($tmp . '/config.php', $inst . '/config.php');
require $inst . '/lib/core.php'; require $inst . '/lib/version.php'; require $inst . '/lib/backup.php'; require $inst . '/lib/update.php';

$fail = 0;
function ok(bool $c, string $m): void { global $fail; echo ($c ? '  ok   ' : '  FAIL ') . $m . "\n"; if (!$c) $fail++; }
function mkzip(string $path, array $files): void { $z = new ZipArchive(); $z->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE); foreach ($files as $n => $d) $z->addFromString($n, $d); $z->close(); }
function base_files(string $ver, string $root): array {
    $f = [];
    foreach (['index.php', 'api.php', 'lib/core.php', 'lib/version.php', 'lib/update.php', 'assets/app.js'] as $n) $f[$n] = (string)file_get_contents("$root/$n");
    $f['lib/version.php'] = preg_replace("/const APP_VERSION = '[^']+'/", "const APP_VERSION = '$ver'", $f['lib/version.php']);
    return $f;
}
$w = $tmp . '/work'; mkdir($w);

echo "1. normales Update\n";
@unlink($inst . '/install.php');   // vom Admin gelöscht
file_put_contents($inst . '/config.php.keep', 'x');
$orig_cfg = file_get_contents($inst . '/config.php');
file_put_contents($inst . '/assets/plopp-eigen.mp3', 'EIGEN');
$files = base_files('9.9.9', $inst) + ['config.php' => '<?php // BÖSE', 'data/x.php' => '<?php', 'assets/plopp-eigen.mp3' => 'ERSATZ', 'assets/neu.js' => 'console.log(1)', 'install.php' => '<?php // install', 'readme.txt' => 'x', 'tool.sh' => 'rm -rf /'];
mkzip("$w/ok.zip", $files);
$n = upd_apply_zip("$w/ok.zip", $inst, '9.9.9', $w);
ok($n === 7, "Dateien ersetzt ($n, erwartet 7)");
ok(file_get_contents($inst . '/config.php') === $orig_cfg, 'config.php unverändert');
ok(!is_file($inst . '/data/x.php'), 'data/ nicht angelegt');
ok(file_get_contents($inst . '/assets/plopp-eigen.mp3') === 'EIGEN', 'eigener Ton bleibt');
ok(is_file($inst . '/assets/neu.js'), 'neue Datei angelegt');
ok(!is_file($inst . '/install.php'), 'install.php (gelöscht) nicht wieder angelegt');
ok(!is_file($inst . '/tool.sh') && !is_file($inst . '/readme.txt'), 'unerlaubte Dateitypen ignoriert');
ok(strpos((string)file_get_contents($inst . '/lib/version.php'), "'9.9.9'") !== false, 'Version ersetzt');

echo "2. Zip-Slip und Pfad-Tricks\n";
foreach (['../evil.php', 'lib/../../evil.php', '/abs.php', 'C:/x.php', 'a\\..\\b.php'] as $bad) {
    $f = base_files('9.9.10', $inst) + [$bad => '<?php'];
    mkzip("$w/bad.zip", $f);
    $thrown = false; try { upd_apply_zip("$w/bad.zip", $inst, '9.9.10', $w); } catch (RuntimeException $e) { $thrown = true; }
    ok($thrown, 'abgelehnt: ' . $bad);
}
ok(!is_file($tmp . '/evil.php') && !is_file($inst . '/../evil.php'), 'nichts außerhalb geschrieben');

echo "3. falsche Version / unvollständig / kein PHP\n";
mkzip("$w/v.zip", base_files('1.0.0', $inst));
$t = false; try { upd_apply_zip("$w/v.zip", $inst, '2.0.0', $w); } catch (RuntimeException $e) { $t = true; } ok($t, 'Version im Paket passt nicht');
$f = base_files('3.0.0', $inst); unset($f['api.php']); mkzip("$w/u.zip", $f);
$t = false; try { upd_apply_zip("$w/u.zip", $inst, '3.0.0', $w); } catch (RuntimeException $e) { $t = true; } ok($t, 'unvollständiges Paket abgelehnt');
$f = base_files('3.0.0', $inst); $f['lib/x.php'] = 'kein php'; mkzip("$w/p.zip", $f);
$t = false; try { upd_apply_zip("$w/p.zip", $inst, '3.0.0', $w); } catch (RuntimeException $e) { $t = true; } ok($t, 'PHP-Datei ohne <?php abgelehnt');

echo "4. Rückrollen bei Schreibfehler\n";
$before = file_get_contents($inst . '/assets/app.js');
$f = base_files('4.0.0', $inst); $f['assets/app.js'] = 'NEU-INHALT'; $f['assets/sub/z.js'] = 'x';
mkzip("$w/r.zip", $f);
mkdir($inst . '/assets/sub', 0777, true); mkdir($inst . '/assets/sub/z.js.upd', 0777, true); file_put_contents($inst . '/assets/sub/z.js.upd/blocker', 'x'); // .upd ist ein Ordner: Schreiben scheitert
$t = false; try { upd_apply_zip("$w/r.zip", $inst, '4.0.0', $w); } catch (RuntimeException $e) { $t = strpos($e->getMessage(), 'wiederhergestellt') !== false; }
ok($t, 'Fehler gemeldet');
ok(file_get_contents($inst . '/assets/app.js') === $before, 'bereits ersetzte Datei zurückgerollt');

echo "5. Hilfsfunktionen\n";
ok(upd_valid_version('2.0.0-pre2') && upd_valid_version('1.27.0') && !upd_valid_version('1.2') && !upd_valid_version('../1.0.0'), 'Versionsprüfung');
$t = false; try { upd_fetch('http://github.com/x', null, 10); } catch (RuntimeException $e) { $t = true; } ok($t, 'http:// abgelehnt');
$t = false; try { upd_fetch('https://evil.example/x', null, 10); } catch (RuntimeException $e) { $t = true; } ok($t, 'fremder Host abgelehnt');

echo "6. Ablauf mit nachgebautem GitHub (Prüfen, Installieren, Firmware)\n";
$repo = 'test/plopp';
$zipf = "$w/rel.zip"; $fwf = "$w/rel.bin";
mkzip($zipf, base_files('7.7.7', $inst));
file_put_contents($fwf, "\xE9" . random_bytes(150000));
$P = "https://github.com/$repo/releases/download/v7/";
$manifest = json_encode(['app_version' => '7.7.7', 'fw_version' => '7.7.7-pre1', 'files' => [
    'getraenkekasse.zip' => ['sha256' => hash_file('sha256', $zipf), 'size' => filesize($zipf)],
    'plopp-terminal-update.bin' => ['sha256' => hash_file('sha256', $fwf), 'size' => filesize($fwf)]]]);
$releases = json_encode([
    ['tag_name' => 'v8-draft', 'draft' => true, 'prerelease' => false, 'assets' => []],
    ['tag_name' => 'v7', 'name' => 'Test', 'body' => 'Notizen', 'draft' => false, 'prerelease' => false, 'published_at' => '2026-12-16T10:00:00Z', 'assets' => [
        ['name' => 'manifest.json', 'size' => 1, 'browser_download_url' => $P . 'manifest.json'],
        ['name' => 'getraenkekasse.zip', 'size' => 1, 'browser_download_url' => $P . 'getraenkekasse.zip'],
        ['name' => 'plopp-terminal-update.bin', 'size' => 1, 'browser_download_url' => $P . 'plopp-terminal-update.bin']]]]);
$tamper = false;
$GLOBALS['UPD_FETCH_HOOK'] = function (string $url, ?string $dest, int $max) use ($releases, $manifest, $zipf, $fwf, $P, &$tamper): string {
    if (strpos($url, 'api.github.com/repos/test/plopp/releases') !== false) return $releases;
    if ($url === $P . 'manifest.json') return $manifest;
    $src = $url === $P . 'getraenkekasse.zip' ? $zipf : ($url === $P . 'plopp-terminal-update.bin' ? $fwf : null);
    if (!$src) throw new RuntimeException('404');
    copy($src, $dest); if ($tamper) file_put_contents($dest, 'x', FILE_APPEND); return '';
};
set_setting('update_repo', $repo);
$info = upd_check(true);
ok(($info['app_version'] ?? '') === '7.7.7' && ($info['tag'] ?? '') === 'v7', 'Release erkannt (Entwurf übersprungen)');
$st = upd_status();
ok($st['app_new'] === 1 && $st['fw_latest'] === '7.7.7-pre1', 'Status: neue Version verfügbar ' . json_encode($st));
$tamper = true;
$t = false; try { upd_install_app(1); } catch (RuntimeException $e) { $t = strpos($e->getMessage(), 'Prüfsumme') !== false; }
ok($t, 'manipuliertes Paket wird nicht installiert');
ok(strpos((string)file_get_contents($inst . '/lib/version.php'), "'7.7.7'") === false, 'Version blieb unverändert');
$t = false; try { upd_fw_prepare(); } catch (RuntimeException $e) { $t = true; } ok($t, 'manipulierte Firmware abgelehnt');
$tamper = false;
$r = upd_install_app(1);
ok($r['to'] === '7.7.7' && $r['files'] >= 5, 'Installation durchgelaufen');
ok(strpos((string)file_get_contents($inst . '/lib/version.php'), "'7.7.7'") !== false, 'Version jetzt 7.7.7');
ok(is_file(backup_dir() . '/' . $r['backup']), 'Sicherung vor dem Update vorhanden (' . $r['backup'] . ')');
[$fv, $fsha, $fsz] = upd_fw_prepare();
ok($fv === '7.7.7-pre1' && $fsha === hash_file('sha256', $fwf) && is_file(upd_fw_path($fv)), 'Firmware bereitgestellt und geprüft');

function rr(string $d): void { foreach (scandir($d) as $f) { if ($f === '.' || $f === '..') continue; is_dir("$d/$f") ? rr("$d/$f") : unlink("$d/$f"); } rmdir($d); }
rr($tmp);
echo $fail ? "\n$fail Test(s) FEHLGESCHLAGEN\n" : "\nAlle Tests bestanden\n";
exit($fail ? 1 : 0);
