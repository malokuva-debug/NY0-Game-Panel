<?php
declare(strict_types=1);
// Detached worker started by the panel: php bin/addon.php <server id>. Reads data/addons/<id>.json.job, writes status to data/addons/<id>.json.
if (PHP_SAPI !== 'cli') exit(1);
set_time_limit(0);
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/games.php';
require __DIR__ . '/../src/system.php';
require __DIR__ . '/../src/addons.php';

$sid = (int)($argv[1] ?? 0);
$s = $sid ? get_server($sid) : null;
if (!$s) exit(1);
$jf = addon_status_file($sid) . '.job'; $job = is_file($jf) ? (json_decode((string)file_get_contents($jf), true) ?: []) : [];
@unlink($jf);
try {
    $msg = addon_run($s, $job);
    addon_set_status($sid, 'done', $msg);
    log_activity($sid, $msg);
} catch (Throwable $e) {
    console_line($sid, 'error', 'Add-on failed: ' . $e->getMessage());
    addon_set_status($sid, 'error', $e->getMessage());
}
