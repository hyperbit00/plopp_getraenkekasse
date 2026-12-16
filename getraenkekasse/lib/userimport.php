<?php
// Benutzer-Import per CSV (Vorname;Nachname). Gemeinsame Logik für Vorschau und Import.
declare(strict_types=1);

const UI_MAX_ROWS = 150;

/** CSV-Text einlesen. Trennzeichen ; , oder Tab, optionale Kopfzeile (Vorname/Nachname), UTF-8 oder Windows-1252. */
function ui_parse(string $csv): array {
    if (strncmp($csv, "\xEF\xBB\xBF", 3) === 0) $csv = substr($csv, 3);
    if (!mb_check_encoding($csv, 'UTF-8')) $csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1252');
    $lines = preg_split('/\r\n|\r|\n/', $csv) ?: [];
    $lines = array_values(array_filter($lines, fn($l) => trim($l) !== ''));
    if (!$lines) throw new RuntimeException('Die Datei ist leer.');
    $first = $lines[0];
    $delim = ';'; $best = -1;
    foreach ([';', "\t", ','] as $d) { $c = substr_count($first, $d); if ($c > $best) { $best = $c; $delim = $d; } }
    if ($best < 1) throw new RuntimeException('Es wurden keine zwei Spalten gefunden. Erwartet: Vorname;Nachname');
    $iF = 0; $iL = 1; $start = 0;
    $head = array_map(fn($c) => mb_strtolower(trim($c)), str_getcsv($first, $delim, '"', ''));
    $hf = array_search('vorname', $head, true); $hl = array_search('nachname', $head, true);
    if ($hf !== false && $hl !== false) { $iF = $hf; $iL = $hl; $start = 1; }
    $rows = [];
    for ($i = $start; $i < count($lines); $i++) {
        $c = str_getcsv($lines[$i], $delim, '"', '');
        $f = trim(preg_replace('/\s+/u', ' ', (string)($c[$iF] ?? '')) ?? '');
        $l = trim(preg_replace('/\s+/u', ' ', (string)($c[$iL] ?? '')) ?? '');
        $rows[] = ['first' => mb_substr($f, 0, 40), 'last' => mb_substr($l, 0, 40), 'line' => $i + 1];
    }
    if (count($rows) > UI_MAX_ROWS) throw new RuntimeException('Zu viele Zeilen (höchstens ' . UI_MAX_ROWS . ' auf einmal).');
    if (!$rows) throw new RuntimeException('Die Datei enthält keine Benutzer.');
    return $rows;
}

/** Eingabe der API: entweder `people` (Liste mit first/last/password) oder `csv`. */
function ui_input(array $in): array {
    if (isset($in['people']) && is_array($in['people'])) {
        if (count($in['people']) > UI_MAX_ROWS) throw new RuntimeException('Zu viele Zeilen (höchstens ' . UI_MAX_ROWS . ' auf einmal).');
        $rows = [];
        foreach (array_values($in['people']) as $i => $p) {
            if (!is_array($p)) continue;
            $n = fn($v) => mb_substr(trim(preg_replace('/\s+/u', ' ', (string)$v) ?? ''), 0, 40);
            $row = ['first' => $n($p['first'] ?? ''), 'last' => $n($p['last'] ?? ''), 'line' => $i + 1];
            if (isset($p['password'])) $row['password'] = (string)$p['password'];
            $rows[] = $row;
        }
        if (!$rows) throw new RuntimeException('Die Liste ist leer.');
        return $rows;
    }
    return ui_parse((string)($in['csv'] ?? ''));
}

/** Kleinbuchstaben, Umlaute aufgelöst, nur a–z und 0–9. */
function ui_slug(string $s): string {
    $s = mb_strtolower($s);
    $s = strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'á' => 'a', 'à' => 'a', 'â' => 'a', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ç' => 'c', 'ñ' => 'n', 'ø' => 'o', 'å' => 'a', 'æ' => 'ae']);
    return preg_replace('/[^a-z0-9]/', '', $s) ?? '';
}

/**
 * Plan berechnen: Benutzername je Zeile. Regel: Vorname (bei mehreren Vornamen der erste); ist er vergeben, Vorname + Anfangsbuchstabe
 * des Nachnamens (bei erneuter Kollision weitere Buchstaben, zuletzt Zahlen). Initialpasswort = Nachname, falls keines mitgegeben wird.
 * status: neu | vorhanden (gleicher Anzeigename existiert schon) | doppelt (in der Datei mehrfach) | fehler (Vor- oder Nachname fehlt)
 * $skip: Zeilenindizes, die der Benutzer abgewählt hat (bekommen keinen Benutzernamen).
 */
function ui_plan(PDO $pdo, array $rows, array $skip = []): array {
    $taken = []; $names = [];
    foreach ($pdo->query('SELECT username, display_name FROM users') as $u) {
        $taken[mb_strtolower((string)$u['username'])] = true; $names[mb_strtolower(trim((string)$u['display_name']))] = true;
    }
    $skip = array_flip(array_map('intval', $skip));
    $seen = []; $out = [];
    foreach ($rows as $i => $r) {
        $f = $r['first']; $l = $r['last'];
        $display = trim($f . ' ' . $l); $key = mb_strtolower($display);
        $row = ['idx' => $i, 'line' => $r['line'], 'first' => $f, 'last' => $l, 'display_name' => $display, 'username' => '', 'password' => (string)($r['password'] ?? $l), 'status' => 'neu', 'skipped' => isset($skip[$i])];
        if ($f === '' || $l === '' || ui_slug(explode(' ', $f)[0]) === '') { $row['status'] = 'fehler'; $row['password'] = ''; $out[] = $row; continue; }
        if (isset($names[$key])) { $row['status'] = 'vorhanden'; $out[] = $row; continue; }
        if (isset($seen[$key])) { $row['status'] = 'doppelt'; $out[] = $row; continue; }
        $seen[$key] = true;
        if (!$row['skipped']) {
            $base = substr(ui_slug(explode(' ', $f)[0]), 0, 24);
            if (strlen($base) < 2) $base .= 'x';
            $cand = $base; $ls = ui_slug($l);
            for ($k = 1; isset($taken[$cand]) && $k <= strlen($ls); $k++) $cand = $base . substr($ls, 0, $k);
            for ($n = 2; isset($taken[$cand]); $n++) $cand = $base . $n;
            $taken[$cand] = true; $row['username'] = $cand;
        }
        $out[] = $row;
    }
    return $out;
}
