# NY0 PANEL — PHP edition (Apache + PHP only)

No Node, npm, npx, Go agent or build step. Linux and Windows.

## Linux (Debian/Ubuntu/RHEL family) — install AND update with one command
    curl -fsSL https://raw.githubusercontent.com/malokuva-debug/NY0-Game-Panel/main/install.sh | sudo bash

The same command does both jobs: it pulls the latest version from this GitHub repo, then
- **not installed yet** → full fresh install (Apache, PHP, MariaDB + a dedicated database user, Java, services, firewall), setup wizard on first visit;
- **already installed** → updates the code and services to the latest version and restarts them. `data/` (database, servers, config) is kept and the database is migrated automatically.

Options go after `bash -s --`, e.g. `... | sudo bash -s -- --port 8080 --domain panel.example.com`.
`--dir`, `--port` and `--domain` are remembered in `/etc/ny0-panel.env`, so later updates need no options.
Other options: `--no-java --no-steam --no-db --branch NAME --repo URL --src DIR` and `--no-update` (install the files next to the script without contacting GitHub).
You can also clone the repo and run `sudo bash install.sh` — it updates that clone first.

## Windows (elevated PowerShell)
    Set-ExecutionPolicy Bypass -Scope Process -Force
    .\install.ps1                  # options: -Dir C:\ny0-panel -Port 80 -NoJava

## First run: the setup wizard
Open the panel in a browser — it redirects to `/setup`, a 4-step wizard:

1. **Administrator** — username, email, password. The installer prints a one-time *setup token* (also in `data/setup.token`) that you enter here, so nobody else can claim a fresh panel.
2. **Server details** — panel name, server name, hostname/domain, and **one or more IP addresses** (detected addresses are offered; pick the primary one; "Detect public IP" is built in).
3. **Database** — SQLite (zero setup) or MySQL/MariaDB (host, port, name, user, password, "Test connection", optional auto-create of the database).
4. **Configure** — time zone, restart crashed servers, start servers after a reboot, Java path, default Minecraft software, and a review of everything before installing.

Everything is written to `data/config.json` (database connection) and the database (users, IPs, settings). All of it can be changed later under **Settings**. Existing installs from before the wizard keep working and are upgraded automatically.

## Dashboard
Dashboard (live CPU/RAM/disk, running servers, players, activity, node + IPs) · Servers (search/filter, start/stop) ·
**Performance** (CPU, memory and player history for the machine and for every server, 1h to 48h) ·
Create server (game catalog, IP, port with conflict check) · Server page with tabs: Console, Add-ons, Performance, Settings ·
Activity · Users (administrator / operator roles) · Settings (general, server details & IPs, behaviour, game icons, database) · My account.
Operators can start/stop servers, use the console, change the map and reload plugins; only administrators can create, edit or delete servers, install add-ons and manage users/settings.
The panel needs no CDN: all styling and charts are local, so it works on isolated networks. It is responsive down to phone width.

## Games
Minecraft Java (Paper, Purpur, Fabric, Vanilla), Velocity, Counter-Strike 2, Counter-Strike: Source, Team Fortress 2, Left 4 Dead 2, Garry's Mod, Rust, Valheim, ARK, 7 Days to Die, Project Zomboid, Palworld, Unturned, Satisfactory, Factorio, plus **Steam game (any App ID)** and **Custom command** for everything else.
Memory and player slots are never asked for: Java gets about half of the machine's RAM (1-12 GB) and slots use each game's default.

## Add-ons and live controls
* **Add-ons tab**: one-click frameworks (Oxide for Rust, Metamod + CounterStrikeSharp for CS2, Metamod + SourceMod for Source games), search and install from Modrinth (Minecraft plugins/mods, filtered by the server's version) and uMod (Rust), install from any https link (archives can be extracted), list and remove.
* **Reload plugins** (no restart): Paper/Purpur `reload confirm`, Fabric `reload`, Rust `oxide.reload *`, CS2 `css_plugins reload <name>` per plugin, Source `sm plugins refresh`.
* **Change map**: pick a map and mode in a dialog. Games that can switch live (CS2, CSS, TF2, L4D2, GMod) change right away; Rust and ARK save the choice for the next start.
* **Game icons**: the panel draws a neutral tile per game. To use official artwork, upload your own PNG/JPG/WebP under Settings > Game icons (you are responsible for the right to use it).
* Add-on downloads need outbound https access from the server.

On Linux the installer also installs MariaDB and silently creates a database `ny0_panel` plus a dedicated user `ny0_panel` with a random password and rights on that one database only. The login is printed at the end and pre-filled in wizard step 3 (skip with `--no-db`).

Both scripts install Apache, PHP + extensions, Java 21, SteamCMD prerequisites, configure the site,
create and enable the services (Apache + the ny0d supervisor), open the firewall port, restart
everything and verify it answers. Re-run them to update; data/ is kept.

| | Linux | Windows |
|---|---|---|
| Web | apache2 / httpd | Apache service (NY0Apache or existing) |
| Supervisor | systemd `ny0d` | NSSM service `NY0Daemon` |
| Logs | `journalctl -u ny0d -f` | `data\ny0d.log` |

Why a supervisor: Apache requests end, game servers must keep running. `bin/ny0d.php` is plain PHP
run as a service; it starts games (no shell), streams consoles and handles stop/crash.
Game ports (25565, 27015, 28015, 2456…) must be opened in the firewall per server.
