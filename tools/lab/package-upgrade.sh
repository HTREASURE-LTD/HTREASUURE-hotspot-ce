#!/usr/bin/env bash
#
# HT Hotspot CE - apply the installed package to this machine (ht-hotspot-upgrade)
#
# The ht-hotspot-ce package runs this after "apt install" or "apt upgrade" on a
# machine that is already set up. Like upgrade.sh, it backs up first, re-runs the
# setup with the saved network settings (keeping secrets, users and history),
# restarts the services and checks them. It never runs git, apt, composer or npm.
#
# Usage:
#   sudo ht-hotspot-upgrade                 apply the installed version (backup first)
#   sudo ht-hotspot-upgrade --restore DIR   put back the database and settings of a backup
#                                           (/var/backups/ht-hotspot-ce/... or an extracted download)
# Options:
#   --steps LIST   setup steps to run (default: database,app,freeradius,chilli,network,web,cron)
#   --yes          do not ask (the package passes this)
#
# Copyright (C) 2026 HTREASURE LTD. GPL-3.0-or-later.
set -Eeuo pipefail

SCRIPT_DIR="$(cd "$(dirname "$(readlink -f "${BASH_SOURCE[0]}")")" && pwd)"
PKG_ROOT="$(cd "${SCRIPT_DIR}/../.." && pwd)"
SETUP="${SCRIPT_DIR}/setup-lab.sh"
STATE_DIR="/etc/ht-hotspot-ce"
APP_DIR="/usr/share/grase/symfony4"
DB_NAME="grase"
LOG_FILE="/var/log/ht-hotspot-ce-upgrade.log"
NO_SYSTEMD="${LAB_NO_SYSTEMD:-0}"   # testing only, as in setup-lab.sh
STEPS="database,app,freeradius,chilli,network,web,cron"
RESTORE_DIR=""
ASSUME_YES=0
BACKUP_DIR=""

log()  { printf '\033[1;34m==>\033[0m %s\n' "$*"; }
warn() { printf '\033[1;33mWARNING:\033[0m %s\n' "$*" >&2; }
die()  { printf '\033[1;31mERROR:\033[0m %s\n' "$*" >&2; exit 1; }
usage() { sed -n '2,/^# Copyright/p' "$0" | sed 's/^# \{0,1\}//'; exit "${1:-0}"; }

on_error() {
    printf '\033[1;31mERROR:\033[0m applying the package failed (line %s). See %s\n' "$1" "$LOG_FILE" >&2
    if [[ -n "$BACKUP_DIR" ]]; then
        printf 'Your data was backed up first. To put it back:\n  sudo ht-hotspot-upgrade --restore %s\n' "$BACKUP_DIR" >&2
    fi
}
trap 'on_error $LINENO' ERR

while [[ $# -gt 0 ]]; do
    case "$1" in
        --steps) [[ -n "${2:-}" ]] || die "--steps needs a value"; STEPS="$2"; shift 2 ;;
        --restore) [[ -n "${2:-}" ]] || die "--restore needs a folder"; RESTORE_DIR="$2"; shift 2 ;;
        --yes|-y) ASSUME_YES=1; shift ;;
        -h|--help) usage 0 ;;
        *) warn "Unknown option: $1"; usage 1 ;;
    esac
done

[[ $EUID -eq 0 ]] || die "Run as root (sudo)."
[[ -x "$SETUP" ]] || die "${SETUP} is missing; reinstall the ht-hotspot-ce package."
[[ -f "${STATE_DIR}/lab.env" ]] || die "This machine is not set up yet. Run: sudo ht-hotspot-setup --wan <internet interface> --lan <hotspot interface>"

confirm() {
    [[ "$ASSUME_YES" == "1" ]] && return 0
    local answer
    read -r -p "$1 [y/N] " answer
    [[ "$answer" =~ ^[Yy] ]] || die "Cancelled; nothing was changed."
}

svc() {
    if [[ "$NO_SYSTEMD" == "1" ]]; then return 0; fi
    systemctl "$@"
}

php_version() {
    # shellcheck disable=SC1091
    . /etc/os-release
    case "${VERSION_ID:-}" in
        26.04) echo "8.5" ;;
        24.04) echo "8.3" ;;
        *) die "Unsupported release ${PRETTY_NAME:-unknown}" ;;
    esac
}

load_network() {
    WAN_IF="" LAN_IF="" LAN_IP="" DNS_SERVERS=""
    # shellcheck disable=SC1091
    [[ -r "${STATE_DIR}/network.env" ]] && . "${STATE_DIR}/network.env"
    if [[ -z "$LAN_IF" && -r /etc/chilli.conf ]]; then
        LAN_IF="$(awk '$1=="dhcpif"{print $2; exit}' /etc/chilli.conf)"
        LAN_IP="$(awk '$1=="uamlisten"{print $2; exit}' /etc/chilli.conf)"
    fi
    if [[ -z "$WAN_IF" && -r /usr/local/sbin/ht-hotspot-firewall ]]; then
        WAN_IF="$(sed -n "s/^WAN_IF='\(.*\)'$/\1/p" /usr/local/sbin/ht-hotspot-firewall | head -1)"
    fi
    [[ -n "$WAN_IF" && -n "$LAN_IF" ]] || die "Cannot find this machine's WAN/LAN interfaces. Put them in ${STATE_DIR}/network.env (WAN_IF=..., LAN_IF=...)."
    local name
    for name in "$WAN_IF" "$LAN_IF"; do
        [[ "$name" =~ ^[A-Za-z0-9_.:@-]{1,15}$ ]] || die "Invalid interface name '${name}' in ${STATE_DIR}/network.env"
    done
    LAN_IP="${LAN_IP:-10.1.0.1}"
    DNS_SERVERS="${DNS_SERVERS:-1.1.1.3 1.0.0.3}"
}

run_setup() {
    log "Running setup (${STEPS})"
    HT_PACKAGED=1 "$SETUP" --yes --wan "$WAN_IF" --lan "$LAN_IF" --lan-ip "$LAN_IP" --dns "$DNS_SERVERS" --steps "$STEPS"
}

health_check() {
    log "Checking the installation"
    local failed=0 unit code
    if [[ "$NO_SYSTEMD" != "1" ]]; then
        local units=(mariadb freeradius "php$(php_version)-fpm" apache2 ht-hotspot-chilli)
        [[ -f /etc/systemd/system/ht-hotspot-ap.service ]] && units+=(ht-hotspot-ap)
        [[ -f /etc/systemd/system/ht-hotspot-dns.service ]] && units+=(ht-hotspot-dns)
        for unit in "${units[@]}"; do
            if systemctl is-active --quiet "$unit"; then
                printf '  %-22s active\n' "$unit"
            else
                printf '  %-22s NOT ACTIVE\n' "$unit"; failed=1
            fi
        done
    fi
    if (cd "$APP_DIR" && runuser -u www-data -- php bin/console doctrine:migrations:up-to-date --no-interaction >/dev/null 2>&1); then
        printf '  %-22s up to date\n' "database schema"
    else
        printf '  %-22s MIGRATIONS PENDING\n' "database schema"; failed=1
    fi
    code="$(curl -s -o /dev/null -m 10 -w '%{http_code}' http://127.0.0.1/grase/login || true)"
    printf '  %-22s HTTP %s\n' "admin login page" "${code:-none}"
    [[ "$code" == "200" ]] || failed=1
    return "$failed"
}

restart_services() {
    log "Restarting services"
    svc restart freeradius "php$(php_version)-fpm" apache2 ht-hotspot-chilli
}

exec > >(tee -a "$LOG_FILE") 2>&1
log "HT Hotspot CE package upgrade started $(date -Is)"
load_network

if [[ -n "$RESTORE_DIR" ]]; then
    dir="${RESTORE_DIR%/}"
    [[ -f "${dir}/grase.sql.gz" && -f "${dir}/config.tgz" ]] || die "${dir} is not an HT Hotspot CE backup (needs grase.sql.gz and config.tgz)"
    gzip -t "${dir}/grase.sql.gz"
    cat <<EOF

HT Hotspot CE restore
  Backup  : ${dir}
  This REPLACES the database (users, sessions and history since the backup are lost)
  and the configuration with the backup, using the installed software version.

EOF
    confirm "Restore this backup?"
    svc stop ht-hotspot-chilli || true
    log "Restoring database ${DB_NAME}"
    mariadb -e "DROP DATABASE IF EXISTS \`${DB_NAME}\`; CREATE DATABASE \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
    gunzip -c "${dir}/grase.sql.gz" | mariadb "$DB_NAME"
    log "Restoring configuration"
    tar -C / -xzf "${dir}/config.tgz"
    load_network
    run_setup
    restart_services
    health_check || die "Restored, but some checks failed (above)."
    log "Restore complete."
    exit 0
fi

VERSION="$(cat "${PKG_ROOT}/VERSION" 2>/dev/null || echo unknown)"
log "Applying HT Hotspot CE ${VERSION} (WAN ${WAN_IF}, LAN ${LAN_IF}, gateway ${LAN_IP})"
confirm "Back up and apply now?"

# The nightly backup script, so the backup is also listed in Admin > Backups
if [[ -x /usr/local/sbin/ht-hotspot-backup ]]; then
    log "Backing up first"
    before="$(find /var/backups/ht-hotspot-ce/nightly -mindepth 1 -maxdepth 1 -type d -name '20*' 2>/dev/null | sort | tail -1)"
    /usr/local/sbin/ht-hotspot-backup || die "The backup failed (reason above); nothing was changed. Fix it, then run: sudo ht-hotspot-upgrade"
    BACKUP_DIR="$(find /var/backups/ht-hotspot-ce/nightly -mindepth 1 -maxdepth 1 -type d -name '20*' | sort | tail -1)"
    [[ "$BACKUP_DIR" != "$before" ]] || BACKUP_DIR=""
fi

run_setup
restart_services
if ! health_check; then
    false   # triggers the ERR trap with the restore command
fi
if [[ -r "${PKG_ROOT}/COMMIT" ]]; then
    install -m 0644 "${PKG_ROOT}/COMMIT" "${STATE_DIR}/installed-commit"
fi
log "HT Hotspot CE ${VERSION} applied.${BACKUP_DIR:+ Backup: ${BACKUP_DIR}}"
