<?php
declare(strict_types=1);
// First-run wizard: 1 Admin · 2 Server details & IPs · 3 Database · 4 Configure. Nothing is written until the final step succeeds.

function setup_defaults(): array {
    $det = detect_ips();
    $v = [
        'username' => '', 'email' => '', 'panel_name' => 'NY0 Panel', 'node_name' => gethostname() ?: 'Main node', 'hostname' => '',
        'ips' => [], 'primary_ip' => '',
        'db_driver' => 'sqlite', 'db_host' => '127.0.0.1', 'db_port' => '3306', 'db_name' => 'ny0_panel', 'db_user' => 'ny0', 'db_pass' => '', 'db_create' => '1',
        'timezone' => date_default_timezone_get() ?: 'UTC', 'auto_restart' => '1', 'autostart' => '1', 'java_path' => 'java', 'default_dist' => 'paper',
        '_detected' => $det,
    ];
    // The Linux installer creates a dedicated database + user and leaves the login here for the wizard.
    $f = NY0_DATA . '/db-credentials.json';
    if (is_file($f) && ($c = json_decode((string)file_get_contents($f), true)) && is_array($c)) {
        $d = ['db_driver' => 'mysql', 'db_host' => (string)($c['host'] ?? '127.0.0.1'), 'db_port' => (string)($c['port'] ?? 3306), 'db_name' => (string)($c['name'] ?? ''),
              'db_user' => (string)($c['user'] ?? ''), 'db_pass' => (string)($c['pass'] ?? ''), 'db_create' => '0', '_db_from_installer' => '1'];
        $v = $d + $v;
    }
    return $v;
}

function setup_token_ok(): bool {
    $t = setup_token();
    return $t === null || hash_equals($t, trim((string)($_POST['setup_token'] ?? '')));
}

function db_from_post(array $p): array {
    return ['driver' => ($p['db_driver'] ?? '') === 'mysql' ? 'mysql' : 'sqlite', 'host' => trim((string)($p['db_host'] ?? '127.0.0.1')) ?: '127.0.0.1',
            'port' => (int)($p['db_port'] ?? 3306) ?: 3306, 'name' => trim((string)($p['db_name'] ?? '')), 'user' => trim((string)($p['db_user'] ?? '')), 'pass' => (string)($p['db_pass'] ?? '')];
}

/** Used by the "Test connection" button. */
function test_database(array $d, bool $create): array {
    try {
        if ($d['driver'] === 'sqlite') {
            if (!extension_loaded('pdo_sqlite')) return ['ok' => false, 'message' => 'The PHP pdo_sqlite extension is missing.'];
            if (!is_writable(NY0_DATA)) return ['ok' => false, 'message' => 'The data/ folder is not writable by the web server user.'];
            return ['ok' => true, 'message' => 'SQLite is ready — the database will be stored in data/panel.sqlite.'];
        }
        if (!preg_match('/^[A-Za-z0-9_$-]{1,64}$/', $d['name'])) return ['ok' => false, 'message' => 'Database name: letters, digits, _ $ - only (max 64).'];
        $srv = db_connect(['driver' => 'mysql', 'host' => $d['host'], 'port' => $d['port'], 'name' => '', 'user' => $d['user'], 'pass' => $d['pass']]);
        $ver = (string)$srv->query('SELECT VERSION()')->fetchColumn();
        $exists = (bool)$srv->query('SHOW DATABASES LIKE ' . $srv->quote(str_replace(['_', '%'], ['\\_', '\\%'], $d['name'])))->fetch();
        if (!$exists) return $create ? ['ok' => true, 'message' => "Connected to $ver. Database '{$d['name']}' doesn't exist yet and will be created."]
                                      : ['ok' => false, 'message' => "Connected to $ver, but database '{$d['name']}' doesn't exist. Create it first or tick \"Create the database if missing\"."];
        $pdo = db_connect($d);
        $has = (bool)$pdo->query("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'users'")->fetch();
        if ($has && (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) return ['ok' => false, 'message' => "Connected to $ver, but '{$d['name']}' already contains a panel installation. Choose an empty database."];
        return ['ok' => true, 'message' => "Connected to $ver. Database '{$d['name']}' is ready."];
    } catch (Throwable $e) {
        return ['ok' => false, 'message' => 'Could not connect: ' . preg_replace('/^SQLSTATE\[[^\]]*\]\s*\[?\d*\]?\s*/', '', $e->getMessage())];
    }
}

/** Returns [clean values, error, step the error belongs to]. */
function validate_setup(array $p): array {
    $v = setup_defaults(); unset($v['_detected']);
    foreach (array_keys($v) as $k) if (isset($p[$k]) && is_string($p[$k])) $v[$k] = trim($p[$k]);
    $v['db_pass'] = (string)($p['db_pass'] ?? '');
    $v['ips'] = array_values(array_unique(array_filter(array_map('trim', (array)($p['ips'] ?? [])), fn($x) => $x !== '')));
    $v['primary_ip'] = trim((string)($p['primary_ip'] ?? ''));
    $v['auto_restart'] = !empty($p['auto_restart']) ? '1' : '0'; $v['autostart'] = !empty($p['autostart']) ? '1' : '0'; $v['db_create'] = !empty($p['db_create']) ? '1' : '0';
    $v['default_dist'] = $v['default_dist'] === 'vanilla' ? 'vanilla' : 'paper';
    $pw = (string)($p['password'] ?? '');

    if (!setup_token_ok()) return [$v, 'The setup token is wrong. It is printed at the end of the installer and stored in data/setup.token.', 1];
    if (!preg_match('/^[A-Za-z0-9_.\-]{3,32}$/', $v['username'])) return [$v, 'Username: 3–32 letters, digits, dot, dash or underscore.', 1];
    if ($v['email'] !== '' && !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) return [$v, 'That email address is not valid.', 1];
    if (strlen($pw) < 8) return [$v, 'The password needs at least 8 characters.', 1];
    if ($pw !== (string)($p['password2'] ?? '')) return [$v, 'The two passwords do not match.', 1];

    if ($v['panel_name'] === '' || $v['node_name'] === '') return [$v, 'Give the panel and the server a name.', 2];
    if ($v['hostname'] !== '' && !valid_host($v['hostname'])) return [$v, 'The hostname is not a valid domain name or IP address.', 2];
    if (!$v['ips']) return [$v, 'Add at least one IP address.', 2];
    foreach ($v['ips'] as $ip) if (!filter_var($ip, FILTER_VALIDATE_IP)) return [$v, "'$ip' is not a valid IP address.", 2];
    if (!in_array($v['primary_ip'], $v['ips'], true)) $v['primary_ip'] = $v['ips'][0];

    $d = db_from_post($p);
    if ($d['driver'] === 'mysql') {
        if ($d['name'] === '' || $d['user'] === '') return [$v, 'Enter the MySQL database name and user.', 3];
        if (!preg_match('/^[A-Za-z0-9_$-]{1,64}$/', $d['name'])) return [$v, 'Database name: letters, digits, _ $ - only.', 3];
    }
    if (!in_array($v['timezone'], timezone_identifiers_list(), true)) return [$v, 'Pick a valid time zone.', 4];
    $v['java_path'] = str_replace(["\r", "\n"], '', $v['java_path']) ?: 'java';
    $v['_pw'] = $pw;
    return [$v, '', 0];
}

function perform_install(array $v, array $d): void {
    $pdo = db_connect($d, $d['driver'] === 'mysql' && $v['db_create'] === '1');
    migrate_schema($pdo, $d['driver']);
    if ((int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) throw new RuntimeException('That database already contains a panel installation.');
    $pdo->beginTransaction();
    try {
        $now = now_utc();
        $pdo->exec('DELETE FROM settings'); $pdo->exec('DELETE FROM ips');
        $pdo->prepare('INSERT INTO users (username, email, password, role, created_at) VALUES (?, ?, ?, ?, ?)')->execute([$v['username'], $v['email'], password_hash($v['_pw'], PASSWORD_DEFAULT), 'admin', $now]);
        $ip = $pdo->prepare('INSERT INTO ips (address, label, is_primary, created_at) VALUES (?, ?, ?, ?)');
        $labels = []; foreach (detect_ips() as $x) $labels[$x['address']] = $x['iface'];
        foreach ($v['ips'] as $a) $ip->execute([$a, $labels[$a] ?? '', $a === $v['primary_ip'] ? 1 : 0, $now]);
        $st = $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?)');
        foreach (['panel_name', 'node_name', 'hostname', 'timezone', 'auto_restart', 'autostart', 'java_path', 'default_dist'] as $k) $st->execute([$k, $v[$k]]);
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    $db = ['driver' => $d['driver']];
    if ($d['driver'] === 'mysql') $db += ['host' => $d['host'], 'port' => $d['port'], 'name' => $d['name'], 'user' => $d['user'], 'pass' => $d['pass']];
    write_config(['installed' => true, 'schema' => NY0_SCHEMA, 'installed_at' => gmdate('c'), 'db' => $db]);
    @unlink(NY0_DATA . '/setup.token'); @unlink(NY0_DATA . '/db-credentials.json');
    foreach (['servers', 'console', 'tools', 'home'] as $dir) @mkdir(NY0_DATA . "/$dir", 0775, true);
}

/** Every /setup* URL. Only reachable while the panel is not installed. */
function handle_setup(string $path): never {
    if (is_installed()) { if (str_starts_with($path, '/setup/')) json_out(['error' => 'Already installed'], 403); redirect('/login'); }
    $post = $_SERVER['REQUEST_METHOD'] === 'POST';
    if ($path === '/setup/test-db' || $path === '/setup/public-ip') {
        if (!$post) json_out(['error' => 'POST only'], 405);
        check_csrf();
        if (!setup_token_ok()) json_out(['ok' => false, 'message' => 'The setup token from step 1 is missing or wrong.'], 403);
        if ($path === '/setup/public-ip') { $ip = detect_public_ip(); json_out($ip ? ['ok' => true, 'ip' => $ip] : ['ok' => false, 'message' => 'Could not detect the public IP — this server may not reach the internet. Enter it manually.']); }
        json_out(test_database(db_from_post($_POST), !empty($_POST['db_create'])));
    }
    $v = setup_defaults(); $err = ''; $step = 1;
    if (!$post && $v['_detected']) {   // pre-fill the most likely address: a public one, else the first found
        $best = array_values(array_filter($v['_detected'], fn($d) => $d['public'] && !$d['v6']))[0]['address'] ?? ($v['_detected'][0]['address'] ?? '');
        if ($best !== '') { $v['ips'] = [$best]; $v['primary_ip'] = $best; }
    }
    if ($post) {
        check_csrf();
        [$clean, $err, $errStep] = validate_setup($_POST);
        $v = $clean + ['_detected' => $v['_detected']]; $step = $errStep ?: 4;
        if ($err === '') {
            $d = db_from_post($_POST);
            try {
                perform_install($clean, $d);
                db(true); apply_timezone();
                start_session(); session_regenerate_id(true);
                $row = q('SELECT id FROM users WHERE username = ?', [$clean['username']])->fetch();
                $_SESSION['uid'] = $row['id']; log_activity(null, "Panel set up by {$clean['username']}");
                redirect('/?welcome=1');
            } catch (Throwable $e) {
                $err = 'Setup failed: ' . preg_replace('/^SQLSTATE\[[^\]]*\]\s*\[?\d*\]?\s*/', '', $e->getMessage()); $step = 3;
            }
        }
    }
    setup_page($v, $err, $step);
}

function setup_page(array $v, string $err, int $step): never {
    head_html('Set up your panel', 'setup-body');
    $det = $v['_detected']; $ips = $v['ips'] ?: [];
    $stepsLabels = ['Administrator', 'Server details', 'Database', 'Configure']; ?>
<div class="setup"><div class="auth-head"><img class="auth-logo" src="/assets/logo.svg" alt="" width="64" height="64"><h1>Set up your panel</h1><p class="muted">Four quick steps and you're ready to host game servers.</p></div>
<ol class="stepper" data-stepper><?php foreach ($stepsLabels as $i => $l): ?><li data-ind="<?= $i + 1 ?>"><span class="dot"><?= $i + 1 ?></span><span class="lbl"><?= h($l) ?></span></li><?php endforeach ?></ol>
<form method="post" id="wizard" class="card" novalidate data-start="<?= (int)$step ?>" data-token="<?= setup_token() !== null ? '1' : '' ?>" data-detected='<?= h(json_encode($det)) ?>'>
<input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
<?php if ($err): ?><div class="alert alert-error" data-server-error><?= h($err) ?></div><?php endif ?>

<section data-step="1" class="pad stack"><div><h2>Create the administrator</h2><p class="muted sm">This account can manage everything. You can add more users later.</p></div>
  <?php if (setup_token() !== null): ?><div><label class="label">Setup token</label><input class="input mono" name="setup_token" value="<?= h($_POST['setup_token'] ?? '') ?>" autocomplete="off" required placeholder="from the installer output or data/setup.token">
    <p class="hint">Proves you control this machine, so nobody else can claim a freshly installed panel.</p></div><?php endif ?>
  <div class="grid-2"><div><label class="label">Username</label><input class="input" name="username" value="<?= h($v['username']) ?>" required minlength="3" maxlength="32" pattern="[A-Za-z0-9_.\-]+" autocomplete="username"></div>
    <div><label class="label">Email <span class="muted">(optional)</span></label><input class="input" type="email" name="email" value="<?= h($v['email']) ?>" autocomplete="email"></div>
    <div><label class="label">Password</label><input class="input" type="password" name="password" required minlength="8" autocomplete="new-password" data-pw><div class="strength" data-strength><i></i></div></div>
    <div><label class="label">Confirm password</label><input class="input" type="password" name="password2" required autocomplete="new-password" data-pw2></div></div></section>

<section data-step="2" class="pad stack" hidden><div><h2>Server details</h2><p class="muted sm">Name this machine and tell the panel which addresses game servers can use.</p></div>
  <div class="grid-2"><div><label class="label">Panel name</label><input class="input" name="panel_name" value="<?= h($v['panel_name']) ?>" required maxlength="40"></div>
    <div><label class="label">Server name</label><input class="input" name="node_name" value="<?= h($v['node_name']) ?>" required maxlength="60"></div>
    <div class="span-2"><label class="label">Hostname / domain <span class="muted">(optional)</span></label><input class="input" name="hostname" value="<?= h($v['hostname']) ?>" placeholder="play.example.com">
      <p class="hint">Shown to players as the connect address. Leave empty to show the primary IP.</p></div></div>
  <div><label class="label">IP addresses</label><div class="ip-list" data-ips>
    <?php foreach ($ips as $ip): ?><div class="ip-row"><label class="radio" title="Primary address"><input type="radio" name="primary_ip" value="<?= h($ip) ?>" <?= $ip === $v['primary_ip'] ? 'checked' : '' ?>><span></span></label><input class="input mono" name="ips[]" value="<?= h($ip) ?>" placeholder="203.0.113.10"><button type="button" class="btn btn-ghost btn-icon" data-ip-remove aria-label="Remove"><?= icon('x', 16) ?></button></div><?php endforeach ?></div>
    <div class="row wrap" style="margin-top:.6rem"><button type="button" class="btn btn-secondary btn-sm" data-ip-add><?= icon('plus', 14) ?> Add IP address</button>
      <button type="button" class="btn btn-ghost btn-sm" data-detect-public><?= icon('globe', 14) ?> Detect public IP</button><span class="muted xs" data-detect-msg></span></div>
    <?php if ($det): ?><div class="detected"><p class="muted xs">Found on this machine — click to add:</p><div class="row wrap"><?php foreach ($det as $d): ?><button type="button" class="chip chip-btn" data-detected-ip="<?= h($d['address']) ?>"><?= icon('plus', 12) ?> <?= h($d['address']) ?> <em><?= h($d['iface']) ?><?= $d['public'] ? ' · public' : '' ?></em></button><?php endforeach ?></div></div><?php endif ?>
    <p class="hint">Add every address you want servers to listen on. The selected dot marks the <b>primary</b> address.</p></div></section>

<section data-step="3" class="pad stack" hidden><div><h2>Database</h2><p class="muted sm">Where the panel keeps users, servers and activity.</p></div>
  <?php if (!empty($v['_db_from_installer'])): ?><div class="alert alert-success"><?= icon('check', 16) ?> <span>The installer already created a database and a dedicated user for the panel — the details are filled in below.</span></div><?php endif ?>
  <div class="choice"><label class="choice-card"><input type="radio" name="db_driver" value="sqlite" <?= $v['db_driver'] === 'sqlite' ? 'checked' : '' ?>><span><b><?= icon('db', 16) ?> SQLite</b><small>Zero setup, one file. Perfect for a single machine.</small></span></label>
    <label class="choice-card"><input type="radio" name="db_driver" value="mysql" <?= $v['db_driver'] === 'mysql' ? 'checked' : '' ?>><span><b><?= icon('db', 16) ?> MySQL / MariaDB</b><small>Use an existing database server.</small></span></label></div>
  <div class="stack" data-mysql hidden><div class="grid-2"><div><label class="label">Host</label><input class="input" name="db_host" value="<?= h($v['db_host']) ?>"></div><div><label class="label">Port</label><input class="input" type="number" name="db_port" value="<?= h($v['db_port']) ?>"></div>
    <div><label class="label">Database name</label><input class="input" name="db_name" value="<?= h($v['db_name']) ?>" pattern="[A-Za-z0-9_$\-]+"></div><div><label class="label">User</label><input class="input" name="db_user" value="<?= h($v['db_user']) ?>" autocomplete="off"></div>
    <div class="span-2"><label class="label">Password</label><input class="input" type="password" name="db_pass" value="<?= h($v['db_pass']) ?>" autocomplete="new-password"></div></div>
    <label class="check"><input type="checkbox" name="db_create" <?= $v['db_create'] === '1' ? 'checked' : '' ?>> <span>Create the database if it doesn't exist <small class="muted">(needs the CREATE privilege)</small></span></label></div>
  <div class="row"><button type="button" class="btn btn-secondary" data-test-db><?= icon('refresh', 14) ?> Test connection</button><span class="test-result" data-test-result></span></div></section>

<section data-step="4" class="pad stack" hidden><div><h2>Configure</h2><p class="muted sm">Sensible defaults — change anything now or later in Settings.</p></div>
  <div class="grid-2"><div><label class="label">Time zone</label><?= timezone_select('timezone', $v['timezone']) ?></div>
    <div><label class="label">Default Minecraft software</label><select class="input" name="default_dist"><option value="paper" <?= $v['default_dist'] === 'paper' ? 'selected' : '' ?>>Paper</option><option value="vanilla" <?= $v['default_dist'] === 'vanilla' ? 'selected' : '' ?>>Vanilla</option></select></div>
    <div class="span-2"><label class="label">Java executable</label><input class="input mono" name="java_path" value="<?= h($v['java_path']) ?>"><p class="hint">Used for Minecraft. <code>java</code> works when Java 21 is on the PATH.</p></div></div>
  <label class="check"><input type="checkbox" name="auto_restart" <?= $v['auto_restart'] === '1' ? 'checked' : '' ?>> <span><b>Restart crashed servers</b><small class="muted">Up to 3 times in 10 minutes.</small></span></label>
  <label class="check"><input type="checkbox" name="autostart" <?= $v['autostart'] === '1' ? 'checked' : '' ?>> <span><b>Start servers after a reboot</b><small class="muted">Servers that were running come back automatically.</small></span></label>
  <div class="review" data-review></div></section>

<div class="wiz-foot"><button type="button" class="btn btn-ghost" data-back hidden>Back</button><span class="grow"></span><button type="button" class="btn btn-primary" data-next>Continue <?= icon('arrow', 14) ?></button>
  <button class="btn btn-primary" data-submit hidden><?= icon('check', 14) ?> Install panel</button></div>
</form></div><?php foot_html(['setup.js']); exit;
}
