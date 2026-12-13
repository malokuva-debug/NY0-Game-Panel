<?php
declare(strict_types=1);
// The game catalog. Every entry says how to install, launch, stop, query, change map and reload plugins for one game.
// Anything not listed can still be run with "Steam (any App ID)" or "Custom command".

const NY0_UA = 'NY0-Panel-PHP/1.0 (self-hosted game server panel)';

const GAME_CATS = ['Minecraft', 'Shooters', 'Survival', 'Co-op & Sandbox', 'Anything else'];

const MC_DISTS = ['paper' => 'Paper', 'purpur' => 'Purpur', 'fabric' => 'Fabric', 'vanilla' => 'Vanilla'];

// glyph = generic symbol drawn on the tile; color = tile tint. Official artwork can be uploaded per game in Settings.
// win = also runs on a Windows host. maxp = player slots (not asked for). q = how the player count is read.
const GAMES = [
    'minecraft' => ['name' => 'Minecraft: Java Edition', 'cat' => 'Minecraft', 'glyph' => 'cube', 'color' => '#4c9a3a', 'port' => 25565, 'win' => true, 'stop' => 'stop', 'blurb' => 'Paper, Purpur, Fabric or Vanilla',
        'addons' => 'modrinth', 'reload' => 'minecraft', 'fields' => [['key' => 'motd', 'label' => 'MOTD', 'type' => 'text']]],
    'velocity'  => ['name' => 'Velocity proxy', 'cat' => 'Minecraft', 'glyph' => 'network', 'color' => '#0ea5e9', 'port' => 25577, 'win' => true, 'stop' => 'end', 'blurb' => 'Modern Minecraft proxy for networks', 'addons' => 'generic'],

    'cs2'       => ['name' => 'Counter-Strike 2', 'cat' => 'Shooters', 'glyph' => 'crosshair', 'color' => '#e08a1e', 'port' => 27015, 'win' => true, 'steam' => 730, 'stop' => 'quit', 'q' => 'a2s', 'blurb' => 'Competitive, casual, wingman, deathmatch',
        'addons' => 'cs2', 'reload' => 'css', 'fields' => [['key' => 'gslt', 'label' => 'Steam login token (GSLT)', 'type' => 'text', 'help' => 'Optional. Needed to show up in the public server list.']],
        'maps' => ['de_dust2' => 'Dust II', 'de_mirage' => 'Mirage', 'de_inferno' => 'Inferno', 'de_nuke' => 'Nuke', 'de_overpass' => 'Overpass', 'de_ancient' => 'Ancient', 'de_anubis' => 'Anubis', 'de_vertigo' => 'Vertigo', 'de_train' => 'Train', 'cs_office' => 'Office', 'cs_italy' => 'Italy'],
        'modes' => ['casual' => ['Casual', ['t' => 0, 'm' => 0]], 'competitive' => ['Competitive', ['t' => 0, 'm' => 1]], 'wingman' => ['Wingman', ['t' => 0, 'm' => 2]], 'deathmatch' => ['Deathmatch', ['t' => 1, 'm' => 2]], 'armsrace' => ['Arms Race', ['t' => 1, 'm' => 0]], 'demolition' => ['Demolition', ['t' => 1, 'm' => 1]]],
        'live' => ['game_type {t}', 'game_mode {m}', 'changelevel {map}'], 'default_map' => 'de_dust2', 'default_mode' => 'casual'],
    'css'       => ['name' => 'Counter-Strike: Source', 'cat' => 'Shooters', 'glyph' => 'crosshair', 'color' => '#c2761d', 'port' => 27016, 'steam' => 232330, 'stop' => 'quit', 'q' => 'a2s', 'blurb' => 'The classic Source version', 'addons' => 'sourcemod', 'reload' => 'sm', 'maxp' => 24,
        'fields' => [['key' => 'gslt', 'label' => 'Steam login token (GSLT)', 'type' => 'text', 'help' => 'Optional.']],
        'maps' => ['de_dust2' => 'Dust II', 'de_dust' => 'Dust', 'de_inferno' => 'Inferno', 'de_nuke' => 'Nuke', 'de_train' => 'Train', 'de_aztec' => 'Aztec', 'de_cbble' => 'Cobble', 'de_piranesi' => 'Piranesi', 'de_prodigy' => 'Prodigy', 'cs_office' => 'Office', 'cs_italy' => 'Italy', 'cs_assault' => 'Assault', 'cs_militia' => 'Militia', 'cs_havana' => 'Havana'],
        'live' => ['changelevel {map}'], 'default_map' => 'de_dust2'],
    'tf2'       => ['name' => 'Team Fortress 2', 'cat' => 'Shooters', 'glyph' => 'shield', 'color' => '#b8452a', 'port' => 27017, 'steam' => 232250, 'stop' => 'quit', 'q' => 'a2s', 'blurb' => 'Class-based team shooter', 'addons' => 'sourcemod', 'reload' => 'sm', 'maxp' => 24,
        'fields' => [['key' => 'gslt', 'label' => 'Steam login token (GSLT)', 'type' => 'text', 'help' => 'Optional.']],
        'maps' => ['cp_badlands' => 'Badlands', 'cp_dustbowl' => 'Dustbowl', 'cp_granary' => 'Granary', 'cp_process_final' => 'Process', 'cp_snakewater_final1' => 'Snakewater', 'cp_sunshine' => 'Sunshine', 'ctf_2fort' => '2Fort', 'ctf_turbine' => 'Turbine', 'koth_harvest_final' => 'Harvest', 'koth_viaduct' => 'Viaduct', 'koth_nucleus' => 'Nucleus', 'pl_badwater' => 'Badwater', 'pl_goldrush' => 'Goldrush', 'pl_upward' => 'Upward', 'pl_barnblitz' => 'Barnblitz', 'plr_hightower' => 'Hightower', 'plr_pipeline' => 'Pipeline'],
        'live' => ['changelevel {map}'], 'default_map' => 'cp_badlands'],
    'l4d2'      => ['name' => 'Left 4 Dead 2', 'cat' => 'Shooters', 'glyph' => 'skull', 'color' => '#9f2f2f', 'port' => 27018, 'steam' => 222860, 'stop' => 'quit', 'q' => 'a2s', 'blurb' => 'Co-op zombie campaigns', 'addons' => 'sourcemod', 'reload' => 'sm', 'maxp' => 8,
        'maps' => ['c1m1_hotel' => 'Dead Center', 'c2m1_highway' => 'Dark Carnival', 'c3m1_plankcountry' => 'Swamp Fever', 'c4m1_milltown_a' => 'Hard Rain', 'c5m1_waterfront' => 'The Parish', 'c6m1_riverbank' => 'The Passing', 'c7m1_docks' => 'The Sacrifice', 'c8m1_apartment' => 'No Mercy', 'c9m1_alleys' => 'Crash Course', 'c10m1_caves' => 'Death Toll', 'c11m1_greenhouse' => 'Dead Air', 'c12m1_hilltop' => 'Blood Harvest', 'c13m1_alpinecreek' => 'Cold Stream', 'c14m1_junkyard' => 'The Last Stand'],
        'modes' => ['coop' => ['Co-op', ['g' => 'coop']], 'versus' => ['Versus', ['g' => 'versus']], 'survival' => ['Survival', ['g' => 'survival']], 'realism' => ['Realism', ['g' => 'realism']], 'scavenge' => ['Scavenge', ['g' => 'scavenge']]],
        'live' => ['mp_gamemode {g}', 'changelevel {map}'], 'default_map' => 'c1m1_hotel', 'default_mode' => 'coop'],
    'gmod'      => ['name' => "Garry's Mod", 'cat' => 'Co-op & Sandbox', 'glyph' => 'wrench', 'color' => '#3b82c4', 'port' => 27019, 'steam' => 4020, 'stop' => 'quit', 'q' => 'a2s', 'blurb' => 'Sandbox with a huge add-on scene', 'addons' => 'generic', 'maxp' => 16,
        'maps' => ['gm_construct' => 'Construct', 'gm_flatgrass' => 'Flatgrass', 'gm_bigcity' => 'Big City'], 'live' => ['changelevel {map}'], 'default_map' => 'gm_construct'],

    'rust'      => ['name' => 'Rust', 'cat' => 'Survival', 'glyph' => 'gear', 'color' => '#c4572a', 'port' => 28015, 'win' => true, 'steam' => 258550, 'stop' => 'quit', 'blurb' => 'Oxide / uMod plugins supported', 'addons' => 'oxide', 'reload' => 'oxide',
        'modes' => ['2000' => ['Tiny (2000)', ['w' => 2000]], '3000' => ['Small (3000)', ['w' => 3000]], '3500' => ['Medium (3500)', ['w' => 3500]], '4000' => ['Standard (4000)', ['w' => 4000]], '4500' => ['Large (4500)', ['w' => 4500]]], 'seed' => true, 'default_mode' => '3500'],
    'valheim'   => ['name' => 'Valheim', 'cat' => 'Survival', 'glyph' => 'axe', 'color' => '#5a7fa8', 'port' => 2456, 'win' => true, 'steam' => 896660, 'stop' => '', 'q' => 'a2s', 'qoff' => 1, 'blurb' => 'Co-op Viking survival', 'addons' => 'generic',
        'fields' => [['key' => 'password', 'label' => 'Password', 'type' => 'text', 'min' => 5, 'required' => true, 'help' => 'At least 5 characters.']]],
    'ark'       => ['name' => 'ARK: Survival Evolved', 'cat' => 'Survival', 'glyph' => 'mountain', 'color' => '#3f9b6f', 'port' => 7777, 'steam' => 376030, 'stop' => 'DoExit', 'q' => 'a2s', 'blurb' => 'Dinosaur survival', 'addons' => 'generic', 'maxp' => 30,
        'fields' => [['key' => 'password', 'label' => 'Server password', 'type' => 'text'], ['key' => 'admin_password', 'label' => 'Admin password', 'type' => 'text', 'auto' => true]],
        'maps' => ['TheIsland' => 'The Island', 'TheCenter' => 'The Center', 'ScorchedEarth_P' => 'Scorched Earth', 'Ragnarok' => 'Ragnarok', 'Aberration_P' => 'Aberration', 'Extinction' => 'Extinction', 'Valguero_P' => 'Valguero', 'Genesis' => 'Genesis', 'CrystalIsles' => 'Crystal Isles', 'LostIsland' => 'Lost Island', 'Fjordur' => 'Fjordur'], 'default_map' => 'TheIsland'],
    '7dtd'      => ['name' => '7 Days to Die', 'cat' => 'Survival', 'glyph' => 'skull', 'color' => '#b04a3a', 'port' => 26900, 'steam' => 294420, 'stop' => '', 'blurb' => 'Zombie survival and crafting', 'addons' => 'generic'],
    'zomboid'   => ['name' => 'Project Zomboid', 'cat' => 'Survival', 'glyph' => 'skull', 'color' => '#7a8a3a', 'port' => 16261, 'steam' => 380870, 'stop' => 'quit', 'blurb' => 'Isometric zombie survival', 'addons' => 'generic',
        'fields' => [['key' => 'admin_password', 'label' => 'Admin password', 'type' => 'text', 'auto' => true, 'required' => true, 'min' => 4]]],
    'palworld'  => ['name' => 'Palworld', 'cat' => 'Survival', 'glyph' => 'ball', 'color' => '#2fa3c9', 'port' => 8211, 'steam' => 2394010, 'stop' => '', 'blurb' => 'Creature-collecting survival', 'addons' => 'generic', 'maxp' => 32,
        'fields' => [['key' => 'password', 'label' => 'Server password', 'type' => 'text']]],
    'unturned'  => ['name' => 'Unturned', 'cat' => 'Survival', 'glyph' => 'person', 'color' => '#c9a227', 'port' => 27020, 'steam' => 1110390, 'stop' => 'shutdown', 'blurb' => 'Blocky zombie survival', 'addons' => 'generic'],

    'satisfactory' => ['name' => 'Satisfactory', 'cat' => 'Co-op & Sandbox', 'glyph' => 'factory', 'color' => '#d98324', 'port' => 7777, 'steam' => 1690800, 'stop' => '', 'blurb' => 'Factory building', 'addons' => 'generic'],
    'factorio'  => ['name' => 'Factorio', 'cat' => 'Co-op & Sandbox', 'glyph' => 'factory', 'color' => '#c97f3b', 'port' => 34197, 'stop' => '', 'blurb' => 'Headless server, latest stable', 'addons' => 'generic'],

    'steam'     => ['name' => 'Steam game (any App ID)', 'cat' => 'Anything else', 'glyph' => 'server', 'color' => '#4b6a8f', 'port' => 27015, 'stop' => '', 'blurb' => 'Installs any dedicated server from SteamCMD', 'addons' => 'generic',
        'fields' => [['key' => 'appid', 'label' => 'Steam App ID of the dedicated server', 'type' => 'number', 'required' => true, 'help' => 'Find it on steamdb.info. Anonymous login only.'], ['key' => 'beta', 'label' => 'Beta branch (optional)', 'type' => 'text']], 'needs_startup' => true],
    'custom'    => ['name' => 'Custom command', 'cat' => 'Anything else', 'glyph' => 'terminal', 'color' => '#6b7280', 'port' => 8080, 'win' => true, 'stop' => '', 'blurb' => 'Run any program you upload', 'addons' => 'generic', 'needs_startup' => true],
];

function game(string $id): ?array { return GAMES[$id] ?? null; }
function game_available(string $id): bool { return isset(GAMES[$id]) && (!ny0_win() || !empty(GAMES[$id]['win'])); }
function game_label(string $id): string { return GAMES[$id]['name'] ?? $id; }
function game_fields(string $id): array { return GAMES[$id]['fields'] ?? []; }
function games_by_category(): array {
    $out = []; foreach (GAME_CATS as $c) $out[$c] = [];
    foreach (GAMES as $id => $g) if (game_available($id)) $out[$g['cat']][$id] = $g;
    return array_filter($out);
}

/** Heap for Java servers, chosen automatically: about half the machine's RAM, 1-12 GB. Nobody has to type a number. */
function auto_heap_mb(): int {
    $t = host_mem_total();
    return $t ? (int)max(1024, min(12288, $t / 1048576 * 0.5)) : 2048;
}

function http_json(string $url): array {
    $ctx = stream_context_create(['http' => ['header' => "User-Agent: " . NY0_UA . "\r\nAccept: application/json\r\n", 'timeout' => 20]]);
    $raw = @file_get_contents($url, false, $ctx);
    if ($raw === false) throw new RuntimeException("Could not reach $url");
    return json_decode($raw, true) ?: throw new RuntimeException("Bad JSON from $url");
}

/** Resolve a PaperMC-hosted project (paper, velocity). Returns [url, version]. */
function resolve_papermc(string $project, string $version): array {
    $latest = $version === '' || $version === 'latest';
    $p = http_json("https://fill.papermc.io/v3/projects/$project");
    $candidates = $latest ? array_merge(...array_values($p['versions'])) : [$version];   // newest first
    foreach ($candidates as $v) {
        try { $builds = http_json("https://fill.papermc.io/v3/projects/$project/versions/" . rawurlencode($v) . '/builds'); } catch (Throwable) { continue; }
        foreach ($builds as $b) if (($b['channel'] ?? '') === 'STABLE' && isset($b['downloads']['server:default']['url'])) return [$b['downloads']['server:default']['url'], $v];
    }
    throw new RuntimeException("No stable $project build found");
}

/** Resolve the server jar for a Minecraft distribution. Returns [url, version]. */
function resolve_minecraft(string $dist, string $version): array {
    $latest = $version === '' || $version === 'latest';
    switch ($dist) {
        case 'vanilla':
            $m = http_json('https://piston-meta.mojang.com/mc/game/version_manifest_v2.json');
            $v = $latest ? $m['latest']['release'] : $version;
            foreach ($m['versions'] as $e) if ($e['id'] === $v) return [http_json($e['url'])['downloads']['server']['url'], $v];
            throw new RuntimeException("Unknown Minecraft version $v");
        case 'purpur':
            $vs = http_json('https://api.purpurmc.io/v2/purpur')['versions'] ?? [];
            $v = $latest ? end($vs) : $version;
            if (!$v || !in_array($v, $vs, true)) throw new RuntimeException("Purpur has no build for $version");
            return ["https://api.purpurmc.io/v2/purpur/$v/latest/download", $v];
        case 'fabric':
            $stable = fn(array $l) => (array_values(array_filter($l, fn($x) => !empty($x['stable'])))[0]['version'] ?? throw new RuntimeException('Fabric metadata is empty'));
            $v = $latest ? $stable(http_json('https://meta.fabricmc.net/v2/versions/game')) : $version;
            $loader = $stable(http_json('https://meta.fabricmc.net/v2/versions/loader')); $inst = $stable(http_json('https://meta.fabricmc.net/v2/versions/installer'));
            return ["https://meta.fabricmc.net/v2/versions/loader/" . rawurlencode($v) . "/$loader/$inst/server/jar", $v];
        default:
            return resolve_papermc('paper', $version);
    }
}

/** Install script for this OS. Returns [shell ('bash'|'powershell'), script, version]. */
function install_script(array $s): array {
    $g = GAMES[$s['game']] ?? throw new RuntimeException('Unknown game');
    $c = $s['config']; $ps = fn(string $v) => "'" . str_replace("'", "''", $v) . "'";
    $app = $g['steam'] ?? ($s['game'] === 'steam' ? (int)($c['appid'] ?? 0) : 0);
    $beta = $s['game'] === 'steam' ? preg_replace('/[^A-Za-z0-9_.-]/', '', (string)($c['beta'] ?? '')) : '';
    if ($s['game'] === 'steam' && $app <= 0) throw new RuntimeException('Enter the Steam App ID in Settings first');
    if (ny0_win() && empty($g['win'])) throw new RuntimeException($g['name'] . ' needs a Linux host');

    if (ny0_win()) {
        $head = "\$ErrorActionPreference='Stop'; \$ProgressPreference='SilentlyContinue'\n[Net.ServicePointManager]::SecurityProtocol=[Net.SecurityProtocolType]::Tls12\nSet-Location \$env:NY0_SERVER_DIR\n";
        if ($app) {
            return ['powershell', $head . <<<PS
\$SC = Join-Path \$env:NY0_TOOLS 'steamcmd'
if (-not (Test-Path "\$SC\\steamcmd.exe")) { New-Item -ItemType Directory -Force \$SC | Out-Null; Invoke-WebRequest https://steamcdn-a.akamaihd.net/client/installer/steamcmd.zip -OutFile "\$SC\\steamcmd.zip" -UseBasicParsing; Expand-Archive "\$SC\\steamcmd.zip" \$SC -Force }
\$ok = \$false; foreach (\$i in 1..3) { & "\$SC\\steamcmd.exe" +force_install_dir \$env:NY0_SERVER_DIR +login anonymous +app_update $app validate +quit; if (\$LASTEXITCODE -eq 0) { \$ok = \$true; break }; Start-Sleep 3 }
if (-not \$ok) { throw 'SteamCMD failed' }
Write-Output 'Install complete'

PS, $s['version']];
        }
        if (in_array($s['game'], ['minecraft', 'velocity'], true)) {
            [$url, $v] = $s['game'] === 'velocity' ? resolve_papermc('velocity', $s['version']) : resolve_minecraft($s['distribution'], $s['version']);
            return ['powershell', $head . "Invoke-WebRequest -Uri " . $ps($url) . " -OutFile 'server.jar' -UseBasicParsing -UserAgent " . $ps(NY0_UA) . "\nWrite-Output 'Installed $v'\n", $v];
        }
        return ['powershell', $head . "Write-Output 'Custom server - upload files and set a startup command.'\n", $s['version']];
    }

    $head = "set -euo pipefail\ncd \"\$NY0_SERVER_DIR\"\nUA=" . escapeshellarg(NY0_UA) . "\n";
    if ($app) {
        $betaArg = $beta !== '' ? " -beta $beta" : '';
        return ['bash', $head . <<<BASH
SC="\$NY0_TOOLS/steamcmd"
if [ ! -x "\$SC/steamcmd.sh" ]; then mkdir -p "\$SC"; curl -fsSL -A "\$UA" https://steamcdn-a.akamaihd.net/client/installer/steamcmd_linux.tar.gz | tar -xz -C "\$SC"; fi
ok=0; for i in 1 2 3; do "\$SC/steamcmd.sh" +force_install_dir "\$NY0_SERVER_DIR" +login anonymous +app_update $app$betaArg validate +quit && { ok=1; break; }; sleep 3; done
[ "\$ok" = 1 ] || { echo "SteamCMD failed - re-run install.sh to add 32-bit libraries"; exit 1; }
mkdir -p "\$HOME/.steam/sdk64" "\$HOME/.steam/sdk32"
[ -f "\$SC/linux64/steamclient.so" ] && ln -sf "\$SC/linux64/steamclient.so" "\$HOME/.steam/sdk64/steamclient.so"
[ -f "\$SC/linux32/steamclient.so" ] && ln -sf "\$SC/linux32/steamclient.so" "\$HOME/.steam/sdk32/steamclient.so"
echo "Install complete"

BASH, $s['version']];
    }
    if (in_array($s['game'], ['minecraft', 'velocity'], true)) {
        [$url, $v] = $s['game'] === 'velocity' ? resolve_papermc('velocity', $s['version']) : resolve_minecraft($s['distribution'], $s['version']);
        return ['bash', $head . 'curl -fL --retry 3 -A "$UA" -o server.jar.tmp ' . escapeshellarg($url) . " && mv server.jar.tmp server.jar\n"
            . "command -v java >/dev/null || echo 'WARNING: install Java 21+ before starting'\necho 'Installed $v'\n", $v];
    }
    if ($s['game'] === 'factorio') {
        return ['bash', $head . 'curl -fL --retry 3 -A "$UA" -o factorio.tar.xz https://factorio.com/get-download/stable/headless/linux64 && tar -xJf factorio.tar.xz --strip-components=1 && rm factorio.tar.xz' . "\n"
            . "mkdir -p saves\necho 'Installed Factorio (latest stable)'\n", 'stable'];
    }
    return ['bash', $head . "echo 'Custom server - upload files and set a startup command.'\n", $s['version']];
}

/** argv launch (no shell) - only the user's own startup command and Factorio's first-run map creation use sh -c. */
function launch_spec(array $s): array {
    $g = $s['game']; $c = $s['config']; $P = (string)$s['port']; $name = mb_substr($s['name'], 0, 60); $ip = (string)($s['ip'] ?? '');
    $w = ny0_win(); $info = GAMES[$g] ?? throw new RuntimeException('Unknown game');
    $bind = ['NY0_SERVER_IP' => $ip, 'NY0_SERVER_PORT' => $P];   // also exposed to custom startup commands
    if (trim($s['startup']) !== '') return ['argv' => $w ? ['cmd', '/C', $s['startup']] : ['sh', '-c', $s['startup']], 'env' => $bind, 'stop' => $info['stop']];
    if ($w && empty($info['win'])) throw new RuntimeException($info['name'] . ' needs a Linux host');
    $map = (string)($c['map'] ?? $info['default_map'] ?? ''); $mode = (string)($c['mode'] ?? $info['default_mode'] ?? '');
    $vars = $mode !== '' && isset($info['modes'][$mode]) ? $info['modes'][$mode][1] : [];
    $maxp = (int)($info['maxp'] ?? 20);
    $gslt = trim((string)($c['gslt'] ?? ''));
    $srcds = fn(string $game) => array_merge(['./srcds_run', '-game', $game, '-console', '-norestart', '-port', $P], $ip !== '' ? ['+ip', $ip] : [], ['+maxplayers', (string)$maxp, '+hostname', $name],
        $gslt !== '' ? ['+sv_setsteamaccount', $gslt] : [], $map !== '' ? ['+map', $map] : []);

    $spec = match ($g) {
        'minecraft' => ['argv' => [setting('java_path', 'java') ?: 'java', '-Xms' . max(256, intdiv(auto_heap_mb(), 2)) . 'M', '-Xmx' . auto_heap_mb() . 'M', '-XX:+UseG1GC', '-jar', 'server.jar', 'nogui'], 'env' => []],
        'velocity'  => ['argv' => [setting('java_path', 'java') ?: 'java', '-Xms128M', '-Xmx512M', '-XX:+UseG1GC', '-jar', 'server.jar'], 'env' => []],
        'cs2' => ['argv' => array_merge([$w ? 'game\\bin\\win64\\cs2.exe' : './game/cs2.sh', '-dedicated', '-console', '-usercon', '-port', $P], $ip !== '' ? ['-ip', $ip] : [],
                     ['+game_type', (string)($vars['t'] ?? 0), '+game_mode', (string)($vars['m'] ?? 0), '+map', $map ?: 'de_dust2', '+hostname', $name], $gslt !== '' ? ['+sv_setsteamaccount', $gslt] : []), 'env' => []],
        'css' => ['argv' => $srcds('cstrike'), 'env' => []],
        'tf2' => ['argv' => $srcds('tf'), 'env' => []],
        'l4d2' => ['argv' => array_merge($srcds('left4dead2'), ['+mp_gamemode', (string)($vars['g'] ?? 'coop')]), 'env' => []],
        'gmod' => ['argv' => array_merge($srcds('garrysmod'), ['+gamemode', 'sandbox']), 'env' => []],
        'rust' => ['argv' => array_merge([$w ? 'RustDedicated.exe' : './RustDedicated', '-batchmode', '-nographics', '+server.port', $P], $ip !== '' ? ['+server.ip', $ip] : [],
                     ['+server.hostname', $name, '+server.identity', 'ny0', '+server.worldsize', (string)($vars['w'] ?? 3500), '+server.seed', (string)((int)($c['seed'] ?? 0) ?: 12345)]),
                   'env' => ['LD_LIBRARY_PATH' => './RustDedicated_Data/Plugins/x86_64:.']],
        'valheim' => ['argv' => [$w ? 'valheim_server.exe' : './valheim_server.x86_64', '-nographics', '-batchmode', '-name', $name, '-port', $P, '-world', 'Dedicated', '-password', $c['password'] ?? '', '-public', '1'],
                      'env' => ['LD_LIBRARY_PATH' => './linux64', 'SteamAppId' => '892970']],   // Valheim has no bind-address flag
        'ark' => ['argv' => ['./ShooterGame/Binaries/Linux/ShooterGameServer', ($map ?: 'TheIsland') . '?listen?SessionName=' . str_replace(['?', ' '], ['', '_'], $name) . "?Port=$P?QueryPort=" . (27015 + max(0, (int)$P - 7777)) . "?MaxPlayers=$maxp"
                     . (($c['password'] ?? '') !== '' ? '?ServerPassword=' . $c['password'] : '') . '?ServerAdminPassword=' . ($c['admin_password'] ?? 'changeme'), '-server', '-log', '-NoBattlEye'], 'env' => []],
        '7dtd' => ['argv' => ['./7DaysToDieServer.x86_64', '-logfile', '/dev/stdout', '-quit', '-batchmode', '-nographics', '-dedicated', '-configfile=serverconfig.xml'], 'env' => ['LD_LIBRARY_PATH' => '.']],
        'zomboid' => ['argv' => ['./start-server.sh', '-servername', 'ny0', '-adminpassword', (string)($c['admin_password'] ?? 'changeme'), '-port', $P], 'env' => []],
        'palworld' => ['argv' => array_merge(['./PalServer.sh', "-port=$P", "-publicport=$P", '-servername=' . $name, "-players=$maxp", '-useperfthreads', '-NoAsyncLoadingThread', '-UseMultithreadForDS'],
                     ($c['password'] ?? '') !== '' ? ['-serverpassword=' . $c['password']] : [], $ip !== '' ? ["-publicip=$ip"] : []), 'env' => []],
        'satisfactory' => ['argv' => array_merge(['./FactoryServer.sh', "-Port=$P", '-unattended', '-log'], $ip !== '' ? ["-multihome=$ip"] : []), 'env' => []],
        'unturned' => ['argv' => ['./Unturned_Headless.x86_64', '-batchmode', '-nographics', '+InternetServer/ny0'], 'env' => ['LD_LIBRARY_PATH' => './linux64:.']],
        'factorio' => ['argv' => ['sh', '-c', '[ -f saves/ny0.zip ] || ./bin/x64/factorio --create saves/ny0.zip; exec ./bin/x64/factorio --start-server saves/ny0.zip --port "$NY0_SERVER_PORT"' . ($ip !== '' ? ' --bind "$NY0_SERVER_IP"' : '')], 'env' => []],
        default => throw new RuntimeException('Set a startup command for this server first (Settings > Advanced)'),
    };
    $spec['stop'] = $info['stop'];
    $spec['env'] += $bind;
    return $spec;
}

/** Returns an error string if the server can't start yet. */
function preflight(array $s): ?string {
    $c = $s['config'];
    if ($s['game'] === 'minecraft' && empty($c['eula'])) return 'Accept the Minecraft EULA in Settings first (https://aka.ms/MinecraftEULA).';
    foreach (game_fields($s['game']) as $f) {
        $v = trim((string)($c[$f['key']] ?? ''));
        if (!empty($f['required']) && $v === '') return $f['label'] . ' is required (Settings).';
        if (!empty($f['min']) && $v !== '' && strlen($v) < $f['min']) return $f['label'] . ' needs at least ' . $f['min'] . ' characters (Settings).';
    }
    if (!empty(GAMES[$s['game']]['needs_startup']) && trim($s['startup']) === '') return 'Set a startup command in Settings > Advanced first.';
    return null;
}

/** Write config files the game reads (keeps unmanaged keys). */
function write_game_config(array $s, string $dir): void {
    if ($s['game'] === 'minecraft') {
        file_put_contents("$dir/eula.txt", 'eula=' . (!empty($s['config']['eula']) ? 'true' : 'false') . "\n");
        $managed = ['server-port' => $s['port'], 'motd' => str_replace(["\r", "\n"], ' ', $s['config']['motd'] ?? $s['name']), 'server-ip' => $s['ip'] ?? ''];
        $out = [];
        foreach (is_file("$dir/server.properties") ? file("$dir/server.properties", FILE_IGNORE_NEW_LINES) : [] as $line) {
            $k = trim(explode('=', $line, 2)[0]);
            if (array_key_exists($k, $managed)) { $out[] = "$k=" . $managed[$k]; unset($managed[$k]); } else $out[] = $line;
        }
        foreach ($managed as $k => $v) $out[] = "$k=$v";
        file_put_contents("$dir/server.properties", implode("\n", $out) . "\n");
    } elseif ($s['game'] === 'velocity' && is_file("$dir/velocity.toml")) {
        $t = (string)file_get_contents("$dir/velocity.toml");
        file_put_contents("$dir/velocity.toml", preg_replace('/^bind\s*=.*$/m', 'bind = "' . ($s['ip'] !== '' ? $s['ip'] : '0.0.0.0') . ':' . (int)$s['port'] . '"', $t, 1));
    } elseif ($s['game'] === 'cs2') {
        if (cs2_patch_gameinfo($dir)) console_line((int)$s['id'], 'system', 'Re-applied the Metamod entry in gameinfo.gi (CS2 updates reset it)');
    } elseif ($s['game'] === '7dtd' && is_file("$dir/serverconfig.xml")) {
        $x = (string)file_get_contents("$dir/serverconfig.xml");
        $x = preg_replace('/(name="ServerPort"\s+value=")[^"]*(")/', '${1}' . (int)$s['port'] . '${2}', $x);
        $x = preg_replace('/(name="ServerName"\s+value=")[^"]*(")/', '${1}' . htmlspecialchars($s['name'], ENT_QUOTES) . '${2}', $x);
        file_put_contents("$dir/serverconfig.xml", $x);
    }
}

/** UDP port used to ask the game how many players are online, or null if it can't be asked. */
function query_port(array $s): ?int {
    $g = GAMES[$s['game']] ?? null;
    if (!$g || ($g['q'] ?? '') !== 'a2s') return null;
    return $s['game'] === 'ark' ? 27015 + max(0, (int)$s['port'] - 7777) : (int)$s['port'] + (int)($g['qoff'] ?? 0);
}

/** Valve A2S_INFO query. Returns ['players'=>n,'max'=>n,'map'=>name] or null. */
function a2s_info(string $host, int $port): ?array {
    $sock = @stream_socket_client("udp://$host:$port", $e, $es, 1.0);
    if (!$sock) return null;
    stream_set_timeout($sock, 0, 600000);
    $req = "\xFF\xFF\xFF\xFFTSource Engine Query\0";
    fwrite($sock, $req); $r = fread($sock, 1400);
    if ($r !== false && strlen($r) >= 9 && $r[4] === 'A') { fwrite($sock, $req . substr($r, 5, 4)); $r = fread($sock, 1400); }   // challenge
    fclose($sock);
    if (!$r || strlen($r) < 6 || $r[4] !== 'I') return null;
    $o = 6; $parts = [];
    for ($i = 0; $i < 4; $i++) { $end = strpos($r, "\0", $o); if ($end === false) return null; $parts[] = substr($r, $o, $end - $o); $o = $end + 1; }
    if (strlen($r) < $o + 5) return null;
    return ['map' => $parts[1], 'players' => ord($r[$o + 2]), 'max' => ord($r[$o + 3])];
}

// ---------------------------------------------------------------- map / mode picker
/** What the "Change map" dialog offers for this game, or null if the game has nothing to pick. */
function map_options(array $s): ?array {
    $g = GAMES[$s['game']] ?? []; if (empty($g['maps']) && empty($g['modes']) && empty($g['seed'])) return null;
    $c = $s['config'];
    return ['maps' => $g['maps'] ?? [], 'modes' => array_map(fn($m) => $m[0], $g['modes'] ?? []), 'seed' => !empty($g['seed']), 'live' => !empty($g['live']),
        'mode_label' => $s['game'] === 'rust' ? 'World size' : 'Game mode',
        'map' => (string)($c['map'] ?? $g['default_map'] ?? ''), 'mode' => (string)($c['mode'] ?? $g['default_mode'] ?? ''), 'seed_value' => (int)($c['seed'] ?? 0)];
}

/** Console commands that switch map/mode on a running server (empty when the game can only do it at the next start). */
function map_live_commands(array $s, string $map, string $mode): array {
    $g = GAMES[$s['game']] ?? []; $vars = ['map' => $map];
    if ($mode !== '' && isset($g['modes'][$mode])) foreach ($g['modes'][$mode][1] as $k => $v) $vars[$k] = (string)$v;
    $out = [];
    foreach ($g['live'] ?? [] as $tpl) {
        $cmd = preg_replace_callback('/\{(\w+)\}/', fn($m) => $vars[$m[1]] ?? "\0", $tpl);
        if (!str_contains($cmd, "\0")) $out[] = $cmd;
    }
    return $out;
}
