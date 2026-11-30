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
#
# Wi-Fi LAN (only when --lan is a wireless adapter; setup runs it as an access point):
#   --ap-ssid NAME     Network name phones see (default "HT Hotspot")
#   --ap-pass PASS     WPA2 password, 8-63 characters (default: open network,
#                      the captive portal does the login)
#   --ap-open          Remove a saved WPA2 password (open network again)
#   --ap-country CC    Two-letter country code for radio rules (default NG)
#   --ap-channel N     2.4 GHz channel 1-13 (default 6)
#   --no-ap            Do not run an access point (you manage the adapter yourself)
#   These are saved in /etc/ht-hotspot-ce/ap.env and reused by re-runs and upgrade.sh.
#
#   --check            Only run the pre-flight checks (interfaces, Wi-Fi, LAN address) and
#                      exit; changes nothing. upgrade.sh runs this before it backs up.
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
AP_SSID="" AP_PASS="" AP_COUNTRY="" AP_CHANNEL="" AP_ENABLED="" AP_OPEN=0
CHECK_ONLY=0
LAN_WIRELESS=0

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

# Set by the ht-hotspot-ce package (ht-hotspot-setup): its dependencies install every
# package, the app comes pre-built (PHP libraries and web assets) and CoovaChilli
# comes from the coova-chilli package, so this script never runs apt, composer or npm
PACKAGED="${HT_PACKAGED:-0}"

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
        -e "s|@REPO_ROOT@|${REPO_ROOT}|g" \
        -e "s|@PHP_VERSION@|${PHP_VERSION}|g" \
        -e "s|@DNS_USER@|${DNS_USER:-nobody}|g" \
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
        --wan|--lan|--lan-ip|--dns|--steps|--chilli-version|--ap-ssid|--ap-pass|--ap-country|--ap-channel) need_value "$1" "${2:-}" ;;
    esac
    case "$1" in
        --wan) WAN_IF="$2"; shift 2 ;;
        --lan) LAN_IF="$2"; shift 2 ;;
        --lan-ip) LAN_IP="$2"; shift 2 ;;
        --dns) DNS_SERVERS="$2"; shift 2 ;;
        --steps) STEPS="$2"; shift 2 ;;
        --chilli-version) CHILLI_VERSION="$2"; shift 2 ;;
        --ap-ssid) AP_SSID="$2"; shift 2 ;;
        --ap-pass) AP_PASS="$2"; shift 2 ;;
        --ap-country) AP_COUNTRY="$2"; shift 2 ;;
        --ap-channel) AP_CHANNEL="$2"; shift 2 ;;
        --no-ap) AP_ENABLED=0; shift ;;
        --ap-open) AP_OPEN=1; shift ;;
        --check) CHECK_ONLY=1; ASSUME_YES=1; shift ;;
        --yes|-y) ASSUME_YES=1; shift ;;
        -h|--help) usage 0 ;;
        *) warn "Unknown option: $1"; usage 1 ;;
    esac
done

# ----------------------------------------------------------------------------
# Preflight
# ----------------------------------------------------------------------------
# ----------------------------------------------------------------------------
# Wi-Fi LAN: the hotspot adapter broadcasts its own network (hostapd)
# ----------------------------------------------------------------------------
AP_ENV="/etc/ht-hotspot-ce/ap.env"

is_wireless() { [[ -d "/sys/class/net/$1/wireless" || -e "/sys/class/net/$1/phy80211" ]]; }

preflight_wireless() {
    is_wireless "$LAN_IF" || return 0
    LAN_WIRELESS=1
    [[ -n "$CONTAINER" ]] && die "LAN interface '$LAN_IF' is a Wi-Fi adapter, which cannot run an access point inside a container. Use a VM or bare metal, or a wired LAN with an access point."

    # Options given now win; otherwise reuse the saved ones (re-runs, upgrade.sh)
    local s_ssid="" s_pass="" s_country="" s_channel="" s_enabled=""
    if [[ -r "$AP_ENV" ]]; then
        s_ssid="$(sed -n 's/^AP_SSID=//p' "$AP_ENV" | head -n1)"
        s_pass="$(sed -n 's/^AP_PASS=//p' "$AP_ENV" | head -n1)"
        s_country="$(sed -n 's/^AP_COUNTRY=//p' "$AP_ENV" | head -n1)"
        s_channel="$(sed -n 's/^AP_CHANNEL=//p' "$AP_ENV" | head -n1)"
        s_enabled="$(sed -n 's/^AP_ENABLED=//p' "$AP_ENV" | head -n1)"
    fi
    if [[ "$AP_OPEN" == "1" ]]; then AP_PASS=""; else AP_PASS="${AP_PASS:-$s_pass}"; fi
    AP_SSID="${AP_SSID:-${s_ssid:-HT Hotspot}}"
    AP_COUNTRY="${AP_COUNTRY:-${s_country:-NG}}"
    AP_CHANNEL="${AP_CHANNEL:-${s_channel:-6}}"
    AP_ENABLED="${AP_ENABLED:-${s_enabled:-1}}"
    AP_COUNTRY="${AP_COUNTRY^^}"

    if [[ "$AP_ENABLED" == "1" ]]; then
        (( ${#AP_SSID} >= 1 && ${#AP_SSID} <= 32 )) || die "--ap-ssid must be 1-32 characters"
        [[ "$AP_SSID" =~ ^[[:print:]]+$ && "$AP_SSID" != *[\\\"]* ]] || die "--ap-ssid may not contain quotes, backslashes or control characters"
        if [[ -n "$AP_PASS" ]]; then
            (( ${#AP_PASS} >= 8 && ${#AP_PASS} <= 63 )) || die "--ap-pass must be 8-63 characters"
            [[ "$AP_PASS" =~ ^[[:print:]]+$ ]] || die "--ap-pass may only contain printable characters"
        fi
        [[ "$AP_COUNTRY" =~ ^[A-Z]{2}$ ]] || die "--ap-country must be a two-letter code such as NG"
        [[ "$AP_CHANNEL" =~ ^([1-9]|1[0-3])$ ]] || die "--ap-channel must be 1-13"
    fi

    # AP mode support (iw is installed later if missing; setup checks again then)
    if [[ "$AP_ENABLED" == "1" ]] && command -v iw >/dev/null 2>&1; then
        ap_mode_supported || die "The Wi-Fi adapter '${LAN_IF}' does not support access point (AP) mode, so phones cannot connect to it.
  Use an adapter that lists '* AP' under 'Supported interface modes' in: iw phy \$(cat /sys/class/net/${LAN_IF}/phy80211/name) info
  or use a wired LAN port with a separate access point (then run with --lan <wired interface>)."
    fi

    # Ubuntu's own netplan files must not also manage the adapter (a Wi-Fi client
    # config there makes netplan refuse ours and keeps wpa_supplicant on it).
    local others
    others="$(grep -rlsE --exclude=60-ht-hotspot-lan.yaml "^[[:space:]]+${LAN_IF}:" /etc/netplan/ 2>/dev/null || true)"
    if [[ -n "$others" ]]; then
        die "The hotspot Wi-Fi adapter '${LAN_IF}' is also configured in:
$(sed 's/^/    /' <<<"$others")
  It is set up there as a Wi-Fi client, so it cannot serve the hotspot.
  1. Back up the file:   sudo cp ${others%%$'\n'*} /root/
  2. Edit it:            sudo nano ${others%%$'\n'*}
     and delete the '${LAN_IF}:' entry and every line indented under it.
     Keep your internet interface (${WAN_IF}) as it is.
  3. Check and apply:    sudo netplan generate && sudo netplan apply
  4. Run this command again.
  If the file is 50-cloud-init.yaml, stop cloud-init rewriting it at boot:
     echo 'network: {config: disabled}' | sudo tee /etc/cloud/cloud.cfg.d/99-disable-network-config.cfg"
    fi
}

ap_mode_supported() {
    # True when the adapter can be an access point, or when that cannot be determined
    local phy=""
    [[ -r "/sys/class/net/${LAN_IF}/phy80211/name" ]] && phy="$(cat "/sys/class/net/${LAN_IF}/phy80211/name")"
    [[ -z "$phy" ]] && return 0
    iw phy "$phy" info 2>/dev/null | sed -n '/Supported interface modes/,/^[[:space:]]*[A-Z]/p' | grep -qE '\*[[:space:]]+AP$'
}

save_ap_env() {
    umask 077
    {
        echo "# HT Hotspot CE access point (written by setup-lab.sh). Keep private."
        echo "AP_ENABLED=${AP_ENABLED}"
        echo "AP_SSID=${AP_SSID}"
        echo "AP_PASS=${AP_PASS}"
        echo "AP_COUNTRY=${AP_COUNTRY}"
        echo "AP_CHANNEL=${AP_CHANNEL}"
    } > "$AP_ENV"
    umask 022
}

setup_access_point() {
    local unit=/etc/systemd/system/ht-hotspot-ap.service
    local dropin=/etc/systemd/system/ht-hotspot-chilli.service.d
    save_ap_env

    # NetworkManager (desktop installs) must leave the adapter alone
    if [[ -d /etc/NetworkManager/conf.d ]]; then
        write_file /etc/NetworkManager/conf.d/90-ht-hotspot.conf 0644 <<NM
# HT Hotspot CE: the hotspot Wi-Fi adapter is run by hostapd + CoovaChilli
[keyfile]
unmanaged-devices=interface-name:${LAN_IF}
NM
        if command -v nmcli >/dev/null 2>&1; then
            nmcli general reload conf 2>/dev/null || true
            nmcli device set "$LAN_IF" managed no 2>/dev/null || true
        fi
    fi
    # A leftover Wi-Fi client on the adapter (netplan/wpa_supplicant) would fight hostapd
    if [[ "$NO_SYSTEMD" != "1" ]]; then
        systemctl stop "netplan-wpa-${LAN_IF}.service" "wpa_supplicant@${LAN_IF}.service" 2>/dev/null || true
    fi

    if [[ "$AP_ENABLED" != "1" ]]; then
        log "Wi-Fi LAN ${LAN_IF}: access point not managed (--no-ap)"
        if [[ -f "$unit" ]]; then
            svc disable --now ht-hotspot-ap || true
            rm -f "$unit" "${dropin}/ap.conf"
        fi
        return 0
    fi

    log "Wi-Fi LAN ${LAN_IF}: access point \"${AP_SSID}\" on channel ${AP_CHANNEL}"
    if ! command -v hostapd >/dev/null 2>&1 || ! command -v iw >/dev/null 2>&1; then
        apt_install hostapd iw
    fi
    command -v rfkill >/dev/null 2>&1 && rfkill unblock wifi 2>/dev/null || true

    ap_mode_supported || die "The Wi-Fi adapter '${LAN_IF}' does not support access point (AP) mode, so phones cannot connect to it.
  Use an adapter that lists '* AP' under 'Supported interface modes' in: iw phy \$(cat /sys/class/net/${LAN_IF}/phy80211/name) info
  or use a wired LAN port with a separate access point (then run with --lan <wired interface>)."

    mkdir -p /etc/hostapd
    local tmp
    tmp="$(mktemp)"
    {
        echo "# HT Hotspot CE access point (written by setup-lab.sh; re-run setup to change)"
        echo "interface=${LAN_IF}"
        echo "driver=nl80211"
        echo "ssid=${AP_SSID}"
        echo "utf8_ssid=1"
        echo "country_code=${AP_COUNTRY}"
        echo "ieee80211d=1"
        echo "hw_mode=g"
        echo "channel=${AP_CHANNEL}"
        echo "ieee80211n=1"
        echo "wmm_enabled=1"
        echo "auth_algs=1"
        echo "ignore_broadcast_ssid=0"
        # Clients cannot talk to each other directly; everything goes through the gateway
        echo "ap_isolate=1"
        if [[ -n "$AP_PASS" ]]; then
            echo "wpa=2"
            echo "wpa_key_mgmt=WPA-PSK"
            echo "rsn_pairwise=CCMP"
            echo "wpa_passphrase=${AP_PASS}"
        fi
    } > "$tmp"
    install -m 0600 "$tmp" /etc/hostapd/ht-hotspot.conf
    rm -f "$tmp"

    write_file "$unit" 0644 <<UNIT
[Unit]
Description=HT Hotspot CE Wi-Fi access point (hostapd on ${LAN_IF})
After=sys-subsystem-net-devices-${LAN_IF}.device network.target
BindsTo=sys-subsystem-net-devices-${LAN_IF}.device
Before=ht-hotspot-chilli.service

[Service]
Type=simple
ExecStartPre=-/usr/sbin/rfkill unblock wifi
ExecStart=/usr/sbin/hostapd /etc/hostapd/ht-hotspot.conf
Restart=on-failure
RestartSec=5

[Install]
WantedBy=multi-user.target sys-subsystem-net-devices-${LAN_IF}.device
UNIT
    mkdir -p "$dropin"
    write_file "${dropin}/ap.conf" 0644 <<DROPIN
# HT Hotspot CE: start the Wi-Fi access point before the captive portal
[Unit]
Wants=ht-hotspot-ap.service
After=ht-hotspot-ap.service
DROPIN
    svc daemon-reload
    svc enable ht-hotspot-ap
    svc restart ht-hotspot-ap
    if [[ "$NO_SYSTEMD" != "1" ]]; then
        sleep 2
        systemctl is-active --quiet ht-hotspot-ap || die "The access point did not start. See: journalctl -u ht-hotspot-ap -n 50"
    fi
}

# ----------------------------------------------------------------------------
# Package manager: wait for Ubuntu's own updates instead of failing on the lock
# ----------------------------------------------------------------------------
APT_LOCKS=(/var/lib/dpkg/lock-frontend /var/lib/dpkg/lock /var/lib/apt/lists/lock)

apt_lock_holder() {
    # PID holding one of the apt/dpkg locks, empty when free
    local lock pid
    for lock in "${APT_LOCKS[@]}"; do
        [[ -e "$lock" ]] || continue
        if command -v fuser >/dev/null 2>&1; then
            pid="$(fuser "$lock" 2>/dev/null | awk '{print $1}')"
        else
            pid="$(pgrep -x -o 'apt-get|apt|dpkg|unattended-upgr' || true)"
        fi
        [[ -n "$pid" ]] && { echo "$pid"; return 0; }
    done
    return 0
}

wait_for_apt() {
    local waited=0 limit=${APT_WAIT:-300} pid
    while pid="$(apt_lock_holder)" && [[ -n "$pid" ]]; do
        if (( waited == 0 )); then
            log "Waiting for another package manager to finish: $(ps -o etime=,cmd= -p "$pid" 2>/dev/null | sed 's/^ *//') (up to $((limit / 60)) min)"
        fi
        if (( waited >= limit )); then
            local info
            info="$(ps -o pid=,etime=,cmd= -p "$pid" 2>/dev/null | sed 's/^ *//')"
            die "The package manager is still busy after $((limit / 60)) minutes:
    ${info:-process ${pid}}
  If it is 'apt-get update' (only downloads package lists), it is stuck and safe to stop:
    sudo kill ${pid}
  If it is installing or upgrading packages (apt-get install/upgrade, dpkg, unattended-upgrade),
  let it finish. Then run this command again."
        fi
        sleep 5; waited=$((waited + 5))
    done
}

apt_update() {
    wait_for_apt
    # A dead mirror or network must not hang setup (and hold the lock) for ever
    timeout 600 apt-get -o Acquire::http::Timeout=30 -o Acquire::https::Timeout=30 -o Acquire::Retries=2 update -q \
        || die "Could not refresh the package lists (no internet or Ubuntu mirror unreachable?). Check: ping -c2 archive.ubuntu.com"
}

apt_install() {
    if [[ "$PACKAGED" == "1" ]]; then
        # apt is busy installing this package; it cannot be called from here
        die "Missing package(s): $*. Install them with: sudo apt install $*  (then run ht-hotspot-setup again)"
    fi
    wait_for_apt
    DEBIAN_FRONTEND=noninteractive apt-get -o DPkg::Lock::Timeout=300 install -y -q "$@"
}

# ----------------------------------------------------------------------------
# The hotspot LAN must not also be a DHCP client of the hotspot
# ----------------------------------------------------------------------------
check_lan_not_dhcp_client() {
    # A DHCP client on the LAN interface (a netplan entry, NetworkManager, dhclient)
    # gets an address from CoovaChilli itself, plus a default route through the
    # hotspot gateway, and the machine loses its internet connection.
    local prefix="${LAN_NET%.0}." addrs stray
    addrs="$(ip -4 -o addr show dev "$LAN_IF" 2>/dev/null | awk '{print $4}' | cut -d/ -f1)"
    stray="$(grep -F "$prefix" <<<"$addrs" | grep -vxF "$LAN_IP" || true)"
    if [[ -z "$stray" ]] && ! ip route show default 2>/dev/null | grep -q "via ${LAN_IP} dev ${LAN_IF}"; then
        return 0
    fi
    die "The hotspot interface '${LAN_IF}' has the address ${stray:-from the hotspot} and/or a default route via ${LAN_IP}.
  Something on this machine runs a DHCP client on it and the hotspot answered, which
  breaks this machine's internet connection. Find and remove that configuration:
    grep -ln '${LAN_IF}' /etc/netplan/*.yaml           (delete the '${LAN_IF}:' entry, then: sudo netplan apply)
    nmcli device status 2>/dev/null | grep '${LAN_IF}'  (NetworkManager: sudo nmcli device set ${LAN_IF} managed no)
  Then clear it and run this command again:
    sudo ip addr flush dev ${LAN_IF}"
}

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
    [[ "$CHECK_ONLY" == "1" || ( -f "$INSTALL_SQL" && -d "$APP_SRC/symfony4" ) ]] || die "Run this script from a checkout of HTREASURE-LTD/ht-hotspot-ce (tools/lab/setup-lab.sh), or install the ht-hotspot-ce package."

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
        preflight_wireless

        check_lan_not_dhcp_client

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

    if [[ "$CHECK_ONLY" == "1" ]]; then
        log "Pre-flight checks passed"
        exit 0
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

    local ap_line=""
    if [[ "$LAN_WIRELESS" == "1" && "$AP_ENABLED" == "1" ]]; then
        ap_line="  Wi-Fi network : \"${AP_SSID}\" ($([[ -n "$AP_PASS" ]] && echo "WPA2 password" || echo "open, login on the portal")), channel ${AP_CHANNEL}, country ${AP_COUNTRY}"
    elif [[ "$LAN_WIRELESS" == "1" ]]; then
        ap_line="  Wi-Fi network : not managed (--no-ap)"
    fi
    cat <<EOF

HT Hotspot CE lab setup
  WAN interface : ${WAN_IF:-n/a}
  LAN interface : ${LAN_IF:-n/a}   (will be taken over by CoovaChilli, any IP removed)
${ap_line:+${ap_line}
}  Hotspot LAN   : ${LAN_NET}/24, gateway ${LAN_IP}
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
    if [[ "$PACKAGED" == "1" ]]; then
        log "Packages: installed with the ht-hotspot-ce package"
        return 0
    fi
    log "Installing packages"
    export DEBIAN_FRONTEND=noninteractive
    apt_update
    apt_install \
        mariadb-server \
        freeradius freeradius-mysql freeradius-utils \
        libconfig-simple-perl libdbi-perl libdbd-mysql-perl libtime-parsedate-perl libxml-simple-perl \
        apache2 "php${PHP_VERSION}-fpm" "php${PHP_VERSION}-cli" "php${PHP_VERSION}-mysql" \
        "php${PHP_VERSION}-intl" "php${PHP_VERSION}-xml" "php${PHP_VERSION}-mbstring" "php${PHP_VERSION}-curl" \
        composer nodejs npm \
        git build-essential autoconf automake libtool gengetopt libssl-dev libjson-c-dev pkg-config \
        iptables net-tools openssl sudo rsync curl dnsmasq-base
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
    if [[ "$PACKAGED" == "1" ]]; then
        # The package ships the app with its PHP libraries and web assets already built
        rsync -a --delete \
            --exclude 'symfony4/var/' --exclude 'symfony4/.env.local' --exclude 'symfony4/.env.local.php' \
            "${APP_SRC}/" "${APP_ROOT}/"
    else
        rsync -a --delete \
            --exclude 'symfony4/vendor/' --exclude 'symfony4/node_modules/' \
            --exclude 'symfony4/var/' --exclude 'symfony4/public/build/' \
            --exclude 'symfony4/.env.local' --exclude 'symfony4/.env.local.php' \
            "${APP_SRC}/" "${APP_ROOT}/"
    fi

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

    if [[ "$PACKAGED" != "1" ]]; then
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
    fi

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
    # Devices per voucher: our own simultaneous-use count (see freeradius/simul-queries.conf)
    local q="${FR_DIR}/mods-config/sql/main/mysql/queries-hotspot.conf" tmpq
    tmpq="$(mktemp)"
    awk -v f="${src}/simul-queries.conf" '
        /^simul_count_query = / { while ((getline line < f) > 0) print line; close(f); skip = 1 }
        /^simul_verify_query = / { skip = 1 }
        skip { if ($0 ~ /"$/ && $0 !~ /\\$/) skip = 0; next }
        { print }' "$q" > "$tmpq"
    grep -q "COUNT(DISTINCT callingstationid)" "$tmpq" || die "Could not set the devices-per-voucher query in FreeRADIUS"
    install -m 0644 "$tmpq" "$q"
    rm -f "$tmpq"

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
    log "CoovaChilli ${CHILLI_VERSION}"
    local build=/usr/local/src/coova-chilli
    if [[ -x /usr/sbin/chilli ]] && /usr/sbin/chilli --version 2>/dev/null | grep -q "${CHILLI_VERSION}"; then
        log "CoovaChilli ${CHILLI_VERSION} already installed"
    elif [[ "$PACKAGED" == "1" ]]; then
        die "CoovaChilli ${CHILLI_VERSION} is missing. Install it with: sudo apt install coova-chilli"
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
    # Sites reachable before login (Settings > Walled garden), kept across re-runs
    install -m 0755 "${SCRIPT_DIR}/chilli/ht-hotspot-walled-garden" /usr/local/sbin/ht-hotspot-walled-garden
    /usr/local/sbin/ht-hotspot-walled-garden render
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

    # Hotspot DNS (dnsmasq on tun0): forwards to the chosen servers and logs
    # queries for Sessions > Site visits
    command -v dnsmasq >/dev/null 2>&1 || apt_install dnsmasq-base
    DNS_USER="$(id -un dnsmasq 2>/dev/null || echo nobody)"
    install -d -m 0750 -o root -g adm /var/log/ht-hotspot-ce
    render "${SCRIPT_DIR}/dns/dnsmasq.conf" "${STATE_DIR}/dnsmasq.conf" 0644
    render "${SCRIPT_DIR}/dns/ht-hotspot-dns.service" /etc/systemd/system/ht-hotspot-dns.service 0644
    install -m 0644 "${SCRIPT_DIR}/dns/ht-hotspot-dns.logrotate" /etc/logrotate.d/ht-hotspot-dns
    render "${SCRIPT_DIR}/dns/ht-hotspot-site-visits" /usr/local/sbin/ht-hotspot-site-visits 0755
    # Settings > Blocked sites, kept across re-runs (/etc/ht-hotspot-ce/blocked-sites.list)
    render "${SCRIPT_DIR}/dns/ht-hotspot-blocklist" /usr/local/sbin/ht-hotspot-blocklist 0755
    /usr/local/sbin/ht-hotspot-blocklist render
    render "${SCRIPT_DIR}/chilli/ht-hotspot-nat.service" /etc/systemd/system/ht-hotspot-nat.service 0644

    # LAN interface: up, no addresses (CoovaChilli serves DHCP and owns the gateway IP)
    if [[ -n "$CONTAINER" ]]; then
        # Containers have no udev and the host owns their interfaces (Proxmox
        # rewrites them at every start), so netplan cannot and must not manage them.
        rm -f /etc/netplan/60-ht-hotspot-lan.yaml
        log "Container (${CONTAINER}): leaving ${LAN_IF} to the host's config. Keep it without an IP there (Proxmox: no ip= on that netN)."
        log "Testing with VM clients on the same host? Install tools/lab/proxmox/ht-hotspot-hook.sh on the host (see tools/lab/README.md)."
    elif [[ "$LAN_WIRELESS" == "1" ]]; then
        # Wi-Fi adapter: netplan must not claim it (its own entry type is wifis:,
        # which needs a client config); hostapd and CoovaChilli run it.
        rm -f /etc/netplan/60-ht-hotspot-lan.yaml
        if [[ "$NO_SYSTEMD" != "1" && -d /etc/netplan ]]; then
            netplan apply
        fi
        setup_access_point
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
    svc enable ht-hotspot-dns
    svc restart ht-hotspot-dns
    if [[ "$NO_SYSTEMD" == "1" ]]; then
        pkill -x dnsmasq 2>/dev/null || true
        dnsmasq --conf-file="${STATE_DIR}/dnsmasq.conf" --pid-file= --user="$DNS_USER"
    fi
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
# ... and to update the walled garden (the script validates every entry)
www-data ALL=(root) NOPASSWD: /usr/local/sbin/ht-hotspot-walled-garden
# ... and the blocked sites (the script validates every domain)
www-data ALL=(root) NOPASSWD: /usr/local/sbin/ht-hotspot-blocklist
# ... and to list, run and download backups (Admin > Backups; names are validated)
www-data ALL=(root) NOPASSWD: /usr/local/sbin/ht-hotspot-backup-admin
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
    # Settings > Backups lists, runs and downloads backups through this (sudo, see step_web)
    install -m 0755 "${SCRIPT_DIR}/ht-hotspot-backup-admin" /usr/local/sbin/ht-hotspot-backup-admin
    render "${SCRIPT_DIR}/cron/ht-hotspot-ce" /etc/cron.d/ht-hotspot-ce 0644
    # A first backup now, so the dashboard has one to show (and a broken backup shows up at once)
    /usr/local/sbin/ht-hotspot-backup || warn "The first backup failed; see the dashboard's System health panel"
}

summary_clients() {
    if [[ "$LAN_WIRELESS" == "1" && "$AP_ENABLED" == "1" ]]; then
        echo "  3. On a phone, join the Wi-Fi \"${AP_SSID}\" (broadcast by ${LAN_IF}); the login page opens."
        echo "     Access point log: sudo journalctl -u ht-hotspot-ap -f"
    elif [[ "$LAN_WIRELESS" == "1" ]]; then
        echo "  3. Start your own access point on ${LAN_IF} (--no-ap), join it from a phone and"
        echo "     you should be redirected to the login page."
    else
        echo "  3. Connect an access point (bridge/AP mode, its DHCP OFF) to ${LAN_IF:-the LAN interface},"
        echo "     join its Wi-Fi from a phone and you should be redirected to the login page."
    fi
}

summary() {
    cat <<EOF

$(printf '\033[1;32m')HT Hotspot CE lab setup complete.$(printf '\033[0m')

Next steps
  1. Create the first admin account and confirm settings:
       sudo -u www-data php ${APP_DIR}/bin/console grase:first-run
  2. Admin interface:  http://<this machine's WAN address>/grase/   (or http://${LAN_IP}/grase/ from a hotspot client)
$(summary_clients)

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
