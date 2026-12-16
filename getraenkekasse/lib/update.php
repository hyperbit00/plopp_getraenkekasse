<?php
// Updates über GitHub-Releases: Der Admin klickt, der Server lädt das Release, prüft die Prüfsumme, sichert die Datenbank
// und ersetzt nur Programmdateien (nie config.php, nie data/). Dasselbe liefert die Firmware für die Terminals.
declare(strict_types=1);

const UPD_DEFAULT_REPO = 'hyperbit00/plopp_getraenkekasse';
const UPD_APP_ASSET = 'getraenkekasse.zip';
const UPD_FW_ASSET = 'plopp-terminal-update.bin';
const UPD_MANIFEST = 'manifest.json';

function upd_repo(): string {
    $r = trim((string)setting('update_repo', ''));
    if ($r === '') $r = trim((string)(cfg('update_repo') ?? ''));
    if ($r === '') $r = UPD_DEFAULT_REPO;
    return preg_match('#^[A-Za-z0-9._-]{1,60}/[A-Za-z0-9._-]{1,100}$#', $r) ? $r : '';
}

/** Arbeitsordner (neben der Datenbank, nie per Browser erreichbar). */
function upd_dir(): string {
    $d = dirname((string)cfg('db_path')) . '/update';
    if (!is_dir($d)) @mkdir($d, 0750, true);
    if (is_dir($d) && !is_file($d . '/.htaccess')) {
        @file_put_contents($d . '/.htaccess', "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n");
        @file_put_contents($d . '/index.php', '<?php http_response_code(403);');
    }
    if (!is_dir($d) || !is_writable($d)) throw new RuntimeException('Ordner für Updates nicht beschreibbar: ' . $d);
    return $d;
}

function upd_valid_version(string $v): bool { return preg_match('/^\d+\.\d+\.\d+(-[A-Za-z0-9.]{1,20})?$/', $v) === 1; }

/** Lädt eine HTTPS-Adresse (nur GitHub). Mit $destFile wird in eine Datei geschrieben, sonst wird der Text zurückgegeben. */
function upd_fetch(string $url, ?string $destFile, int $maxBytes, int $timeout = 60): string {
    if (isset($GLOBALS['UPD_FETCH_HOOK'])) return ($GLOBALS['UPD_FETCH_HOOK'])($url, $destFile, $maxBytes);   // nur für Tests (tests/update_test.php)
    $p = parse_url($url);
    $host = strtolower((string)($p['host'] ?? ''));
    if (($p['scheme'] ?? '') !== 'https' || !in_array($host, ['api.github.com', 'github.com'], true)) throw new RuntimeException('Adresse nicht erlaubt');
    $fh = null;
    if ($destFile !== null) { $fh = @fopen($destFile, 'wb'); if (!$fh) throw new RuntimeException('Datei kann nicht geschrieben werden'); }
    $buf = ''; $size = 0; $code = 0; $err = '';
    $sink = function (string $d) use (&$buf, &$size, $fh, $maxBytes): bool {
        $size += strlen($d);
        if ($size > $maxBytes) return false;
        if ($fh) fwrite($fh, $d); else $buf .= $d;
        return true;
    };
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => $timeout,
            CURLOPT_USERAGENT => 'Getraenkekasse-Updater', CURLOPT_HTTPHEADER => ['Accept: application/vnd.github+json'],
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_WRITEFUNCTION => fn($c, $d) => $sink($d) ? strlen($d) : 0,
        ]);
        $ok = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_error($ch);
        curl_close($ch);
        if (!$ok) $code = $code ?: -1;
    } else {
        if (!ini_get('allow_url_fopen')) throw new RuntimeException('Der Server erlaubt keine Abfragen nach außen (cURL oder allow_url_fopen nötig)');
        $ctx = stream_context_create(['http' => ['method' => 'GET', 'timeout' => $timeout, 'follow_location' => 1, 'max_redirects' => 5, 'ignore_errors' => true,
            'header' => "User-Agent: Getraenkekasse-Updater\r\nAccept: application/vnd.github+json\r\n"], 'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        $in = @fopen($url, 'rb', false, $ctx);
        if (!$in) $code = -1;
        else {
            $hdr = $http_response_header ?? []; $code = 0;
            foreach ($hdr as $h) if (preg_match('#^HTTP/\S+\s+(\d+)#', $h, $m)) $code = (int)$m[1];   // letzter Status (nach Weiterleitungen)
            while ($code === 200 && !feof($in)) { $d = fread($in, 65536); if ($d === false || !$sink($d)) { $code = -2; break; } }
            fclose($in);
        }
    }
    if ($fh) fclose($fh);
    if ($code !== 200) {
        if ($destFile !== null) @unlink($destFile);
        if ($size > $maxBytes) throw new RuntimeException('Datei ist größer als erlaubt');
        if ($code === 403 || $code === 429) throw new RuntimeException('GitHub-Abfragelimit erreicht. Bitte in einigen Minuten erneut versuchen.');
        if ($code === 404) throw new RuntimeException('Nicht gefunden (Repository öffentlich? Release veröffentlicht?)');
        throw new RuntimeException('GitHub nicht erreichbar' . ($err !== '' ? ' (' . $err . ')' : ' (Status ' . $code . ')'));
    }
    return $buf;
}

/** Fragt das neueste Release ab (höchstens alle 6 Stunden, sonst aus dem Zwischenspeicher). */
function upd_check(bool $force = false): array {
    $repo = upd_repo();
    if ($repo === '') throw new RuntimeException('Kein gültiges Update-Repository eingetragen');
    $cached = json_decode((string)setting('update_info', ''), true);
    $ts = (int)setting('update_checked', '0');
    if (!$force && is_array($cached) && ($cached['repo'] ?? '') === $repo && time() - $ts < 21600) return $cached;
    $list = json_decode(upd_fetch("https://api.github.com/repos/$repo/releases?per_page=15", null, 2000000, 20), true);
    if (!is_array($list)) throw new RuntimeException('Unerwartete Antwort von GitHub');
    $pre = (string)setting('update_pre', '0') === '1';
    $rel = null;
    foreach ($list as $r) {
        if (!is_array($r) || !empty($r['draft'])) continue;
        if (!$pre && !empty($r['prerelease'])) continue;
        $rel = $r; break;
    }
    $info = ['repo' => $repo, 'checked' => time()];
    if (!$rel) { $info['none'] = 1; }
    else {
        $prefix = "https://github.com/$repo/releases/download/";
        $assets = [];
        foreach ((array)($rel['assets'] ?? []) as $a) {
            $n = (string)($a['name'] ?? ''); $u = (string)($a['browser_download_url'] ?? '');
            if ($n !== '' && strpos($u, $prefix) === 0) $assets[$n] = ['url' => $u, 'size' => (int)($a['size'] ?? 0)];
        }
        if (!isset($assets[UPD_MANIFEST])) throw new RuntimeException('Im Release fehlt ' . UPD_MANIFEST . ' (noch kein Update-fähiges Release)');
        $m = json_decode(upd_fetch($assets[UPD_MANIFEST]['url'], null, 65536, 20), true);
        if (!is_array($m) || !upd_valid_version((string)($m['app_version'] ?? '')) || !upd_valid_version((string)($m['fw_version'] ?? ''))) throw new RuntimeException('Ungültige ' . UPD_MANIFEST);
        $files = [];
        foreach ([UPD_APP_ASSET, UPD_FW_ASSET] as $n) {
            $f = $m['files'][$n] ?? null;
            if (!is_array($f) || !preg_match('/^[0-9a-f]{64}$/', (string)($f['sha256'] ?? '')) || !isset($assets[$n])) throw new RuntimeException("Im Release fehlt $n");
            $files[$n] = ['url' => $assets[$n]['url'], 'sha256' => (string)$f['sha256'], 'size' => (int)($f['size'] ?? $assets[$n]['size'])];
        }
        $info += ['tag' => substr((string)($rel['tag_name'] ?? ''), 0, 40), 'name' => substr((string)($rel['name'] ?? ''), 0, 120),
            'notes' => substr((string)($rel['body'] ?? ''), 0, 4000), 'published' => (string)($rel['published_at'] ?? ''),
            'prerelease' => !empty($rel['prerelease']) ? 1 : 0,
            'app_version' => (string)$m['app_version'], 'fw_version' => (string)$m['fw_version'], 'files' => $files];
    }
    set_setting('update_info', json_encode($info, JSON_UNESCAPED_UNICODE));
    set_setting('update_checked', (string)time());
    return $info;
}

/** Zustand für die Oberfläche (ohne Netzzugriff, aus dem Zwischenspeicher). */
function upd_status(): array {
    $info = json_decode((string)setting('update_info', ''), true);
    $info = is_array($info) && ($info['repo'] ?? '') === upd_repo() ? $info : null;
    $out = ['repo' => upd_repo(), 'pre' => (int)((string)setting('update_pre', '0') === '1'), 'app_version' => APP_VERSION,
            'checked' => (int)setting('update_checked', '0'), 'have' => 0, 'none' => (int)!empty($info['none']),
            'app_new' => 0, 'fw_latest' => ''];
    if ($info && !empty($info['app_version'])) {
        $out = array_merge($out, ['have' => 1, 'tag' => $info['tag'], 'name' => $info['name'], 'notes' => $info['notes'], 'published' => $info['published'],
                 'prerelease' => $info['prerelease'], 'new_app_version' => $info['app_version'], 'fw_latest' => $info['fw_version']]);
        $out['app_new'] = (int)(version_compare($info['app_version'], APP_VERSION) > 0);
    }
    return $out;
}

function upd_sha_file(string $f): string { return (string)hash_file('sha256', $f); }

/** Sperre gegen gleichzeitige Updates. */
function upd_lock() {
    $fh = fopen(upd_dir() . '/update.lock', 'c');
    if (!$fh || !flock($fh, LOCK_EX | LOCK_NB)) throw new RuntimeException('Es läuft bereits ein Update');
    return $fh;
}

function upd_rrmdir(string $d): void {
    if (!is_dir($d)) return;
    foreach (scandir($d) ?: [] as $f) { if ($f === '.' || $f === '..') continue; $p = "$d/$f"; is_dir($p) ? upd_rrmdir($p) : @unlink($p); }
    @rmdir($d);
}

/** Ist der Pfad aus dem Paket erlaubt? Gibt den bereinigten relativen Pfad zurück oder null. */
function upd_clean_path(string $name): ?string {
    $n = str_replace('\\', '/', $name);
    if ($n === '' || substr($n, -1) === '/') return null;                        // Ordner
    while (strpos($n, './') === 0) $n = substr($n, 2);
    if ($n === '' || $n[0] === '/' || strpos($n, "\0") !== false || strpos($n, ':') !== false) throw new RuntimeException('Ungültiger Pfad im Paket: ' . $name);
    foreach (explode('/', $n) as $seg) if ($seg === '' || $seg === '..' || $seg === '.') throw new RuntimeException('Ungültiger Pfad im Paket: ' . $name);
    return $n;
}

/** Nur diese Dateien nimmt das Update an; alles andere wird ignoriert. */
function upd_allowed(string $rel): bool {
    if (preg_match('#^(config\.php|data/|update/)#', $rel)) return false;         // Zugangsdaten, Datenbank, Arbeitsordner: nie anfassen
    if ($rel === 'assets/plopp-eigen.mp3') return false;                          // eigener Ton bleibt
    $base = basename($rel);
    if ($base === '.htaccess') return true;
    return preg_match('/\.(php|js|css|png|jpg|svg|ico|mp3|webmanifest)$/i', $base) === 1;
}

/**
 * Installiert ein Paket (Zip) in $root. Getrennt von der Download-Funktion, damit es sich testen lässt.
 * Reihenfolge: prüfen -> in Zwischenordner entpacken -> Version prüfen -> Dateien ersetzen (bei Fehler zurückrollen).
 * Gibt die Zahl der ersetzten Dateien zurück.
 */
function upd_apply_zip(string $zipFile, string $root, string $expectVersion, string $workDir): int {
    if (!class_exists('ZipArchive')) throw new RuntimeException('PHP-Erweiterung zip fehlt (im Hosting-Panel aktivieren)');
    $za = new ZipArchive();
    if ($za->open($zipFile) !== true) throw new RuntimeException('Paket nicht lesbar');
    $stage = $workDir . '/stage'; $orig = $workDir . '/orig';
    upd_rrmdir($stage); upd_rrmdir($orig); @mkdir($stage, 0750, true); @mkdir($orig, 0750, true);
    $files = []; $total = 0;
    for ($i = 0; $i < $za->numFiles; $i++) {
        $st = $za->statIndex($i);
        $rel = upd_clean_path((string)$st['name']);
        if ($rel === null || !upd_allowed($rel)) continue;
        if (count($files) >= 400) throw new RuntimeException('Zu viele Dateien im Paket');
        if ((int)$st['size'] > 6000000) throw new RuntimeException('Datei zu groß im Paket: ' . $rel);
        $total += (int)$st['size']; if ($total > 40000000) throw new RuntimeException('Paket zu groß');
        $data = $za->getFromIndex($i);
        if ($data === false) throw new RuntimeException('Lesefehler im Paket: ' . $rel);
        if (preg_match('/\.php$/i', $rel) && strncmp($data, '<?php', 5) !== 0) throw new RuntimeException('Keine gültige PHP-Datei: ' . $rel);
        $dest = "$stage/$rel";
        if (!is_dir(dirname($dest))) mkdir(dirname($dest), 0750, true);
        file_put_contents($dest, $data);
        $files[] = $rel;
    }
    $za->close();
    foreach (['index.php', 'api.php', 'lib/core.php', 'lib/version.php', 'lib/update.php'] as $must) if (!in_array($must, $files, true)) throw new RuntimeException("Paket unvollständig ($must fehlt)");
    if (!preg_match("/const APP_VERSION = '([^']+)'/", (string)file_get_contents("$stage/lib/version.php"), $m) || $m[1] !== $expectVersion) throw new RuntimeException('Version im Paket stimmt nicht mit dem Release überein');
    // Dateien, die ein Admin bewusst gelöscht hat (Einrichtung, Notfallseite), nicht wieder anlegen
    $files = array_values(array_filter($files, fn($f) => !in_array($f, ['install.php', 'admin_reset.php'], true) || is_file("$root/$f")));
    usort($files, function ($a, $b) { $late = ['api.php' => 2, 'index.php' => 3, 'sw.js' => 4]; return ($late[$a] ?? 1) <=> ($late[$b] ?? 1); });
    $done = [];
    try {
        foreach ($files as $rel) {
            $target = "$root/$rel";
            if (!is_dir(dirname($target)) && !@mkdir(dirname($target), 0755, true)) throw new RuntimeException('Ordner nicht anlegbar: ' . dirname($rel));
            $had = is_file($target);
            if ($had) { @mkdir(dirname("$orig/$rel"), 0750, true); if (!@copy($target, "$orig/$rel")) throw new RuntimeException('Sicherung nicht möglich: ' . $rel); }
            $tmp = $target . '.upd';
            if (!@copy("$stage/$rel", $tmp) || !@rename($tmp, $target)) { @unlink($tmp); throw new RuntimeException('Datei nicht schreibbar: ' . $rel . ' (Dateirechte prüfen)'); }
            $done[] = [$rel, $had];
        }
    } catch (Throwable $e) {
        foreach (array_reverse($done) as [$rel, $had]) { if ($had) @copy("$orig/$rel", "$root/$rel"); else @unlink("$root/$rel"); }
        throw new RuntimeException('Update abgebrochen, alter Stand wiederhergestellt: ' . $e->getMessage());
    }
    if (function_exists('opcache_reset')) @opcache_reset();
    return count($done);
}

/** Web-App auf das gemeldete Release aktualisieren (Admin). */
function upd_install_app(int $by): array {
    $info = upd_check(true);
    if (!empty($info['none']) || empty($info['files'])) throw new RuntimeException('Kein Release gefunden');
    if (version_compare($info['app_version'], APP_VERSION) <= 0) throw new RuntimeException('Die App ist bereits auf dem neuesten Stand (' . APP_VERSION . ')');
    $lock = upd_lock();
    $work = upd_dir() . '/work-' . bin2hex(random_bytes(4));
    @mkdir($work, 0750, true);
    try {
        $bk = backup_create('vor-update');
        $f = $info['files'][UPD_APP_ASSET];
        $zip = "$work/app.zip";
        upd_fetch($f['url'], $zip, 30000000, 120);
        if (!hash_equals($f['sha256'], upd_sha_file($zip))) throw new RuntimeException('Prüfsumme stimmt nicht, das Paket wurde nicht installiert');
        $from = APP_VERSION;
        $n = upd_apply_zip($zip, dirname(__DIR__), (string)$info['app_version'], $work);
        audit($by, 'update_app', null, "$from -> {$info['app_version']} ($n Dateien, Sicherung $bk)");
        return ['from' => $from, 'to' => $info['app_version'], 'files' => $n, 'backup' => $bk];
    } finally {
        upd_rrmdir($work);
        flock($lock, LOCK_UN); fclose($lock);
    }
}

// ---------- Firmware für die Terminals ----------
function upd_fw_path(string $version): string { return upd_dir() . '/fw/fw-' . $version . '.bin'; }

/** Stellt sicher, dass die Firmware des gemeldeten Releases auf dem Server liegt (geprüft). Gibt [Version, SHA-256, Größe] zurück. */
function upd_fw_prepare(): array {
    $info = upd_check(false);
    if (!empty($info['none']) || empty($info['files'])) throw new RuntimeException('Kein Release gefunden');
    $v = (string)$info['fw_version']; $f = $info['files'][UPD_FW_ASSET];
    $path = upd_fw_path($v);
    if (!is_file($path) || !hash_equals($f['sha256'], upd_sha_file($path))) {
        $dir = dirname($path); if (!is_dir($dir)) @mkdir($dir, 0750, true);
        $tmp = $path . '.part';
        upd_fetch($f['url'], $tmp, 3000000, 120);
        if (!hash_equals($f['sha256'], upd_sha_file($tmp))) { @unlink($tmp); throw new RuntimeException('Prüfsumme der Firmware stimmt nicht'); }
        $head = (string)file_get_contents($tmp, false, null, 0, 1);
        if ($head !== "\xE9" || filesize($tmp) < 100000) { @unlink($tmp); throw new RuntimeException('Das ist keine gültige Firmware-Datei'); }
        rename($tmp, $path);
        foreach (glob($dir . '/fw-*.bin') ?: [] as $old) if ($old !== $path) @unlink($old);   // nur die aktuelle Version behalten
    }
    return [$v, $f['sha256'], (int)filesize($path)];
}
