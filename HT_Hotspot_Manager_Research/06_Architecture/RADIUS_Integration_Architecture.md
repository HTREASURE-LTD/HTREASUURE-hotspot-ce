# HT Hotspot Manager — RADIUS Integration Architecture

**Status:** Proposed. **Date:** 2026-11-26. **Server:** FreeRADIUS 3.2.x (latest patch). The 3.2.11 release tagged 2026-11-26 notes "many security fixes"; HT should track every 3.2 patch release. FreeRADIUS v4 is unreleased and will be re-evaluated in Phase 4.

Vendor capability facts below come from `15_Research_Evidence/hardware.md` and must be confirmed in the HT lab.

## 1. Topology

```
                    ┌──────────────── HT Cloud ────────────────┐
                    │  App (API, admin, portal)  Policy compiler │
                    │  FreeRADIUS (cloud) ◄─ PostgreSQL ─► Reconciler
                    └──────▲────────────────────▲───────────────┘
                RadSec/TLS │ (TCP 2083)          │ WireGuard (mgmt, sync)
                           │                     │
   ┌───── Site (Model C hybrid) ───────────────────────────────────┐
   │  HT Edge: FreeRADIUS (local) + PostgreSQL + portal cache       │
   │        ▲ RADIUS UDP 1812/1813 (LAN only)   ▼ CoA/DM UDP 3799   │
   │  Gateway: MikroTik RouterOS / OpenWrt uspot / Omada / UniFi    │
   └────────────────────────────────────────────────────────────────┘
```

- **Model A (on-prem):** the gateway talks RADIUS to the HT edge on the LAN only.
- **Model B (cloud):** the gateway talks to HT cloud FreeRADIUS over **RadSec** (RouterOS: the research found support with fixes in 7.x, so HT targets **7.22+**). Where RadSec is unavailable, classic RADIUS goes over a **WireGuard** tunnel. **Plain UDP RADIUS is never exposed to the internet.**
- **Model C (hybrid):** the gateway talks to the edge. The edge FreeRADIUS answers from the local DB, and proxying to the cloud is only for features that require it (roaming across sites).

## 2. Authentication flow (external portal, MikroTik example)

1. The client joins the SSID. The gateway's hotspot intercepts HTTP and redirects to `login.html`, which HT's `.rsc` replaces with an auto-redirect to the **HT portal** (`https://portal.<tenant-domain>/s/<site>`), passing `link-login-only`, `mac`, `ip`, `link-orig` and the NAS identifier.
2. The portal (served over valid TLS, never by intercepting HTTPS) shows the voucher, login, OTP or paid options.
3. On success, the portal POSTs the credentials back to the gateway's `link-login-only` URL using **http-pap over the HTTPS login page** (`login-by=https,http-pap` with a valid certificate on the router), or a CHAP response computed client-side.
4. The gateway sends an `Access-Request` to FreeRADIUS. FreeRADIUS runs `sql` authorize → `pap`/`chap` → the **HT policy** (unlang + `sqlcounter`) → `Access-Accept` carrying vendor attributes.
5. Accounting `Start` / `Interim-Update` / `Stop` go to `radacct`. The interval is set via `Acct-Interim-Interval` (MikroTik honours it only with `radius-interim-update=received`).

## 3. Vendor-neutral policy → vendor attributes (policy compiler)

| HT policy field | MikroTik RouterOS v7 | OpenWrt uspot | Omada (RADIUS portal) | UniFi | pfSense |
|---|---|---|---|---|---|
| Session time limit | `Session-Timeout` | `Session-Timeout` | `Session-Timeout` | `Session-Timeout` | `Session-Timeout` |
| Idle timeout | `Idle-Timeout` | `Idle-Timeout` | test | test | `Idle-Timeout` |
| Rate limit up/down | `Mikrotik-Rate-Limit = "rx/tx"` (e.g. `2M/5M`, burst optional) | `WISPr-Bandwidth-Max-Up/Down` | WISPr attrs (test) | undocumented, use controller | `pfSense-Bandwidth-Max-Up/Down` |
| Data quota | `Mikrotik-Total-Limit` + `Mikrotik-Total-Limit-Gigawords` (or Recv/Xmit) | uspot octet limits / accounting + DM | **not enforceable in-session** (no hotspot CoA). Enforce at next auth. | enforce via controller API | enforced only at logout (research) |
| Interim interval | `Acct-Interim-Interval` | same | same | same | same |
| Simultaneous devices | `Simultaneous-Use` (checked by FreeRADIUS against `radacct`) | same | same | same | same |
| Walled garden | `.rsc` `ip hotspot walled-garden` | uspot config | controller | controller | captive portal allowed hosts |

The compiler writes one `radgroupreply` set per (product × vendor family) and assigns users via `radusergroup`. Gateway capability flags (`gateway.capabilities`) determine which fields are honoured and drive the UI's warnings ("data quota is enforced at the next login only on this device").

## 4. Remaining-quota calculation

- `Session-Timeout` is computed at authorisation time as `min(product time remaining, validity remaining)`, using `sqlcounter` over `radacct` or the faster `ht.usage_counter`.
- The data quota sends remaining bytes in `Total-Limit` (+ Gigawords for values over 4 GiB).
- **Mid-session enforcement:**
  - When the gateway enforces the limit itself (MikroTik, uspot), no further action is needed.
  - Otherwise the reconciler watches interim updates and sends a **Disconnect-Request** (RFC 5176) when a limit is exceeded, if the vendor supports DM. If the vendor has no DM, the session ends at its next re-auth or `Session-Timeout`.

## 5. CoA / Disconnect

- The HT "kick user", plan change and quota exhaustion features send DM/CoA from the edge (or cloud through the WireGuard tunnel) to the gateway on UDP 3799.
- MikroTik: enable `/radius incoming set accept=yes`. The `.rsc` restricts the source address to the HT edge or tunnel address via firewall.
- uspot supports disconnect. Its CoA only changes timeouts and the interim interval (research), so speed changes require a disconnect and re-auth.
- Omada/UniFi/pfSense/OPNsense: hotspot CoA is not supported or unreliable, so HT falls back to the controller API (where available) or waits for timeout. This is shown in the capability matrix.

## 6. Accounting reconciliation

| Problem | Handling |
|---|---|
| Duplicate accounting packets | `radacct.acctuniqueid` UNIQUE. FreeRADIUS `accounting` queries use `INSERT … ON CONFLICT DO UPDATE` (PostgreSQL dialect). |
| Out-of-order Stop before Start | Upsert creates the row from the Stop |
| Stale sessions (gateway reboot, power cut) | The reconciler closes sessions with no interim for 3 × the interval (`acctterminatecause = 'HT-Stale'`), using the last interim octets. On `Accounting-On/Off` from the NAS, all open sessions for that NAS are closed. |
| Counter wrap > 4 GiB | Always store `octets + gigawords × 2^32` |
| Clock skew | Use FreeRADIUS server time (`Event-Timestamp` is advisory only) |
| Edge offline | Edge `radacct` is authoritative for its sessions and is forwarded later (append-only) |
| Quota consumed across sites | Hard-enforced only when online. Offline limits are bounded by `offline_policy` (section 8). |

## 7. Security

- A unique, random RADIUS shared secret per NAS (32+ chars), stored encrypted (envelope encryption with a KMS or age keys) and never logged. FreeRADIUS reads them via `nas` (`read_clients`) on the edge, or through RadSec certificate identity in the cloud.
- **Blast-RADIUS (CVE-2024-3596):** require `Message-Authenticator` (`require_message_authenticator = yes`, `limit_proxy_state = yes`) with FreeRADIUS ≥ 3.2.5, where gateway firmware supports it. Prefer RadSec/WireGuard.
- `radpostauth` stores only the username and result, never passwords (`post-auth` query adjusted).
- NAS identification: the RADIUS client is matched by source IP (the tunnel IP, which is stable even behind CGNAT) plus `NAS-Identifier`. This avoids dynamic-WAN-IP problems common with Nigerian and Starlink links, because the WireGuard tunnel originates from the gateway.
- Tenant isolation: each NAS row maps to one site and org. The authorize policy rejects a user whose `access_account.org_id` does not match the NAS's org (via SQL join in unlang `%{sql:…}` or an `rlm_rest` call to a local HT policy endpoint).

## 8. Offline behaviour (edge)

- The edge FreeRADIUS authenticates locally from the replicated `radcheck`/`radusergroup`, so cloud outages do not stop logins.
- **Offline voucher validation:** vouchers are pre-replicated to the sites in their `site_scope`. For vouchers created offline by agents, the edge verifies the voucher's Ed25519 signature (issued by the org key that HT delegates to the edge) and its embedded product/expiry.
- **Limits:** `max_offline_hours` (default 72 h), after which only existing active accounts work. `max_offline_redemptions`. Multi-site vouchers become **site-locked on first use while offline**, so that a voucher cannot be spent twice across disconnected sites.
- **Payments:** online payments require connectivity to the gateway provider. Offline, only cash/agent sales are recorded, flagged `unverified` until synced.

## 9. Testing (Phase 1 acceptance)

`radclient`/`radperf` scripted suite per vendor: auth (PAP/CHAP/MAC), accounting start/interim/stop, gigaword wrap, quota cut-off latency ≤ 1 interim interval, DM success rate ≥ 99% on a LAN, CoA rate-change behaviour, 1,000 auth/min sustained on an N100 edge, and reconnect-storm recovery after simulated power loss.
