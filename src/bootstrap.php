<?php
declare(strict_types=1);

const NY0_ROOT = __DIR__ . '/..';
const NY0_DATA = NY0_ROOT . '/data';
const NY0_CONFIG = NY0_DATA . '/config.json';
const NY0_SCHEMA = 3;   // bump when tables/columns change; migrations run once per install

function ny0_win(): bool { return PHP_OS_FAMILY === 'Windows'; }

// ---- config -----------------------------------------------------------------
/**
 * data/config.json written by the setup wizard. Returns [] while the panel is not installed.
 * Installs from before the wizard (data/panel.sqlite with users, no config.json) are adopted.
 */
function ny0_config(bool $reload = false): array {
    static $cfg = null;
    if ($reload) $cfg = null;
    if ($cfg !== null) return $cfg;
    if (is_file(NY0_CONFIG)) {
        $c = json_decode((string)file_get_contents(NY0_CONFIG), true);
        return (is_array($c) && !empty($c['installed'])) ? ($cfg = $c) : [];
    }
    $legacy = NY0_DATA . '/panel.sqlite';
    if (is_file($legacy) && filesize($legacy) > 0) {
        try {
            $p = new PDO('sqlite:' . $legacy, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            if ((int)$p->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
                $c = ['installed' => true, 'schema' => 0, 'db' => ['driver' => 'sqlite']];
                @write_config($c);
                return $cfg = $c;
            }
        } catch (Throwable) {}
    }
    return [];
}
function is_installed(): bool { return ny0_config() !== []; }

function write_config(array $c): void {
    $tmp = NY0_CONFIG . '.tmp';
    if (file_put_contents($tmp, json_encode($c, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) === false) throw new RuntimeException('Cannot write ' . NY0_CONFIG . ' — is data/ writable by the web user?');
    @chmod($tmp, 0600);
    rename($tmp, NY0_CONFIG);
    ny0_config(true);
}

function setup_token(): ?string {
    $f = NY0_DATA . '/setup.token';
    $t = is_file($f) ? trim((string)file_get_contents($f)) : '';
    return $t !== '' ? $t : null;
}

// ---- database ---------------------------------------------------------------
function db_driver(): string { return ny0_config()['db']['driver'] ?? 'sqlite'; }
function is_mysql(): bool { return db_driver() === 'mysql'; }

/** Connect with explicit settings (used by the wizard and by db()). $create makes the MySQL database if it is missing. */
function db_connect(array $d, bool $create = false): PDO {
    $opts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
    if (($d['driver'] ?? 'sqlite') === 'mysql') {
        if (!extension_loaded('pdo_mysql')) throw new RuntimeException('The PHP pdo_mysql extension is not installed (apt install php-mysql / dnf install php-mysqlnd).');
        $host = (string)($d['host'] ?? '127.0.0.1'); $port = (int)($d['port'] ?? 3306); $name = (string)($d['name'] ?? '');
        $base = "mysql:host=$host;port=$port;charset=utf8mb4";
        $opts[PDO::ATTR_TIMEOUT] = 5;
        if ($create) {
            $root = new PDO($base, (string)($d['user'] ?? ''), (string)($d['pass'] ?? ''), $opts);
            $root->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', $name) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        }
        $pdo = new PDO($base . ($name !== '' ? ";dbname=$name" : ''), (string)($d['user'] ?? ''), (string)($d['pass'] ?? ''), $opts);
        $pdo->exec("SET time_zone = '+00:00'");
        return $pdo;
    }
    $pdo = new PDO('sqlite:' . NY0_DATA . '/panel.sqlite', null, null, $opts);
    $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA busy_timeout=5000; PRAGMA foreign_keys=ON;');
    return $pdo;
}

function db(bool $reset = false): PDO {
    static $pdo = null;
    if ($reset) $pdo = null;
    if ($pdo) return $pdo;
    $c = ny0_config();
    if (!$c) throw new RuntimeException('The panel is not set up yet');
    $pdo = db_connect($c['db']);
    if (($c['schema'] ?? 0) < NY0_SCHEMA) { migrate_schema($pdo, $c['db']['driver'] ?? 'sqlite'); $c['schema'] = NY0_SCHEMA; write_config($c); }
    return $pdo;
}

/** Create all tables (idempotent) and add columns that older versions lacked. */
function migrate_schema(PDO $pdo, string $driver): void {
    $my = $driver === 'mysql';
    $pk = $my ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY';
    $ts = $my ? 'DATETIME DEFAULT CURRENT_TIMESTAMP' : 'TEXT DEFAULT CURRENT_TIMESTAMP';
    $tail = $my ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $s = fn(int $n, ?string $def = null) => ($my ? "VARCHAR($n) NOT NULL" : 'TEXT NOT NULL') . ($def !== null ? " DEFAULT '$def'" : '');
    $long = $my ? 'MEDIUMTEXT NOT NULL' : "TEXT NOT NULL DEFAULT ''";   // MySQL TEXT cannot have a default; we always insert a value
    $time = $my ? 'DATETIME NULL' : 'TEXT';
    foreach ([
        "CREATE TABLE IF NOT EXISTS users (id $pk, username " . ($my ? 'VARCHAR(64) NOT NULL UNIQUE' : 'TEXT UNIQUE NOT NULL') . ", email {$s(190, '')}, password {$s(255)}, role {$s(16, 'admin')}, created_at $ts)$tail",
        "CREATE TABLE IF NOT EXISTS servers (id $pk, name {$s(100)}, game {$s(32)}, distribution {$s(32, '')}, version {$s(64, 'latest')}, ip {$s(64, '')},
            port INTEGER NOT NULL, memory_mb INTEGER NOT NULL DEFAULT 2048, status {$s(16, 'offline')}, pid INTEGER, players INTEGER NOT NULL DEFAULT 0,
            config $long, startup $long, started_at $time, created_at $ts)$tail",
        "CREATE TABLE IF NOT EXISTS jobs (id $pk, server_id INTEGER NOT NULL, type {$s(16)}, payload $long, status {$s(16, 'queued')}, created_at $ts)$tail",
        "CREATE TABLE IF NOT EXISTS activity (id $pk, server_id INTEGER, text TEXT NOT NULL, created_at $ts)$tail",
        "CREATE TABLE IF NOT EXISTS settings (k " . ($my ? 'VARCHAR(64) NOT NULL PRIMARY KEY' : 'TEXT PRIMARY KEY') . ", v " . ($my ? 'TEXT NOT NULL' : "TEXT NOT NULL DEFAULT ''") . ")$tail",
        "CREATE TABLE IF NOT EXISTS metrics (id $pk, ts INTEGER NOT NULL, server_id INTEGER NOT NULL DEFAULT 0, cpu " . ($my ? 'DOUBLE' : 'REAL') . " NOT NULL DEFAULT 0, mem " . ($my ? 'BIGINT' : 'INTEGER') . " NOT NULL DEFAULT 0, players INTEGER NOT NULL DEFAULT 0" . ($my ? ', KEY idx_metrics (server_id, ts)' : '') . ")$tail",
        "CREATE TABLE IF NOT EXISTS ips (id $pk, address " . ($my ? 'VARCHAR(64) NOT NULL UNIQUE' : 'TEXT UNIQUE NOT NULL') . ", label {$s(64, '')}, is_primary INTEGER NOT NULL DEFAULT 0, created_at $ts)$tail",
    ] as $sql) $pdo->exec($sql);
    // Columns added after the first release
    if (!$my) $pdo->exec('CREATE INDEX IF NOT EXISTS idx_metrics ON metrics (server_id, ts)');
    foreach ([['users', 'email', "{$s(190, '')}"], ['servers', 'ip', "{$s(64, '')}"]] as [$t, $col, $ddl]) {
        $has = $my ? (bool)$pdo->query("SHOW COLUMNS FROM $t LIKE '$col'")->fetch()
                   : in_array($col, array_column($pdo->query("PRAGMA table_info($t)")->fetchAll(), 'name'), true);
        if (!$has) $pdo->exec("ALTER TABLE $t ADD COLUMN $col $ddl");
    }
}

function q(string $sql, array $args = []): PDOStatement {
    try { $s = db()->prepare($sql); $s->execute($args); return $s; }
    catch (PDOException $e) {
        // MySQL closed an idle connection (the supervisor lives for weeks) — reconnect once.
        if (in_array((int)($e->errorInfo[1] ?? 0), [2006, 2013], true)) { $s = db(true)->prepare($sql); $s->execute($args); return $s; }
        throw $e;
    }
}

// ---- settings ---------------------------------------------------------------
function settings_all(bool $fresh = false): array {
    static $all = null;
    if ($fresh || $all === null) { $all = []; foreach (q('SELECT k, v FROM settings')->fetchAll() as $r) $all[$r['k']] = $r['v']; }
    return $all;
}
function setting(string $k, string $default = ''): string { return settings_all()[$k] ?? $default; }
function set_setting(string $k, string $v): void {
    if (q('SELECT 1 FROM settings WHERE k = ?', [$k])->fetch()) q('UPDATE settings SET v = ? WHERE k = ?', [$v, $k]);
    else q('INSERT INTO settings (k, v) VALUES (?, ?)', [$k, $v]);
    settings_all(true);
}
function apply_timezone(): void {
    $tz = is_installed() ? setting('timezone', 'UTC') : 'UTC';
    @date_default_timezone_set(in_array($tz, timezone_identifiers_list(), true) ? $tz : 'UTC');
}

// ---- helpers ------------------------------------------------------------------
function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function now_utc(): string { return gmdate('Y-m-d H:i:s'); }
function utc_ts(?string $s): ?int { if (!$s) return null; $t = strtotime($s . ' UTC'); return $t === false ? null : $t; }
function server_dir(int $id): string { $d = NY0_DATA . "/servers/$id"; if (!is_dir($d)) mkdir($d, 0775, true); return $d; }
function console_file(int $id): string { return NY0_DATA . "/console/$id.log"; }
function log_activity(?int $sid, string $text): void { q('INSERT INTO activity (server_id, text, created_at) VALUES (?, ?, ?)', [$sid, $text, now_utc()]); }
function rrmdir(string $dir): void {
    if (!is_dir($dir) || is_link($dir)) { @unlink($dir); return; }
    foreach (scandir($dir) ?: [] as $f) { if ($f === '.' || $f === '..') continue; $p = "$dir/$f"; (is_dir($p) && !is_link($p)) ? rrmdir($p) : @unlink($p); }
    @rmdir($dir);
}

function console_line(int $id, string $level, string $text): void {
    $dir = NY0_DATA . '/console'; if (!is_dir($dir)) mkdir($dir, 0775, true);
    $f = console_file($id);
    if (is_file($f) && filesize($f) > 2_000_000) rename($f, "$f.1"); // simple rotation
    file_put_contents($f, json_encode(['t' => date('H:i:s'), 'l' => $level, 'm' => $text], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
}

function enqueue(int $sid, string $type, array $payload = []): void {
    q('INSERT INTO jobs (server_id, type, payload, created_at) VALUES (?, ?, ?, ?)', [$sid, $type, json_encode($payload), now_utc()]);
}

function get_server(int $id): ?array {
    $s = q('SELECT * FROM servers WHERE id = ?', [$id])->fetch();
    if (!$s) return null;
    $s['config'] = json_decode((string)$s['config'], true) ?: [];
    return $s;
}

function panel_ips(): array { return q('SELECT * FROM ips ORDER BY is_primary DESC, id')->fetchAll(); }
function primary_ip(): string { return (string)(q('SELECT address FROM ips ORDER BY is_primary DESC, id LIMIT 1')->fetchColumn() ?: ''); }
/** Address players connect to: the server's own IP, else the panel hostname, else the primary IP. */
function connect_host(array $s): string { return $s['ip'] !== '' ? $s['ip'] : (setting('hostname') ?: primary_ip()); }

/** Is another server already using this port on an overlapping address? */
function port_conflict(int $port, string $ip, ?int $exceptId = null): ?array {
    foreach (q('SELECT id, name, ip FROM servers WHERE port = ?' . ($exceptId ? ' AND id <> ' . (int)$exceptId : ''), [$port])->fetchAll() as $o)
        if ($o['ip'] === '' || $ip === '' || $o['ip'] === $ip) return $o;
    return null;
}
function next_free_port(int $start, string $ip): int {
    for ($p = $start; $p < 65535; $p++) if (!port_conflict($p, $ip)) return $p;
    return $start;
}

// ---- supervisor heartbeat -------------------------------------------------------
function daemon_beat(): void { @file_put_contents(NY0_DATA . '/ny0d.beat', (string)time()); }
function daemon_alive(): bool { $f = NY0_DATA . '/ny0d.beat'; return is_file($f) && time() - (int)@file_get_contents($f) < 20; }

// ---- auth / sessions ------------------------------------------------------------
function start_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
    session_name('ny0'); session_start();
}
function current_user(): ?array {
    start_session();
    if (empty($_SESSION['uid'])) return null;
    return q('SELECT id, username, email, role FROM users WHERE id = ?', [$_SESSION['uid']])->fetch() ?: null;
}
function csrf_token(): string { start_session(); return $_SESSION['csrf'] ??= bin2hex(random_bytes(16)); }
function check_csrf(): void {
    $t = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF'] ?? '');
    if (!hash_equals(csrf_token(), (string)$t)) { http_response_code(419); exit('Invalid CSRF token — reload the page and try again.'); }
}
function flash(string $type, string $msg): void { start_session(); $_SESSION['flash'][] = [$type, $msg]; }
function take_flashes(): array { start_session(); $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }

// ---- performance history ---------------------------------------------------------------
const METRICS_KEEP = 172800;   // 48 hours

/** One sample: server_id 0 = the host. cpu in percent (servers: 100 = one full core), mem in bytes. */
function metric_add(int $sid, float $cpu, int $mem, int $players = 0): void {
    q('INSERT INTO metrics (ts, server_id, cpu, mem, players) VALUES (?, ?, ?, ?, ?)', [time(), $sid, round($cpu, 1), $mem, $players]);
}
function metrics_prune(): void { q('DELETE FROM metrics WHERE ts < ?', [time() - METRICS_KEEP]); }

/** History for the charts, averaged into at most $points buckets. */
function metrics_series(int $sid, int $range, int $points = 180): array {
    $since = time() - $range; $step = max(15, (int)ceil($range / $points)); $b = [];
    foreach (q('SELECT ts, cpu, mem, players FROM metrics WHERE server_id = ? AND ts >= ? ORDER BY ts', [$sid, $since])->fetchAll() as $r) {
        $k = intdiv((int)$r['ts'], $step) * $step; $x = &$b[$k]; $x ??= ['n' => 0, 'cpu' => 0, 'mem' => 0, 'pl' => 0];
        $x['n']++; $x['cpu'] += (float)$r['cpu']; $x['mem'] += (int)$r['mem']; $x['pl'] = max($x['pl'], (int)$r['players']); unset($x);
    }
    $out = [];
    foreach ($b as $k => $x) $out[] = [$k, round($x['cpu'] / $x['n'], 1), (int)($x['mem'] / $x['n']), $x['pl']];
    return $out;
}
