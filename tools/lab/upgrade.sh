#!/usr/bin/env bash
#
# HT Hotspot CE - upgrade (or roll back) an installation made with setup-lab.sh
#
#   1. checks the checkout is clean and works out the network settings in use
#   2. backs up the database and configuration to /var/backups/ht-hotspot-ce/<time>/
#   3. updates the checkout (git) to the target version and shows what changed
#   4. re-runs setup-lab.sh (packages, app + database migrations, FreeRADIUS,
#      CoovaChilli, network, web, cron); secrets, users and history are kept
#   5. restarts the services and checks they are healthy
#
# If anything fails after the backup, it prints the one command that restores it.
#
# Usage:
#   sudo ./tools/lab/upgrade.sh                     upgrade to the latest version of this branch
#   sudo ./tools/lab/upgrade.sh --ref v4.0.0-beta.1 upgrade to a tag, branch or commit
#   sudo ./tools/lab/upgrade.sh --restore /var/backups/ht-hotspot-ce/20261128-200000
#
# Options:
#   --ref REF         Git branch, tag or commit to upgrade to (default: this branch's latest)
#   --steps LIST      setup-lab.sh steps to run (default: all)
#   --no-pull         Do not fetch or change the checkout; re-apply the current code
#   --force           Run even if already on the target version
#   --keep N          Number of backups to keep (default 5)
#   --restore DIR     Roll back to a backup made by this script
#   --yes             Do not ask for confirmation
#   -h, --help        Show this help
#
# Copyright (C) 2026 HTREASURE LTD. GPL-3.0-or-later.

set -Eeuo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "${SCRIPT_DIR}/../.." && pwd)"

# git checkout may replace this file while it runs, and bash reads scripts as it
# goes; run from a private copy so the upgrade cannot change under our feet.
if [[ -z "${HT_UPGRADE_COPY:-}" ]]; then
    copy="$(mktemp /tmp/ht-hotspot-upgrade.XXXXXX)"
    cp "${BASH_SOURCE[0]}" "$copy"
    HT_UPGRADE_COPY="$copy" HT_UPGRADE_REPO="$REPO_ROOT" exec bash "$copy" "$@"
fi
REPO_ROOT="${HT_UPGRADE_REPO:-$REPO_ROOT}"
SCRIPT_DIR="${REPO_ROOT}/tools/lab"
trap 'rm -f "$HT_UPGRADE_COPY"' EXIT
SETUP="${SCRIPT_DIR}/setup-lab.sh"
STATE_DIR="/etc/ht-hotspot-ce"
BACKUP_ROOT="/var/backups/ht-hotspot-ce"
APP_DIR="/usr/share/grase/symfony4"
DB_NAME="grase"
LOG_FILE="/var/log/ht-hotspot-ce-upgrade.log"
NO_SYSTEMD="${LAB_NO_SYSTEMD:-0}"   # testing only, as in setup-lab.sh

REF=""
STEPS=""
NO_PULL=0
FORCE=0
KEEP=5
RESTORE_DIR=""
ASSUME_YES=0
BACKUP_DIR=""
OLD_COMMIT=""

log()  { printf '\033[1;34m==>\033[0m %s\n' "$*"; }
warn() { printf '\033[1;33mWARNING:\033[0m %s\n' "$*" >&2; }
die()  { printf '\033[1;31mERROR:\033[0m %s\n' "$*" >&2; exit 1; }
usage() { sed -n '2,/^# Copyright/p' "$0" | sed -e 's/^# \{0,1\}//' -e '/^Copyright/d'; exit "${1:-0}"; }

on_error() {
    local code=$? line=${1:-?}
    printf '\033[1;31mERROR:\033[0m upgrade failed at line %s (exit %s). Log: %s\n' "$line" "$code" "$LOG_FILE" >&2
    if [[ -n "$BACKUP_DIR" && -f "${BACKUP_DIR}/grase.sql.gz" ]]; then
        printf '\nYour data is backed up. To go back to the version you had before:\n  sudo %s --restore %s\n\n' "${SCRIPT_DIR}/upgrade.sh" "$BACKUP_DIR" >&2
    fi
    exit "$code"
}
trap 'on_error $LINENO' ERR

confirm() {
    [[ "$ASSUME_YES" == "1" ]] && return 0
    local answer
    read -r -p "$1 [y/N] " answer
    [[ "$answer" =~ ^[Yy]$ ]] || die "Aborted."
}

need_value() {
    [[ -n "${2:-}" && "${2:0:2}" != "--" ]] || die "$1 needs a value (see --help)"
}

while [[ $# -gt 0 ]]; do
    case "$1" in
        --ref|--steps|--keep|--restore) need_value "$1" "${2:-}" ;;
    esac
    case "$1" in
        --ref) REF="$2"; shift 2 ;;
        --steps) STEPS="$2"; shift 2 ;;
        --keep) KEEP="$2"; shift 2 ;;
        --restore) RESTORE_DIR="$2"; shift 2 ;;
        --no-pull) NO_PULL=1; shift ;;
        --force) FORCE=1; shift ;;
        --yes|-y) ASSUME_YES=1; shift ;;
        -h|--help) usage 0 ;;
        *) warn "Unknown option: $1"; usage 1 ;;
    esac
done
[[ "$KEEP" =~ ^[1-9][0-9]*$ ]] || die "--keep must be a positive number"

# ----------------------------------------------------------------------------
# Helpers
# ----------------------------------------------------------------------------
svc() {
    if [[ "$NO_SYSTEMD" == "1" ]]; then
        warn "systemd disabled (LAB_NO_SYSTEMD=1): skipping 'systemctl $*'"
        return 0
    fi
    systemctl "$@"
}

git_repo() { git -C "$REPO_ROOT" "$@"; }

php_version() {
    # Same mapping as setup-lab.sh
    # shellcheck disable=SC1091
    . /etc/os-release
    case "${VERSION_ID:-}" in
        26.04) echo "8.5" ;;
        24.04) echo "8.3" ;;
        *) die "Unsupported release ${PRETTY_NAME:-unknown}" ;;
    esac
}

# Network settings: saved by setup-lab.sh, or read back from the generated files
# for installs made before network.env existed.
load_network() {
    WAN_IF="" LAN_IF="" LAN_IP="" DNS_SERVERS=""
    if [[ -r "${STATE_DIR}/network.env" ]]; then
        # shellcheck disable=SC1091
        . "${STATE_DIR}/network.env"
    fi
    if [[ -z "$LAN_IF" && -r /etc/chilli.conf ]]; then
        LAN_IF="$(awk '$1=="dhcpif"{print $2; exit}' /etc/chilli.conf)"
        LAN_IP="$(awk '$1=="uamlisten"{print $2; exit}' /etc/chilli.conf)"
        # (from 4.0 chilli.conf names the gateway itself; the real servers are in network.env)
        DNS_SERVERS="$(awk -v gw="$LAN_IP" '($1=="dns1"||$1=="dns2") && $2!=gw {printf "%s ", $2}' /etc/chilli.conf | sed 's/ $//')"
    fi
    if [[ -z "$WAN_IF" && -r /usr/local/sbin/ht-hotspot-firewall ]]; then
        WAN_IF="$(sed -n "s/^WAN_IF='\(.*\)'$/\1/p" /usr/local/sbin/ht-hotspot-firewall | head -1)"
    fi
    if [[ -z "$WAN_IF" && -r /etc/systemd/system/ht-hotspot-nat.service ]]; then
        # The old unit names the WAN interface twice on one line (-C check, then -A add): take the first
        WAN_IF="$(grep -m1 -oE -- '-o [^ ]+' /etc/systemd/system/ht-hotspot-nat.service | awk '{print $2; exit}')"
    fi
    [[ -n "$WAN_IF" && -n "$LAN_IF" ]] || die "Cannot find the WAN/LAN interfaces of this install. Was it set up with tools/lab/setup-lab.sh?"
    local name
    for name in "$WAN_IF" "$LAN_IF"; do
        [[ "$name" =~ ^[A-Za-z0-9_.:@-]{1,15}$ ]] \
            || die "Read an invalid interface name '${name}' from this install. Put the right ones in ${STATE_DIR}/network.env (WAN_IF=..., LAN_IF=...) and run again."
    done
    LAN_IP="${LAN_IP:-10.1.0.1}"
    DNS_SERVERS="${DNS_SERVERS:-1.1.1.3 1.0.0.3}"
}

precheck_target() {
    # Run the target version's pre-flight checks (interfaces, Wi-Fi, LAN address)
    # before anything is backed up or changed. Versions without --check skip this.
    local tmp
    tmp="$(mktemp -d)"
    if ! git_repo show "${TARGET_COMMIT}:tools/lab/setup-lab.sh" > "${tmp}/setup-lab.sh" 2>/dev/null \
        || ! grep -q -- '--check)' "${tmp}/setup-lab.sh"; then
        rm -rf "$tmp"
        return 0
    fi
    local args=(--check --wan "$WAN_IF" --lan "$LAN_IF" --lan-ip "$LAN_IP" --dns "$DNS_SERVERS")
    [[ -n "$STEPS" ]] && args+=(--steps "$STEPS")
    log "Checking this machine against ${TARGET_COMMIT:0:12} before changing anything"
    if ! bash "${tmp}/setup-lab.sh" "${args[@]}"; then
        rm -rf "$tmp"
        trap - ERR
        printf '\033[1;31mERROR:\033[0m Fix the problem above, then run upgrade.sh again. Nothing was changed.\n' >&2
        exit 1
    fi
    rm -rf "$tmp"
}

run_setup() {
    local args=(--yes --wan "$WAN_IF" --lan "$LAN_IF" --lan-ip "$LAN_IP" --dns "$DNS_SERVERS")
    [[ -n "$STEPS" ]] && args+=(--steps "$STEPS")
    log "Running setup-lab.sh ${args[*]}"
    "$SETUP" "${args[@]}"
}

restart_services() {
    log "Restarting services"
    svc restart freeradius "php$(php_version)-fpm" apache2 ht-hotspot-chilli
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
    # The hotspot LAN must never be a DHCP client of the hotspot (it would get a
    # 10.x address and a default route through the hotspot, and lose the internet)
    local lan_prefix="${LAN_IP%.*}." lan_addrs
    lan_addrs="$(ip -4 -o addr show dev "$LAN_IF" 2>/dev/null | awk '{print $4}' | cut -d/ -f1 | grep -F "$lan_prefix" || true)"
    if [[ -n "$lan_addrs" ]] || ip route show default 2>/dev/null | grep -q "dev ${LAN_IF}"; then
        printf '  %-22s HAS ADDRESS %s / DEFAULT ROUTE (a DHCP client runs on it; see setup-lab.sh --check)\n' "hotspot LAN ${LAN_IF}" "${lan_addrs:-}"; failed=1
    else
        printf '  %-22s no address (correct)\n' "hotspot LAN"
    fi
    if (cd "$APP_DIR" && sudo -u www-data php bin/console doctrine:migrations:up-to-date --no-interaction >/dev/null 2>&1); then
        printf '  %-22s up to date\n' "database schema"
    else
        printf '  %-22s MIGRATIONS PENDING\n' "database schema"; failed=1
    fi
    code="$(curl -s -o /dev/null -m 10 -w '%{http_code}' http://127.0.0.1/grase/login || true)"
    if [[ "$code" == "200" ]]; then
        printf '  %-22s HTTP 200\n' "admin login page"
    else
        printf '  %-22s HTTP %s\n' "admin login page" "${code:-none}"; failed=1
    fi
    return "$failed"
}

# ----------------------------------------------------------------------------
# Backup
# ----------------------------------------------------------------------------
make_backup() {
    BACKUP_DIR="${BACKUP_ROOT}/$(date +%Y%m%d-%H%M%S)"
    log "Backing up to ${BACKUP_DIR}"
    install -d -m 0700 "$BACKUP_ROOT" "$BACKUP_DIR"

    mariadb-dump --single-transaction --routines --triggers "$DB_NAME" | gzip > "${BACKUP_DIR}/grase.sql.gz"
    gzip -t "${BACKUP_DIR}/grase.sql.gz"
    zgrep -q 'CREATE TABLE' "${BACKUP_DIR}/grase.sql.gz" || die "Database backup looks empty; not upgrading."

    local paths=() p
    for p in "$STATE_DIR" /etc/chilli.conf /etc/freeradius/3.0 /etc/grase "${APP_DIR}/.env.local" \
             /etc/cron.d/ht-hotspot-ce /etc/apache2/conf-available/ht-hotspot-ce.conf \
             /etc/systemd/system/ht-hotspot-chilli.service /etc/systemd/system/ht-hotspot-nat.service /usr/local/sbin/ht-hotspot-firewall \
             /etc/sysctl.d/60-ht-hotspot-ce.conf /etc/sudoers.d/ht-hotspot-ce /etc/netplan/60-ht-hotspot-lan.yaml; do
        [[ -e "$p" ]] && paths+=("${p#/}")
    done
    tar -C / -czf "${BACKUP_DIR}/config.tgz" "${paths[@]}"

    git_repo rev-parse HEAD > "${BACKUP_DIR}/commit"
    chmod 600 "${BACKUP_DIR}"/*
    log "Backup complete: database $(du -h "${BACKUP_DIR}/grase.sql.gz" | cut -f1), config $(du -h "${BACKUP_DIR}/config.tgz" | cut -f1)"

    # Keep the newest $KEEP backups
    local old
    while IFS= read -r old; do
        [[ -n "$old" ]] && rm -rf -- "$old" && log "Removed old backup $old"
    done < <(find "$BACKUP_ROOT" -mindepth 1 -maxdepth 1 -type d -name '20*' | sort -r | tail -n +"$((KEEP + 1))")
}

# ----------------------------------------------------------------------------
# Restore
# ----------------------------------------------------------------------------
do_restore() {
    local dir="${RESTORE_DIR%/}"
    [[ -f "${dir}/grase.sql.gz" && -f "${dir}/config.tgz" && -f "${dir}/commit" ]] \
        || die "${dir} is not a backup made by upgrade.sh (needs grase.sql.gz, config.tgz, commit)"
    gzip -t "${dir}/grase.sql.gz"
    local commit
    commit="$(cat "${dir}/commit")"
    git_repo cat-file -e "${commit}^{commit}" 2>/dev/null || die "Commit ${commit} is not in this checkout; run 'git fetch' first."

    cat <<EOF

HT Hotspot CE restore
  Backup   : ${dir}
  Version  : ${commit:0:12} ($(git_repo log -1 --format='%s' "$commit"))
  This REPLACES the current database (users, sessions, history since the backup are lost)
  and configuration with the backup, then re-installs that version.

EOF
    confirm "Restore this backup?"
    load_network_from_backup "$dir"

    svc stop ht-hotspot-chilli || true
    log "Restoring database ${DB_NAME}"
    mariadb -e "DROP DATABASE IF EXISTS \`${DB_NAME}\`; CREATE DATABASE \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
    gunzip -c "${dir}/grase.sql.gz" | mariadb "$DB_NAME"

    log "Restoring configuration"
    tar -C / -xzf "${dir}/config.tgz"

    log "Checking out ${commit:0:12}"
    git_repo checkout --detach "$commit"

    STEPS="${STEPS:-packages,app,freeradius,chilli,network,web,cron}"
    run_setup
    restart_services
    if health_check; then
        printf '%s\n' "$commit" > "${STATE_DIR}/installed-commit"
        log "Restore complete. The checkout is on ${commit:0:12} (detached); run upgrade.sh again to upgrade later."
    else
        die "Restored, but some checks failed (see above and ${LOG_FILE})."
    fi
}

load_network_from_backup() {
    # Prefer the network choices saved in the backup itself
    local tmp
    tmp="$(mktemp -d)"
    if tar -C "$tmp" -xzf "${1}/config.tgz" "${STATE_DIR#/}/network.env" 2>/dev/null; then
        install -d -m 0700 "$STATE_DIR"
        install -m 0600 "${tmp}${STATE_DIR}/network.env" "${STATE_DIR}/network.env"
    fi
    rm -rf "$tmp"
    load_network
}

# ----------------------------------------------------------------------------
# Main
# ----------------------------------------------------------------------------
[[ $EUID -eq 0 ]] || die "Run as root (sudo)."
[[ -x "$SETUP" ]] || die "setup-lab.sh not found next to this script."
git_repo rev-parse --git-dir >/dev/null 2>&1 || die "${REPO_ROOT} is not a git checkout."
[[ -f "${STATE_DIR}/lab.env" ]] || die "No ${STATE_DIR}/lab.env: this machine was not set up with setup-lab.sh."

exec > >(tee -a "$LOG_FILE") 2>&1
log "HT Hotspot CE upgrade started $(date -Is)"

if [[ -n "$RESTORE_DIR" ]]; then
    do_restore
    exit 0
fi

if [[ -n "$(git_repo status --porcelain --untracked-files=no)" ]]; then
    git_repo status --short --untracked-files=no
    die "The checkout has local changes (above). Commit or discard them first; upgrade.sh does not overwrite them."
fi

load_network
# The version last applied successfully, not the checkout: a failed upgrade or a
# manual "git pull" moves the checkout without installing anything
APPLIED_FILE="${STATE_DIR}/installed-commit"
APPLIED_KNOWN=0
OLD_COMMIT="$(git_repo rev-parse HEAD)"
if [[ -r "$APPLIED_FILE" ]] && applied="$(git_repo rev-parse --verify --quiet "$(tr -dc '0-9a-f' < "$APPLIED_FILE")^{commit}")"; then
    OLD_COMMIT="$applied"
    APPLIED_KNOWN=1
fi
TARGET_COMMIT="$(git_repo rev-parse HEAD)"
TARGET_DESC="current checkout"
BRANCH=""

if [[ "$NO_PULL" != "1" ]]; then
    log "Fetching updates"
    git_repo fetch --tags origin
    if [[ -n "$REF" ]]; then
        if git_repo show-ref --verify --quiet "refs/remotes/origin/${REF}"; then
            BRANCH="$REF"; TARGET_COMMIT="$(git_repo rev-parse "origin/${REF}")"; TARGET_DESC="branch ${REF}"
        else
            TARGET_COMMIT="$(git_repo rev-parse --verify "${REF}^{commit}")" || die "Unknown version '${REF}'"
            TARGET_DESC="${REF}"
        fi
    else
        BRANCH="$(git_repo symbolic-ref --quiet --short HEAD || true)"
        if [[ -z "$BRANCH" ]]; then
            BRANCH="main"   # detached (e.g. after a restore): follow main
        fi
        git_repo show-ref --verify --quiet "refs/remotes/origin/${BRANCH}" || die "Branch ${BRANCH} does not exist on origin; use --ref."
        TARGET_COMMIT="$(git_repo rev-parse "origin/${BRANCH}")"
        TARGET_DESC="branch ${BRANCH}"
    fi
fi

cat <<EOF

HT Hotspot CE upgrade
  Installed : $([[ "$APPLIED_KNOWN" == "1" ]] && echo "${OLD_COMMIT:0:12}  $(git_repo log -1 --format='%s' "$OLD_COMMIT")" || echo "unknown (checkout is at ${OLD_COMMIT:0:12})")
  Target    : ${TARGET_COMMIT:0:12}  ${TARGET_DESC}
  Network   : WAN ${WAN_IF}, LAN ${LAN_IF}, gateway ${LAN_IP}, DNS ${DNS_SERVERS}
  Steps     : ${STEPS:-all}
  Backup to : ${BACKUP_ROOT}/<time>/ (keeping ${KEEP})

EOF

if [[ "$OLD_COMMIT" == "$TARGET_COMMIT" && "$APPLIED_KNOWN" == "1" && "$FORCE" != "1" ]]; then
    log "Already up to date. Use --force to re-apply anyway."
    exit 0
fi
if [[ "$APPLIED_KNOWN" != "1" ]]; then
    warn "No record of the last completed upgrade (${APPLIED_FILE}); applying the target to be sure."
fi
if [[ "$OLD_COMMIT" != "$TARGET_COMMIT" ]]; then
    if git_repo merge-base --is-ancestor "$OLD_COMMIT" "$TARGET_COMMIT"; then
        echo "Changes:"
        git_repo log --oneline --no-decorate "${OLD_COMMIT}..${TARGET_COMMIT}" | sed 's/^/  /' | head -40
        echo
    else
        warn "The target is not newer than the installed version (downgrade or different line)."
        warn "Database migrations are not undone; restoring a backup is the safe way to go back."
    fi
fi

precheck_target
confirm "Back up and upgrade now?"
make_backup

if [[ "$(git_repo rev-parse HEAD)" != "$TARGET_COMMIT" ]]; then
    if [[ -n "$BRANCH" ]]; then
        log "Updating ${BRANCH} to ${TARGET_COMMIT:0:12}"
        git_repo checkout "$BRANCH"
        git_repo merge --ff-only "origin/${BRANCH}"
    else
        log "Checking out ${TARGET_DESC} (${TARGET_COMMIT:0:12})"
        git_repo checkout --detach "$TARGET_COMMIT"
    fi
fi

run_setup
restart_services
if ! health_check; then
    false   # triggers the ERR trap with the restore command
fi

git_repo rev-parse HEAD > "$APPLIED_FILE"
log "Upgrade complete: ${OLD_COMMIT:0:12} -> $(git_repo rev-parse --short=12 HEAD). Backup: ${BACKUP_DIR}"
