<?php
declare(strict_types=1);
// One-click add-ons: frameworks (Oxide, Metamod, CounterStrikeSharp, SourceMod), plugin/mod search (Modrinth, uMod),
// install from URL, list/remove, and live plugin reload. Downloads run in a detached worker (bin/addon.php) so the web
// request returns at once and progress shows up in the server console.

const ADDON_MAX = 209715200;   // 200 MB per download

/** Where add-ons live for this server. Null = this server can't take add-ons. */
function addon_profile(array $s): ?array {
    $g = $s['game']; $dist = (string)$s['distribution'];
    switch ($g) {
        case 'minecraft':
            if ($dist === 'vanilla') return ['kind' => 'none', 'note' => 'Vanilla Minecraft cannot load plugins or mods. Create the server with Paper, Purpur or Fabric to use add-ons.'];
            return $dist === 'fabric'
                ? ['kind' => 'modrinth', 'dir' => 'mods', 'ext' => ['jar'], 'type' => 'mod', 'loaders' => ['fabric'], 'label' => 'Mods', 'frameworks' => []]
                : ['kind' => 'modrinth', 'dir' => 'plugins', 'ext' => ['jar'], 'type' => 'plugin', 'loaders' => ['paper', 'purpur', 'spigot', 'bukkit'], 'label' => 'Plugins', 'frameworks' => []];
        case 'rust':
            return ['kind' => 'umod', 'dir' => 'oxide/plugins', 'ext' => ['cs'], 'label' => 'Plugins', 'frameworks' => [
                'oxide' => ['name' => 'Oxide (uMod)', 'desc' => 'The plugin framework Rust plugins are written for.', 'installed' => is_file(server_dir($s['id']) . '/RustDedicated_Data/Managed/Oxide.Core.dll')]]];
        case 'cs2':
            $d = server_dir($s['id']) . '/game/csgo/addons';
            return ['kind' => 'cs2', 'dir' => 'game/csgo/addons/counterstrikesharp/plugins', 'ext' => ['dll'], 'label' => 'Plugins', 'dirs' => true, 'frameworks' => [
                'metamod' => ['name' => 'Metamod:Source', 'desc' => 'Plugin loader. Required by CounterStrikeSharp.', 'installed' => is_dir("$d/metamod")],
                'cssharp' => ['name' => 'CounterStrikeSharp', 'desc' => 'C# plugin framework. Installs Metamod first if needed.', 'installed' => is_dir("$d/counterstrikesharp")]]];
        case 'css': case 'tf2': case 'l4d2':
            $gd = ['css' => 'cstrike', 'tf2' => 'tf', 'l4d2' => 'left4dead2'][$g];
            return ['kind' => 'sm', 'dir' => "$gd/addons/sourcemod/plugins", 'ext' => ['smx'], 'label' => 'Plugins', 'gamedir' => $gd, 'frameworks' => [
                'sourcemod' => ['name' => 'SourceMod + Metamod:Source', 'desc' => 'The standard admin and plugin platform for Source games.', 'installed' => is_dir(server_dir($s['id']) . "/$gd/addons/sourcemod")]]];
        default:
            return ['kind' => 'generic', 'dir' => 'plugins', 'ext' => [], 'label' => 'Files', 'frameworks' => []];
    }
}

// ---------------------------------------------------------------- small helpers
function addon_safe_rel(string $p): ?string {
    $p = trim(str_replace('\\', '/', $p), '/');
    if ($p === '' || str_contains($p, '..') || preg_match('~[\x00-\x1f:*?"<>|]~', $p)) return null;
    return $p;
}
function addon_safe_name(string $n): string { $n = preg_replace('/[^A-Za-z0-9._ +()-]/', '_', basename(str_replace('\\', '/', $n))); return trim((string)$n, '. ') ?: 'file'; }

function addon_http_ok(string $url): void {
    $u = parse_url($url);
    if (!$u || ($u['scheme'] ?? '') !== 'https' || empty($u['host'])) throw new RuntimeException('Only https:// links are allowed.');
    $ips = filter_var($u['host'], FILTER_VALIDATE_IP) ? [$u['host']] : (gethostbynamel($u['host']) ?: []);
    if (!$ips) throw new RuntimeException("Could not resolve {$u['host']}.");
    foreach ($ips as $ip) if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) throw new RuntimeException('Links to private or local addresses are not allowed.');
}

function addon_download(string $url, string $dest): void {
    addon_http_ok($url);
    $ctx = stream_context_create(['http' => ['header' => 'User-Agent: ' . NY0_UA . "\r\n", 'timeout' => 60, 'follow_location' => 1, 'max_redirects' => 5, 'ignore_errors' => true]]);
    $in = @fopen($url, 'rb', false, $ctx);
    if (!$in) throw new RuntimeException("Could not download $url");
    $code = 200; foreach ($http_response_header ?? [] as $h) if (preg_match('~^HTTP/\S+\s+(\d+)~', $h, $m)) $code = (int)$m[1];
    if ($code >= 400) { fclose($in); throw new RuntimeException("Download failed (HTTP $code)"); }
    $out = fopen($dest, 'wb'); $n = 0;
    while (!feof($in)) {
        $b = fread($in, 262144); if ($b === false || $b === '') break;
        $n += strlen($b); if ($n > ADDON_MAX) { fclose($in); fclose($out); @unlink($dest); throw new RuntimeException('File is larger than 200 MB.'); }
        fwrite($out, $b);
    }
    fclose($in); fclose($out);
    if ($n === 0) { @unlink($dest); throw new RuntimeException('The download was empty.'); }
}

function addon_extract(string $file, string $into): void {
    if (!is_dir($into)) mkdir($into, 0775, true);
    $f = strtolower($file); $o = [];
    if (ny0_win()) {
        $cmd = 'powershell -NoProfile -Command ' . escapeshellarg("Expand-Archive -LiteralPath '" . str_replace("'", "''", $file) . "' -DestinationPath '" . str_replace("'", "''", $into) . "' -Force");
    } elseif (str_ends_with($f, '.zip')) $cmd = 'unzip -o -q ' . escapeshellarg($file) . ' -d ' . escapeshellarg($into);
    else $cmd = 'tar -xf ' . escapeshellarg($file) . ' -C ' . escapeshellarg($into);
    exec($cmd . ' 2>&1', $o, $rc);
    if ($rc !== 0) throw new RuntimeException('Could not extract the archive' . (ny0_win() ? '' : ' (is unzip installed?)') . ': ' . trim(implode(' ', array_slice($o, -2))));
}

function addon_is_archive(string $name): bool { return (bool)preg_match('/\.(zip|tar\.gz|tgz|tar\.xz|tar)$/i', $name); }

/** GitHub release asset URL by name pattern. */
function github_asset(string $repo, string $pattern): array {
    $r = http_json("https://api.github.com/repos/$repo/releases/latest");
    foreach ($r['assets'] ?? [] as $a) if (preg_match($pattern, $a['name'])) return [$a['browser_download_url'], $r['tag_name'] ?? ''];
    throw new RuntimeException("No matching download in the latest $repo release");
}
/** AlliedModders "latest" endpoints return the file name as text. */
function alliedmods(string $base, string $drop): string {
    $ctx = stream_context_create(['http' => ['header' => 'User-Agent: ' . NY0_UA . "\r\n", 'timeout' => 20]]);
    $n = trim((string)@file_get_contents("$base/$drop", false, $ctx));
    if ($n === '') throw new RuntimeException("Could not look up the latest download at $base");
    return preg_match('/^[A-Za-z0-9._-]+\.(tar\.gz|zip)$/', $n) ? "$base/$n" : "$base/$drop";   // not a file name: the endpoint serves the archive itself
}

// ---------------------------------------------------------------- search
function addon_search(array $s, string $query): array {
    $p = addon_profile($s) ?? [];
    if (($p['kind'] ?? '') === 'modrinth') {
        $facets = [['project_type:' . $p['type']], array_map(fn($l) => "categories:$l", $p['loaders'])];
        $v = (string)$s['version']; if ($v !== '' && $v !== 'latest' && preg_match('/^\d+(\.\d+)+$/', $v)) $facets[] = ["versions:$v"];
        $d = http_json('https://api.modrinth.com/v2/search?limit=24&index=' . ($query === '' ? 'downloads' : 'relevance') . '&query=' . rawurlencode($query) . '&facets=' . rawurlencode(json_encode($facets)));
        return array_map(fn($h) => ['id' => $h['project_id'], 'title' => $h['title'], 'desc' => $h['description'], 'icon' => $h['icon_url'] ?? '', 'downloads' => (int)$h['downloads'], 'author' => $h['author'] ?? '',
            'page' => 'https://modrinth.com/' . $p['type'] . '/' . $h['slug']], $d['hits'] ?? []);
    }
    if (($p['kind'] ?? '') === 'umod') {
        $d = http_json('https://umod.org/plugins/search.json?query=' . rawurlencode($query) . '&page=1&sort=downloads&sortdir=desc&filter=rust');
        return array_map(fn($h) => ['id' => (string)($h['name'] ?? ''), 'title' => $h['title'] ?? $h['name'], 'desc' => $h['description'] ?? '', 'icon' => $h['icon_url'] ?? '', 'downloads' => (int)($h['downloads'] ?? 0),
            'author' => $h['author'] ?? '', 'url' => $h['download_url'] ?? '', 'page' => 'https://umod.org/plugins/' . ($h['slug'] ?? $h['name'] ?? '')], array_slice($d['data'] ?? [], 0, 24));
    }
    return [];
}

// ---------------------------------------------------------------- what's installed
function addon_list(array $s): array {
    $p = addon_profile($s); if (!$p || empty($p['dir'])) return [];
    $root = server_dir($s['id']) . '/' . $p['dir']; $out = [];
    if (!is_dir($root)) return [];
    foreach (scandir($root) ?: [] as $f) {
        if ($f[0] === '.') continue;
        $full = "$root/$f";
        if (!empty($p['dirs'])) { if (is_dir($full)) $out[] = ['name' => $f, 'file' => $f, 'size' => addon_dir_size($full), 'dir' => true]; continue; }
        if (!is_file($full)) continue;
        $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
        if ($p['ext'] && !in_array($ext, $p['ext'], true)) continue;
        $out[] = ['name' => pathinfo($f, PATHINFO_FILENAME), 'file' => $f, 'size' => filesize($full), 'dir' => false];
    }
    usort($out, fn($a, $b) => strcasecmp($a['name'], $b['name']));
    return $out;
}
function addon_dir_size(string $d): int { $n = 0; foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS)) as $f) $n += $f->getSize(); return $n; }

function addon_remove(array $s, string $file): void {
    $p = addon_profile($s); $file = addon_safe_name($file);
    if (!$p || empty($p['dir'])) throw new RuntimeException('Nothing to remove.');
    $full = server_dir($s['id']) . '/' . $p['dir'] . '/' . $file;
    if (!file_exists($full)) throw new RuntimeException('That file is not installed.');
    is_dir($full) ? rrmdir($full) : unlink($full);
}

// ---------------------------------------------------------------- reload (no restart)
function reload_commands(array $s): array {
    $p = addon_profile($s); $g = GAMES[$s['game']] ?? [];
    switch ($g['reload'] ?? '') {
        case 'minecraft': return $s['distribution'] === 'vanilla' ? [] : [$s['distribution'] === 'fabric' ? 'reload' : 'reload confirm'];
        case 'oxide': return ['oxide.reload *'];
        case 'sm': return ['sm plugins refresh'];
        case 'css': $cmds = []; foreach (addon_list($s) as $pl) if (preg_match('/^[A-Za-z0-9_.-]+$/', $pl['name'])) $cmds[] = 'css_plugins reload ' . $pl['name']; return $cmds;
    }
    return [];
}
function reload_hint(array $s): string {
    $g = GAMES[$s['game']] ?? [];
    return match ($g['reload'] ?? '') {
        'css' => is_dir(server_dir($s['id']) . '/game/csgo/addons/counterstrikesharp') ? 'No CounterStrikeSharp plugins are installed yet.' : 'Install CounterStrikeSharp first.',
        'oxide' => 'Install Oxide first.', '' => 'This game has no live plugin reload - restart the server to load changes.',
        default => 'Nothing to reload.',
    };
}

// ---------------------------------------------------------------- CS2 gameinfo patch (CS2 updates overwrite it, so this also runs at every start)
function cs2_patch_gameinfo(string $dir): bool {
    $f = "$dir/game/csgo/gameinfo.gi";
    if (!is_file($f) || !is_dir("$dir/game/csgo/addons/metamod")) return false;
    $t = (string)file_get_contents($f);
    if (str_contains($t, 'csgo/addons/metamod')) return false;
    $n = preg_replace('/^([ \t]*)Game[ \t]+csgo[ \t]*$/m', "\$1Game\tcsgo/addons/metamod\n\$1Game\tcsgo", $t, 1, $cnt);
    if (!$cnt) return false;
    file_put_contents($f, $n); return true;
}

// ---------------------------------------------------------------- the actual work (runs in bin/addon.php)
function addon_status_file(int $sid): string { $d = NY0_DATA . '/addons'; if (!is_dir($d)) @mkdir($d, 0775, true); return "$d/$sid.json"; }
function addon_status(int $sid): array {
    $f = addon_status_file($sid); $r = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
    if (!is_array($r)) return ['state' => 'idle'];
    if ($r['state'] === 'running' && time() - (int)($r['at'] ?? 0) > 900) { $r['state'] = 'error'; $r['msg'] = 'The installer stopped responding.'; }
    return $r;
}
function addon_set_status(int $sid, string $state, string $msg): void { file_put_contents(addon_status_file($sid), json_encode(['state' => $state, 'msg' => $msg, 'at' => time()])); }

function addon_run(array $s, array $job): string {
    $sid = (int)$s['id']; $dir = server_dir($sid); $say = fn(string $m) => console_line($sid, 'system', $m);
    $tmp = $dir . '/.ny0-tmp'; if (!is_dir($tmp)) mkdir($tmp, 0775, true);
    $op = $job['op'] ?? '';
    try {
        if ($op === 'framework') return addon_framework($s, (string)($job['id'] ?? ''), $tmp, $say);
        $p = addon_profile($s) ?: throw new RuntimeException('This server cannot take add-ons.');

        if ($op === 'modrinth') {
            $id = (string)($job['id'] ?? ''); if (!preg_match('/^[A-Za-z0-9]{6,12}$/', $id)) throw new RuntimeException('Bad project id.');
            $v = (string)$s['version']; $q = 'loaders=' . rawurlencode(json_encode($p['loaders']));
            $vs = [];
            if ($v !== '' && $v !== 'latest') $vs = http_json("https://api.modrinth.com/v2/project/$id/version?$q&game_versions=" . rawurlencode(json_encode([$v])));
            if (!$vs) { $vs = http_json("https://api.modrinth.com/v2/project/$id/version?$q"); if ($vs && $v !== 'latest') $say("Note: no release is tagged for Minecraft $v, using the newest one."); }
            if (!$vs) throw new RuntimeException('No compatible release was found for this server software.');
            $file = null; foreach ($vs[0]['files'] ?? [] as $f) if (!empty($f['primary'])) $file = $f; $file ??= ($vs[0]['files'][0] ?? null);
            if (!$file) throw new RuntimeException('That release has no downloadable file.');
            return addon_place($dir, $tmp, $file['url'], $file['filename'], $p['dir'], false, $say);
        }
        if ($op === 'umod') {
            $url = (string)($job['url'] ?? ''); if (!preg_match('~^https://umod\.org/~', $url)) throw new RuntimeException('Bad plugin link.');
            return addon_place($dir, $tmp, $url, basename(parse_url($url, PHP_URL_PATH) ?: 'plugin.cs'), $p['dir'], false, $say);
        }
        if ($op === 'url') {
            $url = (string)($job['url'] ?? ''); $name = addon_safe_name(basename(parse_url($url, PHP_URL_PATH) ?: 'download'));
            $dest = addon_safe_rel((string)($job['dest'] ?? '')) ?? $p['dir'];
            return addon_place($dir, $tmp, $url, $name, $dest, !empty($job['extract']) || ($p['kind'] === 'cs2' && addon_is_archive($name)) , $say);
        }
        throw new RuntimeException('Unknown add-on action.');
    } finally { rrmdir($tmp); }
}

/** Download $url and put it in $destRel inside the server folder (extracting archives when asked). */
function addon_place(string $dir, string $tmp, string $url, string $name, string $destRel, bool $extract, callable $say): string {
    $name = addon_safe_name($name); $say("Downloading $name...");
    $f = "$tmp/dl-" . bin2hex(random_bytes(4)); addon_download($url, $f);
    $dest = "$dir/$destRel"; if (!is_dir($dest)) mkdir($dest, 0775, true);
    if ($extract && addon_is_archive($name)) { addon_extract($f, $dest); $say("Extracted $name into $destRel"); return "Installed $name"; }
    rename($f, "$dest/$name"); $say("Installed $name"); return "Installed $name";
}

function addon_framework(array $s, string $id, string $tmp, callable $say): string {
    $sid = (int)$s['id']; $dir = server_dir($sid); $win = ny0_win();
    $grab = function (string $url, string $into) use ($tmp, $say) {
        $n = addon_safe_name(basename(parse_url($url, PHP_URL_PATH) ?: 'pkg')); $say("Downloading $n...");
        $f = "$tmp/" . bin2hex(random_bytes(3)) . "-$n"; addon_download($url, $f); addon_extract($f, $into);
    };
    switch ($id) {
        case 'oxide':
            [$url, $ver] = github_asset('OxideMod/Oxide.Rust', $win ? '/^Oxide\.Rust\.zip$/' : '/^Oxide\.Rust-linux\.zip$/');
            $grab($url, $dir); $say("Oxide $ver installed. Restart the server once to load it."); return "Installed Oxide $ver";
        case 'metamod': case 'cssharp':
            if ($s['game'] !== 'cs2') throw new RuntimeException('Only for Counter-Strike 2.');
            if (!is_dir("$dir/game/csgo")) throw new RuntimeException('Install the game files first (Reinstall game files).');
            $mm = 'https://mms.alliedmods.net/mmsdrop/2.0';
            if (!is_dir("$dir/game/csgo/addons/metamod")) $grab(alliedmods($mm, 'mmsource-latest-' . ($win ? 'windows' : 'linux')), "$dir/game/csgo");
            cs2_patch_gameinfo($dir);
            if ($id === 'cssharp') {
                [$url, $ver] = github_asset('roflmuffin/CounterStrikeSharp', $win ? '/^counterstrikesharp-with-runtime-windows-.*\.zip$/' : '/^counterstrikesharp-with-runtime-linux-.*\.zip$/');
                $grab($url, "$dir/game/csgo"); $say("CounterStrikeSharp $ver installed. Restart the server once to load it."); return "Installed CounterStrikeSharp $ver";
            }
            $say('Metamod:Source installed and gameinfo.gi patched. Restart the server once.'); return 'Installed Metamod:Source';
        case 'sourcemod':
            $p = addon_profile($s); $gd = $p['gamedir'] ?? throw new RuntimeException('Not available for this game.');
            if (!is_dir("$dir/$gd")) throw new RuntimeException('Install the game files first (Reinstall game files).');
            $os = $win ? 'windows' : 'linux';
            $grab(alliedmods('https://mms.alliedmods.net/mmsdrop/1.12', "mmsource-latest-$os"), "$dir/$gd");
            $grab(alliedmods('https://sm.alliedmods.net/smdrop/1.12', "sourcemod-latest-$os"), "$dir/$gd");
            $say('SourceMod installed. Restart the server once to load it.'); return 'Installed SourceMod';
    }
    throw new RuntimeException('Unknown framework.');
}

// ---------------------------------------------------------------- launching the worker
function php_cli(): string {
    $b = PHP_BINARY; if ($b && preg_match('~/php[0-9.]*(\.exe)?$~i', $b)) return $b;
    foreach ([PHP_BINDIR . '/php', '/usr/bin/php', '/usr/local/bin/php'] as $c) if (is_executable($c)) return $c;
    return 'php';
}
function addon_start(array $s, array $job): void {
    $sid = (int)$s['id']; $st = addon_status($sid);
    if (($st['state'] ?? '') === 'running') throw new RuntimeException('Another add-on is still installing: ' . ($st['msg'] ?? ''));
    $jf = addon_status_file($sid) . '.job'; file_put_contents($jf, json_encode($job));
    addon_set_status($sid, 'running', 'Starting...');
    $worker = dirname(__DIR__) . '/bin/addon.php';
    if (ny0_win()) { pclose(popen('start /B "" ' . escapeshellarg(php_cli()) . ' ' . escapeshellarg($worker) . " $sid", 'r')); }
    else exec('setsid ' . escapeshellarg(php_cli()) . ' ' . escapeshellarg($worker) . ' ' . $sid . ' >/dev/null 2>&1 &');
}
