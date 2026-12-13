<?php
declare(strict_types=1);
// Page rendering. No CSS framework and no CDN: everything the panel needs is in /assets/app.css.

function redirect(string $to): never { header("Location: $to"); exit; }
function json_out(array $d, int $code = 200): never { http_response_code($code); header('Content-Type: application/json'); echo json_encode($d); exit; }
function is_admin(): bool { global $user; return ($user['role'] ?? '') === 'admin'; }
function require_admin(): void {
    if (is_admin()) return;
    http_response_code(403);
    layout('Forbidden', fn() => print('<div class="alert alert-error">This page needs an administrator account.</div>'));
}

function head_html(string $title, string $bodyClass = ''): void { ?><!doctype html><html lang="en" data-theme="dark"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?> · <?= h(is_installed() ? setting('panel_name', 'NY0 Panel') : 'NY0 Panel') ?></title>
<script>try{var t=localStorage.getItem('ny0theme');if(t)document.documentElement.dataset.theme=t}catch(e){}</script>
<link rel="stylesheet" href="/assets/app.css?v=<?= (int)@filemtime(__DIR__ . '/../public/assets/app.css') ?>"><link rel="icon" href="/assets/logo.svg" type="image/svg+xml"><meta name="theme-color" content="#7c3aed"><meta name="csrf" content="<?= h(csrf_token()) ?>"></head><body class="<?= h($bodyClass) ?>"><?php }

function foot_html(array $scripts = ['perf.js', 'app.js']): void {
    foreach ($scripts as $s) echo '<script src="/assets/' . h($s) . '?v=' . (int)@filemtime(__DIR__ . '/../public/assets/' . $s) . '"></script>';
    echo '</body></html>';
}

function auth_page(string $title, string $sub, string $err, string $button): never {
    head_html($title, 'auth-body'); ?>
<div class="auth-wrap"><div class="auth-head"><img class="auth-logo" src="/assets/logo.svg" alt="" width="64" height="64">
<h1><?= h($title) ?></h1><p class="muted"><?= h($sub) ?></p></div>
<form method="post" class="card pad stack"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
<?php if ($err): ?><div class="alert alert-error"><?= h($err) ?></div><?php endif ?>
<div><label class="label">Username</label><input class="input" name="username" required autocomplete="username" autofocus></div>
<div><label class="label">Password</label><input class="input" type="password" name="password" required autocomplete="current-password"></div>
<button class="btn btn-primary btn-block"><?= h($button) ?></button></form></div><?php foot_html([]); exit;
}

function layout(string $title, callable $body, string $nav = 'dashboard'): never {
    global $user;
    head_html($title);
    $items = [['dashboard', '/', 'Dashboard', 'dashboard', false], ['servers', '/servers', 'Servers', 'server', false], ['performance', '/performance', 'Performance', 'chart', false], ['new', '/servers/new', 'Create server', 'plus', true],
              ['activity', '/activity', 'Activity', 'activity', false], ['users', '/users', 'Users', 'users', true], ['settings', '/settings', 'Settings', 'settings', true]];
    ?>
<div class="app"><div class="scrim" data-nav-close></div>
<aside class="side" id="side">
  <a href="/" class="brand"><img class="brand-logo" src="/assets/logo.svg" alt="" width="34" height="34"><span><?= h(setting('panel_name', 'NY0 Panel')) ?></span></a>
  <nav class="nav"><?php foreach ($items as [$k, $href, $label, $ic, $adm]): if ($adm && !is_admin()) continue; ?>
    <a href="<?= $href ?>" class="<?= $nav === $k ? 'active' : '' ?>"><?= icon($ic) ?><span><?= h($label) ?></span></a><?php endforeach ?></nav>
  <div class="side-foot">
    <a href="/account" class="who"><span class="avatar"><?= h(strtoupper(substr($user['username'], 0, 1))) ?></span><span><b><?= h($user['username']) ?></b><small><?= h($user['role']) ?></small></span></a>
    <a class="btn btn-ghost btn-sm" href="/logout" title="Sign out"><?= icon('logout', 16) ?></a>
  </div>
</aside>
<main class="main">
  <header class="top"><button class="btn btn-ghost btn-icon nav-toggle" data-nav-open aria-label="Menu"><?= icon('menu') ?></button>
    <h1><?= h($title) ?></h1><span class="grow"></span>
    <span class="sup <?= daemon_alive() ? 'ok' : 'bad' ?>" data-sup title="<?= daemon_alive() ? 'Supervisor running' : 'Supervisor not running' ?>"><i></i><span class="hide-sm"><?= daemon_alive() ? 'Supervisor online' : 'Supervisor offline' ?></span></span>
    <button class="btn btn-ghost btn-icon" data-theme-toggle aria-label="Toggle theme"><?= icon('moon') ?></button></header>
  <div class="content"><?php foreach (take_flashes() as [$t, $m]): ?><div class="alert alert-<?= h($t) ?>"><?= h($m) ?></div><?php endforeach ?>
  <?php $body() ?></div>
</main></div><?php foot_html(); exit;
}

function badge(string $status): string {
    $tone = ['online' => 'success', 'starting' => 'warning', 'stopping' => 'warning', 'installing' => 'info', 'error' => 'error'][$status] ?? '';
    return '<span data-status class="badge ' . ($tone ? "badge-$tone" : '') . '">' . h($status) . '</span>';
}
function stat_tile(string $label, string $value, string $sub, string $ic, string $live = ''): string {
    return '<div class="card stat"><div class="stat-ic">' . icon($ic, 20) . '</div><div><div class="muted xs">' . h($label) . '</div><div class="stat-v" ' . ($live ? 'data-live="' . $live . '"' : '') . '>' . $value . '</div><div class="muted xs" ' . ($live ? 'data-live="' . $live . '-sub"' : '') . '>' . $sub . '</div></div></div>';
}
function meter(string $label, ?float $pct, string $detail, string $key): string {
    $p = $pct === null ? 0 : max(0, min(100, $pct)); $tone = $p > 90 ? 'bad' : ($p > 75 ? 'warn' : '');
    return '<div class="meter" data-meter="' . $key . '"><div class="meter-top"><span>' . h($label) . '</span><span class="muted xs" data-meter-detail>' . h($detail) . '</span></div><div class="bar"><i class="' . $tone . '" style="width:' . $p . '%"></i></div></div>';
}
function server_address(array $s): string { return h(connect_host($s) . ':' . $s['port']); }

// ---- dashboard ------------------------------------------------------------------
function server_row(array $s): string {
    $busy = in_array($s['status'], ['online', 'starting'], true);
    ob_start(); ?>
<div class="srv" data-sid="<?= (int)$s['id'] ?>" data-status-value="<?= h($s['status']) ?>">
  <a class="srv-main" href="/servers/<?= (int)$s['id'] ?>"><span class="srv-ico"><?= game_img($s['game']) ?></span>
    <span class="srv-txt"><b><?= h($s['name']) ?></b><small class="muted"><?= h(game_label($s['game'])) ?> · <?= server_address($s) ?></small></span></a>
  <span class="srv-meta muted xs hide-sm"><span data-players><?= (int)$s['players'] ?></span> online</span>
  <?= badge($s['status']) ?>
  <button class="btn btn-sm <?= $busy ? 'btn-danger' : 'btn-success' ?>" data-quick="<?= $busy ? 'stop' : 'start' ?>" <?= in_array($s['status'], ['installing', 'stopping'], true) ? 'disabled' : '' ?>><?= icon($busy ? 'stop' : 'play', 14) ?><span class="hide-sm"><?= $busy ? 'Stop' : 'Start' ?></span></button>
</div><?php return (string)ob_get_clean();
}

function dashboard_stats(): array {
    $r = q("SELECT COUNT(*) AS total, SUM(CASE WHEN status IN ('online','starting') THEN 1 ELSE 0 END) AS up, COALESCE(SUM(players),0) AS players FROM servers")->fetch();
    $rss = 0; $use = group_rss();
    foreach (q("SELECT pid FROM servers WHERE status = 'online' AND pid IS NOT NULL")->fetchAll() as $x) $rss += $use[(int)$x['pid']] ?? 0;
    return ['total' => (int)$r['total'], 'up' => (int)$r['up'], 'players' => (int)$r['players'], 'rss' => $rss];
}

function dashboard_page(): void {
    $servers = q('SELECT * FROM servers ORDER BY id DESC LIMIT 12')->fetchAll(); $st = dashboard_stats(); $hs = host_stats();
    $memPct = $hs['mem_total'] ? 100 * $hs['mem_used'] / $hs['mem_total'] : null; $diskPct = $hs['disk_total'] ? 100 * $hs['disk_used'] / $hs['disk_total'] : null;
    $act = q('SELECT a.text, a.created_at, s.name FROM activity a LEFT JOIN servers s ON s.id = a.server_id ORDER BY a.id DESC LIMIT 8')->fetchAll();
    $ips = panel_ips();
    if (isset($_GET['welcome'])): ?><div class="alert alert-success"><?= icon('check', 16) ?> Setup complete. Your panel is ready. Create your first server to get started.</div><?php endif;
    if (!daemon_alive()): ?><div class="alert alert-warning" data-sup-warning><?= icon('warn', 16) ?> <span>The supervisor (<code>ny0d</code>) isn't running, so servers can't start or stop.
      Linux: <code>systemctl restart ny0d</code>. Windows: <code>Restart-Service NY0Daemon</code></span></div><?php endif ?>
<div class="stats">
  <?= stat_tile('Servers', (string)$st['total'], $st['up'] . ' running', 'server', 'servers') ?>
  <?= stat_tile('Players online', (string)$st['players'], 'across all servers', 'users', 'players') ?>
  <?= stat_tile('CPU', $hs['cpu'] === null ? '—' : $hs['cpu'] . '%', $hs['cores'] . ' core' . ($hs['cores'] > 1 ? 's' : ''), 'cpu', 'cpu') ?>
  <?= stat_tile('Memory', $hs['mem_total'] ? round($memPct) . '%' : '—', $hs['mem_total'] ? fmt_bytes($hs['mem_used']) . ' of ' . fmt_bytes($hs['mem_total']) : 'unavailable', 'ram', 'mem') ?>
</div>
<div class="cols">
  <div class="stack-lg">
    <section class="card"><div class="card-head"><h2>Servers</h2><span class="grow"></span><a class="btn btn-ghost btn-sm" href="/servers">View all <?= icon('arrow', 14) ?></a>
      <?php if (is_admin()): ?><a class="btn btn-primary btn-sm" href="/servers/new"><?= icon('plus', 14) ?> Create server</a><?php endif ?></div>
      <?php if (!$servers): ?><div class="empty"><div class="empty-ic"><?= icon('server', 28) ?></div><b>No servers yet</b><p class="muted">Pick a game from the catalog, or run any Steam dedicated server by App ID.</p>
        <?php if (is_admin()): ?><a class="btn btn-primary" href="/servers/new"><?= icon('plus', 14) ?> Create your first server</a><?php endif ?></div>
      <?php else: ?><div class="srv-list" data-server-list><?php foreach ($servers as $s) echo server_row($s); ?></div><?php endif ?></section>
    <section class="card"><div class="card-head"><h2>Recent activity</h2><span class="grow"></span><a class="btn btn-ghost btn-sm" href="/activity">All activity <?= icon('arrow', 14) ?></a></div>
      <?php if (!$act): ?><p class="muted pad">Nothing has happened yet.</p><?php else: ?><ul class="feed"><?php foreach ($act as $a): ?>
        <li><span class="feed-dot"></span><span><?= $a['name'] ? '<b>' . h($a['name']) . '</b> · ' : '' ?><?= h($a['text']) ?></span><span class="muted xs"><?= h(ago($a['created_at'])) ?></span></li><?php endforeach ?></ul><?php endif ?></section>
  </div>
  <div class="stack-lg">
    <section class="card"><div class="card-head"><h2>Host resources</h2></div><div class="pad stack">
      <?= meter('CPU', $hs['cpu'], $hs['cpu'] === null ? 'n/a' : $hs['cpu'] . '%' . ($hs['load'] ? ' · load ' . $hs['load'][0] : ''), 'cpu') ?>
      <?= meter('Memory', $memPct, $hs['mem_total'] ? fmt_bytes($hs['mem_used']) . ' / ' . fmt_bytes($hs['mem_total']) : 'n/a', 'mem') ?>
      <?= meter('Disk (panel data)', $diskPct, $hs['disk_total'] ? fmt_bytes($hs['disk_used']) . ' / ' . fmt_bytes($hs['disk_total']) : 'n/a', 'disk') ?>
      <?= meter('Used by game servers', $hs['mem_total'] ? 100 * $st['rss'] / $hs['mem_total'] : null, fmt_bytes($st['rss']) . ($hs['mem_total'] ? ' of ' . fmt_bytes($hs['mem_total']) : ''), 'alloc') ?>
    </div></section>
    <section class="card"><div class="card-head"><h2><?= h(setting('node_name', 'This node')) ?></h2><span class="grow"></span><?php if (is_admin()): ?><a class="btn btn-ghost btn-sm" href="/settings#ips">Manage</a><?php endif ?></div>
      <dl class="kv"><dt>Hostname</dt><dd><?= h(setting('hostname') ?: '—') ?></dd>
        <dt>IP addresses</dt><dd><?php foreach ($ips as $ip): ?><span class="chip"><?= h($ip['address']) ?><?= $ip['is_primary'] ? ' <em>primary</em>' : '' ?></span> <?php endforeach ?></dd>
        <dt>System</dt><dd><?= h($hs['os']) ?> · PHP <?= h(PHP_VERSION) ?></dd><dt>Database</dt><dd><?= is_mysql() ? 'MySQL / MariaDB' : 'SQLite' ?></dd>
        <dt>Host uptime</dt><dd><?= $hs['uptime'] ? h(fmt_duration($hs['uptime'])) : '—' ?></dd></dl></section>
  </div>
</div><?php
}

// ---- servers --------------------------------------------------------------------------
function servers_page(): void {
    $servers = q('SELECT * FROM servers ORDER BY name')->fetchAll(); ?>
<div class="toolbar"><input class="input" placeholder="Search servers…" data-filter-text><select class="input" data-filter-status style="max-width:170px"><option value="">All statuses</option>
  <?php foreach (['online', 'offline', 'starting', 'stopping', 'installing', 'error'] as $x) echo "<option>$x</option>"; ?></select><span class="grow"></span>
  <?php if (is_admin()): ?><a class="btn btn-primary" href="/servers/new"><?= icon('plus', 14) ?> Create server</a><?php endif ?></div>
<section class="card"><?php if (!$servers): ?><div class="empty"><div class="empty-ic"><?= icon('server', 28) ?></div><b>No servers yet</b></div>
<?php else: ?><div class="srv-list" data-server-list><?php foreach ($servers as $s) echo server_row($s); ?></div><p class="muted pad hidden" data-no-match>No servers match your filter.</p><?php endif ?></section><?php
}

function new_server_page(array $old = [], string $err = ''): void {
    $ips = panel_ips(); $cats = games_by_category(); $ports = [];
    foreach ($cats as $list) foreach ($list as $k => $g) $ports[$k] = next_free_port($g['port'], '');
    $sel = isset($old['game']) && game_available($old['game']) ? $old['game'] : 'minecraft'; ?>
<form method="post" class="stack-lg" data-create data-ports='<?= h(json_encode($ports)) ?>'><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
<?php if ($err): ?><div class="alert alert-error"><?= h($err) ?></div><?php endif ?>
<section class="card"><div class="card-head"><h2>1. Choose a game</h2><span class="grow"></span><input class="input input-sm" type="search" placeholder="Filter games" data-game-filter style="width:180px"></div>
  <div class="pad stack"><?php foreach ($cats as $cat => $list): ?><div data-cat><h3 class="cat-title"><?= h($cat) ?></h3><div class="gtiles">
    <?php foreach ($list as $k => $g): ?><label class="gtile" data-gname="<?= h(strtolower($g['name'] . ' ' . $g['blurb'])) ?>"><input type="radio" name="game" value="<?= h($k) ?>" <?= $sel === $k ? 'checked' : '' ?>>
      <span class="gtile-body"><?= game_img($k, 44) ?><span><b><?= h($g['name']) ?></b><small><?= h($g['blurb']) ?></small></span></span></label><?php endforeach ?></div></div><?php endforeach ?>
    <p class="muted sm hidden" data-no-game>No game matches that.</p></div></section>
<section class="card"><div class="card-head"><h2>2. Details</h2></div><div class="pad stack form-narrow">
  <div><label class="label">Server name</label><input class="input" name="name" required maxlength="100" value="<?= h($old['name'] ?? '') ?>" placeholder="My survival world"></div>
  <div class="grid-2"><div><label class="label">IP address</label><select class="input" name="ip"><option value="">All interfaces (0.0.0.0)</option><?php foreach ($ips as $ip): ?><option value="<?= h($ip['address']) ?>" <?= ($old['ip'] ?? '') === $ip['address'] ? 'selected' : '' ?>><?= h($ip['address'] . ($ip['label'] ? ' - ' . $ip['label'] : '') . ($ip['is_primary'] ? ' (primary)' : '')) ?></option><?php endforeach ?></select></div>
    <div><label class="label">Port</label><input class="input" name="port" type="number" min="1" max="65535" data-port value="<?= h($old['port'] ?? '') ?>" placeholder="auto"></div></div>
  <p class="hint">Memory and player slots are handled automatically. Change the address any time later from the server's settings.</p>
  <?php foreach (GAMES as $k => $g): if (!game_available($k)) continue; $fields = array_values(array_filter(game_fields($k), fn($f) => empty($f['auto']))); $mc = $k === 'minecraft'; if (!$fields && !$mc && empty($g['needs_startup'])) continue; ?>
  <div class="stack <?= $sel === $k ? '' : 'hidden' ?>" data-for="<?= h($k) ?>">
    <?php if ($mc): ?><div><label class="label">Server software</label><select class="input" name="distribution"><?php $dd = $old['distribution'] ?? setting('default_dist', 'paper'); foreach (MC_DISTS as $dk => $dl) echo '<option value="' . $dk . '"' . ($dd === $dk ? ' selected' : '') . '>' . h($dl) . '</option>'; ?></select>
      <p class="hint">Paper and Purpur run Bukkit plugins, Fabric runs mods, Vanilla runs neither.</p></div><?php endif ?>
    <?php foreach ($fields as $f) echo field_html($f, $old["f_{$f['key']}"] ?? '', $sel !== $k); ?>
    <?php if (!empty($g['needs_startup'])): ?><div><label class="label">Startup command</label><input class="input mono" name="startup_<?= h($k) ?>" value="<?= h($old["startup_$k"] ?? '') ?>" placeholder="./my-server --port $NY0_SERVER_PORT" <?= $sel !== $k ? 'disabled' : '' ?>><p class="hint">Runs in the server's folder. <code>$NY0_SERVER_IP</code> and <code>$NY0_SERVER_PORT</code> are available.</p></div><?php endif ?>
    <?php if ($mc): ?><label class="check"><input type="checkbox" name="eula" <?= !empty($old['eula']) ? 'checked' : '' ?> <?= $sel !== $k ? 'disabled' : '' ?>> <span>I accept the <a href="https://aka.ms/MinecraftEULA" target="_blank" rel="noopener">Minecraft EULA</a></span></label><?php endif ?>
  </div><?php endforeach ?>
  <div class="row"><button class="btn btn-primary"><?= icon('plus', 14) ?> Create &amp; install</button><a class="btn btn-ghost" href="/servers">Cancel</a></div></div></section>
</form><?php
}

/** One catalog field as a form control. $prefix keeps names apart from the fixed fields. */
function field_html(array $f, $value, bool $disabled = false): string {
    $n = 'f_' . $f['key']; $t = ($f['type'] ?? 'text') === 'number' ? 'number' : 'text';
    return '<div><label class="label">' . h($f['label']) . (empty($f['required']) ? ' <span class="muted">(optional)</span>' : '') . '</label><input class="input" type="' . $t . '" name="' . h($n) . '" value="' . h((string)$value) . '"'
        . (!empty($f['required']) ? ' required' : '') . (!empty($f['min']) && $t === 'text' ? ' minlength="' . (int)$f['min'] . '"' : '') . ($disabled ? ' disabled' : '') . ' autocomplete="off">'
        . (!empty($f['help']) ? '<p class="hint">' . h($f['help']) . '</p>' : '') . '</div>';
}

/** Read the catalog fields for $game out of a POST, keeping old values and generating "auto" ones. */
function collect_config(string $game, array $post, array $old = []): array {
    $c = $old;
    foreach (game_fields($game) as $f) {
        $k = $f['key']; $v = trim((string)($post["f_$k"] ?? ''));
        if (!empty($f['auto']) && $v === '') $v = (string)($old[$k] ?? '') ?: bin2hex(random_bytes(6));
        $c[$k] = mb_substr($v, 0, 200);
    }
    if ($game === 'minecraft') $c['eula'] = !empty($post['eula']);
    return $c;
}

function perf_range_buttons(string $active = '3600'): string {
    $o = ''; foreach (['3600' => '1h', '21600' => '6h', '86400' => '24h', '172800' => '48h'] as $v => $l) $o .= '<button type="button" class="seg-btn' . ($v === $active ? ' on' : '') . '" data-range="' . $v . '">' . $l . '</button>';
    return '<div class="seg">' . $o . '</div>';
}

function performance_page(): void {
    $servers = q('SELECT id, name, game FROM servers ORDER BY name')->fetchAll(); $sel = (int)($_GET['server'] ?? 0); ?>
<div class="toolbar"><select class="input" data-perf-target style="max-width:280px"><option value="0">This machine</option>
  <?php foreach ($servers as $s): ?><option value="<?= (int)$s['id'] ?>" <?= $sel === (int)$s['id'] ? 'selected' : '' ?>><?= h($s['name'] . ' - ' . game_label($s['game'])) ?></option><?php endforeach ?></select>
  <span class="grow"></span><?= perf_range_buttons() ?></div>
<div class="perf" data-perf data-server="<?= $sel ?>"></div>
<?php if (!daemon_alive()): ?><div class="alert alert-warning"><?= icon('warn', 16) ?> <span>The supervisor isn't running, so no new samples are being recorded.</span></div><?php endif;
}

function server_page(array $s): void {
    $c = $s['config']; $ips = panel_ips(); $admin = is_admin(); $g = GAMES[$s['game']] ?? [];
    $mo = map_options($s); $prof = addon_profile($s); $canReload = !empty($g['reload']) && $prof && ($prof['kind'] ?? '') !== 'none';
    $started = utc_ts($s['started_at'] ?? null); $sid = (int)$s['id'];
    $tabs = ['console' => ['Console', 'terminal']] + ($admin ? ['addons' => ['Add-ons', 'puzzle']] : []) + ['performance' => ['Performance', 'chart']] + ($admin ? ['settings' => ['Settings', 'settings']] : []); ?>
<div id="server" data-id="<?= $sid ?>" data-started="<?= $started && $s['status'] === 'online' ? $started : '' ?>" data-game="<?= h($s['game']) ?>" class="stack-lg">
<div class="srv-head card pad"><span class="srv-ico lg"><?= game_img($s['game'], 52) ?></span>
  <div class="grow"><div class="row"><h2><?= h($s['name']) ?></h2><?= badge($s['status']) ?></div>
    <div class="muted sm"><?= h(game_label($s['game'])) ?><?= $s['distribution'] ? ' - ' . h(ucfirst($s['distribution'])) : '' ?><?= in_array($s['version'], ['', 'latest'], true) ? '' : ' - ' . h($s['version']) ?></div></div>
  <div class="row wrap"><?php foreach (['start' => ['btn-success', 'play', 'Start'], 'restart' => ['btn-secondary', 'refresh', 'Restart'], 'stop' => ['btn-danger', 'stop', 'Stop'], 'kill' => ['btn-ghost', 'x', 'Force stop']] as $a => [$cls, $ic, $l]): ?>
    <button class="btn <?= $cls ?>" data-action="<?= $a ?>"><?= icon($ic, 14) ?> <?= $l ?></button><?php endforeach ?></div></div>
<div class="stats">
  <div class="card stat"><div class="stat-ic"><?= icon('globe', 20) ?></div><div><div class="muted xs">Connect</div><div class="stat-v sm-v mono"><?= server_address($s) ?></div><button class="link xs" data-copy="<?= h(connect_host($s) . ':' . $s['port']) ?>"><?= icon('copy', 12) ?> Copy address</button></div></div>
  <div class="card stat"><div class="stat-ic"><?= icon('users', 20) ?></div><div><div class="muted xs">Players</div><div class="stat-v" data-players><?= (int)$s['players'] ?></div></div></div>
  <div class="card stat"><div class="stat-ic"><?= icon('ram', 20) ?></div><div><div class="muted xs">Memory in use</div><div class="stat-v sm-v" data-rss>-</div></div></div>
  <div class="card stat"><div class="stat-ic"><?= icon('activity', 20) ?></div><div><div class="muted xs">Uptime</div><div class="stat-v sm-v" data-uptime>-</div></div></div>
</div>
<?php if ($mo || $canReload): ?><div class="quickbar card pad"><span class="muted sm grow">Live controls - no restart needed</span>
  <?php if ($mo): $ml = $mo['maps'][$mo['map']] ?? $mo['map']; ?><button class="btn btn-secondary" data-open-map><?= icon('map', 14) ?> Change map<?= $ml !== '' ? ' <span class="muted">(' . h($ml) . ')</span>' : '' ?></button><?php endif ?>
  <?php if ($canReload): ?><button class="btn btn-secondary" data-reload><?= icon('refresh', 14) ?> Reload plugins</button><?php endif ?></div><?php endif ?>

<div class="tabs" role="tablist"><?php foreach ($tabs as $k => [$l, $ic]): ?><button class="tab" role="tab" data-tab="<?= $k ?>"><?= icon($ic, 15) ?><span><?= h($l) ?></span></button><?php endforeach ?></div>

<div data-pane="console"><div class="ny0-console" data-console></div>
<form data-command class="row cmd"><input class="input mono" name="cmd" placeholder="Type a console command and press Enter..." autocomplete="off"><button class="btn btn-secondary">Send</button></form></div>

<?php if ($admin): ?>
<div data-pane="addons" class="stack-lg" hidden data-addons data-kind="<?= h($prof['kind'] ?? 'none') ?>" data-dir="<?= h($prof['dir'] ?? '') ?>">
<?php if (!$prof || $prof['kind'] === 'none'): ?><div class="card pad"><p class="muted"><?= h($prof['note'] ?? 'This server cannot take add-ons.') ?></p></div>
<?php else: ?>
  <div class="alert alert-info hidden" data-addon-status></div>
  <?php if (!empty($prof['frameworks'])): ?><section class="card"><div class="card-head"><h2>Frameworks</h2></div><div class="fw-list">
    <?php foreach ($prof['frameworks'] as $fid => $fw): ?><div class="fw"><span class="fw-ic"><?= icon('puzzle', 18) ?></span><div class="grow"><b><?= h($fw['name']) ?></b> <?= $fw['installed'] ? '<span class="badge badge-success">installed</span>' : '' ?><div class="muted sm"><?= h($fw['desc']) ?></div></div>
      <button class="btn <?= $fw['installed'] ? 'btn-secondary' : 'btn-primary' ?> btn-sm" data-fw="<?= h($fid) ?>"><?= icon('download', 14) ?> <?= $fw['installed'] ? 'Update' : 'Install' ?></button></div><?php endforeach ?></div></section><?php endif ?>
  <?php if (in_array($prof['kind'], ['modrinth', 'umod'], true)): ?><section class="card"><div class="card-head"><h2>Find <?= strtolower(h($prof['label'])) ?></h2><span class="grow"></span><span class="muted xs">from <?= $prof['kind'] === 'umod' ? 'uMod' : 'Modrinth' ?></span></div>
    <div class="pad"><form class="row" data-search><input class="input" name="q" placeholder="Search <?= strtolower(h($prof['label'])) ?>, or leave empty for the most popular" autocomplete="off"><button class="btn btn-primary"><?= icon('search', 14) ?> Search</button></form></div>
    <div class="results" data-results></div></section><?php endif ?>
  <section class="card"><div class="card-head"><h2>Installed <?= strtolower(h($prof['label'])) ?></h2><span class="grow"></span><?php if ($canReload): ?><button class="btn btn-secondary btn-sm" data-reload><?= icon('refresh', 14) ?> Reload plugins</button><?php endif ?></div>
    <div data-installed class="installed"><p class="muted pad">Loading...</p></div></section>
  <section class="card"><div class="card-head"><h2>Install from a link</h2></div>
    <form class="pad grid-2" data-url-install><div class="span-2"><label class="label">Download link (https)</label><input class="input mono" name="url" placeholder="https://example.com/plugin.zip" required></div>
      <div><label class="label">Put it in <span class="muted">(folder inside the server)</span></label><input class="input mono" name="dest" value="<?= h($prof['dir']) ?>"></div>
      <div class="row end" style="align-items:end"><label class="check"><input type="checkbox" name="extract" <?= $prof['kind'] === 'generic' ? '' : 'checked' ?>> <span>Extract archives (.zip, .tar.gz)</span></label></div>
      <div class="span-2"><button class="btn btn-secondary"><?= icon('download', 14) ?> Download &amp; install</button></div></form></section>
<?php endif ?></div>
<?php endif ?>

<div data-pane="performance" hidden><div class="row" style="margin-bottom:.8rem"><span class="grow"></span><?= perf_range_buttons() ?></div><div class="perf" data-perf data-server="<?= $sid ?>" data-lazy></div></div>

<?php if ($admin): ?>
<div data-pane="settings" class="stack-lg" hidden>
<form method="post" class="card pad grid-2" id="settings"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="do" value="save">
  <div class="span-2 row"><h2>Settings</h2><?= isset($_GET['saved']) ? '<span class="badge badge-success">saved - restart to apply</span>' : '' ?></div>
  <div><label class="label">Name</label><input class="input" name="name" value="<?= h($s['name']) ?>" required maxlength="100"></div>
  <div><label class="label">IP address</label><select class="input" name="ip"><option value="">All interfaces (0.0.0.0)</option><?php $known = false; foreach ($ips as $ip): $known = $known || $ip['address'] === $s['ip']; ?>
    <option value="<?= h($ip['address']) ?>" <?= $s['ip'] === $ip['address'] ? 'selected' : '' ?>><?= h($ip['address'] . ($ip['label'] ? ' - ' . $ip['label'] : '')) ?></option><?php endforeach ?>
    <?php if ($s['ip'] !== '' && !$known): ?><option value="<?= h($s['ip']) ?>" selected><?= h($s['ip']) ?> (removed from node)</option><?php endif ?></select></div>
  <div><label class="label">Port</label><input class="input" type="number" min="1" max="65535" name="port" value="<?= (int)$s['port'] ?>" required></div>
  <?php foreach (game_fields($s['game']) as $f) echo field_html($f, $c[$f['key']] ?? ''); ?>
  <?php if ($s['game'] === 'minecraft'): ?><label class="check span-2"><input type="checkbox" name="eula" <?= !empty($c['eula']) ? 'checked' : '' ?>> <span>Accept the Minecraft EULA</span></label><?php endif ?>
  <details class="span-2"><summary class="muted sm">Advanced</summary><div style="margin-top:.7rem"><label class="label">Startup command override <span class="muted">- runs in a shell; leave empty for the built-in command. <code>$NY0_SERVER_IP</code> and <code>$NY0_SERVER_PORT</code> are available.</span></label><input class="input mono" name="startup" value="<?= h($s['startup']) ?>"></div></details>
  <div class="span-2 row"><button class="btn btn-primary">Save changes</button>
    <button type="button" class="btn btn-ghost" data-action="install"><?= icon('refresh', 14) ?> Reinstall game files</button></div></form>
<form method="post" class="card pad row danger-zone" onsubmit="return confirm('Delete this server and ALL its files? This cannot be undone.')"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="do" value="delete">
  <div class="grow"><h2>Delete server</h2><p class="muted sm">Removes the server, its console log and everything in its folder. Stop it first.</p></div>
  <button class="btn btn-danger"><?= icon('trash', 14) ?> Delete</button></form>
</div><?php endif ?>

<?php if ($mo): ?><dialog class="modal" data-map-dialog><form method="dialog" class="modal-in" data-map-form data-live="<?= $mo['live'] ? 1 : 0 ?>">
  <div class="modal-head"><h2>Change map</h2><button type="button" class="btn btn-ghost btn-icon btn-sm" data-close aria-label="Close"><?= icon('x', 16) ?></button></div>
  <div class="modal-body stack">
    <?php if ($mo['maps']): ?><div><label class="label">Map</label><div class="maptiles"><?php foreach ($mo['maps'] as $mk => $ml): ?>
      <label class="maptile"><input type="radio" name="map" value="<?= h($mk) ?>" <?= $mo['map'] === $mk ? 'checked' : '' ?>><span><?= icon('map', 16) ?><b><?= h($ml) ?></b><small><?= h($mk) ?></small></span></label><?php endforeach ?></div></div><?php endif ?>
    <?php if ($mo['modes']): ?><div><label class="label"><?= h($mo['mode_label']) ?></label><select class="input" name="mode"><?php foreach ($mo['modes'] as $mk => $ml): ?><option value="<?= h((string)$mk) ?>" <?= $mo['mode'] === (string)$mk ? 'selected' : '' ?>><?= h($ml) ?></option><?php endforeach ?></select></div><?php endif ?>
    <?php if ($mo['seed']): ?><div><label class="label">World seed <span class="muted">(0 = default)</span></label><input class="input" type="number" name="seed" value="<?= (int)$mo['seed_value'] ?>"></div><?php endif ?>
    <p class="muted sm" data-map-note><?= $mo['live'] ? ($s['status'] === 'online' ? 'Players on the server are moved to the new map right away.' : 'The server is offline: your choice is saved and used at the next start.') : 'This game picks its world at start-up, so the choice is saved and used at the next restart.' ?></p>
    <div class="alert alert-error hidden" data-map-error></div></div>
  <div class="modal-foot"><button type="button" class="btn btn-ghost" data-close>Cancel</button><button class="btn btn-primary" value="ok"><?= icon('check', 14) ?> <?= $mo['live'] ? 'Apply' : 'Save' ?></button></div>
</form></dialog><?php endif ?>
</div><?php
}

/** Field-level validation shared by create and edit (required / minimum length from the catalog). */
function create_check(string $game, array $cfg): ?string {
    foreach (game_fields($game) as $f) {
        $v = trim((string)($cfg[$f['key']] ?? ''));
        if (!empty($f['required']) && $v === '') return $f['label'] . ' is required.';
        if (!empty($f['min']) && $v !== '' && strlen($v) < $f['min']) return $f['label'] . ' needs at least ' . $f['min'] . ' characters.';
        if (($f['type'] ?? '') === 'number' && $v !== '' && !ctype_digit($v)) return $f['label'] . ' must be a number.';
    }
    return null;
}
function require_admin_api(): void { global $user; if (($user['role'] ?? '') !== 'admin') json_out(['error' => 'Administrators only'], 403); }
