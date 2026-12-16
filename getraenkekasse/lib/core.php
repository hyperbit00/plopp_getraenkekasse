<?php
// Kernfunktionen: Konfiguration, Datenbank, Sessions, Hilfsfunktionen.
declare(strict_types=1);

function cfg(string $key = null) {
    static $c = null;
    if ($c === null) { $c = require is_file(__DIR__ . '/../config.php') ? __DIR__ . '/../config.php' : __DIR__ . '/../config.example.php'; } // ohne eigene config.php: Standardwerte
    return $key === null ? $c : ($c[$key] ?? null);
}

date_default_timezone_set(cfg('timezone') ?: 'Europe/Berlin');

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $path = cfg('db_path');
    $dir = dirname($path);
    if (!is_dir($dir)) { @mkdir($dir, 0750, true); }
    $pdo = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    // Mehrbenutzer: bei gleichzeitigen Zugriffen bis zu 15 s auf Freigabe warten statt "database is locked"
    $pdo->exec('PRAGMA busy_timeout = 15000');
    $pdo->exec('PRAGMA foreign_keys = ON');
    try { $pdo->exec('PRAGMA journal_mode = WAL'); } catch (Throwable $e) { /* Dateisystem ohne WAL-Support: Standardmodus */ }
    $pdo->exec('PRAGMA synchronous = NORMAL');
    init_schema($pdo);
    // Zeitzone aus den Einstellungen (Admin-Menü) übernehmen
    try {
        $tz = (string)setting('timezone');
        if ($tz !== '' && in_array($tz, DateTimeZone::listIdentifiers(), true)) date_default_timezone_set($tz);
    } catch (Throwable $e) { /* Standard-Zeitzone aus config.php bleibt */ }
    return $pdo;
}

const SCHEMA_VERSION = 13; // bei jeder Schema-Änderung (neue Tabelle/Spalte) um 1 erhöhen
function init_schema(PDO $pdo): void {
    // Schema nur prüfen, wenn es sich geändert hat (spart pro Anfrage ~15 Datenbankzugriffe)
    if ((int)$pdo->query('PRAGMA user_version')->fetchColumn() >= SCHEMA_VERSION) return;
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS users(
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      username TEXT NOT NULL UNIQUE COLLATE NOCASE,
      display_name TEXT NOT NULL,
      pw_hash TEXT NOT NULL,
      role TEXT NOT NULL DEFAULT 'user',          -- user | verwalter | kassenwart | admin
      is_member INTEGER NOT NULL DEFAULT 1,       -- nimmt an der Bierliste teil
      must_change_pw INTEGER NOT NULL DEFAULT 0,
      can_change_pw INTEGER NOT NULL DEFAULT 1,
      active INTEGER NOT NULL DEFAULT 1,
      created_at TEXT NOT NULL,
      last_login TEXT,
      login_method TEXT NOT NULL DEFAULT 'password'  -- password | pin | pattern
    );
    CREATE TABLE IF NOT EXISTS sessions(
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      token_hash TEXT NOT NULL UNIQUE,
      user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
      csrf TEXT NOT NULL,
      created_at TEXT NOT NULL,
      last_seen TEXT NOT NULL,
      expires_at TEXT NOT NULL,
      ua TEXT
    );
    CREATE TABLE IF NOT EXISTS drinks(
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      name TEXT NOT NULL,
      price_cents INTEGER NOT NULL,
      icon TEXT NOT NULL DEFAULT 'bottle',
      active INTEGER NOT NULL DEFAULT 1,
      sort INTEGER NOT NULL DEFAULT 0
    );
    CREATE TABLE IF NOT EXISTS entries(          -- Striche
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      member_id INTEGER NOT NULL REFERENCES users(id),
      drink_id INTEGER NOT NULL REFERENCES drinks(id),
      qty INTEGER NOT NULL DEFAULT 1,
      consumed_on TEXT NOT NULL,                  -- Tag des Konsums (YYYY-MM-DD)
      price_cents INTEGER NOT NULL,               -- Einzelpreis zum Zeitpunkt des Strichs (Snapshot)
      created_at TEXT NOT NULL,                   -- wann erfasst
      created_by INTEGER NOT NULL REFERENCES users(id),  -- wer erfasst hat (Transparenz)
      client_id TEXT UNIQUE,                      -- Schutz gegen Doppelklick/Doppelsendung
      voided_at TEXT, voided_by INTEGER, void_reason TEXT
    );
    CREATE INDEX IF NOT EXISTS idx_entries_member ON entries(member_id, consumed_on);
    CREATE INDEX IF NOT EXISTS idx_entries_date ON entries(consumed_on);
    CREATE TABLE IF NOT EXISTS payments(
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      member_id INTEGER NOT NULL REFERENCES users(id),
      paid_on TEXT NOT NULL,
      amount_cents INTEGER NOT NULL,
      strokes INTEGER,                            -- optional: wie viele Striche damit bezahlt wurden
      note TEXT,
      created_at TEXT NOT NULL,
      created_by INTEGER NOT NULL REFERENCES users(id),
      client_id TEXT UNIQUE,
      voided_at TEXT, voided_by INTEGER
    );
    CREATE INDEX IF NOT EXISTS idx_pay_member ON payments(member_id, paid_on);
    CREATE TABLE IF NOT EXISTS old_debts(                  -- Altschulden (z. B. aus einer früheren Kasse), nur als Eurobetrag
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      member_id INTEGER NOT NULL REFERENCES users(id),
      booked_on TEXT NOT NULL,
      amount_cents INTEGER NOT NULL,
      note TEXT,
      created_at TEXT NOT NULL,
      created_by INTEGER NOT NULL REFERENCES users(id),
      client_id TEXT UNIQUE,
      voided_at TEXT, voided_by INTEGER, void_reason TEXT
    );
    CREATE INDEX IF NOT EXISTS idx_olddebt_member ON old_debts(member_id);
    CREATE TABLE IF NOT EXISTS purchases(                  -- Einkäufe (Getränke für die Kasse eingekauft)
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      drink_id INTEGER NOT NULL REFERENCES drinks(id),
      bought_on TEXT NOT NULL,
      qty INTEGER NOT NULL,                       -- Stück (Flaschen/Dosen)
      total_cents INTEGER NOT NULL,               -- Gesamtpreis des Einkaufs (0 bei Mitgebrachtem)
      donated INTEGER NOT NULL DEFAULT 0,         -- 1 = mitgebracht/gespendet, nicht aus der Kasse bezahlt
      note TEXT,
      created_at TEXT NOT NULL,
      created_by INTEGER NOT NULL REFERENCES users(id),
      client_id TEXT UNIQUE,
      voided_at TEXT, voided_by INTEGER, void_reason TEXT
    );
    CREATE INDEX IF NOT EXISTS idx_purchases_drink ON purchases(drink_id);
    CREATE TABLE IF NOT EXISTS stocktakes(                 -- Inventuren (gezählter Bestand pro Getränk)
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      drink_id INTEGER NOT NULL REFERENCES drinks(id),
      counted_on TEXT NOT NULL,
      counted_qty INTEGER NOT NULL,
      expected_qty INTEGER,                       -- rechnerischer Bestand zum Zeitpunkt der Zählung (NULL bei der ersten Zählung)
      note TEXT,
      created_at TEXT NOT NULL,
      created_by INTEGER NOT NULL REFERENCES users(id),
      client_id TEXT UNIQUE,
      voided_at TEXT, voided_by INTEGER, void_reason TEXT
    );
    CREATE INDEX IF NOT EXISTS idx_stocktakes_drink ON stocktakes(drink_id);
    CREATE TABLE IF NOT EXISTS settings(k TEXT PRIMARY KEY, v TEXT);
    CREATE TABLE IF NOT EXISTS audit(
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      ts TEXT NOT NULL, user_id INTEGER, action TEXT NOT NULL, target_id INTEGER, detail TEXT
    );
    CREATE TABLE IF NOT EXISTS login_attempts(
      id INTEGER PRIMARY KEY AUTOINCREMENT, ts INTEGER NOT NULL, ip TEXT, username TEXT
    );
    CREATE TABLE IF NOT EXISTS passkeys(
      id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL REFERENCES users(id),
      cred_id TEXT NOT NULL UNIQUE, public_key TEXT NOT NULL, alg INTEGER NOT NULL, sign_count INTEGER NOT NULL DEFAULT 0,
      name TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL, last_used TEXT
    );
    CREATE INDEX IF NOT EXISTS idx_passkeys_user ON passkeys(user_id);
    CREATE TABLE IF NOT EXISTS user_requests(
      id INTEGER PRIMARY KEY AUTOINCREMENT, kind TEXT NOT NULL DEFAULT 'delete',
      target_id INTEGER NOT NULL REFERENCES users(id), requested_by INTEGER NOT NULL REFERENCES users(id),
      reason TEXT NOT NULL DEFAULT '', status TEXT NOT NULL DEFAULT 'pending',   -- pending | approved | rejected
      created_at TEXT NOT NULL, decided_by INTEGER, decided_at TEXT, decision_note TEXT NOT NULL DEFAULT ''
    );
    CREATE UNIQUE INDEX IF NOT EXISTS uq_req_pending ON user_requests(target_id, kind) WHERE status='pending';
    CREATE TABLE IF NOT EXISTS terminal_devices(         -- Plopp-Terminals (ESP32), Schlüssel nur als SHA-256
      id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL UNIQUE, key_hash TEXT NOT NULL UNIQUE,
      user_id INTEGER NOT NULL REFERENCES users(id), created_at TEXT NOT NULL, last_seen TEXT, active INTEGER NOT NULL DEFAULT 1
    );
    CREATE TABLE IF NOT EXISTS nfc_tokens(               -- NFC-Chips: je Benutzer beliebig viele, ein Chip darf mehreren Benutzern gehören
      uid TEXT NOT NULL, user_id INTEGER NOT NULL REFERENCES users(id), created_at TEXT NOT NULL, created_by INTEGER,
      PRIMARY KEY(uid, user_id)
    );
    CREATE TABLE IF NOT EXISTS nfc_seen(                 -- am Terminal aufgelegte, noch unbekannte Chips (zum Zuordnen in der Weboberfläche)
      uid TEXT PRIMARY KEY, first_seen TEXT NOT NULL, last_seen TEXT NOT NULL, cnt INTEGER NOT NULL DEFAULT 1, device TEXT NOT NULL DEFAULT ''
    );
    CREATE INDEX IF NOT EXISTS idx_nfc_user ON nfc_tokens(user_id);
    CREATE TABLE IF NOT EXISTS terminal_auth(            -- Einmal-Token für die Anmeldung an der Terminal-Weboberfläche
      token_hash TEXT PRIMARY KEY, user_id INTEGER NOT NULL, device_id INTEGER NOT NULL, expires INTEGER NOT NULL
    );
    CREATE TABLE IF NOT EXISTS terminal_pair(            -- Kopplungscodes für neue Terminals (nur Hash, einmalig, kurz gültig)
      code_hash TEXT PRIMARY KEY, device_id INTEGER NOT NULL, expires INTEGER NOT NULL
    );
    CREATE TABLE IF NOT EXISTS webauthn_challenges(
      token TEXT PRIMARY KEY, challenge TEXT NOT NULL, purpose TEXT NOT NULL, user_id INTEGER, ts INTEGER NOT NULL
    );
    ");
    // Migration älterer Datenbanken: Spalte für die Anmeldeart ergänzen
    $cols = array_column($pdo->query('PRAGMA table_info(users)')->fetchAll(), 'name');
    if (!in_array('login_method', $cols, true)) $pdo->exec("ALTER TABLE users ADD COLUMN login_method TEXT NOT NULL DEFAULT 'password'");
    if (!in_array('sound_on', $cols, true)) $pdo->exec('ALTER TABLE users ADD COLUMN sound_on INTEGER NOT NULL DEFAULT 1');
    if (!in_array('deleted_at', $cols, true)) $pdo->exec('ALTER TABLE users ADD COLUMN deleted_at TEXT');
    // Ältere Datenbanken: nfc_tokens hatte uid allein als Schlüssel; jetzt (uid, user_id), damit ein Chip mehreren Personen gehören kann
    $nsql = (string)$pdo->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='nfc_tokens'")->fetchColumn();
    if ($nsql !== '' && stripos($nsql, 'PRIMARY KEY(uid') === false && stripos($nsql, 'PRIMARY KEY (uid') === false) {
        $pdo->exec('ALTER TABLE nfc_tokens RENAME TO nfc_tokens_old');
        $pdo->exec('CREATE TABLE nfc_tokens(uid TEXT NOT NULL, user_id INTEGER NOT NULL REFERENCES users(id), created_at TEXT NOT NULL, created_by INTEGER, PRIMARY KEY(uid, user_id))');
        $pdo->exec('INSERT OR IGNORE INTO nfc_tokens(uid,user_id,created_at,created_by) SELECT uid,user_id,created_at,created_by FROM nfc_tokens_old');
        $pdo->exec('DROP TABLE nfc_tokens_old');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_nfc_user ON nfc_tokens(user_id)');
    }
    // Terminal-Fernkonfiguration: gemeldete IP/Firmware, gewünschte Einstellungen (JSON) samt Versionsstand
    $tcols = array_column($pdo->query('PRAGMA table_info(terminal_devices)')->fetchAll(), 'name');
    foreach (['ip' => "TEXT NOT NULL DEFAULT ''", 'fw' => "TEXT NOT NULL DEFAULT ''", 'cfg' => "TEXT NOT NULL DEFAULT ''",
              'cfg_rev' => 'INTEGER NOT NULL DEFAULT 0', 'applied_rev' => 'INTEGER NOT NULL DEFAULT 0',
              'fw_want' => "TEXT NOT NULL DEFAULT ''", 'fw_err' => "TEXT NOT NULL DEFAULT ''"] as $c => $def)
        if (!in_array($c, $tcols, true)) $pdo->exec("ALTER TABLE terminal_devices ADD COLUMN $c $def");
    // Gäste/Kostenstellen: Striche bezahlt die Kasse (entries.free = 2, Wert in cost_cents), users.no_charge markiert solche Benutzer
    if (!in_array('no_charge', $cols, true)) $pdo->exec('ALTER TABLE users ADD COLUMN no_charge INTEGER NOT NULL DEFAULT 0');
    // Testbenutzer (Debug): kein Login, bucht nichts; je Weg (Terminal/Chip, App) einzeln abschaltbar
    foreach (['test_user' => 0, 'test_terminal' => 1, 'test_web' => 1] as $c => $def)
        if (!in_array($c, $cols, true)) $pdo->exec("ALTER TABLE users ADD COLUMN $c INTEGER NOT NULL DEFAULT $def");
    // Dienstkonten gelöschter Terminals aus der Benutzerliste nehmen (Zeile bleibt für die Historie)
    $pdo->exec("UPDATE users SET deleted_at='" . date('Y-m-d H:i:s') . "' WHERE deleted_at IS NULL AND is_member=0 AND active=0 AND username LIKE 'terminal-%' AND display_name LIKE 'Plopp-Terminal %' AND id NOT IN (SELECT user_id FROM terminal_devices)");
    $ecols = array_column($pdo->query('PRAGMA table_info(entries)')->fetchAll(), 'name');
    if (!in_array('cost_cents', $ecols, true)) $pdo->exec('ALTER TABLE entries ADD COLUMN cost_cents INTEGER NOT NULL DEFAULT 0');
    $pcols = array_column($pdo->query('PRAGMA table_info(purchases)')->fetchAll(), 'name');
    if (!in_array('donated', $pcols, true)) $pdo->exec('ALTER TABLE purchases ADD COLUMN donated INTEGER NOT NULL DEFAULT 0');
    if (!in_array('free', $ecols, true)) $pdo->exec('ALTER TABLE entries ADD COLUMN free INTEGER NOT NULL DEFAULT 0');
    // Standard-Getränk anlegen, falls noch keines existiert
    if ((int)$pdo->query('SELECT COUNT(*) FROM drinks')->fetchColumn() === 0) {
        $pdo->prepare('INSERT INTO drinks(name,price_cents,icon,active,sort) VALUES(?,?,?,?,?)')
            ->execute(['Bier', 150, 'bottle', 1, 1]);
    }
    try { $pdo->exec('PRAGMA user_version = ' . SCHEMA_VERSION); } catch (Throwable $e) { /* nächster Aufruf versucht es erneut */ }
}

function now(): string { return date('Y-m-d H:i:s'); }
function today(): string { return date('Y-m-d'); }

function setting(string $k, $default = null) {
    if (!isset($GLOBALS['_settings_cache'])) {
        $GLOBALS['_settings_cache'] = [];
        foreach (db()->query('SELECT k,v FROM settings') as $r) $GLOBALS['_settings_cache'][$r['k']] = $r['v'];
    }
    if (array_key_exists($k, $GLOBALS['_settings_cache'])) return $GLOBALS['_settings_cache'][$k];
    $defaults = [
        'app_name' => cfg('default_app_name'),
        'sound_enabled' => '1',     // Plopp-Ton beim Anstreichen (Admin kann abschalten)
        'free_total' => '0', 'free_left' => '0', // Freibier-Bestand
        'plopp_url' => cfg('default_plopp_url'),
        'overview_public' => '1',   // Übersicht "wer hat wie viel offen" für alle sichtbar
        'undo_minutes' => '30',     // so lange darf der Ersteller einen Strich selbst zurücknehmen
        'canonical_url' => cfg('canonical_url'),  // Hauptadresse der App (Ziel der Plopp-Weiterleitung)
        'session_days' => (string)cfg('session_days'),
        'timezone' => cfg('timezone'),
        'print_contact' => '',      // Zeile auf dem A4-Aushang, z. B. "Fragen? Kassenwart: …"
        'print_price' => '1',       // Preis auf dem Aushang anzeigen
        'backup_auto' => '1',       // automatische Wochen-Sicherung
        'backup_keep' => '8',       // so viele automatische Sicherungen behalten
        'backup_week' => '',        // Kalenderwoche der letzten automatischen Sicherung
    ];
    return $defaults[$k] ?? $default;
}
function set_setting(string $k, string $v): void {
    db()->prepare('INSERT INTO settings(k,v) VALUES(?,?) ON CONFLICT(k) DO UPDATE SET v=excluded.v')->execute([$k, $v]);
    if (isset($GLOBALS['_settings_cache'])) $GLOBALS['_settings_cache'][$k] = $v;   // Zwischenspeicher der laufenden Anfrage mitführen
}

/** Freibier-Bestand direkt aus der Datenbank lesen/schreiben (nicht aus dem Cache): wird innerhalb von Transaktionen verwendet. */
/** Bestand eines Getränks: letzte gültige Inventur + Einkäufe danach − Striche danach. Ohne Inventur ist kein Soll-Bestand berechenbar (expected = null). */
function stock_calc(int $drinkId): array {
    $pdo = db();
    $st = $pdo->prepare('SELECT id, counted_qty, counted_on, created_at FROM stocktakes WHERE drink_id=? AND voided_at IS NULL ORDER BY created_at DESC, id DESC LIMIT 1');
    $st->execute([$drinkId]); $base = $st->fetch(); $st->closeCursor();
    $since = $base ? (string)$base['created_at'] : '';
    $p = $pdo->prepare('SELECT COALESCE(SUM(qty),0) q, COALESCE(SUM(total_cents),0) c FROM purchases WHERE drink_id=? AND voided_at IS NULL AND created_at > ?');
    $p->execute([$drinkId, $since]); $pr = $p->fetch(); $p->closeCursor();
    $e = $pdo->prepare('SELECT COALESCE(SUM(qty),0) FROM entries WHERE drink_id=? AND voided_at IS NULL AND created_at > ?');
    $e->execute([$drinkId, $since]); $cons = (int)$e->fetchColumn(); $e->closeCursor();
    return ['base' => $base ?: null, 'purchased' => (int)$pr['q'], 'consumed' => $cons,
            'expected' => $base ? (int)$base['counted_qty'] + (int)$pr['q'] - $cons : null];
}
function free_get(): array {
    $r = db()->query("SELECT k,v FROM settings WHERE k IN ('free_total','free_left')")->fetchAll(PDO::FETCH_KEY_PAIR);
    return ['left' => max(0, (int)($r['free_left'] ?? 0)), 'total' => max(0, (int)($r['free_total'] ?? 0))];
}
function free_set(int $left, int $total): void { set_setting('free_total', (string)max(0, $total)); set_setting('free_left', (string)max(0, $left)); }

function audit(?int $uid, string $action, ?int $target = null, string $detail = ''): void {
    db()->prepare('INSERT INTO audit(ts,user_id,action,target_id,detail) VALUES(?,?,?,?,?)')
        ->execute([now(), $uid, $action, $target, $detail]);
}

// ---------- Ausgabe ----------
function out($data, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function fail(string $msg, int $code = 400, string $err = 'error'): never {
    out(['ok' => false, 'error' => $err, 'message' => $msg], $code);
}

// ---------- Sessions (dauerhaft, bis zum ausdrücklichen Abmelden) ----------
const COOKIE = 'gk_session';

function cookie_path(): string {
    $d = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return ($d === '' ? '/' : $d . '/');
}
function is_https(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}
function send_session_cookie(string $token, int $expiresTs): void {
    setcookie(COOKIE, $token, [
        'expires' => $expiresTs, 'path' => cookie_path(),
        'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax',
    ]);
}
function session_lifetime(): int { return max(30, (int)setting('session_days')) * 86400; }

function create_session(int $uid): array {
    $token = bin2hex(random_bytes(32));
    $csrf = bin2hex(random_bytes(16));
    $exp = time() + session_lifetime();
    db()->prepare('INSERT INTO sessions(token_hash,user_id,csrf,created_at,last_seen,expires_at,ua) VALUES(?,?,?,?,?,?,?)')
        ->execute([hash('sha256', $token), $uid, $csrf, now(), now(), date('Y-m-d H:i:s', $exp), substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 200)]);
    send_session_cookie($token, $exp);
    return ['csrf' => $csrf];
}

/** Liefert den angemeldeten Benutzer (inkl. csrf) oder null. Verlängert die Sitzung bei Nutzung (gleitend). */
function current_user(): ?array {
    static $u = false;
    if ($u !== false) return $u;
    $u = null;
    $token = $_COOKIE[COOKIE] ?? '';
    if (!is_string($token) || strlen($token) !== 64) return null;
    $st = db()->prepare('SELECT s.id sid, s.csrf, s.last_seen, s.expires_at, u.* FROM sessions s JOIN users u ON u.id=s.user_id WHERE s.token_hash=?');
    $st->execute([hash('sha256', $token)]);
    $r = $st->fetch();
    if (!$r) return null;
    if (strtotime($r['expires_at']) < time() || !(int)$r['active']) return null;
    // Höchstens 1x pro Stunde schreiben (weniger Datenbank-Last), Laufzeit gleitend verlängern
    if (strtotime($r['last_seen']) < time() - 3600) {
        $exp = time() + session_lifetime();
        db()->prepare('UPDATE sessions SET last_seen=?, expires_at=? WHERE id=?')->execute([now(), date('Y-m-d H:i:s', $exp), $r['sid']]);
        send_session_cookie($token, $exp);
    }
    $u = $r;
    return $u;
}

function destroy_current_session(): void {
    $token = $_COOKIE[COOKIE] ?? '';
    if (is_string($token) && $token !== '') {
        db()->prepare('DELETE FROM sessions WHERE token_hash=?')->execute([hash('sha256', $token)]);
    }
    setcookie(COOKIE, '', ['expires' => 1, 'path' => cookie_path(), 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
}

function public_user(array $u): array {
    return [
        'id' => (int)$u['id'], 'username' => $u['username'], 'display_name' => $u['display_name'],
        'role' => $u['role'], 'is_member' => (int)$u['is_member'],
        'must_change_pw' => (int)$u['must_change_pw'], 'can_change_pw' => (int)$u['can_change_pw'],
        'login_method' => $u['login_method'] ?? 'password', 'sound_on' => (int)($u['sound_on'] ?? 1),
    ];
}
/** Benutzerverwaltungsrecht: Benutzerverwalter, Kassenwart, Admin */
function is_um(array $u): bool { return in_array($u['role'], ['verwalter', 'kassenwart', 'admin'], true); }
function is_kw(array $u): bool { return in_array($u['role'], ['kassenwart', 'admin'], true); }
function is_admin(array $u): bool { return $u['role'] === 'admin'; }

// ---------- Brute-Force-Schutz ----------
// PIN und Wischmuster haben einen kleinen Wertebereich und werden deshalb strenger begrenzt.
function login_blocked(string $username, bool $strict = false): bool {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $pdo = db();
    $pdo->prepare('DELETE FROM login_attempts WHERE ts < ?')->execute([time() - 86400]);
    $q = function (string $where, array $p) use ($pdo) { $st = $pdo->prepare("SELECT COUNT(*) FROM login_attempts WHERE $where"); $st->execute($p); return (int)$st->fetchColumn(); };
    if ($q('ts > ? AND username = ? COLLATE NOCASE', [time() - 900, $username]) >= ($strict ? 5 : 10)) return true;   // je Benutzer / 15 min
    if ($q('ts > ? AND ip = ?', [time() - 900, $ip]) >= 40) return true;                                              // je IP / 15 min (WLAN im Gerätehaus)
    if ($strict && $q('ts > ? AND username = ? COLLATE NOCASE', [time() - 86400, $username]) >= 25) return true;      // PIN/Muster: 25 pro Tag
    return false;
}
function login_failed(string $username): void {
    db()->prepare('INSERT INTO login_attempts(ts,ip,username) VALUES(?,?,?)')->execute([time(), $_SERVER['REMOTE_ADDR'] ?? '', $username]);
}
function login_ok(string $username): void {
    db()->prepare('DELETE FROM login_attempts WHERE username = ? COLLATE NOCASE')->execute([$username]);
}

/** Prüft ein neues Geheimnis passend zur Anmeldeart. Gibt eine Fehlermeldung oder null zurück. */
function secret_error(string $method, string $secret): ?string {
    if ($method === 'password') return strlen($secret) < 6 ? 'Passwort: mindestens 6 Zeichen' : null;
    if ($method === 'pin') {
        if (!preg_match('/^\d{4,8}$/', $secret)) return 'PIN: 4 bis 8 Ziffern';
        if (preg_match('/^(\d)\1+$/', $secret)) return 'PIN zu einfach (gleiche Ziffern). Bitte eine andere wählen.';
        $asc = true; $desc = true;
        for ($i = 1; $i < strlen($secret); $i++) { $d = (int)$secret[$i] - (int)$secret[$i - 1]; if ($d !== 1) $asc = false; if ($d !== -1) $desc = false; }
        if ($asc || $desc) return 'PIN zu einfach (Zahlenfolge). Bitte eine andere wählen.';
        return null;
    }
    if ($method === 'pattern') {
        if (!preg_match('/^[1-9]{4,9}$/', $secret) || count(array_unique(str_split($secret))) !== strlen($secret)) return 'Wischmuster: mindestens 4 verschiedene Punkte';
        return null;
    }
    return 'Unbekannte Anmeldeart';
}

// ---------- Fachlogik: Abrechnung (FIFO) ----------
/**
 * Berechnet für ein Mitglied alle Striche mit offener Menge. Zahlungen werden chronologisch
 * (älteste Striche zuerst) verrechnet.
 */
function member_ledger(int $member_id): array {
    $st = db()->prepare('SELECT e.*, d.name drink_name FROM entries e JOIN drinks d ON d.id=e.drink_id
        WHERE e.member_id=? AND e.voided_at IS NULL ORDER BY e.consumed_on, e.id');
    $st->execute([$member_id]);
    $entries = $st->fetchAll();
    $st = db()->prepare('SELECT COALESCE(SUM(amount_cents),0) FROM payments WHERE member_id=? AND voided_at IS NULL');
    $st->execute([$member_id]);
    $paid = (int)$st->fetchColumn();
    $st = db()->prepare('SELECT COALESCE(SUM(amount_cents),0) FROM old_debts WHERE member_id=? AND voided_at IS NULL');
    $st->execute([$member_id]);
    return ledger_from($entries, $paid, (int)$st->fetchColumn());
}
/** $old = Summe der Altschulden (Eurobetrag). Eine Zahlung deckt zuerst die Altschuld (älteste Schuld), erst der Rest die Striche. */
function ledger_from(array $entries, int $paid, int $old = 0): array {
    $rem = max(0, $paid - $old); $charged = 0; $total = 0; $open = 0;
    foreach ($entries as &$e) {
        $p = (int)$e['price_cents']; $q = (int)$e['qty'];
        $charged += $p * $q; $total += $q;
        $units = $p > 0 ? min($q, intdiv($rem, $p)) : $q;
        $rem -= $units * $p;
        $e['open_qty'] = $q - $units;
        $open += $q - $units;
    }
    unset($e);
    return ['entries' => $entries, 'charged_cents' => $charged, 'paid_cents' => $paid, 'old_cents' => $old, 'old_open_cents' => max(0, $old - $paid),
            'balance_cents' => $charged + $old - $paid, 'total_strokes' => $total, 'open_strokes' => $open];
}

/** Übersicht für alle Mitglieder (aktive + inaktive mit offenem Saldo). */
function all_balances(): array {
    $users = db()->query('SELECT id, username, display_name, active, is_member FROM users WHERE test_user=0 AND (is_member=1 OR id IN (SELECT member_id FROM entries) OR id IN (SELECT member_id FROM old_debts))')->fetchAll();
    $entries = [];
    foreach (db()->query('SELECT member_id, qty, price_cents, consumed_on, id FROM entries WHERE voided_at IS NULL ORDER BY consumed_on, id') as $r) {
        $entries[$r['member_id']][] = $r;
    }
    $paid = [];
    foreach (db()->query('SELECT member_id, SUM(amount_cents) s FROM payments WHERE voided_at IS NULL GROUP BY member_id') as $r) $paid[$r['member_id']] = (int)$r['s'];
    $olds = [];
    foreach (db()->query('SELECT member_id, SUM(amount_cents) s FROM old_debts WHERE voided_at IS NULL GROUP BY member_id') as $r) $olds[$r['member_id']] = (int)$r['s'];
    $last = [];
    foreach (db()->query('SELECT member_id, MAX(consumed_on) d FROM entries WHERE voided_at IS NULL GROUP BY member_id') as $r) $last[$r['member_id']] = $r['d'];
    $lastPay = [];
    foreach (db()->query('SELECT member_id, MAX(paid_on) d FROM payments WHERE voided_at IS NULL GROUP BY member_id') as $r) $lastPay[$r['member_id']] = $r['d'];
    $res = [];
    foreach ($users as $u) {
        $l = ledger_from($entries[$u['id']] ?? [], $paid[$u['id']] ?? 0, $olds[$u['id']] ?? 0);
        if (!(int)$u['active'] && $l['balance_cents'] == 0) continue; // inaktive ohne Schulden ausblenden
        $res[] = [
            'id' => (int)$u['id'], 'display_name' => $u['display_name'], 'active' => (int)$u['active'],
            'open_strokes' => $l['open_strokes'], 'open_cents' => $l['balance_cents'],
            'total_strokes' => $l['total_strokes'], 'charged_cents' => $l['charged_cents'], 'paid_cents' => $l['paid_cents'], 'old_cents' => $l['old_cents'], 'old_open_cents' => $l['old_open_cents'],
            'last_entry' => $last[$u['id']] ?? null, 'last_payment' => $lastPay[$u['id']] ?? null,
        ];
    }
    usort($res, fn($a, $b) => strcasecmp($a['display_name'], $b['display_name']));
    return $res;
}

function valid_date(string $d): bool {
    $t = DateTime::createFromFormat('Y-m-d', $d);
    return $t && $t->format('Y-m-d') === $d;
}
function pw_hash(string $pw): string { return password_hash($pw, PASSWORD_DEFAULT); }

/**
 * Plopp-Einstieg: Wird die App über die Subdomain (plopp.*) aufgerufen, geht es auf die Hauptadresse
 * (gleicher Login, gleiche PWA). Danach öffnet sich direkt der Bier-Button.
 */
function plopp_redirect(bool $onlyIfPloppHost = false): never {
    $host = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
    try { $canon = (string)setting('canonical_url'); } catch (Throwable $e) { $canon = (string)cfg('canonical_url'); }
    $canonHost = $canon !== '' ? strtolower((string)parse_url($canon, PHP_URL_HOST)) : '';
    header('Cache-Control: no-store');
    if ($canonHost !== '' && $host !== $canonHost) {
        header('Location: ' . rtrim($canon, '/') . '/?plopp=1', true, 302);
    } else {
        header('Location: ./?plopp=1', true, 302);
    }
    exit;
}
function is_plopp_host(): bool {
    $host = strtolower($_SERVER['HTTP_HOST'] ?? '');
    return str_starts_with($host, 'plopp.');
}
