<?php
// Datensicherung: Erstellen, Auflisten, Löschen, Wiederherstellen, automatisch 1x pro Kalenderwoche.
declare(strict_types=1);

const BACKUP_NAME_RE = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,100}\.sqlite$/';

function backup_dir(): string {
    $d = (string)cfg('backup_dir');
    if ($d === '') $d = dirname((string)cfg('db_path')) . '/backups';
    if (!is_dir($d)) @mkdir($d, 0750, true);
    if (is_dir($d) && !is_file($d . '/.htaccess')) { // Sicherungen dürfen nie per Browser abrufbar sein
        @file_put_contents($d . '/.htaccess', "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n");
        @file_put_contents($d . '/index.php', '<?php http_response_code(403);');
    }
    if (!is_dir($d) || !is_writable($d)) throw new RuntimeException('Backup-Ordner nicht beschreibbar: ' . $d);
    return $d;
}

function backup_kind(string $name): string {
    return preg_match('/_(auto|manuell|vor-restore|vor-loeschen|vor-update)(-\d+)?\.sqlite$/', $name, $m) ? $m[1] : 'extern';
}

function backup_list(): array {
    $dir = backup_dir(); $out = [];
    foreach (scandir($dir) ?: [] as $f) {
        if (!preg_match(BACKUP_NAME_RE, $f) || !is_file("$dir/$f")) continue;
        $out[] = ['name' => $f, 'kind' => backup_kind($f), 'size' => (int)filesize("$dir/$f"), 'created' => date('Y-m-d H:i:s', (int)filemtime("$dir/$f"))];
    }
    usort($out, fn($a, $b) => strcmp($b['created'] . $b['name'], $a['created'] . $a['name']));
    return $out;
}

function backup_path(string $name): string {
    if (!preg_match(BACKUP_NAME_RE, $name)) throw new RuntimeException('Ungültiger Dateiname');
    $p = backup_dir() . '/' . $name;
    if (!is_file($p)) throw new RuntimeException('Sicherung nicht gefunden');
    return $p;
}

/** Konsistente Kopie der laufenden Datenbank (VACUUM INTO). Gibt den Dateinamen zurück. */
function backup_create(string $kind = 'manuell'): string {
    if (!in_array($kind, ['auto', 'manuell', 'vor-restore', 'vor-loeschen', 'vor-update'], true)) $kind = 'manuell';
    $dir = backup_dir();
    $base = 'gk_' . date('Y-m-d_His') . '_' . $kind; $name = $base . '.sqlite'; $n = 1;
    while (file_exists("$dir/$name")) { $name = $base . '-' . (++$n) . '.sqlite'; }
    $tmp = "$dir/$name.tmp"; @unlink($tmp);
    // Eigene Verbindung: VACUUM scheitert, wenn in der Haupt-Verbindung noch eine Abfrage offen ist. Liefert zudem einen konsistenten Stand.
    $src = new PDO('sqlite:' . cfg('db_path'), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $src->exec('PRAGMA busy_timeout = 15000');
    // VACUUM INTO gibt es erst ab SQLite 3.27; auf älteren Servern wird die Datei stattdessen unter Schreibsperre kopiert.
    $done = false;
    if (version_compare((string)$src->query('SELECT sqlite_version()')->fetchColumn(), '3.27.0', '>=')) {
        try { $src->exec('VACUUM INTO ' . $src->quote($tmp)); $done = true; } catch (Throwable $e) { @unlink($tmp); }
    }
    if (!$done) backup_copy_locked($src, $tmp);
    $src = null;
    if (!@rename($tmp, "$dir/$name")) { @unlink($tmp); throw new RuntimeException('Sicherung konnte nicht gespeichert werden'); }
    @chmod("$dir/$name", 0640);
    return $name;
}

/** Ersatz für VACUUM INTO: Kopie der Datenbankdatei (samt WAL) unter Schreibsperre, danach auf eine einzelne, geprüfte Datei verdichtet. */
function backup_copy_locked(PDO $src, string $tmp): void {
    $db = cfg('db_path');
    try { $src->exec('PRAGMA wal_checkpoint(TRUNCATE)'); } catch (Throwable $e) { /* kein WAL-Modus */ }
    $src->exec('BEGIN IMMEDIATE'); // Schreibsperre: während des Kopierens ändert sich nichts
    try {
        $ok = @copy($db, $tmp);
        if ($ok && is_file($db . '-wal')) $ok = @copy($db . '-wal', $tmp . '-wal');
    } finally { $src->exec('ROLLBACK'); }
    if (!$ok) { @unlink($tmp); @unlink($tmp . '-wal'); throw new RuntimeException('Datenbank konnte nicht kopiert werden'); }
    try {
        $cp = new PDO('sqlite:' . $tmp, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $cp->exec('PRAGMA journal_mode = DELETE'); // übernimmt das WAL in die Hauptdatei
        $chk = (string)$cp->query('PRAGMA quick_check')->fetchColumn();
        if ($chk !== 'ok') throw new RuntimeException('Kopie ist fehlerhaft: ' . $chk);
        $cp = null;
    } catch (Throwable $e) { @unlink($tmp); @unlink($tmp . '-wal'); @unlink($tmp . '-shm'); throw $e; }
    @unlink($tmp . '-wal'); @unlink($tmp . '-shm');
}

/** Alte automatische Sicherungen entfernen (Einstellung "backup_keep"), Sicherheitskopien vor Wiederherstellung: letzte 10. */
function backup_prune(): void {
    $keep = max(1, (int)setting('backup_keep'));
    $auto = array_values(array_filter(backup_list(), fn($b) => $b['kind'] === 'auto'));
    foreach (array_slice($auto, $keep) as $b) @unlink(backup_dir() . '/' . $b['name']);
    foreach (['vor-restore', 'vor-loeschen', 'vor-update'] as $k) {
        $vr = array_values(array_filter(backup_list(), fn($b) => $b['kind'] === $k));
        foreach (array_slice($vr, 10) as $b) @unlink(backup_dir() . '/' . $b['name']);
    }
}

/**
 * Automatische Wochen-Sicherung: Beim Login bzw. beim ersten App-Start einer Kalenderwoche wird – falls für diese
 * Woche noch keine existiert – eine angelegt. Mehrere gleichzeitige Aufrufe erzeugen nur eine Sicherung.
 * Fehler blockieren niemals den Login.
 */
function maybe_auto_backup(): void {
    try {
        if (setting('backup_auto') !== '1') return;
        $week = date('o-\WW');
        if (setting('backup_week') === $week) return;
        $pdo = db();
        $pdo->exec('BEGIN IMMEDIATE'); // Woche "reservieren": nur ein Aufruf gewinnt
        $st = $pdo->prepare('SELECT v FROM settings WHERE k=?'); $st->execute(['backup_week']);
        $prev = $st->fetchColumn(); $st->closeCursor();
        if ($prev === $week) { $pdo->exec('COMMIT'); return; }
        set_setting('backup_week', $week);
        $pdo->exec('COMMIT');
        try {
            $name = backup_create('auto');
            audit(null, 'backup_auto', null, $name);
            backup_prune();
        } catch (Throwable $e) {
            set_setting('backup_week', $prev === false ? '' : (string)$prev); // beim nächsten Aufruf erneut versuchen
            error_log('Getraenkekasse Auto-Backup fehlgeschlagen: ' . $e->getMessage());
        }
    } catch (Throwable $e) {
        error_log('Getraenkekasse Auto-Backup: ' . $e->getMessage());
    }
}

/**
 * Stellt die Daten aus einer Sicherung wieder her. Vorher wird automatisch eine Sicherheitskopie des aktuellen Stands
 * erstellt ("vor-restore"). Angemeldete Sitzungen bleiben bestehen, sofern der Benutzer in der Sicherung vorkommt.
 */
function backup_restore(string $name): string {
    $path = backup_path($name);
    $bk = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    try {
        if ($bk->query('PRAGMA integrity_check')->fetchColumn() !== 'ok') throw new RuntimeException('Die Sicherung ist beschädigt');
        if (!$bk->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='users'")->fetchColumn()) throw new RuntimeException('Keine gültige Getränkekasse-Sicherung');
        if (!(int)$bk->query("SELECT COUNT(*) FROM users WHERE role='admin' AND active=1")->fetchColumn()) throw new RuntimeException('Die Sicherung enthält keinen aktiven Admin');
    } finally { $bk = null; }

    $safety = backup_create('vor-restore');
    $pdo = db();
    $pdo->exec('PRAGMA foreign_keys = OFF');
    $pdo->exec('ATTACH DATABASE ' . $pdo->quote($path) . ' AS bk');
    try {
        $pdo->exec('BEGIN IMMEDIATE');
        foreach (['users', 'drinks', 'entries', 'payments', 'settings', 'audit', 'passkeys', 'user_requests'] as $t) {
            $main = array_column($pdo->query("PRAGMA main.table_info($t)")->fetchAll(), 'name');
            $other = array_column($pdo->query("PRAGMA bk.table_info($t)")->fetchAll(), 'name');
            $pdo->exec("DELETE FROM main.$t");
            $cols = array_values(array_intersect($main, $other)); // ältere Sicherungen ohne neue Spalten sind ok
            if (!$cols) continue;
            $list = implode(',', $cols);
            $pdo->exec("INSERT INTO main.$t($list) SELECT $list FROM bk.$t");
        }
        $pdo->exec('DELETE FROM main.sessions WHERE user_id NOT IN (SELECT id FROM main.users)');
        $pdo->exec('COMMIT');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->exec('ROLLBACK');
        throw $e;
    } finally {
        $pdo->exec('DETACH DATABASE bk');
        $pdo->exec('PRAGMA foreign_keys = ON');
    }
    if ((int)$pdo->query('SELECT COUNT(*) FROM drinks WHERE active=1')->fetchColumn() === 0) {
        init_schema($pdo); // falls die Sicherung keine Getränke enthielt
    }
    return $safety;
}
