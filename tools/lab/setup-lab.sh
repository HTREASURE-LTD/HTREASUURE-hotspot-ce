#!/usr/bin/env bash
#
# HT Hotspot CE - lab gateway setup for Ubuntu 26.04 LTS (24.04 also supported)
#
# Builds a complete test hotspot on ONE machine with TWO network interfaces:
#
#   Internet/router --- [WAN if]  HT Hotspot CE gateway  [LAN if] --- access point --- clients
#
#   * MariaDB                  database (radius + admin tables)
#   * FreeRADIUS 3.2           authentication, accounting, GRASE quota engine
#   * CoovaChilli 1.10         captive portal gateway, DHCP on the LAN side
#   * Apache 2.4 + PHP-FPM     HT Hotspot CE admin + captive portal (/grase)
#                              (PHP 8.5 on 26.04, PHP 8.3 on 24.04)
#
# FOR LAB / TEST USE. It reconfigures networking on the LAN interface.
# Run it on a dedicated machine or VM, never on a production server.
#
# Usage:
#   sudo ./setup-lab.sh --wan <iface> --lan <iface> [options]
#
# Options:
#   --wan IFACE        Interface with internet access (required unless only non-network steps run)
#   --lan IFACE        Interface for hotspot clients (required); it will lose any IP address
#   --lan-ip IP        Gateway address on the hotspot LAN (default 10.1.0.1, network is /24)
#   --dns "A B"        DNS servers handed to clients (default "1.1.1.3 1.0.0.3")
#   --steps LIST       Comma list of steps to run (default: all)
#                      packages,database,app,freeradius,chilli,network,web,cron
#   --chilli-version V CoovaChilli git tag to build (default 1.10)
#   --yes              Do not ask for confirmation
#   -h, --help         Show this help
#
# Re-running is safe: secrets are kept in /etc/ht-hotspot-ce/lab.env and reused.
#
# Copyright (C) 2026 HTREASURE LTD. GPL-3.0-or-later.

set -Eeuo pipefail

# ----------------------------------------------------------------------------
# Defaults
# ----------------------------------------------------------------------------
WAN_IF=""
LAN_IF=""
LAN_IP="10.1.0.1"
DNS_SERVERS="1.1.1.3 1.0.0.3"
STEPS="packages,database,app,freeradius,chilli,network,web,cron"
CHILLI_VERSION="1.10"
ASSUME_YES=0

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "${SCRIPT_DIR}/../.." && pwd)"
APP_SRC="${REPO_ROOT}/files/usr/share/grase"
INSTALL_SQL="${REPO_ROOT}/files/usr/share/dbconfig-common/data/grase-db/install/mysql"

APP_ROOT="/usr/share/grase"
APP_DIR="${APP_ROOT}/symfony4"
STATE_DIR="/etc/ht-hotspot-ce"
STATE_FILE="${STATE_DIR}/lab.env"
FR_DIR="/etc/freeradius/3.0"
DB_NAME="grase"
DB_USER="grase"
DB_HOST="127.0.0.1"
PHP_VERSION=""   # set in preflight from the Ubuntu release
CONTAINER="$(systemd-detect-virt --container 2>/dev/null || true)"
[[ "$CONTAINER" == "none" ]] && CONTAINER=""
LOG_FILE="/var/log/ht-hotspot-ce-setup.log"

# For automated testing in containers without systemd (not for normal use)
NO_SYSTEMD="${LAB_NO_SYSTEMD:-0}"

# ----------------------------------------------------------------------------
# Helpers
# ----------------------------------------------------------------------------
log()  { printf '\033[1;34m==>\033[0m %s\n' "$*"; }
warn() { printf '\033[1;33mWARNING:\033[0m %s\n' "$*" >&2; }
die()  { printf '\033[1;31mERROR:\033[0m %s\n' "$*" >&2; exit 1; }

on_error() {
    local exit_code=$? line=$1
    printf '\033[1;31mERROR:\033[0m setup failed at line %s (exit %s). See %s\n' "$line" "$exit_code" "$LOG_FILE" >&2
}
trap 'on_error $LINENO' ERR

usage() { sed -n '2,/^# Copyright/p' "$0" | sed 's/^# \{0,1\}//'; exit "${1:-0}"; }

has_step() { [[ ",${STEPS}," == *",$1,"* ]]; }

svc() {
    # svc <enable|restart|reload|daemon-reload> [unit]
    if [[ "$NO_SYSTEMD" == "1" ]]; then
        warn "systemd disabled (LAB_NO_SYSTEMD=1): skipping 'systemctl $*'"
        return 0
    fi
    if [[ "$1" == "daemon-reload" ]]; then
        systemctl daemon-reload
    else
        systemctl "$@"
    fi
}

random_secret() {
    # Alphanumeric only, so values are safe in SQL, YAML and config files
    tr -dc 'A-Za-z0-9' < /dev/urandom | head -c "${1:-32}" || true
}

json_string() { printf '"%s"' "$1"; }

write_file() {
    # write_file <dest> [mode] < content
    # (uutils install on Ubuntu 26.04 cannot overwrite a file from /dev/stdin)
    local dest=$1 tmp
    tmp="$(mktemp)"
    cat > "$tmp"
    install -m "${2:-0644}" "$tmp" "$dest"
    rm -f "$tmp"
}

render() {
    # render <template> <dest> : replace @VAR@ placeholders from the environment
    local src=$1 dest=$2 tmp
    tmp="$(mktemp)"
    sed -e "s|@DB_HOST@|${DB_HOST}|g" \
        -e "s|@DB_NAME@|${DB_NAME}|g" \
        -e "s|@DB_USER@|${DB_USER}|g" \
        -e "s|@DB_PASS@|${DB_PASS}|g" \
        -e "s|@RADIUS_SECRET@|${RADIUS_SECRET}|g" \
        -e "s|@LAN_IF@|${LAN_IF}|g" \
        -e "s|@WAN_IF@|${WAN_IF}|g" \
        -e "s|@LAN_IP@|${LAN_IP}|g" \
        -e "s|@LAN_NET@|${LAN_NET}|g" \
        -e "s|@DNS1@|${DNS1}|g" \
        -e "s|@DNS2@|${DNS2}|g" \
        -e "s|@APP_DIR@|${APP_DIR}|g" \
        -e "s|@PHP_VERSION@|${PHP_VERSION}|g" \
        "$src" > "$tmp"
    install -m "${3:-0644}" "$tmp" "$dest"
    rm -f "$tmp"
}

backup_once() {
    # Keep the distribution's original file the first time we replace it
    local f=$1
    if [[ -e "$f" && ! -e "${f}.ht-orig" ]]; then
        cp -a "$f" "${f}.ht-orig"
    fi
}

# ----------------------------------------------------------------------------
# Arguments
# ----------------------------------------------------------------------------
need_value() {
    # need_value <option> <next-arg>: options that take a value must get one
    [[ -n "${2:-}" && "${2:0:2}" != "--" ]] && return 0
    case "$1" in
        --steps) die "--steps needs a list, e.g. --steps packages,database,app,freeradius,web,cron" ;;
        --wan|--lan) die "$1 needs an interface name (see: ip -br link)" ;;
        *) die "$1 needs a value (see --help)" ;;
    esac
}
while [[ $# -gt 0 ]]; do
    case "$1" in
        --wan|--lan|--lan-ip|--dns|--steps|--chilli-version) need_value "$1" "${2:-}" ;;
    esac
    case "$1" in
        --wan) WAN_IF="$2"; shift 2 ;;
        --lan) LAN_IF="$2"; shift 2 ;;
        --lan-ip) LAN_IP="$2"; shift 2 ;;
        --dns) DNS_SERVERS="$2"; shift 2 ;;
        --steps) STEPS="$2"; shift 2 ;;
        --chilli-version) CHILLI_VERSION="$2"; shift 2 ;;
        --yes|-y) ASSUME_YES=1; shift ;;
        -h|--help) usage 0 ;;
        *) warn "Unknown option: $1"; usage 1 ;;
    esac
done

# ----------------------------------------------------------------------------
# Preflight
# ----------------------------------------------------------------------------
check_tun() {
    # CoovaChilli needs the TUN device. Containers cannot load kernel modules or
    # create the device themselves; the host has to pass it in.
    local virt="$CONTAINER"
    if [[ -n "$virt" ]]; then
        warn "Running inside a container (${virt}). A VM or bare metal is recommended for the lab."
    fi
    [[ -c /dev/net/tun ]] && return 0
    modprobe tun 2>/dev/null && [[ -c /dev/net/tun ]] && return 0
    if [[ -n "$virt" ]]; then
        die "/dev/net/tun is not available in this ${virt} container, so CoovaChilli cannot run.
  On the HOST, load the module (modprobe tun) and pass the device into the container:
    Proxmox CT : pct set <CTID> -dev0 /dev/net/tun        (Proxmox VE 8.1+)
                 or add to /etc/pve/lxc/<CTID>.conf:
                   lxc.cgroup2.devices.allow: c 10:200 rwm
                   lxc.mount.entry: /dev/net/tun dev/net/tun none bind,create=file
    LXD/Incus  : incus config device add <name> tun unix-char path=/dev/net/tun
  then restart the container and run this script again.
  To install everything except the gateway now: --steps packages,database,app,freeradius,web,cron"
    fi
    die "/dev/net/tun is not available and 'modprobe tun' failed; CoovaChilli cannot run."
}

preflight() {
    [[ $EUID -eq 0 ]] || die "Run as root (sudo)."
    [[ -f "$INSTALL_SQL" && -d "$APP_SRC/symfony4" ]] || die "Run this script from a checkout of HTREASURE-LTD/ht-hotspot-ce (tools/lab/setup-lab.sh)."

    if [[ -r /etc/os-release ]]; then
        # shellcheck disable=SC1091
        . /etc/os-release
        [[ "${ID:-}" == "ubuntu" ]] || die "Ubuntu only; this is ${PRETTY_NAME:-unknown}."
        case "${VERSION_ID:-}" in
            26.04) PHP_VERSION="8.5" ;;
            24.04) PHP_VERSION="8.3" ;;
            *) die "Supported releases: Ubuntu 26.04 LTS and 24.04 LTS; this is ${PRETTY_NAME:-unknown}." ;;
        esac
    else
        die "Cannot read /etc/os-release."
    fi

    [[ "$LAN_IP" =~ ^([0-9]{1,3})\.([0-9]{1,3})\.([0-9]{1,3})\.([0-9]{1,3})$ ]] || die "--lan-ip must be an IPv4 address"
    LAN_NET="${BASH_REMATCH[1]}.${BASH_REMATCH[2]}.${BASH_REMATCH[3]}.0"
    # shellcheck disable=SC2206
    local dns=($DNS_SERVERS)
    DNS1="${dns[0]:-1.1.1.3}"
    DNS2="${dns[1]:-$DNS1}"

    if has_step chilli || has_step network; then
        [[ -n "$WAN_IF" && -n "$LAN_IF" ]] || die "--wan and --lan are required"
        [[ "$WAN_IF" != "$LAN_IF" ]] || die "--wan and --lan must be different interfaces"
        [[ "$LAN_IF" =~ ^[A-Za-z0-9_.:@-]{1,15}$ && "$WAN_IF" =~ ^[A-Za-z0-9_.:@-]{1,15}$ ]] || die "Invalid interface name"
        ip link show "$WAN_IF" >/dev/null 2>&1 || die "WAN interface '$WAN_IF' does not exist (see: ip -br link)"
        ip link show "$LAN_IF" >/dev/null 2>&1 || die "LAN interface '$LAN_IF' does not exist (see: ip -br link)"
        check_tun

        # Safety: never take over the interface carrying the default route or this SSH session
        if ip route show default 2>/dev/null | grep -qw "dev ${LAN_IF}"; then
            die "LAN interface '$LAN_IF' carries the default route. Choose the other interface for --lan."
        fi
        if [[ -n "${SSH_CONNECTION:-}" ]]; then
            local ssh_ip ssh_dev
            ssh_ip="$(awk '{print $3}' <<<"$SSH_CONNECTION")"
            ssh_dev="$(ip -o route get "$ssh_ip" 2>/dev/null | grep -o 'dev [^ ]*' | awk '{print $2}' || true)"
            [[ "$ssh_dev" != "$LAN_IF" ]] || die "You are connected over SSH through '$LAN_IF'. It cannot be the hotspot LAN."
        fi
    fi

    mkdir -p "$STATE_DIR"
    chmod 700 "$STATE_DIR"
    if [[ -f "$STATE_FILE" ]]; then
        # shellcheck disable=SC1090
        . "$STATE_FILE"
    fi
    DB_PASS="${DB_PASS:-$(random_secret 32)}"
    RADIUS_SECRET="${RADIUS_SECRET:-$(random_secret 32)}"
    umask 077
    cat > "$STATE_FILE" <<EOF
# HT Hotspot CE lab secrets (generated by setup-lab.sh). Keep private.
DB_PASS=${DB_PASS}
RADIUS_SECRET=${RADIUS_SECRET}
EOF
    umask 022

    # Remember the network choices so tools/lab/upgrade.sh can re-run with them
    if [[ -n "${WAN_IF:-}" && -n "${LAN_IF:-}" ]]; then
        cat > "${STATE_DIR}/network.env" <<EOF
# HT Hotspot CE network choices (written by setup-lab.sh, read by upgrade.sh)
WAN_IF=${WAN_IF}
LAN_IF=${LAN_IF}
LAN_IP=${LAN_IP}
DNS_SERVERS="${DNS_SERVERS}"
EOF
        chmod 600 "${STATE_DIR}/network.env"
    fi

    cat <<EOF

HT Hotspot CE lab setup
  WAN interface : ${WAN_IF:-n/a}
  LAN interface : ${LAN_IF:-n/a}   (will be taken over by CoovaChilli, any IP removed)
  Hotspot LAN   : ${LAN_NET}/24, gateway ${LAN_IP}
  Client DNS    : ${DNS1} ${DNS2}
  Steps         : ${STEPS}
  Log           : ${LOG_FILE}

EOF
    if [[ "$ASSUME_YES" != "1" ]]; then
        read -r -p "Continue? [y/N] " answer
        [[ "$answer" =~ ^[Yy]$ ]] || die "Aborted."
    fi
}

# ----------------------------------------------------------------------------
# Steps
# ----------------------------------------------------------------------------
step_packages() {
    log "Installing packages"
    export DEBIAN_FRONTEND=noninteractive
    apt-get update -q
    apt-get install -y -q \
        mariadb-server \
        freeradius freeradius-mysql freeradius-utils \
        libconfig-simple-perl libdbi-perl libdbd-mysql-perl libtime-parsedate-perl libxml-simple-perl \
        apache2 "php${PHP_VERSION}-fpm" "php${PHP_VERSION}-cli" "php${PHP_VERSION}-mysql" \
        "php${PHP_VERSION}-intl" "php${PHP_VERSION}-xml" "php${PHP_VERSION}-mbstring" "php${PHP_VERSION}-curl" \
        composer nodejs npm \
        git build-essential autoconf automake libtool gengetopt libssl-dev libjson-c-dev pkg-config \
        iptables net-tools openssl sudo rsync curl
}

step_database() {
    log "Configuring MariaDB database '${DB_NAME}'"
    svc enable --now mariadb
    mariadb <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
CREATE USER IF NOT EXISTS '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_PASS}';
ALTER USER '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASS}';
ALTER USER '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_PASS}';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'localhost';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'127.0.0.1';
FLUSH PRIVILEGES;
SQL
    if [[ "$(mariadb -N -e "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='${DB_NAME}' AND TABLE_NAME='radcheck'")" == "0" ]]; then
        log "Loading initial schema"
        mariadb "${DB_NAME}" < "$INSTALL_SQL"
    else
        log "Schema already present; leaving data in place"
    fi
}

step_app() {
    log "Installing HT Hotspot CE application to ${APP_ROOT}"
    mkdir -p "$APP_ROOT"
    rsync -a --delete \
        --exclude 'symfony4/vendor/' --exclude 'symfony4/node_modules/' \
        --exclude 'symfony4/var/' --exclude 'symfony4/public/build/' \
        --exclude 'symfony4/.env.local' --exclude 'symfony4/.env.local.php' \
        "${APP_SRC}/" "${APP_ROOT}/"

    cd "$APP_DIR"
    # Tell Doctrine the real server version (10.11 on 24.04, 11.8 on 26.04)
    local db_version
    db_version="$(mariadb -N -e 'SELECT VERSION()' | grep -oE '^[0-9]+\.[0-9]+\.[0-9]+')" \
        || die "Cannot read the MariaDB version; is MariaDB running?"
    # Keep the per-install APP_SECRET across re-runs and upgrades; replacing it
    # would log out every admin and invalidate remember-me cookies.
    local app_secret_line=""
    if [[ -f .env.local ]]; then
        app_secret_line="$(grep -m1 -E '^APP_SECRET=' .env.local || true)"
    fi
    cat > .env.local <<EOF
APP_ENV=prod
DATABASE_URL="mysql://${DB_USER}:${DB_PASS}@${DB_HOST}:3306/${DB_NAME}?serverVersion=${db_version}-MariaDB&charset=utf8mb4"
EOF
    if [[ -n "$app_secret_line" ]]; then
        printf '%s\n' "$app_secret_line" >> .env.local
    fi
    chmod 640 .env.local

    log "Installing PHP dependencies (composer)"
    COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction --no-progress --no-scripts
    # --no-scripts skips Symfony's assets:install, so publish bundle assets (e.g. the
    # JS router used by the admin) here; without them Routing.generate() is undefined
    php bin/console assets:install public --no-interaction --quiet

    # Build as www-data, not root: npm running as root tries to restore the file
    # owners recorded in package tarballs, which fails with "fchown EINVAL" in
    # unprivileged containers (LXC/LXD/Incus/Proxmox CT) where those IDs are unmapped.
    log "Building front-end assets (npm + Encore) as www-data"
    local build_home="/var/cache/ht-hotspot-ce/build"
    install -d -o www-data -g www-data -m 0750 "$build_home"
    chown -R www-data:www-data "$APP_DIR"
    as_builder() {
        runuser -u www-data -- env HOME="$build_home" npm_config_cache="${build_home}/npm" \
            npm_config_update_notifier=false "$@"
    }
    as_builder npm ci --ignore-scripts --no-audit --no-fund
    as_builder npx encore production

    log "Preparing database and cache"
    php bin/console grase:generate-secret
    php bin/console grase:db:upgrade-migration-metadata --no-interaction
    php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

    # Network settings used by the captive portal redirect (JSON-encoded values)
    local s
    for s in "networkLanIP:$(json_string "$LAN_IP")" \
             "networkLanMask:$(json_string "255.255.255.0")" \
             "networkLanInterface:$(json_string "${LAN_IF:-}")" \
             "networkWanInterface:$(json_string "${WAN_IF:-}")" \
             "networkDNSServers:[\"${DNS1}\",\"${DNS2}\"]"; do
        mariadb "$DB_NAME" -e "INSERT INTO settings (setting, value) VALUES ('${s%%:*}', '${s#*:}') ON DUPLICATE KEY UPDATE value = VALUES(value)"
    done

    php bin/console cache:clear --no-warmup
    php bin/console cache:warmup
    chown -R root:www-data "$APP_DIR"
    chown -R www-data:www-data "$APP_DIR/var"
    chmod 640 "$APP_DIR/.env.local"
}

step_freeradius() {
    log "Configuring FreeRADIUS"
    local src="${SCRIPT_DIR}/freeradius"

    # GRASE quota engine (perl) and its DB credentials
    mkdir -p "${FR_DIR}/perl_modules/conf" /etc/grase
    install -m 0644 "${src}"/perl_modules/*.pm "${src}"/perl_modules/sql_counters.pl "${src}/perl_modules/sqlcounter.conf" "${FR_DIR}/perl_modules/"
    install -m 0644 "${src}/perl_modules/conf/settings.conf" "${FR_DIR}/perl_modules/conf/"
    umask 027
    cat > /etc/grase/radius.conf <<EOF
sql_type: mysql
sql_server: ${DB_HOST}
sql_username: ${DB_USER}
sql_password: ${DB_PASS}
sql_database: ${DB_NAME}
sql_command: /usr/bin/mysql
EOF
    umask 022
    chown root:freerad /etc/grase/radius.conf
    chmod 640 /etc/grase/radius.conf

    # Dictionary
    install -m 0644 "${src}/dictionary.hotspot" "${FR_DIR}/dictionary.hotspot"
    # shellcheck disable=SC2016  # literal FreeRADIUS $INCLUDE directive
    grep -q 'dictionary.hotspot' "${FR_DIR}/dictionary" || echo '$INCLUDE dictionary.hotspot' >> "${FR_DIR}/dictionary"

    # SQL queries: stock 3.2 queries with the attempted password redacted in radpostauth
    sed "s|'%{%{User-Password}:-%{Chap-Password}}'|'[redacted]'|" \
        "${FR_DIR}/mods-config/sql/main/mysql/queries.conf" > "${FR_DIR}/mods-config/sql/main/mysql/queries-hotspot.conf"
    grep -q "'\[redacted\]'" "${FR_DIR}/mods-config/sql/main/mysql/queries-hotspot.conf" || die "Could not redact password logging in FreeRADIUS queries"

    render "${src}/mods-available/hotspot-sql" "${FR_DIR}/mods-available/hotspot-sql" 0640
    chown root:freerad "${FR_DIR}/mods-available/hotspot-sql"
    install -m 0644 "${src}/mods-available/hotspot-perl" "${FR_DIR}/mods-available/hotspot-perl"
    ln -sfn ../mods-available/hotspot-sql "${FR_DIR}/mods-enabled/hotspot-sql"
    ln -sfn ../mods-available/hotspot-perl "${FR_DIR}/mods-enabled/hotspot-perl"
    rm -f "${FR_DIR}/mods-enabled/sql" "${FR_DIR}/mods-enabled/perl"

    # Virtual server: ours only (default/inner-tunnel listen on all interfaces and need EAP certs)
    install -m 0644 "${src}/sites-available/hotspot" "${FR_DIR}/sites-available/hotspot"
    ln -sfn ../sites-available/hotspot "${FR_DIR}/sites-enabled/hotspot"
    rm -f "${FR_DIR}/sites-enabled/default" "${FR_DIR}/sites-enabled/inner-tunnel"
    # EAP is not used by the hotspot and needs certificates
    rm -f "${FR_DIR}/mods-enabled/eap"

    # Single RADIUS client: CoovaChilli on this machine
    backup_once "${FR_DIR}/clients.conf"
    umask 027
    cat > "${FR_DIR}/clients.conf" <<EOF
# HT Hotspot CE: CoovaChilli on this machine is the only RADIUS client.
client localhost {
	ipaddr = 127.0.0.1
	proto = *
	secret = ${RADIUS_SECRET}
	require_message_authenticator = no
	nas_type = other
	shortname = chilli
}
EOF
    umask 022
    chown root:freerad "${FR_DIR}/clients.conf"
    chmod 640 "${FR_DIR}/clients.conf"

    log "Checking FreeRADIUS configuration"
    freeradius -XC > /tmp/ht-freeradius-check.log 2>&1 || { tail -30 /tmp/ht-freeradius-check.log >&2; die "FreeRADIUS configuration check failed"; }
    svc enable freeradius
    svc restart freeradius
}

step_chilli() {
    log "Building CoovaChilli ${CHILLI_VERSION} from source"
    local build=/usr/local/src/coova-chilli
    if [[ -x /usr/sbin/chilli ]] && /usr/sbin/chilli --version 2>/dev/null | grep -q "${CHILLI_VERSION}"; then
        log "CoovaChilli ${CHILLI_VERSION} already installed"
    else
        rm -rf "$build"
        git clone --depth 1 --branch "${CHILLI_VERSION}" https://github.com/coova/coova-chilli.git "$build"
        (
            cd "$build"
            ./bootstrap
            ./configure --prefix=/usr --sysconfdir=/etc --localstatedir=/var \
                --enable-chilliquery --enable-json --enable-libjson --with-openssl
            # Serial build: coova-chilli 1.10 races on cmdline.h under make -j
            make
            make install
        )
        ldconfig
    fi

    # Certificate CoovaChilli presents when it redirects HTTPS requests (redirssl).
    # Self-signed for the lab; replace with a real one for a named portal host.
    local tls_dir="${STATE_DIR}/tls"
    if [[ ! -s "${tls_dir}/portal.crt" || ! -s "${tls_dir}/portal.key" ]]; then
        log "Creating a self-signed certificate for ${LAN_IP} (HTTPS redirect)"
        install -d -m 0700 "$tls_dir"
        openssl req -x509 -newkey rsa:2048 -nodes -days 3650 \
            -subj "/CN=HT Hotspot CE ${LAN_IP}" -addext "subjectAltName=IP:${LAN_IP}" \
            -keyout "${tls_dir}/portal.key" -out "${tls_dir}/portal.crt" 2>/dev/null
        chmod 600 "${tls_dir}/portal.key"
    fi

    log "Writing /etc/chilli.conf"
    backup_once /etc/chilli.conf
    render "${SCRIPT_DIR}/chilli/chilli.conf" /etc/chilli.conf 0640
    install -m 0644 "${SCRIPT_DIR}/chilli/ht-hotspot-chilli.service" /etc/systemd/system/ht-hotspot-chilli.service
    svc daemon-reload
    svc enable ht-hotspot-chilli
}

step_network() {
    log "Configuring network: forwarding, firewall + NAT on ${WAN_IF}, LAN ${LAN_IF} without IP"
    write_file /etc/sysctl.d/60-ht-hotspot-ce.conf 0644 <<EOF
# HT Hotspot CE: route hotspot clients to the internet
net.ipv4.ip_forward = 1
EOF
    sysctl -q -p /etc/sysctl.d/60-ht-hotspot-ce.conf || warn "Could not apply sysctl now; it applies at boot"

    render "${SCRIPT_DIR}/chilli/ht-hotspot-firewall" /usr/local/sbin/ht-hotspot-firewall 0755
    render "${SCRIPT_DIR}/chilli/ht-hotspot-nat.service" /etc/systemd/system/ht-hotspot-nat.service 0644

    # LAN interface: up, no addresses (CoovaChilli serves DHCP and owns the gateway IP)
    if [[ -n "$CONTAINER" ]]; then
        # Containers have no udev and the host owns their interfaces (Proxmox
        # rewrites them at every start), so netplan cannot and must not manage them.
        rm -f /etc/netplan/60-ht-hotspot-lan.yaml
        log "Container (${CONTAINER}): leaving ${LAN_IF} to the host's config. Keep it without an IP there (Proxmox: no ip= on that netN)."
        log "Testing with VM clients on the same host? Install tools/lab/proxmox/ht-hotspot-hook.sh on the host (see tools/lab/README.md)."
    elif [[ -d /etc/netplan ]]; then
        umask 077
        cat > /etc/netplan/60-ht-hotspot-lan.yaml <<EOF
# HT Hotspot CE: hotspot LAN interface, managed by CoovaChilli
network:
  version: 2
  ethernets:
    ${LAN_IF}:
      dhcp4: false
      dhcp6: false
      accept-ra: false
      link-local: []
      optional: true
EOF
        umask 022
        if grep -rlqs --exclude=60-ht-hotspot-lan.yaml -E "^\s+${LAN_IF}:" /etc/netplan/; then
            warn "Another netplan file also configures ${LAN_IF}; remove its addresses/DHCP so CoovaChilli can own it:"
            grep -rls --exclude=60-ht-hotspot-lan.yaml -E "^\s+${LAN_IF}:" /etc/netplan/ >&2 || true
        fi
        if [[ "$NO_SYSTEMD" != "1" ]]; then
            netplan apply
        fi
    fi
    ip addr flush dev "$LAN_IF" 2>/dev/null || true
    ip link set "$LAN_IF" up

    svc daemon-reload
    svc enable ht-hotspot-nat
    # restart, not --now: re-runs and upgrades must apply the current firewall rules
    svc restart ht-hotspot-nat
    [[ "$NO_SYSTEMD" == "1" ]] && /usr/local/sbin/ht-hotspot-firewall start
    svc restart ht-hotspot-chilli
}

step_web() {
    log "Configuring Apache + PHP-FPM"
    render "${SCRIPT_DIR}/apache/ht-hotspot-ce.conf" /etc/apache2/conf-available/ht-hotspot-ce.conf 0644
    a2enmod -q proxy_fcgi setenvif rewrite headers >/dev/null
    a2enconf -q "php${PHP_VERSION}-fpm" ht-hotspot-ce >/dev/null

    # The admin UI lists and disconnects hotspot sessions via chilli_query
    write_file /etc/sudoers.d/ht-hotspot-ce 0440 <<'EOF'
# HT Hotspot CE: allow the web app to query/disconnect CoovaChilli sessions
www-data ALL=(root) NOPASSWD: /usr/sbin/chilli_query
EOF
    visudo -cf /etc/sudoers.d/ht-hotspot-ce >/dev/null || die "sudoers file failed validation"

    apache2ctl -t
    svc enable "php${PHP_VERSION}-fpm" apache2
    svc restart "php${PHP_VERSION}-fpm"
    svc reload apache2 || svc restart apache2
}

step_cron() {
    log "Installing maintenance cron job and nightly backup"
    render "${SCRIPT_DIR}/ht-hotspot-backup" /usr/local/sbin/ht-hotspot-backup 0755
    render "${SCRIPT_DIR}/cron/ht-hotspot-ce" /etc/cron.d/ht-hotspot-ce 0644
    # A first backup now, so the dashboard has one to show (and a broken backup shows up at once)
    /usr/local/sbin/ht-hotspot-backup || warn "The first backup failed; see the dashboard's System health panel"
}

summary() {
    cat <<EOF

$(printf '\033[1;32m')HT Hotspot CE lab setup complete.$(printf '\033[0m')

Next steps
  1. Create the first admin account and confirm settings:
       sudo -u www-data php ${APP_DIR}/bin/console grase:first-run
  2. Admin interface:  http://<this machine's WAN address>/grase/   (or http://${LAN_IP}/grase/ from a hotspot client)
  3. Connect an access point (bridge/AP mode, its DHCP OFF) to ${LAN_IF:-the LAN interface},
     join its Wi-Fi from a phone and you should be redirected to the login page.

Diagnostics
  systemctl status ht-hotspot-chilli freeradius apache2
  sudo chilli_query list                 # connected clients
  sudo freeradius -X                     # stop the service first; shows each RADIUS request
  sudo journalctl -u ht-hotspot-chilli -f
  Secrets: ${STATE_FILE}

See tools/lab/README.md for the full test checklist.
EOF
}

# ----------------------------------------------------------------------------
# Main
# ----------------------------------------------------------------------------
main() {
    preflight
    touch "$LOG_FILE"; chmod 600 "$LOG_FILE"
    exec > >(tee -a "$LOG_FILE") 2>&1
    log "Started $(date -Is)"

    has_step packages   && step_packages
    has_step database   && step_database
    has_step app        && step_app
    has_step freeradius && step_freeradius
    has_step chilli     && step_chilli
    has_step network    && step_network
    has_step web        && step_web
    has_step cron       && step_cron

    # Record the installed version for upgrade.sh (a full install from a git checkout)
    # (upgrade.sh records it itself, after its health check)
    if [[ -z "${HT_UPGRADE_COPY:-}" ]] && has_step app && has_step web && git -C "${REPO_ROOT}" rev-parse HEAD > "${STATE_DIR}/installed-commit.tmp" 2>/dev/null; then
        mv "${STATE_DIR}/installed-commit.tmp" "${STATE_DIR}/installed-commit"
    else
        rm -f "${STATE_DIR}/installed-commit.tmp"
    fi

    summary
}

main "$@"
