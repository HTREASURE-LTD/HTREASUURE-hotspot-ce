#!/bin/bash
# HT Hotspot CE: Proxmox VE hookscript for a hotspot container (CT).
#
# Runs on the Proxmox HOST, not in the container. After the CT starts it turns
# off TX checksum offload on the host side of the CT's network interfaces
# (veth<CTID>i0, veth<CTID>i1, ...).
#
# Why: clients that are VMs on the same Proxmox host (or other containers)
# send packets whose TCP/UDP checksums are left for the receiver to fill in.
# CoovaChilli reads the hotspot LAN raw and copies packets as they are, so
# those packets reach the gateway with unfinished checksums and are dropped:
# the client gets an IP but is never sent to the login page. With TX
# checksumming off on the veth, the host completes every checksum first.
# Phones on Wi-Fi through a physical access point are not affected; this
# makes VM clients (handy for testing) work too.
#
# Install (on the Proxmox host, as root; 100 = your CT ID):
#   mkdir -p /var/lib/vz/snippets
#   cp ht-hotspot-hook.sh /var/lib/vz/snippets/ && chmod 755 /var/lib/vz/snippets/ht-hotspot-hook.sh
#   pct set 100 --hookscript local:snippets/ht-hotspot-hook.sh
# It applies from the next start of the CT (or run it once now:
#   /var/lib/vz/snippets/ht-hotspot-hook.sh 100 post-start).
#
# Optional: HT_HOTSPOT_VETH_IFACES="1" limits it to net1 (veth<CTID>i1);
# by default every interface of the CT is changed, which only costs a little CPU.

vmid="${1:-}"
phase="${2:-}"

[[ "$phase" == "post-start" ]] || exit 0
[[ "$vmid" =~ ^[0-9]+$ ]] || { echo "ht-hotspot-hook: bad CT id '$vmid'" >&2; exit 0; }
command -v ethtool >/dev/null || { echo "ht-hotspot-hook: ethtool is not installed on the host (apt install ethtool)" >&2; exit 0; }

shopt -s nullglob
changed=0
for path in /sys/class/net/veth"${vmid}"i*; do
    iface="${path##*/}"
    index="${iface#veth"${vmid}"i}"
    if [[ -n "${HT_HOTSPOT_VETH_IFACES:-}" && " ${HT_HOTSPOT_VETH_IFACES} " != *" ${index} "* ]]; then
        continue
    fi
    if ethtool -K "$iface" tx off >/dev/null 2>&1; then
        echo "ht-hotspot-hook: CT ${vmid}: TX checksum offload off on ${iface}"
        changed=1
    else
        echo "ht-hotspot-hook: CT ${vmid}: could not change ${iface}" >&2
    fi
done
[[ "$changed" == 1 ]] || echo "ht-hotspot-hook: CT ${vmid}: no veth${vmid}i* interfaces found" >&2

# A hookscript must never stop the CT from starting
exit 0
