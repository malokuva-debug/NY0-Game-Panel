#!/usr/bin/env bash
# NY0 PANEL (PHP edition) — Linux installer.
# Installs and configures everything: Apache + PHP, game-server dependencies
# (SteamCMD 32-bit libs, Java 21), the Apache site, the ny0d supervisor service,
# firewall, then restarts and verifies all of it.
#
# ONE command for install AND update. It pulls the latest version from GitHub, then:
#   - panel not installed  -> full fresh install (setup wizard on first visit)
#   - panel installed      -> updates the code and services to the latest version, data/ is kept
#
#   curl -fsSL https://raw.githubusercontent.com/malokuva-debug/NY0-Game-Panel/main/install.sh | sudo bash
#   curl -fsSL .../install.sh | sudo bash -s -- --port 8080 --domain panel.example.com
#   sudo bash install.sh [--dir /var/www/ny0-panel] [--port 80] [--domain panel.example.com] [--no-java] [--no-steam] [--no-db]
#                        [--repo URL] [--branch NAME] [--src /opt/ny0-panel-src] [--no-update]
#   --rebuild   skip the question and wipe an existing install (data, servers, database) before reinstalling
#   --keep      skip the question and only update (answer "n")
# --dir/--port/--domain are remembered in /etc/ny0-panel.env, so updating later needs no options.
#
# Supported: Debian 11/12/13, Ubuntu 20.04+, RHEL/Rocky/Alma/Fedora 8+.
set -Eeuo pipefail

DIR=/var/www/ny0-panel
PORT=80
DOMAIN=_
JAVA=1
STEAM=1
DB=1
REPO=https://github.com/malokuva-debug/NY0-Game-Panel.git
BRANCH=""
SRCDIR=/opt/ny0-panel-src
UPDATE=1
REBUILD=ask      # ask | yes | no
SAVED=/etc/ny0-panel.env
ARGS=("$@")
# Defaults from the previous install (command-line options below still win)
if [ -f "$SAVED" ]; then
  while IFS='=' read -r k v; do case "$k" in DIR|PORT|DOMAIN) printf -v "$k" '%s' "$v" ;; esac; done < "$SAVED"
fi
while [ $# -gt 0 ]; do
  case "$1" in
    --dir) DIR="$2"; shift 2 ;;
    --port) PORT="$2"; shift 2 ;;
    --domain) DOMAIN="$2"; shift 2 ;;
    --no-java) JAVA=0; shift ;;
    --no-steam) STEAM=0; shift ;;
    --repo) REPO="$2"; shift 2 ;;
    --branch) BRANCH="$2"; shift 2 ;;
    --src) SRCDIR="$2"; shift 2 ;;
    --no-update) UPDATE=0; shift ;;   # use the files next to this script, don't contact GitHub
    --rebuild) REBUILD=yes; shift ;;
    --keep|--update-only) REBUILD=no; shift ;;
    --no-db) DB=0; shift ;;   # skip installing MariaDB and creating the panel's database user
    -h|--help) sed -n '2,18p' "$0"; exit 0 ;;
    *) echo "Unknown option: $1"; exit 1 ;;
  esac
done

HERE=""
[ -f "${BASH_SOURCE[0]:-}" ] && HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
step() { printf '\n\033[1;35m==> %s\033[0m\n' "$*"; }
ok()   { printf '    \033[32mOK\033[0m %s\n' "$*"; }
warn() { printf '    \033[33m!\033[0m %s\n' "$*"; }
fail() { printf '\n\033[31mERROR:\033[0m %s\n' "$*"; exit 1; }
trap 'fail "line $LINENO: $BASH_COMMAND"' ERR

[ "$(id -u)" -eq 0 ] || fail "Run as root: sudo bash install.sh"

# ---------------------------------------------------------------------------
# Get the latest source. Piped from curl, or run from a zip, there are no files here: use a clone in $SRCDIR.
# Run from a git clone: update that clone in place. Then continue with the freshly pulled install.sh.
if [ "$UPDATE" = 1 ] && [ -z "${NY0_BOOTSTRAPPED:-}" ]; then
  step "0/9 Fetching the latest NY0 Panel"
  if ! command -v git >/dev/null; then
    if command -v apt-get >/dev/null; then DEBIAN_FRONTEND=noninteractive apt-get update -qq >/dev/null 2>&1 || true; DEBIAN_FRONTEND=noninteractive apt-get install -y -qq git ca-certificates curl >/dev/null 2>&1 || true
    else dnf install -y -q git ca-certificates curl >/dev/null 2>&1 || true; fi
  fi
  command -v git >/dev/null || fail "git is required to download the latest version (or use --no-update with an unpacked copy)"
  if [ -n "$HERE" ] && [ -d "$HERE/.git" ]; then CHECKOUT="$HERE"; else CHECKOUT="$SRCDIR"; fi
  got=0
  if [ -d "$CHECKOUT/.git" ]; then
    git -C "$CHECKOUT" remote set-url origin "$REPO" 2>/dev/null || true
    if git -C "$CHECKOUT" fetch -q --depth 1 origin ${BRANCH:+"$BRANCH"} 2>/dev/null || git -C "$CHECKOUT" fetch -q --depth 1 origin 2>/dev/null; then
      # The checkout is only a deploy mirror (your data lives in $DIR), so match GitHub exactly.
      git -C "$CHECKOUT" reset -q --hard FETCH_HEAD && git -C "$CHECKOUT" clean -qfd && got=1
    fi
  elif [ ! -e "$CHECKOUT" ] || [ -z "$(ls -A "$CHECKOUT" 2>/dev/null)" ]; then
    mkdir -p "$(dirname "$CHECKOUT")"
    git clone -q --depth 1 ${BRANCH:+--branch "$BRANCH"} "$REPO" "$CHECKOUT" 2>/dev/null && got=1
  else
    fail "$CHECKOUT exists but is not a git clone - move it away or pick another folder with --src"
  fi
  if [ "$got" = 1 ]; then
    ok "Latest version: $(git -C "$CHECKOUT" log -1 --format='%h %s' 2>/dev/null) ($REPO)"
    export NY0_BOOTSTRAPPED=1
    exec bash "$CHECKOUT/install.sh" ${ARGS[@]+"${ARGS[@]}"}      # run the new installer, not the possibly outdated one that started us
  fi
  if [ -n "$HERE" ] && [ -f "$HERE/public/index.php" ]; then warn "Could not reach $REPO - installing the version found in $HERE"
  else fail "Could not download $REPO - check the network, or unpack the panel and run: sudo bash install.sh --no-update"; fi
fi
SRC="${HERE:-}"
[ -n "$SRC" ] && [ -f "$SRC/public/index.php" ] && [ -f "$SRC/bin/ny0d.php" ] || fail "Panel files not found next to install.sh - run it without --no-update to download them"
[[ "$PORT" =~ ^[0-9]+$ ]] || fail "--port must be a number"

# ---------------------------------------------------------------------------
step "1/9 Detecting system"
. /etc/os-release
if command -v apt-get >/dev/null; then
  FAMILY=debian; WEBUSER=www-data; APACHE=apache2
elif command -v dnf >/dev/null; then
  FAMILY=rhel; WEBUSER=apache; APACHE=httpd
else
  fail "Unsupported distribution ($PRETTY_NAME) — needs apt or dnf"
fi
ARCH=$(uname -m)
ok "$PRETTY_NAME ($ARCH), web user: $WEBUSER, service: $APACHE"
if [ -f "$DIR/data/config.json" ] || [ -s "$DIR/data/panel.sqlite" ]; then MODE=update; ok "Existing installation found in $DIR - updating it (your data is kept)"
else MODE=install; ok "No installation found - fresh install into $DIR"; fi
[ "$ARCH" = x86_64 ] || warn "SteamCMD games need x86_64; they will not run on $ARCH"

# ---------------------------------------------------------------------------
# Existing install: update it (keep everything) or wipe it and rebuild from scratch?
ask_yn() {   # ask_yn "question" default(y|n)  - reads from the terminal even when the script is piped from curl
  local q="$1" def="$2" a hint="[y/N]"; [ "$def" = y ] && hint="[Y/n]"
  if { : </dev/tty; } 2>/dev/null; then read -r -p "    $q $hint " a </dev/tty || a=""; else a=""; warn "No terminal to ask on - assuming '$def' (use --rebuild or --keep to choose)"; fi
  a=${a:-$def}; [[ "$a" =~ ^[Yy] ]]
}
rebuild_wipe() {
  [ -n "$DIR" ] && [ "$DIR" != / ] && [ -d "$DIR" ] || fail "Refusing to wipe '$DIR'"
  systemctl stop ny0d >/dev/null 2>&1 || true
  # Game servers keep running when the supervisor stops, so end anything whose working folder is inside data/servers
  for sig in TERM KILL; do
    for p in /proc/[0-9]*; do
      c=$(readlink "$p/cwd" 2>/dev/null || true)
      case "$c" in "$DIR/data/servers"|"$DIR/data/servers"/*) kill -$sig "${p#/proc/}" 2>/dev/null || true ;; esac
    done
    [ $sig = TERM ] && sleep 3
  done
  # Drop the database the installer created for the panel (a database you pointed the panel at yourself is never touched)
  if [ -f "$DIR/data/config.json" ] && command -v php >/dev/null; then
    IFS=$'\t' read -r drv dhost dname duser < <(php -r '$c=(json_decode(file_get_contents($argv[1]),true)["db"]??[]); echo ($c["driver"]??"sqlite"),"\t",($c["host"]??""),"\t",($c["name"]??""),"\t",($c["user"]??"");' "$DIR/data/config.json" 2>/dev/null || true) || true
    if [ "${drv:-}" = mysql ]; then
      DBC=$(command -v mariadb || command -v mysql || true)
      if [ "$dname" = ny0_panel ] && [ "$duser" = ny0_panel ] && [[ "$dhost" =~ ^(127\.0\.0\.1|localhost|)$ ]] && [ -n "$DBC" ] \
         && "$DBC" -uroot -e "DROP DATABASE IF EXISTS \`ny0_panel\`; DROP USER IF EXISTS 'ny0_panel'@'localhost'; DROP USER IF EXISTS 'ny0_panel'@'127.0.0.1'; FLUSH PRIVILEGES;" >/dev/null 2>&1; then
        ok "Dropped database and user ny0_panel"
      else warn "Database '$dname' on '${dhost:-local}' was not removed (not created by this installer, or not reachable) - the setup wizard can reuse or empty it"; fi
    fi
  fi
  find "$DIR/data" -mindepth 1 ! -name .htaccess -delete 2>/dev/null || rm -rf "$DIR/data"
  ok "Removed all previous data from $DIR/data"
}
if [ "$MODE" = update ]; then
  NSRV=$(find "$DIR/data/servers" -mindepth 1 -maxdepth 1 -type d 2>/dev/null | wc -l)
  case "$REBUILD" in
    yes) DO_REBUILD=1 ;;
    no)  DO_REBUILD=0 ;;
    *)   printf '\n    NY0 Panel is already installed in %s.\n' "$DIR"
         printf '      n = update only: new code, services and settings are refreshed, everything you have is kept\n'
         printf '      y = completely rebuild: DELETE all users, settings, database and the %s game server(s) with their files, then install from scratch\n\n' "$NSRV"
         if ask_yn "Completely rebuild and delete everything?" n; then DO_REBUILD=1; else DO_REBUILD=0; fi ;;
  esac
  if [ "$DO_REBUILD" = 1 ]; then
    step "Rebuilding from scratch"; rebuild_wipe; MODE=rebuild
  else ok "Updating only - your data is kept"; fi
fi

# ---------------------------------------------------------------------------
step "2/9 Installing Apache, PHP and tools"
if [ $FAMILY = debian ]; then
  export DEBIAN_FRONTEND=noninteractive
  apt-get update -y
  apt-get install -y apache2 libapache2-mod-php php-cli php-sqlite3 php-mysql php-mbstring php-curl \
    curl ca-certificates tar xz-utils unzip util-linux procps
  [ "$DB" = 1 ] && { apt-get install -y -qq mariadb-server >/dev/null 2>&1 || warn "Could not install mariadb-server - SQLite will be used"; }
else
  dnf install -y httpd php php-cli php-pdo php-mysqlnd php-mbstring php-process php-common \
    curl ca-certificates tar xz unzip util-linux procps-ng
  [ "$DB" = 1 ] && { dnf install -y -q mariadb-server >/dev/null 2>&1 || warn "Could not install mariadb-server - SQLite will be used"; }
fi
DBSVC=""
if [ "$DB" = 1 ]; then
  for u in mariadb mysqld mysql; do systemctl list-unit-files "$u.service" 2>/dev/null | grep -q "^$u.service" && { DBSVC=$u; break; }; done
  [ -n "$DBSVC" ] && { systemctl enable --now "$DBSVC" >/dev/null 2>&1 && ok "Database server: $DBSVC running" || warn "Could not start $DBSVC"; }
fi
PHPV=$(php -r 'echo PHP_VERSION;')
php -r 'exit(version_compare(PHP_VERSION, "8.1", ">=") ? 0 : 1);' || fail "PHP $PHPV is too old — 8.1+ required"
php -r "exit(extension_loaded('pdo_mysql') ? 0 : 1);" || warn "pdo_mysql missing - only the SQLite database option will work"
for ext in pdo_sqlite mbstring posix; do
  php -r "exit(extension_loaded('$ext') ? 0 : 1);" || fail "PHP extension $ext missing"
done
ok "PHP $PHPV with pdo_sqlite, mbstring, posix"

# ---------------------------------------------------------------------------
step "3/9 Game-server dependencies"
if [ $STEAM = 1 ] && [ "$ARCH" = x86_64 ]; then
  if [ $FAMILY = debian ]; then
    dpkg --add-architecture i386
    apt-get update -y
    apt-get install -y lib32gcc-s1 lib32stdc++6 || apt-get install -y lib32gcc1
  else
    dnf install -y glibc.i686 libstdc++.i686
  fi
  ok "32-bit libraries for SteamCMD"
else
  warn "Skipping SteamCMD libraries"
fi

if [ $JAVA = 1 ]; then
  have_java21() { command -v java >/dev/null || return 1; local v; v=$(java -version 2>&1 || true); [[ "$v" =~ version\ \"(2[1-9]|[3-9][0-9]) ]]; }
  if ! have_java21; then
    if [ $FAMILY = debian ]; then
      apt-get install -y openjdk-21-jre-headless 2>/dev/null || {
        # Debian 12 ships Java 17 only — use the Eclipse Adoptium repo.
        apt-get install -y wget gpg apt-transport-https
        wget -qO- https://packages.adoptium.net/artifactory/api/gpg/key/public | gpg --dearmor --yes -o /usr/share/keyrings/adoptium.gpg
        echo "deb [signed-by=/usr/share/keyrings/adoptium.gpg] https://packages.adoptium.net/artifactory/deb $VERSION_CODENAME main" > /etc/apt/sources.list.d/adoptium.list
        apt-get update -y && apt-get install -y temurin-21-jre
      }
    else
      dnf install -y java-21-openjdk-headless
    fi
  fi
  have_java21 && ok "$(java -version 2>&1 | head -1)" || warn "Java 21 not installed — Minecraft will not start"
else
  warn "Skipping Java (--no-java)"
fi

# ---------------------------------------------------------------------------
step "4/9 Copying panel to $DIR"
mkdir -p "$DIR"
if [ "$SRC" != "$DIR" ]; then
  # Copy code, never overwrite existing data/
  (cd "$SRC" && tar --exclude=./data --exclude=./.git -cf - .) | (cd "$DIR" && tar -xf -)
  [ -d "$DIR/data" ] || cp -a "$SRC/data" "$DIR/data"
fi
mkdir -p "$DIR/data/servers" "$DIR/data/console" "$DIR/data/tools" "$DIR/data/home"
chown -R root:root "$DIR"
chown -R "$WEBUSER:$WEBUSER" "$DIR/data"
chmod -R u+rwX,g+rwX,o-rwx "$DIR/data"
chmod +x "$DIR/install.sh" 2>/dev/null || true
# One-time token for the setup wizard, so nobody else can claim a fresh panel before you do.
TOKEN=""
if [ ! -f "$DIR/data/config.json" ] && [ ! -s "$DIR/data/panel.sqlite" ]; then
  [ -s "$DIR/data/setup.token" ] || head -c 24 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | head -c 16 > "$DIR/data/setup.token"
  chown "$WEBUSER:$WEBUSER" "$DIR/data/setup.token"; chmod 640 "$DIR/data/setup.token"
  TOKEN=$(cat "$DIR/data/setup.token")
fi
# Dedicated database + user for the panel (least privilege: ALL on its own database only), created silently.
DBINFO=""
if [ "$DB" = 1 ] && [ -n "$DBSVC" ] && [ ! -f "$DIR/data/config.json" ]; then
  DBCLI=$(command -v mariadb || command -v mysql || true)
  DBNAME=ny0_panel; DBUSER=ny0_panel
  if [ -s "$DIR/data/db-credentials.json" ]; then DBPASS=$(php -r '$j=json_decode(file_get_contents($argv[1]),true); echo $j["pass"] ?? "";' "$DIR/data/db-credentials.json")
  else DBPASS=""; fi
  [ -n "$DBPASS" ] || DBPASS=$(head -c 48 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | head -c 24)
  if [ -n "$DBCLI" ] && "$DBCLI" -uroot >/dev/null 2>&1 <<SQL
CREATE DATABASE IF NOT EXISTS \`$DBNAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$DBUSER'@'localhost' IDENTIFIED BY '$DBPASS';
CREATE USER IF NOT EXISTS '$DBUSER'@'127.0.0.1' IDENTIFIED BY '$DBPASS';
ALTER USER '$DBUSER'@'localhost' IDENTIFIED BY '$DBPASS';
ALTER USER '$DBUSER'@'127.0.0.1' IDENTIFIED BY '$DBPASS';
GRANT ALL PRIVILEGES ON \`$DBNAME\`.* TO '$DBUSER'@'localhost';
GRANT ALL PRIVILEGES ON \`$DBNAME\`.* TO '$DBUSER'@'127.0.0.1';
FLUSH PRIVILEGES;
SQL
  then
    # The setup wizard pre-fills step 3 from this file and deletes it once the panel is installed.
    printf '{"host":"127.0.0.1","port":3306,"name":"%s","user":"%s","pass":"%s"}' "$DBNAME" "$DBUSER" "$DBPASS" > "$DIR/data/db-credentials.json"
    chown "$WEBUSER:$WEBUSER" "$DIR/data/db-credentials.json"; chmod 600 "$DIR/data/db-credentials.json"
    DBINFO="  Database login (created for the panel only - rights limited to its own database):
    Host: 127.0.0.1   Port: 3306   Database: $DBNAME   User: $DBUSER   Password: $DBPASS"
    ok "Database $DBNAME and user $DBUSER created"
  else
    warn "Could not create the database user automatically (SQLite is still available in the wizard)"
  fi
fi
ok "Code in $DIR, data owned by $WEBUSER"

if command -v getenforce >/dev/null && [ "$(getenforce)" != Disabled ]; then
  dnf install -y policycoreutils-python-utils >/dev/null 2>&1 || true
  semanage fcontext -a -t httpd_sys_rw_content_t "$DIR/data(/.*)?" 2>/dev/null || semanage fcontext -m -t httpd_sys_rw_content_t "$DIR/data(/.*)?"
  restorecon -R "$DIR" >/dev/null
  [ "$PORT" = 80 ] || semanage port -a -t http_port_t -p tcp "$PORT" 2>/dev/null || true
  ok "SELinux contexts set"
fi

# ---------------------------------------------------------------------------
step "5/9 Configuring Apache site (port $PORT)"
VHOST="<VirtualHost *:$PORT>
    ServerName $DOMAIN
    DocumentRoot $DIR/public
    <Directory $DIR/public>
        AllowOverride All
        Require all granted
    </Directory>
    <Directory $DIR/data>
        Require all denied
    </Directory>
    ErrorLog \${APACHE_LOG_DIR:-logs}/ny0-panel-error.log
    CustomLog \${APACHE_LOG_DIR:-logs}/ny0-panel-access.log combined
</VirtualHost>"
if [ $FAMILY = debian ]; then
  VHOST=${VHOST//\$\{APACHE_LOG_DIR:-logs\}/\$\{APACHE_LOG_DIR\}}
  echo "$VHOST" > /etc/apache2/sites-available/ny0-panel.conf
  a2enmod rewrite >/dev/null
  PHPMOD=$(ls /etc/apache2/mods-available | sed -n 's/^\(php[0-9.]*[0-9]\)\.load$/\1/p' | sort -V | tail -1)
  a2dismod mpm_event >/dev/null 2>&1 || true
  a2enmod mpm_prefork >/dev/null
  [ -n "$PHPMOD" ] && a2enmod "$PHPMOD" >/dev/null
  a2ensite ny0-panel >/dev/null
  [ "$PORT" = 80 ] && a2dissite 000-default >/dev/null 2>&1 || true
  grep -qE "^Listen $PORT\b" /etc/apache2/ports.conf || echo "Listen $PORT" >> /etc/apache2/ports.conf
  apache2ctl configtest
else
  VHOST=${VHOST//\$\{APACHE_LOG_DIR:-logs\}/logs}
  echo "$VHOST" > /etc/httpd/conf.d/ny0-panel.conf
  [ "$PORT" = 80 ] || grep -qE "^Listen $PORT\b" /etc/httpd/conf/httpd.conf || echo "Listen $PORT" >> /etc/httpd/conf.d/ny0-panel.conf
  apachectl configtest
fi
ok "Site configured"

# ---------------------------------------------------------------------------
step "6/9 Installing the ny0d supervisor service"
cat > /etc/systemd/system/ny0d.service <<UNIT
[Unit]
Description=NY0 Panel game server supervisor
After=network-online.target
Wants=network-online.target

[Service]
User=$WEBUSER
Group=$WEBUSER
WorkingDirectory=$DIR
Environment=HOME=$DIR/data/home
ExecStart=$(command -v php) $DIR/bin/ny0d.php
Restart=always
RestartSec=3
# Keep game servers running if only the supervisor restarts
KillMode=process
LimitNOFILE=100000

[Install]
WantedBy=multi-user.target
UNIT
systemctl daemon-reload
ok "/etc/systemd/system/ny0d.service"

# ---------------------------------------------------------------------------
step "7/9 Enabling and (re)starting services"
systemctl enable "$APACHE" ny0d >/dev/null 2>&1
if [ $FAMILY = rhel ] && systemctl list-unit-files php-fpm.service >/dev/null 2>&1; then
  systemctl enable php-fpm >/dev/null 2>&1 && systemctl restart php-fpm && ok "php-fpm enabled and restarted"
fi
systemctl restart "$APACHE"
systemctl restart ny0d
ok "$APACHE and ny0d enabled at boot and restarted"

# ---------------------------------------------------------------------------
step "8/9 Firewall"
if command -v ufw >/dev/null && ufw status | grep -q "Status: active"; then
  ufw allow "$PORT/tcp" >/dev/null && ok "ufw: allowed $PORT/tcp"
  warn "Open game ports when you create servers, e.g. ufw allow 25565 (Minecraft), 27015 (CS2), 28015/udp (Rust)"
elif command -v firewall-cmd >/dev/null && systemctl is-active --quiet firewalld; then
  firewall-cmd --permanent --add-port="$PORT/tcp" >/dev/null && firewall-cmd --reload >/dev/null && ok "firewalld: allowed $PORT/tcp"
  warn "Open game ports when you create servers: firewall-cmd --permanent --add-port=25565/tcp && firewall-cmd --reload"
else
  ok "No active firewall detected"
fi

# ---------------------------------------------------------------------------
step "9/9 Status checks"
sleep 2
systemctl is-active --quiet "$APACHE" && ok "$APACHE: active" || { systemctl status "$APACHE" --no-pager | tail -20; fail "$APACHE is not running"; }
systemctl is-active --quiet ny0d && ok "ny0d: active" || { journalctl -u ny0d -n 30 --no-pager; fail "ny0d is not running"; }
CODE=$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$PORT/setup" || true)
case "$CODE" in
  200|302) ok "Panel answers on port $PORT (HTTP $CODE)" ;;
  *) tail -20 /var/log/$APACHE/ny0-panel-error.log 2>/dev/null || true; fail "Panel returned HTTP $CODE" ;;
esac
[ -f "$DIR/data/config.json" ] && ok "Panel already set up (existing data kept)" || ok "Ready for the setup wizard"

printf 'DIR=%s\nPORT=%s\nDOMAIN=%s\n' "$DIR" "$PORT" "$DOMAIN" > "$SAVED"
IP=$(hostname -I 2>/dev/null | awk '{print $1}')
cat <<DONE

  NY0 PANEL is $( case "$MODE" in update) echo updated ;; rebuild) echo "rebuilt from scratch" ;; *) echo installed ;; esac ).
  Open:     http://${IP:-your-server-ip}$( [ "$PORT" = 80 ] || echo ":$PORT" )/   (first visit opens the setup wizard)
$( [ -n "$DBINFO" ] && printf '%s\n' "$DBINFO" )
$( [ -n "$TOKEN" ] && printf '  Setup token: %s   (asked for in step 1; also in %s/data/setup.token)' "$TOKEN" "$DIR" )
  Status:   systemctl status ny0d $APACHE
  Logs:     journalctl -u ny0d -f      ·  /var/log/$APACHE/ny0-panel-error.log
  Restart:  systemctl restart ny0d $APACHE
  Update:   run the same command again - it pulls the latest version and keeps data/
  HTTPS:    $( [ $FAMILY = debian ] && echo "apt install certbot python3-certbot-apache && certbot --apache -d your.domain" || echo "dnf install certbot python3-certbot-apache && certbot --apache -d your.domain" )

DONE
