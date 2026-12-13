<?php
declare(strict_types=1);

function timezone_select(string $name, string $current): string {
    $o = '';
    foreach (timezone_identifiers_list() as $tz) $o .= '<option' . ($tz === $current ? ' selected' : '') . '>' . h($tz) . '</option>';
    return '<select class="input" name="' . h($name) . '">' . $o . '</select>';
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">'; }

// ---- activity -------------------------------------------------------------------------
function activity_page(): void {
    $rows = q('SELECT a.text, a.created_at, a.server_id, s.name FROM activity a LEFT JOIN servers s ON s.id = a.server_id ORDER BY a.id DESC LIMIT 200')->fetchAll(); ?>
<section class="card"><?php if (!$rows): ?><div class="empty"><div class="empty-ic"><?= icon('activity', 28) ?></div><b>No activity yet</b></div>
<?php else: ?><table class="table"><thead><tr><th>When</th><th>Server</th><th>Event</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td class="muted nowrap" title="<?= h(date('Y-m-d H:i:s', utc_ts($r['created_at']) ?? 0)) ?>"><?= h(ago($r['created_at'])) ?></td>
  <td><?= $r['name'] ? '<a href="/servers/' . (int)$r['server_id'] . '">' . h($r['name']) . '</a>' : '<span class="muted">—</span>' ?></td><td><?= h($r['text']) ?></td></tr><?php endforeach ?>
</tbody></table><?php endif ?></section><?php
}

// ---- users ------------------------------------------------------------------------------
function users_page(): void {
    global $user; $users = q('SELECT id, username, email, role, created_at FROM users ORDER BY id')->fetchAll(); ?>
<div class="cols">
<section class="card"><div class="card-head"><h2>Users</h2></div><table class="table"><thead><tr><th>User</th><th>Role</th><th class="right">Actions</th></tr></thead><tbody>
<?php foreach ($users as $u): $me = (int)$u['id'] === (int)$user['id']; ?><tr><td><b><?= h($u['username']) ?></b><?= $me ? ' <span class="badge">you</span>' : '' ?><div class="muted xs"><?= h($u['email'] ?: 'no email') ?></div></td>
  <td><form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="do" value="role"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
    <select class="input input-sm" name="role" onchange="this.form.submit()" <?= $me ? 'disabled' : '' ?>><?php foreach (['admin' => 'Administrator', 'operator' => 'Operator'] as $k => $l) echo '<option value="' . $k . '"' . ($u['role'] === $k ? ' selected' : '') . '>' . $l . '</option>'; ?></select></form></td>
  <td class="right"><div class="row end">
    <form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="do" value="reset"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><input class="input input-sm" type="password" name="password" placeholder="New password" minlength="8" required style="width:150px"><button class="btn btn-secondary btn-sm">Reset</button></form>
    <?php if (!$me): ?><form method="post" onsubmit="return confirm('Delete user <?= h($u['username']) ?>?')"><?= csrf_field() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><button class="btn btn-danger btn-sm btn-icon" title="Delete"><?= icon('trash', 14) ?></button></form><?php endif ?></div></td></tr><?php endforeach ?>
</tbody></table></section>
<section class="card"><div class="card-head"><h2>Add user</h2></div><form method="post" class="pad stack"><?= csrf_field() ?><input type="hidden" name="do" value="add">
  <div><label class="label">Username</label><input class="input" name="username" required minlength="3" maxlength="32" pattern="[A-Za-z0-9_.\-]+"></div>
  <div><label class="label">Email <span class="muted">(optional)</span></label><input class="input" type="email" name="email"></div>
  <div><label class="label">Password</label><input class="input" type="password" name="password" required minlength="8"></div>
  <div><label class="label">Role</label><select class="input" name="role"><option value="operator">Operator — start, stop, console</option><option value="admin">Administrator — everything</option></select></div>
  <button class="btn btn-primary"><?= icon('plus', 14) ?> Add user</button></form></section>
</div><?php
}

function handle_users_post(): void {
    global $user; check_csrf();
    $do = $_POST['do'] ?? ''; $id = (int)($_POST['id'] ?? 0);
    $admins = (int)q("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
    if ($do === 'add') {
        $u = trim($_POST['username'] ?? ''); $pw = (string)($_POST['password'] ?? ''); $em = trim($_POST['email'] ?? ''); $role = ($_POST['role'] ?? '') === 'admin' ? 'admin' : 'operator';
        if (!preg_match('/^[A-Za-z0-9_.\-]{3,32}$/', $u)) flash('error', 'Username: 3–32 letters, digits, dot, dash or underscore.');
        elseif (strlen($pw) < 8) flash('error', 'Password needs at least 8 characters.');
        elseif ($em !== '' && !filter_var($em, FILTER_VALIDATE_EMAIL)) flash('error', 'That email address is not valid.');
        elseif (q('SELECT 1 FROM users WHERE username = ?', [$u])->fetch()) flash('error', "The username '$u' is taken.");
        else { q('INSERT INTO users (username, email, password, role, created_at) VALUES (?, ?, ?, ?, ?)', [$u, $em, password_hash($pw, PASSWORD_DEFAULT), $role, now_utc()]); log_activity(null, "User $u created by {$user['username']}"); flash('success', "User $u created."); }
    } elseif ($do === 'role') {
        $role = ($_POST['role'] ?? '') === 'admin' ? 'admin' : 'operator'; $t = q('SELECT role FROM users WHERE id = ?', [$id])->fetch();
        if (!$t || $id === (int)$user['id']) flash('error', 'You cannot change your own role.');
        elseif ($t['role'] === 'admin' && $role !== 'admin' && $admins <= 1) flash('error', 'There must be at least one administrator.');
        else { q('UPDATE users SET role = ? WHERE id = ?', [$role, $id]); flash('success', 'Role updated.'); }
    } elseif ($do === 'reset') {
        $pw = (string)($_POST['password'] ?? '');
        if (strlen($pw) < 8) flash('error', 'Password needs at least 8 characters.');
        else { q('UPDATE users SET password = ? WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $id]); flash('success', 'Password changed.'); }
    } elseif ($do === 'delete') {
        $t = q('SELECT username, role FROM users WHERE id = ?', [$id])->fetch();
        if (!$t || $id === (int)$user['id']) flash('error', 'You cannot delete your own account.');
        elseif ($t['role'] === 'admin' && $admins <= 1) flash('error', 'There must be at least one administrator.');
        else { q('DELETE FROM users WHERE id = ?', [$id]); log_activity(null, "User {$t['username']} deleted by {$user['username']}"); flash('success', 'User deleted.'); }
    }
    redirect('/users');
}

// ---- own account --------------------------------------------------------------------------
function account_page(): void {
    global $user; ?>
<div class="cols"><section class="card"><div class="card-head"><h2>Profile</h2></div><form method="post" class="pad stack"><?= csrf_field() ?><input type="hidden" name="do" value="profile">
  <div><label class="label">Username</label><input class="input" value="<?= h($user['username']) ?>" disabled></div>
  <div><label class="label">Email</label><input class="input" type="email" name="email" value="<?= h($user['email'] ?? '') ?>"></div>
  <div><button class="btn btn-primary">Save</button></div></form></section>
<section class="card"><div class="card-head"><h2>Change password</h2></div><form method="post" class="pad stack"><?= csrf_field() ?><input type="hidden" name="do" value="password">
  <div><label class="label">Current password</label><input class="input" type="password" name="current" required autocomplete="current-password"></div>
  <div><label class="label">New password</label><input class="input" type="password" name="password" required minlength="8" autocomplete="new-password"></div>
  <div><button class="btn btn-primary">Change password</button></div></form></section></div><?php
}

function handle_account_post(): void {
    global $user; check_csrf();
    if (($_POST['do'] ?? '') === 'profile') {
        $em = trim($_POST['email'] ?? '');
        if ($em !== '' && !filter_var($em, FILTER_VALIDATE_EMAIL)) flash('error', 'That email address is not valid.');
        else { q('UPDATE users SET email = ? WHERE id = ?', [$em, $user['id']]); flash('success', 'Profile saved.'); }
    } else {
        $row = q('SELECT password FROM users WHERE id = ?', [$user['id']])->fetch(); $pw = (string)($_POST['password'] ?? '');
        if (!password_verify((string)($_POST['current'] ?? ''), $row['password'])) flash('error', 'Current password is wrong.');
        elseif (strlen($pw) < 8) flash('error', 'New password needs at least 8 characters.');
        else { q('UPDATE users SET password = ? WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $user['id']]); flash('success', 'Password changed.'); }
    }
    redirect('/account');
}

// ---- settings -------------------------------------------------------------------------------
function settings_page(): void {
    $ips = panel_ips(); $cfg = ny0_config()['db'] ?? []; $usage = [];
    foreach (q("SELECT ip, COUNT(*) c FROM servers WHERE ip <> '' GROUP BY ip")->fetchAll() as $r) $usage[$r['ip']] = (int)$r['c'];
    $dbsize = !is_mysql() && is_file(NY0_DATA . '/panel.sqlite') ? fmt_bytes(filesize(NY0_DATA . '/panel.sqlite')) : null; ?>
<div class="cols">
<div class="stack-lg">
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="section" value="general"><div class="card-head"><h2>General</h2></div><div class="pad grid-2">
  <div><label class="label">Panel name</label><input class="input" name="panel_name" value="<?= h(setting('panel_name', 'NY0 Panel')) ?>" required maxlength="40"></div>
  <div><label class="label">Time zone</label><?= timezone_select('timezone', setting('timezone', 'UTC')) ?></div>
  <div class="span-2"><button class="btn btn-primary">Save</button></div></div></form>

<section class="card" id="ips"><div class="card-head"><h2>Server details &amp; IP addresses</h2></div>
<form method="post" class="pad grid-2"><?= csrf_field() ?><input type="hidden" name="section" value="node">
  <div><label class="label">Server name</label><input class="input" name="node_name" value="<?= h(setting('node_name', 'Main node')) ?>" required maxlength="60"></div>
  <div><label class="label">Hostname / domain <span class="muted">(optional)</span></label><input class="input" name="hostname" value="<?= h(setting('hostname')) ?>" placeholder="play.example.com"></div>
  <div class="span-2"><button class="btn btn-primary">Save</button></div></form>
<table class="table"><thead><tr><th>IP address</th><th>Label</th><th>Used by</th><th class="right"></th></tr></thead><tbody>
<?php foreach ($ips as $ip): ?><tr><td class="mono"><?= h($ip['address']) ?> <?= $ip['is_primary'] ? '<span class="badge badge-accent">primary</span>' : '' ?></td><td class="muted"><?= h($ip['label'] ?: '—') ?></td>
  <td class="muted"><?= (int)($usage[$ip['address']] ?? 0) ?> server<?= ($usage[$ip['address']] ?? 0) === 1 ? '' : 's' ?></td>
  <td class="right"><div class="row end">
  <?php if (!$ip['is_primary']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="section" value="ip_primary"><input type="hidden" name="id" value="<?= (int)$ip['id'] ?>"><button class="btn btn-secondary btn-sm">Make primary</button></form><?php endif ?>
  <form method="post" onsubmit="return confirm('Remove <?= h($ip['address']) ?>?')"><?= csrf_field() ?><input type="hidden" name="section" value="ip_remove"><input type="hidden" name="id" value="<?= (int)$ip['id'] ?>"><button class="btn btn-danger btn-sm btn-icon" title="Remove"><?= icon('trash', 14) ?></button></form></div></td></tr><?php endforeach ?>
</tbody></table>
<form method="post" class="pad row wrap"><?= csrf_field() ?><input type="hidden" name="section" value="ip_add">
  <input class="input" name="address" placeholder="Add an IP address (IPv4 or IPv6)" required style="flex:1;min-width:200px"><input class="input" name="label" placeholder="Label (optional)" style="flex:1;min-width:140px" maxlength="64">
  <button class="btn btn-secondary"><?= icon('plus', 14) ?> Add IP</button></form>
<?php $det = array_filter(detect_ips(), fn($d) => !in_array($d['address'], array_column($ips, 'address'), true));
if ($det): ?><div class="pad pt0"><p class="muted xs">Detected on this machine:</p><div class="row wrap"><?php foreach ($det as $d): ?>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="section" value="ip_add"><input type="hidden" name="address" value="<?= h($d['address']) ?>"><input type="hidden" name="label" value="<?= h($d['iface']) ?>"><button class="chip chip-btn" title="Add"><?= icon('plus', 12) ?> <?= h($d['address']) ?> <em><?= h($d['iface']) ?></em></button></form><?php endforeach ?></div></div><?php endif ?>
</section>

<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="section" value="behaviour"><div class="card-head"><h2>Behaviour</h2></div><div class="pad stack">
  <label class="check"><input type="checkbox" name="auto_restart" <?= setting('auto_restart', '1') === '1' ? 'checked' : '' ?>> <span><b>Restart crashed servers</b><small class="muted">Up to 3 times in 10 minutes, then it stays offline.</small></span></label>
  <label class="check"><input type="checkbox" name="autostart" <?= setting('autostart', '1') === '1' ? 'checked' : '' ?>> <span><b>Start servers after a reboot</b><small class="muted">Servers that were running when the machine went down start again with the supervisor.</small></span></label>
  <div class="grid-2"><div><label class="label">Java executable</label><input class="input mono" name="java_path" value="<?= h(setting('java_path', 'java')) ?>" maxlength="255"></div>
    <div><label class="label">Default Minecraft software</label><select class="input" name="default_dist"><?php foreach (MC_DISTS as $k => $l) echo '<option value="' . $k . '"' . (setting('default_dist', 'paper') === $k ? ' selected' : '') . '>' . h($l) . '</option>'; ?></select></div></div>
  <div><button class="btn btn-primary">Save</button></div></div></form>
</div>

<div class="stack-lg"><section class="card" id="icons"><div class="card-head"><h2>Game icons</h2></div>
  <p class="muted sm pad pt0" style="padding-bottom:.4rem">The panel draws a neutral tile for each game. To use the official artwork, upload your own PNG, JPG or WebP (square, up to 512 KB). You are responsible for having the right to use it.</p>
  <form method="post" enctype="multipart/form-data" class="pad row wrap" style="padding-top:0"><?= csrf_field() ?><input type="hidden" name="section" value="game_icons_bulk">
    <label class="btn btn-primary btn-sm"><?= icon('image', 14) ?> Upload many at once<input type="file" name="icons[]" accept="image/png,image/jpeg,image/webp" multiple hidden onchange="this.form.submit()"></label>
    <span class="muted xs">Name each file after the game id: <?= h(implode(', ', array_filter(array_keys(GAMES), 'game_available'))) ?> (for example <code>cs2.png</code>).</span></form>
  <div class="icon-list"><?php foreach (GAMES as $gid => $g): if (!game_available($gid)) continue; $has = (bool)game_icon_upload($gid); ?>
    <form method="post" enctype="multipart/form-data" class="icon-row"><?= csrf_field() ?><input type="hidden" name="section" value="game_icon"><input type="hidden" name="game" value="<?= h($gid) ?>">
      <?= game_img($gid, 34) ?><span class="grow"><b><?= h($g['name']) ?></b><?= $has ? ' <span class="badge badge-accent">custom</span>' : '' ?></span>
      <label class="btn btn-secondary btn-sm"><?= icon('image', 14) ?> <span class="hide-sm">Upload</span><input type="file" name="icon" accept="image/png,image/jpeg,image/webp" hidden onchange="this.form.submit()"></label>
      <?php if ($has): ?><button class="btn btn-ghost btn-sm" name="reset" value="1" title="Back to the default tile"><?= icon('x', 14) ?></button><?php endif ?></form><?php endforeach ?></div></section>
<section class="card"><div class="card-head"><h2>Database</h2></div><dl class="kv">
  <dt>Type</dt><dd><?= is_mysql() ? 'MySQL / MariaDB' : 'SQLite' ?></dd>
  <?php if (is_mysql()): ?><dt>Host</dt><dd><?= h(($cfg['host'] ?? '') . ':' . ($cfg['port'] ?? 3306)) ?></dd><dt>Database</dt><dd><?= h($cfg['name'] ?? '') ?></dd><dt>User</dt><dd><?= h($cfg['user'] ?? '') ?></dd>
  <?php else: ?><dt>File</dt><dd class="mono">data/panel.sqlite</dd><dt>Size</dt><dd><?= h($dbsize ?? '—') ?></dd><?php endif ?>
  <dt>Schema</dt><dd>v<?= (int)(ny0_config()['schema'] ?? 0) ?></dd></dl>
  <p class="muted xs pad pt0">To move to another database, edit <code>data/config.json</code> and restart the supervisor.</p></section>
<section class="card"><div class="card-head"><h2>Supervisor</h2></div><div class="pad"><p class="<?= daemon_alive() ? '' : 'text-bad' ?>"><?= daemon_alive() ? 'The supervisor is running.' : 'The supervisor is not running — servers cannot start.' ?></p>
  <p class="muted xs">Linux: <code>journalctl -u ny0d -f</code><br>Windows: <code>data\ny0d.log</code></p></div></section></div>
</div><?php
}

function handle_settings_post(): void {
    check_csrf(); $sec = $_POST['section'] ?? '';
    if ($sec === 'general') {
        $tz = $_POST['timezone'] ?? 'UTC'; $name = trim($_POST['panel_name'] ?? '');
        if ($name === '' || !in_array($tz, timezone_identifiers_list(), true)) flash('error', 'Check the panel name and time zone.');
        else { set_setting('panel_name', mb_substr($name, 0, 40)); set_setting('timezone', $tz); flash('success', 'General settings saved.'); }
    } elseif ($sec === 'node') {
        $n = trim($_POST['node_name'] ?? ''); $host = trim($_POST['hostname'] ?? '');
        if ($n === '') flash('error', 'Give the server a name.');
        elseif ($host !== '' && !valid_host($host)) flash('error', 'That hostname is not valid.');
        else { set_setting('node_name', mb_substr($n, 0, 60)); set_setting('hostname', $host); flash('success', 'Server details saved.'); }
    } elseif ($sec === 'ip_add') {
        $a = trim($_POST['address'] ?? ''); $l = mb_substr(trim($_POST['label'] ?? ''), 0, 64);
        if (!filter_var($a, FILTER_VALIDATE_IP)) flash('error', "'$a' is not a valid IP address.");
        elseif (q('SELECT 1 FROM ips WHERE address = ?', [$a])->fetch()) flash('error', "$a is already on this server.");
        else { $first = !q('SELECT 1 FROM ips')->fetch(); q('INSERT INTO ips (address, label, is_primary, created_at) VALUES (?, ?, ?, ?)', [$a, $l, $first ? 1 : 0, now_utc()]); flash('success', "Added $a."); }
    } elseif ($sec === 'ip_primary') {
        $id = (int)($_POST['id'] ?? 0);
        if (q('SELECT 1 FROM ips WHERE id = ?', [$id])->fetch()) { q('UPDATE ips SET is_primary = 0'); q('UPDATE ips SET is_primary = 1 WHERE id = ?', [$id]); flash('success', 'Primary IP changed.'); }
    } elseif ($sec === 'ip_remove') {
        $row = q('SELECT * FROM ips WHERE id = ?', [(int)($_POST['id'] ?? 0)])->fetch();
        if (!$row) flash('error', 'No such IP.');
        elseif ((int)q('SELECT COUNT(*) FROM ips')->fetchColumn() <= 1) flash('error', 'Keep at least one IP address.');
        elseif ((int)q('SELECT COUNT(*) FROM servers WHERE ip = ?', [$row['address']])->fetchColumn() > 0) flash('error', "{$row['address']} is used by a server — move that server to another IP first.");
        else {
            q('DELETE FROM ips WHERE id = ?', [$row['id']]);
            if ($row['is_primary']) q('UPDATE ips SET is_primary = 1 WHERE id = (SELECT id FROM (SELECT MIN(id) id FROM ips) t)');
            flash('success', "Removed {$row['address']}.");
        }
    } elseif ($sec === 'behaviour') {
        $java = trim($_POST['java_path'] ?? 'java') ?: 'java';
        set_setting('auto_restart', !empty($_POST['auto_restart']) ? '1' : '0'); set_setting('autostart', !empty($_POST['autostart']) ? '1' : '0');
        set_setting('java_path', mb_substr(str_replace(["\r", "\n"], '', $java), 0, 255)); set_setting('default_dist', isset(MC_DISTS[$_POST['default_dist'] ?? '']) ? $_POST['default_dist'] : 'paper');
        flash('success', 'Behaviour settings saved.');
    } elseif ($sec === 'game_icons_bulk') {
        $dir = NY0_DATA . '/icons'; if (!is_dir($dir)) @mkdir($dir, 0775, true);
        $f = $_FILES['icons'] ?? ['name' => [], 'tmp_name' => [], 'error' => [], 'size' => []]; $done = []; $bad = [];
        foreach ((array)$f['name'] as $i => $nm) {
            $id = strtolower(pathinfo((string)$nm, PATHINFO_FILENAME)); $info = $f['error'][$i] === UPLOAD_ERR_OK ? @getimagesize($f['tmp_name'][$i]) : false;
            $ext = $info ? [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'][$info[2]] ?? null : null;
            if (!isset(GAMES[$id]) || !$ext || $f['size'][$i] > 524288) { $bad[] = $nm; continue; }
            foreach (['png', 'webp', 'jpg'] as $x) @unlink("$dir/$id.$x");
            if (move_uploaded_file($f['tmp_name'][$i], "$dir/$id.$ext")) $done[] = $id; else $bad[] = $nm;
        }
        if ($done) flash('success', 'Updated icons: ' . implode(', ', $done) . '.');
        if ($bad) flash('error', 'Skipped (unknown game id, not PNG/JPG/WebP, or over 512 KB): ' . implode(', ', array_map('basename', $bad)));
        if (!$done && !$bad) flash('error', 'No files were received.');
    } elseif ($sec === 'game_icon') {
        $id = (string)($_POST['game'] ?? '');
        if (!isset(GAMES[$id])) flash('error', 'Unknown game.');
        else {
            $dir = NY0_DATA . '/icons'; if (!is_dir($dir)) @mkdir($dir, 0775, true);
            $clear = function () use ($dir, $id) { foreach (['png', 'webp', 'jpg'] as $x) @unlink("$dir/$id.$x"); };
            if (!empty($_POST['reset'])) { $clear(); flash('success', 'Icon reset.'); }
            else {
                $f = $_FILES['icon'] ?? null; $info = $f && $f['error'] === UPLOAD_ERR_OK ? @getimagesize($f['tmp_name']) : false;
                $ext = $info ? [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'][$info[2]] ?? null : null;
                if (!$f || $f['error'] !== UPLOAD_ERR_OK) flash('error', 'The upload failed.');
                elseif ($f['size'] > 524288) flash('error', 'Icons can be at most 512 KB.');
                elseif (!$ext) flash('error', 'Use a PNG, JPG or WebP image.');
                elseif (($clear() || true) && !move_uploaded_file($f['tmp_name'], "$dir/$id.$ext")) flash('error', 'Could not save the icon (is data/icons writable?).');
                else flash('success', 'Icon updated for ' . GAMES[$id]['name'] . '.');
            }
        }
    }
    redirect('/settings');
}
