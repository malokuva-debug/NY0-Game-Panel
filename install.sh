#!/usr/bin/env bash
# NY0 PANEL (PHP edition) — Linux installer.
# Installs and configures everything: Apache + PHP, game-server dependencies
# (SteamCMD 32-bit libs, Java 21), the Apache site, the ny0d supervisor service,
# firewall, then restarts and verifies all of it. Safe to re-run (keeps data/).
#
#   sudo bash install.sh [--dir /var/www/ny0-panel] [--port 80] [--domain panel.example.com] [--no-java] [--no-steam]
#
# Supported: Debian 11/12/13, Ubuntu 20.04+, RHEL/Rocky/Alma/Fedora 8+.
set -Eeuo pipefail

DIR=/var/www/ny0-panel
PORT=80
DOMAIN=_
JAVA=1
STEAM=1
while [ $# -gt 0 ]; do
  case "$1" in
    --dir) DIR="$2"; shift 2 ;;
    --port) PORT="$2"; shift 2 ;;
    --domain) DOMAIN="$2"; shift 2 ;;
    --no-java) JAVA=0; shift ;;
    --no-steam) STEAM=0; shift ;;
    -h|--help) sed -n '2,10p' "$0"; exit 0 ;;
    *) echo "Unknown option: $1"; exit 1 ;;
  esac
done

SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
step() { printf '\n\033[1;35m==> %s\033[0m\n' "$*"; }
ok()   { printf '    \033[32m✓\033[0m %s\n' "$*"; }
warn() { printf '    \033[33m!\033[0m %s\n' "$*"; }
fail() { printf '\n\033[31mERROR:\033[0m %s\n' "$*"; exit 1; }
trap 'fail "line $LINENO: $BASH_COMMAND"' ERR

[ "$(id -u)" -eq 0 ] || fail "Run as root: sudo bash install.sh"
[ -f "$SRC/public/index.php" ] && [ -f "$SRC/bin/ny0d.php" ] || fail "Run this from the unpacked ny0-panel-php folder"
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
[ "$ARCH" = x86_64 ] || warn "SteamCMD games need x86_64; they will not run on $ARCH"

# ---------------------------------------------------------------------------
step "2/9 Installing Apache, PHP and tools"
if [ $FAMILY = debian ]; then
  export DEBIAN_FRONTEND=noninteractive
  apt-get update -y
  apt-get install -y apache2 libapache2-mod-php php-cli php-sqlite3 php-mbstring php-curl \
    curl ca-certificates tar xz-utils unzip util-linux procps
else
  dnf install -y httpd php php-cli php-pdo php-mbstring php-process php-common \
    curl ca-certificates tar xz unzip util-linux procps-ng
fi
PHPV=$(php -r 'echo PHP_VERSION;')
php -r 'exit(version_compare(PHP_VERSION, "8.1", ">=") ? 0 : 1);' || fail "PHP $PHPV is too old — 8.1+ required"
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
  (cd "$SRC" && tar --exclude=./data -cf - .) | (cd "$DIR" && tar -xf -)
  [ -d "$DIR/data" ] || cp -a "$SRC/data" "$DIR/data"
fi
mkdir -p "$DIR/data/servers" "$DIR/data/console" "$DIR/data/tools" "$DIR/data/home"
chown -R root:root "$DIR"
chown -R "$WEBUSER:$WEBUSER" "$DIR/data"
chmod -R u+rwX,g+rwX,o-rwx "$DIR/data"
chmod +x "$DIR/install.sh" 2>/dev/null || true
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
[ -f "$DIR/data/panel.sqlite" ] && ok "Database created" || warn "Database will be created on first visit"

IP=$(hostname -I 2>/dev/null | awk '{print $1}')
cat <<DONE

  NY0 PANEL is installed.
  Open:     http://${IP:-your-server-ip}$( [ "$PORT" = 80 ] || echo ":$PORT" )/   (first visit → create the admin)
  Status:   systemctl status ny0d $APACHE
  Logs:     journalctl -u ny0d -f      ·  /var/log/$APACHE/ny0-panel-error.log
  Restart:  systemctl restart ny0d $APACHE
  Update:   unpack the new version and run this script again (data/ is kept)
  HTTPS:    $( [ $FAMILY = debian ] && echo "apt install certbot python3-certbot-apache && certbot --apache -d your.domain" || echo "dnf install certbot python3-certbot-apache && certbot --apache -d your.domain" )

DONE
