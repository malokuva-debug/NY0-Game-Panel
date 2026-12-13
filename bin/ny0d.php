<?php
// NY0 supervisor — run with `php bin/ny0d.php` (systemd unit in deploy/).
// Apache requests can't own long-running game processes, so this daemon does:
// it picks up jobs from SQLite, spawns games with argv (no shell), streams
// output to the console log, and handles graceful stop / crash detection.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit("CLI only\n");
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/games.php';
require __DIR__ . '/../src/system.php';
require __DIR__ . '/../src/addons.php';

if (!ny0_win() && !function_exists('posix_kill')) exit("The php posix extension is required (php-process / php-common)\n");
@mkdir(NY0_DATA . '/tools', 0775, true);

// Started by the installer before the setup wizard has run? Wait (and keep the heartbeat alive) instead of crashing.
for ($announced = false; ; sleep(2)) {
    ny0_config(true);
    if (is_installed()) break;
    daemon_beat();
    if (!$announced) { echo "Waiting for the setup wizard to finish...\n"; $announced = true; }
}
apply_timezone();
settings_all(true);

// ---- platform layer -----------------------------------------------------------
function pid_alive(int $pid): bool {
    if ($pid <= 0) return false;
    if (!ny0_win()) return posix_kill($pid, 0);
    $out = (string)shell_exec('tasklist /FI "PID eq ' . $pid . '" /NH 2>NUL');
    return str_contains($out, (string)$pid);
}
/** sig: 'int' graceful, 'term', 'kill'. Hits the whole process group / tree. */
function signal_tree(int $pid, string $sig): void {
    if ($pid <= 0) return;
    if (ny0_win()) { exec('taskkill /PID ' . $pid . ' /T' . ($sig === 'int' ? '' : ' /F') . ' 2>NUL'); return; }
    $n = ['int' => SIGINT, 'term' => SIGTERM, 'kill' => SIGKILL][$sig];
    if (!@posix_kill(-$pid, $n)) @posix_kill($pid, $n);
}
$procs = [];   // sid => [proc, pipes, pid, stop, stopping, installing, buf]

$resume = [];
foreach (q("SELECT * FROM servers WHERE status IN ('online','starting','stopping','installing')")->fetchAll() as $s) {
    // Daemon restarted: we lost the pipes. Keep live processes as 'online (detached)'.
    if ($s['pid'] && pid_alive((int)$s['pid']) && $s['status'] !== 'installing') {
        console_line((int)$s['id'], 'system', "Supervisor restarted — process {$s['pid']} still running (console detached until next restart)");
    } else {
        q("UPDATE servers SET status='offline', pid=NULL WHERE id=?", [$s['id']]);
        if (in_array($s['status'], ['online', 'starting'], true) && setting('autostart', '1') === '1') $resume[] = (int)$s['id'];
    }
}
foreach ($resume as $sid) { console_line($sid, 'system', 'Starting automatically — the server was running before the supervisor stopped'); enqueue($sid, 'start'); }

/** At most 3 automatic restarts per 10 minutes, so a broken server doesn't loop forever. */
function may_autorestart(int $sid): bool {
    static $log = [];
    $log[$sid] = array_values(array_filter($log[$sid] ?? [], fn($t) => time() - $t < 600));
    if (count($log[$sid]) >= 3) return false;
    $log[$sid][] = time();
    return true;
}

function spawn(int $sid, array $argv, array $env, string $cwd) {
    $env = array_merge(getenv(), $env, ['NY0_SERVER_ID' => (string)$sid, 'NY0_SERVER_DIR' => $cwd, 'NY0_TOOLS' => NY0_DATA . '/tools', 'HOME' => getenv('HOME') ?: NY0_DATA]);
    // Relative executables ("./game/cs2.sh", "RustDedicated.exe") live in the server dir.
    if ((preg_match('#[\\\\/]#', $argv[0]) || is_file($cwd . DIRECTORY_SEPARATOR . $argv[0])) && !preg_match('#^([A-Za-z]:|/)#', $argv[0])) {
        $argv[0] = $cwd . DIRECTORY_SEPARATOR . ltrim(str_replace(['./', '/'], ['', DIRECTORY_SEPARATOR], $argv[0]), DIRECTORY_SEPARATOR);
    }
    // Linux: setsid → own process group so stop/kill reaches the real game, not a wrapper.
    // stdout/stderr go to files (Windows pipes can't be read non-blocking); the loop tails them.
    $raw = NY0_DATA . DIRECTORY_SEPARATOR . 'console' . DIRECTORY_SEPARATOR . "raw-$sid";
    @mkdir(dirname($raw), 0775, true);
    $p = proc_open(ny0_win() ? $argv : array_merge(['setsid'], $argv), [0 => ['pipe', 'r'], 1 => ['file', "$raw.out", 'w'], 2 => ['file', "$raw.err", 'w']], $pipes, $cwd, $env);
    if (!is_resource($p)) return [null, null, 0];
    $pipes[1] = fopen("$raw.out", 'r'); $pipes[2] = fopen("$raw.err", 'r');
    return [$p, $pipes, proc_get_status($p)['pid']];
}

function start(int $sid, array &$procs): void {
    $s = get_server($sid);
    if (!$s || isset($procs[$sid])) return;
    settings_all(true);   // pick up a changed Java path etc.
    if ($err = preflight($s)) { console_line($sid, 'error', $err); q("UPDATE servers SET status='offline' WHERE id=?", [$sid]); return; }
    try { $spec = launch_spec($s); } catch (Throwable $e) { console_line($sid, 'error', $e->getMessage()); q("UPDATE servers SET status='error' WHERE id=?", [$sid]); return; }
    $dir = server_dir($sid);
    write_game_config($s, $dir);
    console_line($sid, 'system', 'Starting: ' . implode(' ', array_map(fn($a) => preg_match('/\s/', $a) ? json_encode($a) : $a, $spec['argv'])));
    [$p, $pipes, $pid] = spawn($sid, $spec['argv'], $spec['env'], $dir);
    if (!$p) { console_line($sid, 'error', 'Failed to spawn process'); q("UPDATE servers SET status='error' WHERE id=?", [$sid]); return; }
    $procs[$sid] = ['proc' => $p, 'pipes' => $pipes, 'pid' => $pid, 'stop' => $spec['stop'], 'stopping' => 0, 'installing' => false, 'buf' => ['', ''], 'game' => $s['game']];
    q("UPDATE servers SET status='online', pid=?, players=0, started_at=? WHERE id=?", [$pid, now_utc(), $sid]);
    log_activity($sid, "Started (pid $pid)");
}

function install(int $sid, array &$procs): void {
    $s = get_server($sid);
    if (!$s || isset($procs[$sid])) return;
    try { [$sh, $body, $version] = install_script($s); $script = [$sh, $body]; }
    catch (Throwable $e) { console_line($sid, 'error', 'Install failed: ' . $e->getMessage()); q("UPDATE servers SET status='error' WHERE id=?", [$sid]); return; }
    [$shell, $script, $version] = [$script[0], $script[1], $version];
    $file = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "ny0-install-$sid" . ($shell === 'powershell' ? '.ps1' : '.sh');
    file_put_contents($file, $script);
    console_line($sid, 'system', 'Installing…');
    $argv = $shell === 'powershell' ? ['powershell.exe', '-NoProfile', '-NonInteractive', '-ExecutionPolicy', 'Bypass', '-File', $file] : ['bash', $file];
    [$p, $pipes, $pid] = spawn($sid, $argv, [], server_dir($sid));
    if (!$p) { console_line($sid, 'error', 'Could not launch installer'); q("UPDATE servers SET status='error' WHERE id=?", [$sid]); return; }
    $procs[$sid] = ['proc' => $p, 'pipes' => $pipes, 'pid' => $pid, 'stop' => '', 'stopping' => 0, 'installing' => true, 'buf' => ['', ''], 'game' => $s['game']];
    q("UPDATE servers SET status='installing', version=? WHERE id=?", [$version, $sid]);
}

function stop(int $sid, array &$procs, bool $force): void {
    $s = get_server($sid);
    if (!isset($procs[$sid])) { // detached after supervisor restart
        if ($s && $s['pid'] && pid_alive((int)$s['pid'])) signal_tree((int)$s['pid'], $force ? 'kill' : 'term');
        q("UPDATE servers SET status='offline', pid=NULL WHERE id=?", [$sid]); return;
    }
    $p = &$procs[$sid];
    if ($force) { signal_tree($p['pid'], 'kill'); $p['stopping'] = $p['stopping'] ?: time(); return; }   // marked as requested so auto-restart doesn't treat it as a crash
    if ($p['stop'] !== '') fwrite($p['pipes'][0], $p['stop'] . "\n"); else signal_tree($p['pid'], 'int');
    $p['stopping'] = time();
    q("UPDATE servers SET status='stopping' WHERE id=?", [$sid]);
}

/** Every 15s: host + per-server CPU/RAM history for the Performance page, and player counts for games that can be queried. */
function sample_metrics(): void {
    static $prevCpu = null, $prevTicks = [], $prevAt = null, $lastPrune = 0;
    $now = microtime(true); $dt = $prevAt ? max(1.0, $now - $prevAt) : null; $prevAt = $now;
    $h = host_stats(false);
    if (!ny0_win()) { $c = cpu_sample(); if ($c && $prevCpu && $c[0] > $prevCpu[0]) $h['cpu'] = round(100 * (1 - ($c[1] - $prevCpu[1]) / ($c[0] - $prevCpu[0])), 1); $prevCpu = $c; }
    metric_add(0, (float)($h['cpu'] ?? 0), (int)($h['mem_used'] ?? 0));
    $usage = group_usage(); $seen = [];
    foreach (q("SELECT * FROM servers WHERE status = 'online' AND pid IS NOT NULL")->fetchAll() as $s) {
        $sid = (int)$s['id']; $u = $usage[(int)$s['pid']] ?? null;
        if ($qp = query_port($s)) {
            $r = a2s_info($s['ip'] !== '' ? $s['ip'] : '127.0.0.1', $qp);
            if ($r) { q('UPDATE servers SET players=? WHERE id=?', [$r['players'], $sid]); $s['players'] = $r['players']; }
        }
        if (!$u) continue;
        $seen[$sid] = $u['ticks'];
        $cpu = isset($prevTicks[$sid], $dt) && $u['ticks'] >= $prevTicks[$sid] ? ($u['ticks'] - $prevTicks[$sid]) / 100 / $dt * 100 : 0.0;   // 100 = one full core
        metric_add($sid, $cpu, $u['rss'], (int)$s['players']);
    }
    $prevTicks = $seen;
    if (time() - $lastPrune > 3600) { metrics_prune(); $lastPrune = time(); }
}

$lastBeat = 0; $lastSettings = time(); $lastMetric = 0;
while (true) {
    if (time() - $lastBeat >= 3) { daemon_beat(); $lastBeat = time(); }
    if (time() - $lastMetric >= 15) { try { sample_metrics(); } catch (Throwable $e) { echo 'metrics: ' . $e->getMessage() . "\n"; } $lastMetric = time(); }
    if (time() - $lastSettings >= 10) { settings_all(true); apply_timezone(); $lastSettings = time(); }
    foreach (q("SELECT * FROM jobs WHERE status='queued' ORDER BY id")->fetchAll() as $j) {
        q("UPDATE jobs SET status='done' WHERE id=?", [$j['id']]);
        $sid = (int)$j['server_id']; $pl = json_decode($j['payload'], true) ?: [];
        match ($j['type']) {
            'start' => start($sid, $procs),
            'install' => install($sid, $procs),
            'stop' => stop($sid, $procs, false),
            'kill' => stop($sid, $procs, true),
            'restart' => (function () use ($sid, &$procs) { stop($sid, $procs, false); if (isset($procs[$sid])) $procs[$sid]['restart'] = true; else start($sid, $procs); })(),
            'command' => isset($procs[$sid]) && !$procs[$sid]['installing'] ? fwrite($procs[$sid]['pipes'][0], str_replace(["\r", "\n"], '', (string)($pl['cmd'] ?? '')) . "\n") : console_line($sid, 'error', 'Server is not running'),
            default => null,
        };
    }

    foreach ($procs as $sid => &$p) {
        foreach ([1, 2] as $i) {
            fseek($p['pipes'][$i], 0, SEEK_CUR); // clear EOF so new output is seen
            $chunk = stream_get_contents($p['pipes'][$i]);
            if ($chunk === '' || $chunk === false) continue;
            $p['buf'][$i - 1] .= $chunk;
            $parts = preg_split('/\r\n|\r|\n/', $p['buf'][$i - 1]);
            $p['buf'][$i - 1] = array_pop($parts);
            foreach ($parts as $line) {
                if (trim($line) === '') continue;
                console_line($sid, $i === 1 ? 'info' : 'warn', $line);
                if ($p['game'] === 'minecraft') { // player tracking from the log
                    if (preg_match('/\]: \S+ joined the game/', $line)) q('UPDATE servers SET players=players+1 WHERE id=?', [$sid]);
                    if (preg_match('/\]: \S+ left the game/', $line)) q('UPDATE servers SET players=CASE WHEN players>0 THEN players-1 ELSE 0 END WHERE id=?', [$sid]);
                }
            }
        }
        if ($p['stopping'] && time() - $p['stopping'] > 30) { signal_tree($p['pid'], 'kill'); $p['stopping'] = time(); console_line($sid, 'warn', 'Graceful stop timed out — killed'); }

        $st = proc_get_status($p['proc']);
        if (!$st['running']) {
            $code = $st['exitcode'];
            foreach ($p['pipes'] as $pp) @fclose($pp);
            proc_close($p['proc']);
            if ($p['installing']) {
                $ok = $code === 0;
                q("UPDATE servers SET status=? WHERE id=?", [$ok ? 'offline' : 'error', $sid]);
                console_line($sid, $ok ? 'system' : 'error', $ok ? 'Install finished' : "Install failed (exit $code)");
                log_activity($sid, $ok ? 'Installed' : 'Install failed');
            } else {
                q("UPDATE servers SET status='offline', pid=NULL, players=0, started_at=NULL WHERE id=?", [$sid]);
                $requested = (bool)$p['stopping'];
                $crashed = !$requested && $code !== 0;   // exit 0 on its own = the game shut itself down cleanly
                console_line($sid, $crashed ? 'error' : 'system', $crashed ? "Server crashed (exit $code)" : 'Server stopped');
                log_activity($sid, $crashed ? "Crashed (exit $code)" : 'Stopped');
                if ($crashed && setting('auto_restart', '1') === '1') {
                    if (may_autorestart($sid)) { $p['restart'] = true; console_line($sid, 'system', 'Restarting automatically…'); log_activity($sid, 'Restarted automatically after a crash'); }
                    else console_line($sid, 'error', 'Crashed 3 times in 10 minutes — not restarting again. Fix the problem and start it manually.');
                }
            }
            $restart = !empty($p['restart']);
            unset($procs[$sid]);
            if ($restart) start($sid, $procs);
        }
    }
    unset($p);
    usleep(250_000);
}
