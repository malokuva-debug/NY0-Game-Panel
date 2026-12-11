<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/games.php';

$path = rtrim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/', '/') ?: '/';
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
function redirect(string $to): never { header("Location: $to"); exit; }
function json_out(array $d, int $code = 200): never { http_response_code($code); header('Content-Type: application/json'); echo json_encode($d); exit; }

// ---- setup & auth -----------------------------------------------------------
if (needs_setup() && $path !== '/setup') redirect('/setup');
if ($path === '/setup') {
    if (!needs_setup()) redirect('/login');
    $err = '';
    if ($post) {
        check_csrf();
        $u = trim($_POST['username'] ?? ''); $pw = $_POST['password'] ?? '';
        if (strlen($u) < 3 || strlen($pw) < 8) $err = 'Username needs 3+ characters, password 8+.';
        else { q('INSERT INTO users (username, password) VALUES (?, ?)', [$u, password_hash($pw, PASSWORD_DEFAULT)]); redirect('/login'); }
    }
    auth_page('Set up your panel', 'Create the administrator account.', $err, 'Create admin');
}
if ($path === '/login') {
    $err = '';
    if ($post) {
        check_csrf();
        $row = q('SELECT * FROM users WHERE username = ?', [trim($_POST['username'] ?? '')])->fetch();
        if ($row && password_verify($_POST['password'] ?? '', $row['password'])) { session_regenerate_id(true); $_SESSION['uid'] = $row['id']; redirect('/'); }
        usleep(400_000); $err = 'Wrong username or password.';
    }
    auth_page('ny0 panel', 'Universal server management', $err, 'Sign in');
}
if ($path === '/logout') { start_session(); session_destroy(); redirect('/login'); }

$user = current_user();
if (!$user) { if (str_starts_with($path, '/api/')) json_out(['error' => 'Unauthorized'], 401); redirect('/login'); }

// ---- API --------------------------------------------------------------------
if (preg_match('#^/api/servers/(\d+)/console$#', $path, $m)) {
    $s = get_server((int)$m[1]) ?? json_out(['error' => 'Not found'], 404);
    $f = console_file($s['id']); $off = max(0, (int)($_GET['offset'] ?? 0)); $size = is_file($f) ? filesize($f) : 0;
    if ($off > $size) $off = 0; // rotated
    if ($off === 0 && $size > 64_000) $off = $size - 64_000;
    $raw = $size ? (string)file_get_contents($f, false, null, $off) : '';
    $lines = array_values(array_filter(array_map(fn($l) => json_decode($l, true), explode("\n", $raw))));
    json_out(['offset' => $size, 'lines' => $lines, 'status' => $s['status'], 'players' => (int)$s['players']]);
}
if ($post && preg_match('#^/api/servers/(\d+)/action$#', $path, $m)) {
    check_csrf();
    $s = get_server((int)$m[1]) ?? json_out(['error' => 'Not found'], 404);
    $a = $_POST['action'] ?? '';
    if (!in_array($a, ['start', 'stop', 'restart', 'kill', 'install', 'command'], true)) json_out(['error' => 'Unknown action'], 400);
    if (in_array($a, ['start', 'install'], true) && $s['status'] !== 'offline' && $s['status'] !== 'error') json_out(['error' => "Server is {$s['status']}"], 409);
    if ($a === 'command') console_line($s['id'], 'cmd', '> ' . ($_POST['cmd'] ?? ''));
    if ($a === 'start') q("UPDATE servers SET status='starting' WHERE id=?", [$s['id']]);
    enqueue($s['id'], $a, ['cmd' => $_POST['cmd'] ?? '']);
    log_activity($s['id'], ucfirst($a) . " requested by {$user['username']}");
    json_out(['ok' => true]);
}

// ---- pages --------------------------------------------------------------------
if ($path === '/servers/new') {
    if ($post) {
        check_csrf();
        $game = $_POST['game'] ?? ''; $g = GAMES[$game] ?? null;
        $name = trim($_POST['name'] ?? '');
        if ($g && $name !== '') {
            $dist = array_key_exists($_POST['distribution'] ?? '', $g['dists'] ?? []) ? $_POST['distribution'] : (array_key_first($g['dists'] ?? []) ?? '');
            q('INSERT INTO servers (name, game, distribution, port, memory_mb, config) VALUES (?, ?, ?, ?, ?, ?)',
              [$name, $game, $dist, (int)($_POST['port'] ?: $g['port']), (int)($_POST['memory'] ?: $g['mem']), json_encode(['eula' => !empty($_POST['eula'])])]);
            $id = (int)db()->lastInsertId();
            enqueue($id, 'install'); q("UPDATE servers SET status='installing' WHERE id=?", [$id]);
            log_activity($id, "Created by {$user['username']}");
            redirect("/servers/$id");
        }
    }
    layout('Create server', fn() => new_server_page());
}
if (preg_match('#^/servers/(\d+)$#', $path, $m)) {
    $s = get_server((int)$m[1]) ?? redirect('/');
    if ($post) {
        check_csrf();
        $cfg = $s['config'];
        $cfg['eula'] = !empty($_POST['eula']); $cfg['motd'] = trim($_POST['motd'] ?? ''); $cfg['password'] = $_POST['password'] ?? ($cfg['password'] ?? ''); $cfg['map'] = trim($_POST['map'] ?? 'de_dust2');
        q('UPDATE servers SET name=?, port=?, memory_mb=?, startup=?, config=? WHERE id=?',
          [trim($_POST['name'] ?: $s['name']), (int)$_POST['port'], (int)$_POST['memory'], trim($_POST['startup'] ?? ''), json_encode($cfg), $s['id']]);
        redirect("/servers/{$s['id']}?saved=1");
    }
    layout($s['name'], fn() => server_page($s));
}
if ($path === '/') layout('Dashboard', fn() => dashboard_page());
http_response_code(404); layout('Not found', fn() => print('<p class="text-[var(--text-2)]">Page not found.</p>'));

// ---- views ----------------------------------------------------------------------
function head_html(string $title): void { ?><!doctype html><html lang="en" data-theme="dark"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?> · NY0 PANEL</title>
<script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4.1.17"></script>
<link rel="stylesheet" href="/assets/app.css"><meta name="csrf" content="<?= h(csrf_token()) ?>"></head><?php }

function auth_page(string $title, string $sub, string $err, string $button): never {
    head_html($title); ?>
<body class="grid min-h-screen place-items-center bg-[var(--bg)] px-4 text-[var(--text)]"><div class="w-full max-w-[400px]">
<div class="mb-8 text-center"><div class="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-[var(--accent)] text-2xl text-white">🎮</div>
<h1 class="text-[1.65rem] font-extrabold tracking-tight"><?= h($title) ?></h1><p class="mt-1 text-[0.85rem] text-[var(--text-2)]"><?= h($sub) ?></p></div>
<form method="post" class="ny0-card space-y-4 p-6"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
<?php if ($err): ?><div class="rounded-lg border border-[var(--border-strong)] px-3 py-2.5 text-[0.78rem] text-[var(--error)]"><?= h($err) ?></div><?php endif ?>
<div><label class="ny0-label">Username</label><input class="ny0-input" name="username" required autocomplete="username"></div>
<div><label class="ny0-label">Password</label><input class="ny0-input" type="password" name="password" required></div>
<button class="ny0-btn ny0-btn-primary w-full justify-center"><?= h($button) ?></button></form></div></body></html><?php exit;
}

function layout(string $title, callable $body): never {
    global $user; head_html($title); ?>
<body class="bg-[var(--bg)] text-[var(--text)]"><div class="flex min-h-screen">
<aside class="hidden w-60 shrink-0 border-r border-[var(--border)] bg-[var(--surface)] md:block"><div class="flex items-center gap-2.5 px-4 pt-4 pb-5">
<div class="flex h-9 w-9 items-center justify-center rounded-xl bg-[var(--accent)] text-white">🎮</div><div class="text-[0.95rem] font-extrabold tracking-tight">ny0 <span class="text-[var(--accent-strong)]">panel</span></div></div>
<nav class="space-y-1 px-2.5"><a href="/" class="block rounded-lg px-3 py-2 text-sm hover:bg-[var(--surface-2)]">Dashboard</a><a href="/servers/new" class="block rounded-lg px-3 py-2 text-sm hover:bg-[var(--surface-2)]">Create server</a></nav></aside>
<main class="flex-1 min-w-0"><header class="flex items-center justify-between border-b border-[var(--border)] px-5 py-3"><h1 class="text-lg font-bold"><?= h($title) ?></h1>
<div class="flex items-center gap-3 text-sm text-[var(--text-2)]"><?= h($user['username']) ?> <a class="ny0-btn ny0-btn-ghost" href="/logout">Sign out</a></div></header>
<div class="p-5"><?php $body() ?></div></main></div><script src="/assets/app.js"></script></body></html><?php exit;
}

function badge(string $status): string {
    $tone = ['online' => 'success', 'starting' => 'warning', 'stopping' => 'warning', 'installing' => 'info', 'error' => 'error'][$status] ?? '';
    return '<span data-status class="ny0-badge ' . ($tone ? "ny0-badge-$tone" : '') . '">' . h($status) . '</span>';
}

function dashboard_page(): void {
    $servers = q('SELECT * FROM servers ORDER BY id DESC')->fetchAll(); ?>
<div class="mb-4 flex justify-between"><p class="text-[var(--text-2)]"><?= count($servers) ?> servers</p><a class="ny0-btn ny0-btn-primary" href="/servers/new">+ Create server</a></div>
<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3"><?php foreach ($servers as $s): ?>
<a href="/servers/<?= $s['id'] ?>" class="ny0-card ny0-card-hover block p-4"><div class="flex items-center justify-between"><div class="font-semibold"><?= GAMES[$s['game']]['icon'] ?? '' ?> <?= h($s['name']) ?></div><?= badge($s['status']) ?></div>
<div class="mt-2 text-xs text-[var(--text-3)]"><?= h(GAMES[$s['game']]['name'] ?? $s['game']) ?> · port <?= (int)$s['port'] ?> · <?= (int)$s['players'] ?> players</div></a>
<?php endforeach ?></div><?php
}

function new_server_page(): void { ?>
<form method="post" class="ny0-card max-w-xl space-y-4 p-6"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
<div><label class="ny0-label">Name</label><input class="ny0-input" name="name" required></div>
<div><label class="ny0-label">Game</label><select class="ny0-input" name="game"><?php foreach (GAMES as $k => $g): ?><option value="<?= $k ?>"><?= h($g['name']) ?></option><?php endforeach ?></select></div>
<div><label class="ny0-label">Minecraft software</label><select class="ny0-input" name="distribution"><option value="paper">Paper</option><option value="vanilla">Vanilla</option></select></div>
<div class="grid grid-cols-2 gap-3"><div><label class="ny0-label">Port (blank = default)</label><input class="ny0-input" name="port" type="number"></div><div><label class="ny0-label">Memory MB</label><input class="ny0-input" name="memory" type="number"></div></div>
<label class="flex gap-2 text-sm text-[var(--text-2)]"><input type="checkbox" name="eula"> Accept the Minecraft EULA (Minecraft only)</label>
<button class="ny0-btn ny0-btn-primary">Create &amp; install</button></form><?php }

function server_page(array $s): void { $c = $s['config']; ?>
<div id="server" data-id="<?= $s['id'] ?>" class="space-y-5">
<div class="flex flex-wrap items-center gap-2"><?= badge($s['status']) ?> <span class="text-sm text-[var(--text-3)]"><?= h(GAMES[$s['game']]['name']) ?> <?= h($s['version']) ?> · port <?= (int)$s['port'] ?> · <span data-players><?= (int)$s['players'] ?></span> players</span>
<span class="flex-1"></span><?php foreach (['start' => 'ny0-btn-primary', 'stop' => 'ny0-btn-danger', 'restart' => 'ny0-btn-secondary', 'kill' => 'ny0-btn-ghost', 'install' => 'ny0-btn-ghost'] as $a => $cls): ?>
<button class="ny0-btn <?= $cls ?>" data-action="<?= $a ?>"><?= ['kill' => 'Force stop', 'install' => 'Reinstall'][$a] ?? ucfirst($a) ?></button><?php endforeach ?></div>
<div class="ny0-console h-[420px] overflow-y-auto rounded-xl p-3 font-mono text-[0.78rem]" data-console></div>
<form data-command class="flex gap-2"><input class="ny0-input font-mono" name="cmd" placeholder="Type a console command…" autocomplete="off"><button class="ny0-btn ny0-btn-secondary">Send</button></form>
<form method="post" class="ny0-card grid gap-4 p-6 sm:grid-cols-2"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
<div class="sm:col-span-2 font-semibold">Settings <?= isset($_GET['saved']) ? '<span class="ny0-badge ny0-badge-success">saved — restart to apply</span>' : '' ?></div>
<div><label class="ny0-label">Name</label><input class="ny0-input" name="name" value="<?= h($s['name']) ?>"></div>
<div><label class="ny0-label">Port</label><input class="ny0-input" type="number" name="port" value="<?= (int)$s['port'] ?>"></div>
<div><label class="ny0-label">Memory MB</label><input class="ny0-input" type="number" name="memory" value="<?= (int)$s['memory_mb'] ?>"></div>
<?php if ($s['game'] === 'minecraft'): ?><div><label class="ny0-label">MOTD</label><input class="ny0-input" name="motd" value="<?= h($c['motd'] ?? '') ?>"></div>
<label class="flex gap-2 text-sm"><input type="checkbox" name="eula" <?= !empty($c['eula']) ? 'checked' : '' ?>> Accept Minecraft EULA</label><?php endif ?>
<?php if ($s['game'] === 'cs2'): ?><div><label class="ny0-label">Map</label><input class="ny0-input" name="map" value="<?= h($c['map'] ?? 'de_dust2') ?>"></div><?php endif ?>
<?php if ($s['game'] === 'valheim'): ?><div><label class="ny0-label">Password (5+ chars)</label><input class="ny0-input" name="password" value="<?= h($c['password'] ?? '') ?>"></div><?php endif ?>
<div class="sm:col-span-2"><label class="ny0-label">Startup command override (runs in a shell — leave empty for the default)</label><input class="ny0-input font-mono" name="startup" value="<?= h($s['startup']) ?>"></div>
<div><button class="ny0-btn ny0-btn-primary">Save</button></div></form></div><?php }
