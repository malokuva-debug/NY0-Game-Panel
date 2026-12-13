<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/games.php';
require __DIR__ . '/../src/system.php';
require __DIR__ . '/../src/icons.php';
require __DIR__ . '/../src/addons.php';
require __DIR__ . '/../src/views.php';
require __DIR__ . '/../src/views_admin.php';
require __DIR__ . '/../src/setup.php';

$path = rtrim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/', '/') ?: '/';
$post = $_SERVER['REQUEST_METHOD'] === 'POST';

// ---- first run ---------------------------------------------------------------
if (!is_installed()) {
    if (str_starts_with($path, '/api/')) json_out(['error' => 'Panel is not set up yet'], 503);
    if (!str_starts_with($path, '/setup')) redirect('/setup');
    handle_setup($path);
}
if (str_starts_with($path, '/setup')) redirect('/login');
apply_timezone();

// ---- auth ----------------------------------------------------------------------
if ($path === '/login') {
    $err = '';
    if ($post) {
        check_csrf();
        $row = q('SELECT * FROM users WHERE username = ?', [trim($_POST['username'] ?? '')])->fetch();
        if ($row && password_verify($_POST['password'] ?? '', $row['password'])) { session_regenerate_id(true); $_SESSION['uid'] = $row['id']; redirect('/'); }
        usleep(400_000); $err = 'Wrong username or password.';
    }
    auth_page(setting('panel_name', 'NY0 Panel'), 'Sign in to manage your game servers', $err, 'Sign in');
}
if ($path === '/logout') { start_session(); session_destroy(); redirect('/login'); }

$user = current_user();
if (!$user) { if (str_starts_with($path, '/api/')) json_out(['error' => 'Unauthorized'], 401); redirect('/login'); }

// ---- API -----------------------------------------------------------------------------
if ($path === '/api/stats') {
    $hs = host_stats(); $st = dashboard_stats();
    json_out(['daemon' => daemon_alive(), 'host' => $hs, 'totals' => $st,
        'servers' => array_map(fn($r) => ['id' => (int)$r['id'], 'status' => $r['status'], 'players' => (int)$r['players']], q('SELECT id, status, players FROM servers')->fetchAll())]);
}
if (preg_match('#^/api/servers/(\d+)/console$#', $path, $m)) {
    $s = get_server((int)$m[1]) ?? json_out(['error' => 'Not found'], 404);
    $f = console_file($s['id']); $off = max(0, (int)($_GET['offset'] ?? 0)); $size = is_file($f) ? filesize($f) : 0;
    if ($off > $size) $off = 0; // rotated
    if ($off === 0 && $size > 64_000) $off = $size - 64_000;
    $raw = $size ? (string)file_get_contents($f, false, null, $off) : '';
    $lines = array_values(array_filter(array_map(fn($l) => json_decode($l, true), explode("\n", $raw))));
    $out = ['offset' => $size, 'lines' => $lines, 'status' => $s['status'], 'players' => (int)$s['players'], 'started' => $s['status'] === 'online' ? utc_ts($s['started_at']) : null, 'daemon' => daemon_alive()];
    if (isset($_GET['stats']) && $s['pid']) $out['rss'] = (int)((group_rss()[(int)$s['pid']] ?? 0) / 1048576);
    json_out($out);
}
if ($post && preg_match('#^/api/servers/(\d+)/action$#', $path, $m)) {
    check_csrf();
    $s = get_server((int)$m[1]) ?? json_out(['error' => 'Not found'], 404);
    $a = $_POST['action'] ?? '';
    if (!in_array($a, ['start', 'stop', 'restart', 'kill', 'install', 'command'], true)) json_out(['error' => 'Unknown action'], 400);
    if ($a === 'install' && !is_admin()) json_out(['error' => 'Administrators only'], 403);
    if (in_array($a, ['start', 'install'], true) && $s['status'] !== 'offline' && $s['status'] !== 'error') json_out(['error' => "Server is {$s['status']}"], 409);
    if ($a === 'command') console_line($s['id'], 'cmd', '> ' . ($_POST['cmd'] ?? ''));
    if ($a === 'start') q("UPDATE servers SET status='starting' WHERE id=?", [$s['id']]);
    if ($a === 'install') q("UPDATE servers SET status='installing' WHERE id=?", [$s['id']]);
    enqueue($s['id'], $a, ['cmd' => $_POST['cmd'] ?? '']);
    if ($a !== 'command') log_activity($s['id'], ucfirst($a === 'kill' ? 'force stop' : $a) . " requested by {$user['username']}");
    json_out(['ok' => true, 'supervisor' => daemon_alive()]);
}

if ($path === '/api/metrics') {
    $sid = (int)($_GET['server'] ?? 0); $range = max(900, min(172800, (int)($_GET['range'] ?? 3600)));
    if ($sid && !get_server($sid)) json_out(['error' => 'Not found'], 404);
    json_out(['rows' => metrics_series($sid, $range), 'mem_total' => host_mem_total(), 'cores' => host_stats(false)['cores'] ?? 1, 'range' => $range, 'daemon' => daemon_alive()]);
}
if (preg_match('#^/api/servers/(\d+)/map$#', $path, $m) && $post) {
    check_csrf(); $s = get_server((int)$m[1]) ?? json_out(['error' => 'Not found'], 404);
    $g = GAMES[$s['game']] ?? []; $mo = map_options($s) ?? json_out(['error' => 'This game has no map to pick'], 400);
    $map = (string)($_POST['map'] ?? $mo['map']); $mode = (string)($_POST['mode'] ?? $mo['mode']);
    if ($mo['maps'] && !isset($mo['maps'][$map])) json_out(['error' => 'Unknown map'], 400);
    if ($mo['modes'] && !isset($mo['modes'][$mode])) json_out(['error' => 'Unknown mode'], 400);
    $cfg = $s['config']; if ($mo['maps']) $cfg['map'] = $map; if ($mo['modes']) $cfg['mode'] = $mode; if ($mo['seed']) $cfg['seed'] = (int)($_POST['seed'] ?? 0);
    q('UPDATE servers SET config=? WHERE id=?', [json_encode($cfg), $s['id']]);
    $live = false;
    if ($s['status'] === 'online' && !empty($g['live'])) { foreach (map_live_commands($s, $map, $mode) as $cmd) { console_line($s['id'], 'cmd', "> $cmd"); enqueue($s['id'], 'command', ['cmd' => $cmd]); $live = true; } }
    log_activity($s['id'], 'Map set to ' . ($mo['maps'][$map] ?? $map) . ($mo['modes'] ? ' / ' . $mo['modes'][$mode] : '') . ($live ? '' : ' (applies at next start)') . " by {$user['username']}");
    json_out(['ok' => true, 'live' => $live, 'supervisor' => daemon_alive()]);
}
if (preg_match('#^/api/servers/(\d+)/reload$#', $path, $m) && $post) {
    check_csrf(); $s = get_server((int)$m[1]) ?? json_out(['error' => 'Not found'], 404);
    if ($s['status'] !== 'online') json_out(['error' => 'The server must be running to reload plugins.'], 409);
    $cmds = reload_commands($s); if (!$cmds) json_out(['error' => reload_hint($s)], 400);
    foreach ($cmds as $cmd) { console_line($s['id'], 'cmd', "> $cmd"); enqueue($s['id'], 'command', ['cmd' => $cmd]); }
    log_activity($s['id'], "Plugins reloaded by {$user['username']}");
    json_out(['ok' => true, 'commands' => count($cmds), 'supervisor' => daemon_alive()]);
}
if (preg_match('#^/api/servers/(\d+)/addons(?:/(\w+))?$#', $path, $m)) {
    require_admin_api(); $s = get_server((int)$m[1]) ?? json_out(['error' => 'Not found'], 404); $sub = $m[2] ?? '';
    $prof = addon_profile($s) ?? json_out(['error' => 'No add-ons for this server'], 400);
    if ($sub === '' && !$post) json_out(['installed' => addon_list($s), 'frameworks' => array_map(fn($f) => $f['installed'], $prof['frameworks'] ?? []), 'status' => addon_status($s['id'])]);
    if ($sub === 'status') json_out(['status' => addon_status($s['id']), 'installed' => addon_list($s)]);
    if ($sub === 'search') { try { json_out(['results' => addon_search($s, trim((string)($_GET['q'] ?? '')))]); } catch (Throwable $e) { json_out(['error' => 'Could not reach the add-on catalog: ' . $e->getMessage()], 502); } }
    if ($sub === 'install' && $post) {
        check_csrf(); $op = (string)($_POST['op'] ?? ''); $job = ['op' => $op];
        if ($op === 'framework') { $job['id'] = (string)($_POST['id'] ?? ''); if (!isset($prof['frameworks'][$job['id']])) json_out(['error' => 'Unknown framework'], 400); }
        elseif ($op === 'modrinth' || $op === 'umod') { $job['id'] = (string)($_POST['id'] ?? ''); $job['url'] = (string)($_POST['url'] ?? ''); }
        elseif ($op === 'url') { $job['url'] = trim((string)($_POST['url'] ?? '')); $job['dest'] = (string)($_POST['dest'] ?? ''); $job['extract'] = !empty($_POST['extract']);
            if ($job['dest'] !== '' && addon_safe_rel($job['dest']) === null) json_out(['error' => 'That folder name is not allowed.'], 400);
            try { addon_http_ok($job['url']); } catch (Throwable $e) { json_out(['error' => $e->getMessage()], 400); } }
        else json_out(['error' => 'Unknown action'], 400);
        try { addon_start($s, $job); } catch (Throwable $e) { json_out(['error' => $e->getMessage()], 409); }
        json_out(['ok' => true]);
    }
    if ($sub === 'remove' && $post) {
        check_csrf(); try { addon_remove($s, (string)($_POST['file'] ?? '')); } catch (Throwable $e) { json_out(['error' => $e->getMessage()], 400); }
        log_activity($s['id'], 'Removed ' . addon_safe_name((string)$_POST['file']) . " by {$user['username']}"); json_out(['ok' => true]);
    }
    json_out(['error' => 'Not found'], 404);
}
if (str_starts_with($path, '/api/')) json_out(['error' => 'Not found'], 404);

// ---- pages -----------------------------------------------------------------------------
if (preg_match('#^/game-icon/([a-z0-9]+)$#', $path, $m)) {
    $id = $m[1]; if (!isset(GAMES[$id])) { http_response_code(404); exit; }
    header('Cache-Control: private, max-age=86400'); header('X-Content-Type-Options: nosniff');
    if ($f = game_icon_upload($id)) { header('Content-Type: ' . ['png' => 'image/png', 'webp' => 'image/webp', 'jpg' => 'image/jpeg'][pathinfo($f, PATHINFO_EXTENSION)]); readfile($f); exit; }
    header('Content-Type: image/svg+xml'); echo game_icon_svg($id); exit;
}
if ($path === '/performance') layout('Performance', fn() => performance_page(), 'performance');
if ($path === '/servers/new') {
    require_admin();
    $err = '';
    if ($post) {
        check_csrf();
        $game = $_POST['game'] ?? ''; $g = game_available($game) ? GAMES[$game] : null; $name = trim($_POST['name'] ?? '');
        $ip = trim($_POST['ip'] ?? ''); $port = (int)($_POST['port'] ?? 0) ?: ($g ? next_free_port($g['port'], $ip) : 0);
        $cfg = $g ? collect_config($game, $_POST) : []; $startup = $g && !empty($g['needs_startup']) ? trim((string)($_POST["startup_$game"] ?? '')) : '';
        if (!$g) $err = 'Pick a game.';
        elseif ($name === '') $err = 'Give the server a name.';
        elseif ($port < 1 || $port > 65535) $err = 'Port must be between 1 and 65535.';
        elseif ($ip !== '' && !q('SELECT 1 FROM ips WHERE address = ?', [$ip])->fetch()) $err = 'That IP address is not configured on this node.';
        elseif ($c = port_conflict($port, $ip)) $err = "Port $port is already used by \"{$c['name']}\" on that address.";
        elseif ($game === 'minecraft' && empty($cfg['eula'])) $err = 'Accept the Minecraft EULA to create a Minecraft server.';
        elseif ($e = create_check($game, $cfg)) $err = $e;
        else {
            $dist = $game === 'minecraft' ? (isset(MC_DISTS[$_POST['distribution'] ?? '']) ? $_POST['distribution'] : 'paper') : '';
            q('INSERT INTO servers (name, game, distribution, version, ip, port, memory_mb, config, startup, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
              [mb_substr($name, 0, 100), $game, $dist, 'latest', $ip, $port, 0, json_encode($cfg), $startup, now_utc()]);
            $id = (int)db()->lastInsertId();
            enqueue($id, 'install'); q("UPDATE servers SET status='installing' WHERE id=?", [$id]);
            log_activity($id, "Created by {$user['username']}");
            redirect("/servers/$id");
        }
    }
    layout('Create server', fn() => new_server_page($_POST, $err), 'new');
}
if ($path === '/servers') layout('Servers', fn() => servers_page(), 'servers');
if (preg_match('#^/servers/(\d+)$#', $path, $m)) {
    $s = get_server((int)$m[1]) ?? redirect('/servers');
    if ($post) {
        require_admin(); check_csrf();
        if (($_POST['do'] ?? '') === 'delete') {
            if (in_array($s['status'], ['online', 'starting', 'stopping', 'installing'], true)) { flash('error', 'Stop the server before deleting it.'); redirect("/servers/{$s['id']}"); }
            q('DELETE FROM jobs WHERE server_id = ?', [$s['id']]); q('DELETE FROM servers WHERE id = ?', [$s['id']]);
            q('UPDATE activity SET server_id = NULL WHERE server_id = ?', [$s['id']]);
            rrmdir(NY0_DATA . '/servers/' . (int)$s['id']); foreach (['', '.1'] as $x) @unlink(console_file($s['id']) . $x);
            log_activity(null, "Server \"{$s['name']}\" deleted by {$user['username']}");
            flash('success', "Deleted {$s['name']}."); redirect('/servers');
        }
        $name = trim($_POST['name'] ?? ''); $port = (int)($_POST['port'] ?? 0); $ip = trim($_POST['ip'] ?? '');
        $cfg = collect_config($s['game'], $_POST, $s['config']);
        $err = $name === '' ? 'The name cannot be empty.' : (($port < 1 || $port > 65535) ? 'Port must be between 1 and 65535.'
              : (($ip !== '' && $ip !== $s['ip'] && !q('SELECT 1 FROM ips WHERE address = ?', [$ip])->fetch()) ? 'That IP address is not configured on this node.'
              : (($c = port_conflict($port, $ip, $s['id'])) ? "Port $port is already used by \"{$c['name']}\" on that address." : (create_check($s['game'], $cfg) ?? ''))));
        if ($err) { flash('error', $err); redirect("/servers/{$s['id']}#settings"); }
        q('UPDATE servers SET name=?, ip=?, port=?, startup=?, config=? WHERE id=?', [mb_substr($name, 0, 100), $ip, $port, trim($_POST['startup'] ?? ''), json_encode($cfg), $s['id']]);
        redirect("/servers/{$s['id']}?saved=1#settings");
    }
    layout($s['name'], fn() => server_page($s), 'servers');
}
if ($path === '/activity') layout('Activity', fn() => activity_page(), 'activity');
if ($path === '/account') { if ($post) handle_account_post(); layout('My account', fn() => account_page(), 'account'); }
if ($path === '/users') { require_admin(); if ($post) handle_users_post(); layout('Users', fn() => users_page(), 'users'); }
if ($path === '/settings') { require_admin(); if ($post) handle_settings_post(); layout('Settings', fn() => settings_page(), 'settings'); }
if ($path === '/') layout('Dashboard', fn() => dashboard_page(), 'dashboard');
http_response_code(404); layout('Not found', fn() => print('<div class="empty"><b>Page not found</b><p class="muted">That page doesn\'t exist.</p><a class="btn btn-primary" href="/">Back to the dashboard</a></div>'));
