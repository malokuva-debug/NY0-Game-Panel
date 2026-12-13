<?php
declare(strict_types=1);
// Host information for the dashboard and the setup wizard. Everything degrades to null when the OS can't tell us.

function fmt_bytes(float|int $b): string {
    $u = ['B', 'KB', 'MB', 'GB', 'TB']; $i = 0; $b = (float)$b;
    while ($b >= 1024 && $i < 4) { $b /= 1024; $i++; }
    return ($i >= 3 ? number_format($b, 1) : number_format($b, $i ? 0 : 0)) . ' ' . $u[$i];
}
function fmt_mb(int $mb): string { return $mb >= 1024 ? rtrim(rtrim(number_format($mb / 1024, 1), '0'), '.') . ' GB' : $mb . ' MB'; }
function fmt_duration(int $s): string {
    if ($s < 60) return $s . 's';
    $d = intdiv($s, 86400); $h = intdiv($s % 86400, 3600); $m = intdiv($s % 3600, 60);
    return $d ? "{$d}d {$h}h" : ($h ? "{$h}h {$m}m" : "{$m}m");
}
function ago(?string $utc): string {
    $t = utc_ts($utc); if (!$t) return '—';
    $d = max(0, time() - $t);
    return $d < 10 ? 'just now' : fmt_duration($d) . ' ago';
}

/** Windows has no /proc — one PowerShell call, cached for a few seconds. */
function win_stats(): array {
    $f = NY0_DATA . '/cache-win.json';
    if (is_file($f) && time() - filemtime($f) < 10) return json_decode((string)file_get_contents($f), true) ?: [];
    $ps = '$o=Get-CimInstance Win32_OperatingSystem;$c=(Get-CimInstance Win32_Processor|Measure-Object LoadPercentage -Average).Average;'
        . '@{cpu=$c;total=$o.TotalVisibleMemorySize;free=$o.FreePhysicalMemory;boot=[int][double]::Parse((Get-Date $o.LastBootUpTime -UFormat %s))}|ConvertTo-Json -Compress';
    $out = (string)@shell_exec('powershell -NoProfile -NonInteractive -Command "' . $ps . '" 2>NUL');
    $d = json_decode($out, true) ?: [];
    @file_put_contents($f, json_encode($d));
    return $d;
}

function cpu_sample(): ?array {
    $l = @file('/proc/stat', FILE_IGNORE_NEW_LINES); if (!$l) return null;
    $n = array_map('intval', preg_split('/\s+/', trim(substr($l[0], 3))));
    return [array_sum($n), ($n[3] ?? 0) + ($n[4] ?? 0)];   // total, idle (+iowait)
}

function host_stats(bool $withCpu = true): array {
    $r = ['os' => PHP_OS_FAMILY, 'cpu' => null, 'cores' => 1, 'load' => null, 'mem_total' => null, 'mem_used' => null, 'uptime' => null,
          'disk_total' => (int)@disk_total_space(NY0_DATA), 'disk_free' => (int)@disk_free_space(NY0_DATA)];
    if (!ny0_win()) {
        if ($withCpu && ($a = cpu_sample())) { usleep(150_000); if ($b = cpu_sample()) { $dt = $b[0] - $a[0]; $r['cpu'] = $dt > 0 ? round(100 * (1 - ($b[1] - $a[1]) / $dt), 1) : 0.0; } }
        $r['cores'] = max(1, preg_match_all('/^processor\s*:/m', (string)@file_get_contents('/proc/cpuinfo')) ?: 1);
        if (function_exists('sys_getloadavg') && ($la = sys_getloadavg())) $r['load'] = array_map(fn($x) => round($x, 2), $la);
        $mi = (string)@file_get_contents('/proc/meminfo');
        if (preg_match('/MemTotal:\s+(\d+)/', $mi, $t) && preg_match('/MemAvailable:\s+(\d+)/', $mi, $av)) { $r['mem_total'] = (int)$t[1] * 1024; $r['mem_used'] = ((int)$t[1] - (int)$av[1]) * 1024; }
        if ($u = @file_get_contents('/proc/uptime')) $r['uptime'] = (int)$u;
    } else {
        $w = win_stats();
        if (isset($w['cpu'])) $r['cpu'] = (float)$w['cpu'];
        if (isset($w['total'], $w['free'])) { $r['mem_total'] = (int)$w['total'] * 1024; $r['mem_used'] = ((int)$w['total'] - (int)$w['free']) * 1024; }
        if (!empty($w['boot'])) $r['uptime'] = max(0, time() - (int)$w['boot']);
        $r['cores'] = (int)(getenv('NUMBER_OF_PROCESSORS') ?: 1);
    }
    $r['disk_used'] = max(0, $r['disk_total'] - $r['disk_free']);
    return $r;
}

function host_mem_total(): ?int {
    if (!ny0_win()) { return preg_match('/MemTotal:\s+(\d+)/', (string)@file_get_contents('/proc/meminfo'), $m) ? (int)$m[1] * 1024 : null; }
    $w = win_stats(); return isset($w['total']) ? (int)$w['total'] * 1024 : null;
}

/** Per process group (Linux): pgid => ['rss' => bytes, 'ticks' => cpu clock ticks]. The supervisor starts every game in its own group (setsid). */
function group_usage(): array {
    if (ny0_win()) return [];
    $out = [];
    foreach (glob('/proc/[0-9]*/stat') ?: [] as $f) {
        $s = @file_get_contents($f); if (!$s) continue;
        $p = strrpos($s, ')'); if ($p === false) continue;
        $fl = explode(' ', trim(substr($s, $p + 2)));          // state ppid pgrp session tty tpgid flags minflt cminflt majflt cmajflt utime stime ...
        $pgrp = (int)($fl[2] ?? 0); if ($pgrp <= 0) continue;
        $statm = @file_get_contents(dirname($f) . '/statm'); if (!$statm) continue;
        $o = &$out[$pgrp]; $o ??= ['rss' => 0, 'ticks' => 0];
        $o['rss'] += (int)(explode(' ', $statm)[1] ?? 0) * 4096; $o['ticks'] += (int)($fl[11] ?? 0) + (int)($fl[12] ?? 0);
        unset($o);
    }
    return $out;
}
function group_rss(): array { return array_map(fn($u) => $u['rss'], group_usage()); }

/** Local network addresses for the setup wizard. */
function detect_ips(): array {
    $out = [];
    if (!function_exists('net_get_interfaces')) return $out;
    foreach ((@net_get_interfaces() ?: []) as $iface => $info) {
        foreach ($info['unicast'] ?? [] as $u) {
            $a = $u['address'] ?? ''; if ($a === '' || !filter_var($a, FILTER_VALIDATE_IP)) continue;
            $v6 = str_contains($a, ':');
            if ($a === '127.0.0.1' || $a === '::1' || str_starts_with($a, '169.254.') || str_starts_with(strtolower($a), 'fe80')) continue;
            $out[] = ['address' => $a, 'iface' => $iface, 'v6' => $v6, 'public' => (bool)filter_var($a, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)];
        }
    }
    return $out;
}

function detect_public_ip(): ?string {
    $ctx = stream_context_create(['http' => ['timeout' => 4, 'header' => 'User-Agent: ' . NY0_UA . "\r\n"]]);
    foreach (['https://api.ipify.org', 'https://ifconfig.me/ip'] as $u) {
        $ip = trim((string)@file_get_contents($u, false, $ctx));
        if (filter_var($ip, FILTER_VALIDATE_IP)) return $ip;
    }
    return null;
}

function valid_host(string $h): bool {
    return filter_var($h, FILTER_VALIDATE_IP) !== false || (bool)preg_match('/^(?=.{1,253}$)([A-Za-z0-9]([A-Za-z0-9-]{0,61}[A-Za-z0-9])?\.)*[A-Za-z0-9]([A-Za-z0-9-]{0,61}[A-Za-z0-9])?$/', $h);
}
