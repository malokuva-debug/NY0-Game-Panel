<?php
declare(strict_types=1);

const NY0_UA = 'NY0-Panel-PHP/1.0 (self-hosted game server panel)';
function ny0_win(): bool { return PHP_OS_FAMILY === 'Windows'; }

const GAMES = [
    'minecraft' => ['name' => 'Minecraft', 'icon' => '⛏', 'port' => 25565, 'mem' => 2048, 'dists' => ['paper' => 'Paper', 'vanilla' => 'Vanilla'], 'stop' => 'stop'],
    'cs2'       => ['name' => 'Counter-Strike 2', 'icon' => '🎯', 'port' => 27015, 'mem' => 4096, 'steam' => 730, 'stop' => 'quit'],
    'rust'      => ['name' => 'Rust', 'icon' => '🏔', 'port' => 28015, 'mem' => 8192, 'steam' => 258550, 'stop' => 'quit'],
    'valheim'   => ['name' => 'Valheim', 'icon' => '🪓', 'port' => 2456, 'mem' => 4096, 'steam' => 896660, 'stop' => ''],
    'custom'    => ['name' => 'Custom command', 'icon' => '🧩', 'port' => 8080, 'mem' => 1024, 'stop' => ''],
];

function http_json(string $url): array {
    $ctx = stream_context_create(['http' => ['header' => "User-Agent: " . NY0_UA . "\r\nAccept: application/json\r\n", 'timeout' => 20]]);
    $raw = @file_get_contents($url, false, $ctx);
    if ($raw === false) throw new RuntimeException("Could not reach $url");
    return json_decode($raw, true) ?: throw new RuntimeException("Bad JSON from $url");
}

/** Resolve the official server jar. Returns [url, version]. */
function resolve_minecraft(string $dist, string $version): array {
    $latest = $version === '' || $version === 'latest';
    if ($dist === 'vanilla') {
        $m = http_json('https://piston-meta.mojang.com/mc/game/version_manifest_v2.json');
        $v = $latest ? $m['latest']['release'] : $version;
        foreach ($m['versions'] as $e) if ($e['id'] === $v) return [http_json($e['url'])['downloads']['server']['url'], $v];
        throw new RuntimeException("Unknown Minecraft version $v");
    }
    $p = http_json('https://fill.papermc.io/v3/projects/paper');
    $candidates = $latest ? array_merge(...array_values($p['versions'])) : [$version];
    foreach ($candidates as $v) {
        try { $builds = http_json('https://fill.papermc.io/v3/projects/paper/versions/' . rawurlencode($v) . '/builds'); } catch (Throwable) { continue; }
        foreach ($builds as $b) if (($b['channel'] ?? '') === 'STABLE' && isset($b['downloads']['server:default']['url'])) return [$b['downloads']['server:default']['url'], $v];
    }
    throw new RuntimeException('No stable Paper build found');
}

/** Install script for this OS. Returns [shell ('bash'|'powershell'), script, version]. */
function install_script(array $s): array {
    $g = GAMES[$s['game']];
    $ps = fn(string $v) => "'" . str_replace("'", "''", $v) . "'";
    if (ny0_win()) {
        $head = "\$ErrorActionPreference='Stop'; \$ProgressPreference='SilentlyContinue'\n[Net.ServicePointManager]::SecurityProtocol=[Net.SecurityProtocolType]::Tls12\nSet-Location \$env:NY0_SERVER_DIR\n";
        if (isset($g['steam'])) {
            $app = (int)$g['steam'];
            return ['powershell', $head . <<<PS
\$SC = Join-Path \$env:NY0_TOOLS 'steamcmd'
if (-not (Test-Path "\$SC\\steamcmd.exe")) { New-Item -ItemType Directory -Force \$SC | Out-Null; Invoke-WebRequest https://steamcdn-a.akamaihd.net/client/installer/steamcmd.zip -OutFile "\$SC\\steamcmd.zip" -UseBasicParsing; Expand-Archive "\$SC\\steamcmd.zip" \$SC -Force }
\$ok = \$false; foreach (\$i in 1..3) { & "\$SC\\steamcmd.exe" +force_install_dir \$env:NY0_SERVER_DIR +login anonymous +app_update $app validate +quit; if (\$LASTEXITCODE -eq 0) { \$ok = \$true; break }; Start-Sleep 3 }
if (-not \$ok) { throw 'SteamCMD failed' }
Write-Output 'Install complete'

PS, $s['version']];
        }
        if ($s['game'] === 'minecraft') {
            [$url, $v] = resolve_minecraft($s['distribution'], $s['version']);
            return ['powershell', $head . "Invoke-WebRequest -Uri " . $ps($url) . " -OutFile 'server.jar' -UseBasicParsing -UserAgent " . $ps(NY0_UA) . "\nWrite-Output 'Installed {$s['distribution']} $v'\n", $v];
        }
        return ['powershell', $head . "Write-Output 'Custom server - upload files and set a startup command.'\n", $s['version']];
    }

    $head = "set -euo pipefail\ncd \"\$NY0_SERVER_DIR\"\nUA=" . escapeshellarg(NY0_UA) . "\n";
    if (isset($g['steam'])) {
        $app = (int)$g['steam'];
        return ['bash', $head . <<<BASH
SC="\$NY0_TOOLS/steamcmd"
if [ ! -x "\$SC/steamcmd.sh" ]; then mkdir -p "\$SC"; curl -fsSL -A "\$UA" https://steamcdn-a.akamaihd.net/client/installer/steamcmd_linux.tar.gz | tar -xz -C "\$SC"; fi
ok=0; for i in 1 2 3; do "\$SC/steamcmd.sh" +force_install_dir "\$NY0_SERVER_DIR" +login anonymous +app_update $app validate +quit && { ok=1; break; }; sleep 3; done
[ "\$ok" = 1 ] || { echo "SteamCMD failed - re-run install.sh to add 32-bit libraries"; exit 1; }
mkdir -p "\$HOME/.steam/sdk64"; [ -f "\$SC/linux64/steamclient.so" ] && ln -sf "\$SC/linux64/steamclient.so" "\$HOME/.steam/sdk64/steamclient.so"
echo "Install complete"

BASH, $s['version']];
    }
    if ($s['game'] === 'minecraft') {
        [$url, $v] = resolve_minecraft($s['distribution'], $s['version']);
        return ['bash', $head . 'curl -fL --retry 3 -A "$UA" -o server.jar.tmp ' . escapeshellarg($url) . " && mv server.jar.tmp server.jar\n"
            . "command -v java >/dev/null || echo 'WARNING: install Java 21+ before starting'\necho 'Installed " . $s['distribution'] . " $v'\n", $v];
    }
    return ['bash', $head . "echo 'Custom server - upload files and set a startup command.'\n", $s['version']];
}

/** argv launch (no shell) — only the user's own custom command uses sh -c. */
function launch_spec(array $s): array {
    $c = $s['config']; $P = (string)$s['port']; $name = mb_substr($s['name'], 0, 60);
    $w = ny0_win();
    if (trim($s['startup']) !== '') return ['argv' => $w ? ['cmd', '/C', $s['startup']] : ['sh', '-c', $s['startup']], 'env' => [], 'stop' => GAMES[$s['game']]['stop']];
    return match ($s['game']) {
        'minecraft' => ['argv' => ['java', '-Xms' . max(256, intdiv($s['memory_mb'], 2)) . 'M', '-Xmx' . $s['memory_mb'] . 'M', '-jar', 'server.jar', 'nogui'], 'env' => [], 'stop' => 'stop'],
        'cs2' => ['argv' => [$w ? 'game\\bin\\win64\\cs2.exe' : './game/cs2.sh', '-dedicated', '-console', '-usercon', '-port', $P, '+map', $c['map'] ?? 'de_dust2', '+hostname', $name], 'env' => [], 'stop' => 'quit'],
        'rust' => ['argv' => [$w ? 'RustDedicated.exe' : './RustDedicated', '-batchmode', '-nographics', '+server.port', $P, '+server.hostname', $name, '+server.identity', 'ny0'],
                   'env' => ['LD_LIBRARY_PATH' => './RustDedicated_Data/Plugins/x86_64:.'], 'stop' => 'quit'],
        'valheim' => ['argv' => [$w ? 'valheim_server.exe' : './valheim_server.x86_64', '-nographics', '-batchmode', '-name', $name, '-port', $P, '-world', 'Dedicated', '-password', $c['password'] ?? '', '-public', '1'],
                      'env' => ['LD_LIBRARY_PATH' => './linux64', 'SteamAppId' => '892970'], 'stop' => ''],
        default => throw new RuntimeException('Set a startup command for this custom server first'),
    };
}

/** Returns an error string if the server can't start yet. */
function preflight(array $s): ?string {
    if ($s['game'] === 'minecraft' && empty($s['config']['eula'])) return 'Accept the Minecraft EULA in Settings first (https://aka.ms/MinecraftEULA).';
    if ($s['game'] === 'valheim' && strlen($s['config']['password'] ?? '') < 5) return 'Valheim needs a password of at least 5 characters (Settings).';
    return null;
}

/** Write config files the game reads (keeps unmanaged keys in server.properties). */
function write_game_config(array $s, string $dir): void {
    if ($s['game'] !== 'minecraft') return;
    file_put_contents("$dir/eula.txt", 'eula=' . (!empty($s['config']['eula']) ? 'true' : 'false') . "\n");
    $managed = ['server-port' => $s['port'], 'motd' => str_replace(["\r", "\n"], ' ', $s['config']['motd'] ?? $s['name']), 'max-players' => (int)($s['config']['max_players'] ?? 20)];
    $out = [];
    foreach (is_file("$dir/server.properties") ? file("$dir/server.properties", FILE_IGNORE_NEW_LINES) : [] as $line) {
        $k = trim(explode('=', $line, 2)[0]);
        if (array_key_exists($k, $managed)) { $out[] = "$k=" . $managed[$k]; unset($managed[$k]); } else $out[] = $line;
    }
    foreach ($managed as $k => $v) $out[] = "$k=$v";
    file_put_contents("$dir/server.properties", implode("\n", $out) . "\n");
}
