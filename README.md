# NY0 PANEL — PHP edition (Apache + PHP only)

No Node, npm, npx, Go agent or build step. Linux and Windows.

## Linux (Debian/Ubuntu/RHEL family)
    git clone https://github.com/malokuva-debug/NY0-Game-Panel.git
    cd NY0-Game-Panel
    chmod +x install.sh
    sudo bash install.sh            # options: --dir /var/www/ny0-panel --port 80 --domain x --no-java --no-steam

## Windows (elevated PowerShell)
    Set-ExecutionPolicy Bypass -Scope Process -Force
    .\install.ps1                  # options: -Dir C:\ny0-panel -Port 80 -NoJava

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
