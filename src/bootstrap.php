<?php
declare(strict_types=1);

const NY0_ROOT = __DIR__ . '/..';
const NY0_DATA = NY0_ROOT . '/data';

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $pdo = new PDO('sqlite:' . NY0_DATA . '/panel.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA busy_timeout=5000; PRAGMA foreign_keys=ON;');
    $pdo->exec(<<<SQL
CREATE TABLE IF NOT EXISTS users (id INTEGER PRIMARY KEY, username TEXT UNIQUE NOT NULL, password TEXT NOT NULL, role TEXT NOT NULL DEFAULT 'admin', created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS servers (id INTEGER PRIMARY KEY, name TEXT NOT NULL, game TEXT NOT NULL, distribution TEXT NOT NULL DEFAULT '', version TEXT NOT NULL DEFAULT 'latest',
  port INTEGER NOT NULL, memory_mb INTEGER NOT NULL DEFAULT 2048, status TEXT NOT NULL DEFAULT 'offline', pid INTEGER, players INTEGER NOT NULL DEFAULT 0,
  config TEXT NOT NULL DEFAULT '{}', startup TEXT NOT NULL DEFAULT '', started_at TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS jobs (id INTEGER PRIMARY KEY, server_id INTEGER NOT NULL, type TEXT NOT NULL, payload TEXT NOT NULL DEFAULT '', status TEXT NOT NULL DEFAULT 'queued', created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS activity (id INTEGER PRIMARY KEY, server_id INTEGER, text TEXT NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
SQL);
    return $pdo;
}

function q(string $sql, array $args = []): PDOStatement { $s = db()->prepare($sql); $s->execute($args); return $s; }
function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function server_dir(int $id): string { $d = NY0_DATA . "/servers/$id"; if (!is_dir($d)) mkdir($d, 0775, true); return $d; }
function console_file(int $id): string { return NY0_DATA . "/console/$id.log"; }
function log_activity(?int $sid, string $text): void { q('INSERT INTO activity (server_id, text) VALUES (?, ?)', [$sid, $text]); }

function console_line(int $id, string $level, string $text): void {
    $dir = NY0_DATA . '/console'; if (!is_dir($dir)) mkdir($dir, 0775, true);
    $f = console_file($id);
    if (is_file($f) && filesize($f) > 2_000_000) rename($f, "$f.1"); // simple rotation
    file_put_contents($f, json_encode(['t' => date('H:i:s'), 'l' => $level, 'm' => $text], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
}

function enqueue(int $sid, string $type, array $payload = []): void {
    q('INSERT INTO jobs (server_id, type, payload) VALUES (?, ?, ?)', [$sid, $type, json_encode($payload)]);
}

function get_server(int $id): ?array {
    $s = q('SELECT * FROM servers WHERE id = ?', [$id])->fetch();
    if (!$s) return null;
    $s['config'] = json_decode($s['config'], true) ?: [];
    return $s;
}

// ---- auth / sessions ------------------------------------------------------
function start_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
    session_name('ny0'); session_start();
}
function current_user(): ?array {
    start_session();
    if (empty($_SESSION['uid'])) return null;
    return q('SELECT id, username, role FROM users WHERE id = ?', [$_SESSION['uid']])->fetch() ?: null;
}
function csrf_token(): string { start_session(); return $_SESSION['csrf'] ??= bin2hex(random_bytes(16)); }
function check_csrf(): void {
    $t = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF'] ?? '');
    if (!hash_equals(csrf_token(), (string)$t)) { http_response_code(419); exit('Invalid CSRF token'); }
}
function needs_setup(): bool { return (int)q('SELECT COUNT(*) FROM users')->fetchColumn() === 0; }
