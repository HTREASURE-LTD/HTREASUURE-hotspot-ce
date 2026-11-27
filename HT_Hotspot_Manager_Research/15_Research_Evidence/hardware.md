# Hotspot NAS / Gateway Vendor Capability Research

Accessed: 2026-11-26. Scope: vendor-independent hotspot platform (RADIUS-centric, external portal).

## Method and limits of this research (read first)

- Direct page fetching was **blocked** in this research session: `help.mikrotik.com` and `mikrotik.com` failed DNS under the session network allowlist, so per instructions no further direct fetches were attempted. All evidence below comes from **web-search result excerpts** of the cited pages. The page bodies were not read end to end.
- Classification used:
  - **Verified**: the claim appears in an excerpt from the vendor's own official documentation, changelog or release notes at the cited URL.
  - **Partial**: official source, but the excerpt is incomplete, dated, or the exact version or limit is not stated.
  - **Unverified / Requires testing**: third-party, forum, vendor-marketing (e.g. Purple, IronWiFi), or not found. **Must be lab-tested before it is relied on.**
- Before any production decision, re-read the cited official pages directly (allow `manual.mikrotik.com`, `help.mikrotik.com`, `download.mikrotik.com`, `help.ui.com`, `support.omadanetworks.com`, `docs.netgate.com`, `docs.opnsense.org`, `openwrt.org`, `github.com` in network settings) and do bench tests with `radclient` for CoA/DM.
- Note: MikroTik moved docs. The old help.mikrotik.com Confluence wiki is frozen; the current manual is `manual.mikrotik.com` (versioned, e.g. `/docs/7.25/...`).

---

## 1. MikroTik RouterOS v7

**Current versions (as of 2026-11-26):** stable **7.25.1** (released ~2–3 Nov 2026), long-term **7.24.6** (MikroTik long-term RSS, 2 Nov 2026). A 7.24.7 long-term / 7.25.2 build appears only on a third-party mirror. *Partial: confirm at mikrotik.com/download.*

| Capability | Status | Detail | Min version | Class |
|---|---|---|---|---|
| External portal | Yes | Hotspot HTML files (`login.html`, `redirect.html`, etc.) are editable and re-uploadable; `html-directory` / `html-directory-override` per server profile. Pattern for external portal: `login.html` redirects (meta-refresh/JS) to external URL carrying `$(link-login-only)`, `$(mac)`, `$(ip)`, `$(link-orig)`, etc.; portal then POSTs username/password back to the router's `link-login-only`. Use `login-by=http-pap` (or https) when the external page sends a cleartext password; `http-chap` requires the page to do the MD5 challenge with `$(chap-id)`/`$(chap-challenge)`. | v6+ | Verified (files, html-directory, login-by); redirect pattern Partial |
| login-by modes | Yes | `mac`, `cookie`, `http-chap`, `http-pap`, `https`, `trial`, `mac-cookie`. Default `cookie,http-chap`. `https` needs `ssl-certificate` valid for the profile `dns-name`. Cookie auto-login only if source MAC and random ID match. | v6+ | Verified |
| RADIUS auth | Yes | PAP / CHAP (via http-chap) / MAC (login-by=mac, MAC sent as username; `mac-auth-mode` configurable). `/ip hotspot profile set use-radius=yes`. | v6+ | Verified |
| Accounting / interim | Yes | Start/Stop + Interim. `Acct-Interim-Interval` from RADIUS honoured for Hotspot **only if** `radius-interim-update=received` in hotspot server profile. | v6+ | Verified |
| CoA / Disconnect (RFC 5176) | Yes (with caveats) | `/radius incoming set accept=yes`, default port **3799**, off by default; must allow UDP 3799 in firewall input. Older MikroTik statement: CoA may change Mikrotik-Group, Mikrotik-Recv-Limit, Mikrotik-Xmit-Limit (and historically rate-limit). Whether CoA changing `Mikrotik-Rate-Limit` applies live to hotspot sessions in v7 is **not confirmed**. PPP CoA reports conflict. | v6+ | Verified (accept/port); attribute scope Requires testing |
| Bandwidth VSAs | Yes | `Mikrotik-Rate-Limit` (14988/8, string `rx/tx [rx-burst/tx-burst rx-thr/tx-thr rx-time/tx-time prio rx-min/tx-min]`, from client's perspective rx=upload). WISPr-Bandwidth-Max-Up/Down also accepted (lowest precedence). | v6+ | Verified (attribute id); string format Partial |
| Data quota | Yes | `Mikrotik-Recv-Limit` (1), `Mikrotik-Xmit-Limit` (2), `Mikrotik-Recv-Limit-Gigawords` (14), `Mikrotik-Xmit-Limit-Gigawords` (15), `Mikrotik-Total-Limit` (17), `Mikrotik-Total-Limit-Gigawords` (18). Enforced on the router (session logged out when limit reached). Use Gigawords for >4 GiB. | v6+ | Verified (UserMgr attribute table); Total-Limit from older dictionary = Partial |
| Session-Timeout / Idle-Timeout | Yes | Std attrs 27 / 28 override profile. One forum report says Idle-Timeout not applied in some version. | v6+ | Verified; Idle-Timeout Requires testing |
| Walled garden | Yes | `/ip hotspot walled-garden` (HTTP, host/path match via embedded proxy) and `walled-garden ip` (L3). | v6+ | Verified |
| Management API | Yes | Binary API (8728/8729) + **REST API** (JSON wrapper over console, via `www`/`www-ssl`). REST added **7.1beta4 (2021-02-03)**; REST over plain `www` since **7.9**. | 7.1 | Verified |
| Controller requirement | No | Standalone; optional MikroTik "Dude"/WinBox/cloud. | – | Verified |
| RadSec | Yes | RADIUS client `protocol=radsec`, forces TCP **2083** and shared secret `"radsec"`, client cert required. First version: third-party says **7.0**; no official changelog line found. 7.15 added Message-Authenticator enforcement that broke some RadSec setups (workaround `require-message-auth=no`); 7.20beta7 fixed proper certificate verification; 7.22 fixed RadSec SSL CPU issue. **Recommend >= 7.22**. | 7.x (exact Unverified) | Partial |
| WireGuard | Yes | Native interface. Community/news say introduced 7.1beta2; GA in 7.1 (Dec 2021). | 7.1 | Partial |
| Licence (hardware) | – | Level 4 = 200 active hotspot users ($45), Level 5 = 500 ($95), Level 6 = unlimited ($250). Level 3 = 1 hotspot user (not for sale separately). All MikroTik hardware ships with a pre-installed licence (level depends on model: typically L4 for SOHO hAP/hEX, L5/L6 for CCR/RB1100 – check model spec). No upgrade path; licence bound to device. | – | Verified (table); per-model level Partial |
| Licence (CHR) | – | Free (1 Mbit/s per interface), P1 1 Gbit/s $45, P10 10 Gbit/s $95, P-Unlimited $250; 60-day free trial of paid levels. All features unlocked incl. Hotspot – CHR limits are throughput, not hotspot users. | – | Verified |

**Warranty (official):** MikroTik's own page (mikrotik.com/warranty, mikrotik.com/rma) only states: buy from distributor -> claim through the seller; buy direct -> RMA via distributor account, rma@mikrotik.com. The commonly quoted 12-month term is from resellers; exclusions (physical modification, lightning, non-MikroTik firmware) are third-party statements. *Partial/Unverified.* Running RouterOS scripts, REST/API config, custom hotspot HTML, or containers is normal configuration and nothing found suggests it affects warranty; only replacing factory firmware with non-RouterOS software / hardware modification is cited as voiding (third-party). Resellers commonly require a Netinstall of current RouterOS before accepting an RMA.

**Gotchas:** (a) Hotspot uses its own HTTP server: HTTPS login requires a valid cert on `dns-name`; (b) MAC randomisation breaks `mac`/`mac-cookie` re-login; (c) Interim only if `radius-interim-update=received`; (d) RouterOS 7.15+ Message-Authenticator strictness (BlastRADIUS mitigation) can cause timeouts if server doesn't send it; (e) Licence L3 devices (some wAP/cAP CPE) allow only 1 hotspot user.

---

## 2. OpenWrt (25.12 current)

**Release status:** OpenWrt **25.12.0** released 5 Mar 2026; latest service release found **25.12.5** (1 Jul 2026, security fixes). **24.10 EOL: no security updates after Sept 2026.** Target 25.12.x for new deployments. *Verified (openwrt.org release notes).*

### 2a. uspot (recommended OpenWrt option)
- ucode-based, "CoovaChilli-compatible" captive portal using uhttpd, dnsmasq, firewall4; requires OpenWrt >= 23.05. Maintainer f00b4r0 (repo github.com/f00b4r0/uspot), packaged in openwrt/packages `net/uspot` (source date 2025-11-20). Binaries: `uspot`, `radius-client`, `uspot-das`.
- **Auth modes:** click-to-continue, credentials (RADIUS), UAM (external portal, CoovaChilli-style UAM redirect), RADIUS MAC auth. Verified (README).
- **Accounting:** Start/Stop/Interim with Session-Time, input/output octets, packets **and gigawords**, optional swap octets; interim interval configurable or from RADIUS. Interim updates + traffic quotas merged via OpenWISP GSoC 2025. Older README text said "only Session-Time" — **verify against the installed version**.
- **CoA/DAE:** `uspot-das` supports part of RFC 5176 over plain UDP: Disconnect, and CoA changing Session-Timeout, Idle-Timeout, Acct-Interim-Interval. Needs firewall rule to the DAE port. (Bandwidth change via CoA not listed.)
- **Bandwidth:** static config or `WISPr-Bandwidth-Max-Up/Down` (or ChilliSpot-Bandwidth-Max-*), used with `ratelimit` package.
- **Quota:** traffic quotas (ChilliSpot-Max-*-Octets style) per GSoC work — Requires testing.
- **RadSec:** listed as GSoC 2025 work item; status Unverified.
- **Gotchas:** no state persistence (restart = all clients logged out); **uspot was dropped from the 24.10 binary package archive in Feb 2026 due to a BPF toolchain build failure** — use 25.12, or build from SDK. Licence GPL-2.0 (Unverified). Used by OpenWISP and the TIP uCentral stack.

### 2b. openNDS
- Current docs describe **v10** (nftables-only); highest packaged version seen 10.3.1 (Debian). Licence GPL (Debian manpage). Partial.
- External portal via **FAS** (Forwarding Authentication Service) levels 0–3 (level 1 = plain query, level 2 = hashed/AES-encrypted query string e.g. `fas-aes.php`, level 3 = AES over HTTPS remote FAS); auth via `ndsctl auth` / BinAuth script. Per-client rate/quota/session values can be passed back on `ndsctl auth` (upload/download rate, quota). Partial.
- **RADIUS: no native RADIUS client.** RADIUS needs a custom FAS/BinAuth script (e.g. calling `radclient`), with self-built accounting. No CoA. Classification: Unverified/Requires build.
- Fit: simple splash / FAS-based paid wifi; not a RADIUS NAS.

### 2c. CoovaChilli on OpenWrt
- `coova-chilli` package actively maintained in openwrt/packages (updated to 1.7 in Aug 2025, 1.8 in Jan 2026). Full RADIUS NAS: UAM external portal, PAP/CHAP/MAC auth, Start/Stop/Interim, CoA/Disconnect on port 3799 (`coaport`), ChilliSpot-Max-*-Octets / WISPr bandwidth attrs. Verified (package) / feature list Partial (from upstream knowledge; re-check on coova.github.io).
- Gotcha: historically depended on iptables / kmod-ipt-coova; check firewall4/nftables compatibility on 25.12 — **Requires testing**.

### 2d. nodogsplash
- Last OpenWrt package page found is for 21.02 (v5.0.0). Superseded in practice by openNDS (fork). No RADIUS. Treat as legacy. Unverified current feed status.

---

## 3. Ubiquiti UniFi (Network Application)

- **Hotspot portal auth types:** built-in (password, vouchers, payment), **RADIUS (advanced)** "preconfigure guest authentication via a RADIUS server", and **External Portal Server (advanced)**. Configured under Insights/Hotspot (path varies by version: newer "Hotspot Manager"). Verified (help.ui.com 115000166827).
- **External portal + API authorise:** official **External Hotspot API for Authorization Clients**: after portal auth, POST `/v1/sites/{siteId}/clients/{clientId}/actions` with `{"action":"AUTHORIZE_GUEST_ACCESS", ...}` and optional time limit (minutes), data limit (MB), up/down rate (Kbps); API key generated under Network > Control Plane > Integrations; official API keys from **Network 9.1.105** (EA Mar 2025). Legacy (unofficial but widely used) `POST /api/s/<site>/cmd/stamgr {"cmd":"authorize-guest","mac":..,"minutes":..,"up":..,"down":..,"bytes"/"megabytes":..,"ap_mac":..}` with cookie login. Verified (new API); legacy = Unverified (community).
- **Controller requirement:** Yes — UniFi Network Application (UniFi OS console, self-hosted, or cloud) must be reachable by the portal; APs alone can't authorise.
- **RADIUS accounting:** RADIUS profiles support accounting + interim interval (Ubiquiti recommends ~300 s). Verified (help.ui.com 360015268353).
- **CoA:** Ubiquiti doc states CoA needs port 3799 open and RADIUS accounting configured. Field reports: Disconnect-ACK returned but client stayed connected on some versions. **Requires testing** per firmware.
- **Bandwidth/quota:** via hotspot package / API fields (rate Kbps, data MB). RADIUS-returned bandwidth VSAs for hotspot: **not documented** — Unverified.
- **RadSec:** RADIUS profiles support RadSec since **Network 8.4** (per search excerpt; Partial).
- **WireGuard:** UniFi gateways support WireGuard VPN server/client (not researched in depth — Unverified).
- **Licence:** no licence fees; hardware + optional console.

---

## 4. TP-Link Omada

- **Controller:** Omada Software Controller latest **6.3.0.111** (release note Oct 2026); 6.3.0 merges Pro and Standard controllers; devices on legacy firmware lose support from 6.4. Hardware controllers (OC200/OC300) and cloud options exist. Free software controller. Verified.
- **Portal auth types (7):** No Auth, Simple Password, Hotspot (vouchers etc.), **RADIUS Server**, External LDAP, **External Portal Server**, Google. Verified (doc 111643).
- **RADIUS portal:** PAP and CHAP (CHAP since controller **5.12**; built-in RADIUS server since 5.12). No RADIUS VLAN assignment via portal. Enabling Message-Authenticator requirement may break PAP/CHAP. Verified.
- **External Portal API (controller v6.2.10+):** EAP/gateway intercepts -> redirects to controller -> portal with query params (clientMac, apMac, ssidName, radioId, site, redirectUrl, t). Portal logs in with a **Hotspot Operator** account to `/{omadacId}/api/v2/hotspot/login`, gets CSRF token, then POST `/{omadacId}/api/v2/hotspot/extPortal/auth` with `clientMac, apMac, ssidName, radioId, site, time (expiry, microseconds/ms), authType=4`, optional traffic/rate limits. 6.2.10 removed legacy params vs 5.x; separate docs for 2.5.4, 2.6–3.2.17, 4.x/5.x. Verified (doc 132060).
- **Accounting:** RADIUS accounting documented for 802.1X; portal-RADIUS accounting setting not confirmed. Partial.
- **CoA/DM:** Official: "TP-Link devices act as RADIUS Dynamic Authorization Server" — **only for EAP PPSK, EAP MAC-based auth, WPA-Enterprise and 802.1X**. Community: controller accepts DM for RADIUS Portal when "Disconnect Request" switch is on. Gateways: not documented. Partial / Requires testing.
- **RadSec / WireGuard (gateways):** not researched/confirmed — Unverified.

---

## 5. pfSense (CE / Plus)

- Captive portal with RADIUS auth (PAP/CHAP/MSCHAP), MAC auth, vouchers; RADIUS accounting Start/Stop or interim (historically fixed ~60 s cadence). Per-user Session-Timeout, WISPr-Bandwidth-Max-Up/Down, pfSense-specific `pfSense-Max-Total-Octets` style quota attributes. Verified (docs.netgate.com radius/captive portal) / quota attrs Partial.
- **CoA/Disconnect: NOT supported.** Open Redmine features #13625 (CoA for captive portal), #2573 (POD), #13844 (quota logoff). Quota with interim accounting not enforced until logout; >= 4096 MB quota issue #13843. Verified (redmine, as status of open issues).
- **Editions:** Netgate announced merging CE and Plus into one release from **26.10**; CE 2.9 -> 26.10 is the last free upgrade; home-lab licence free; commercial pricing "contact sales". Partial (secondary source: cybernews) — re-verify on netgate.com.
- Gotchas: captive portal timeout must be < DHCP lease; WISPr bandwidth + accounting byte-count bugs.

## 6. OPNsense

- Captive portal built in (zones, vouchers, local/LDAP/RADIUS auth); RADIUS authentication + accounting configured as an Access > Servers RADIUS entry ("Authentication for Captive portal + accounting"). Option "always send accounting requests". Session limits returned by RADIUS after login. FreeRADIUS plugin (os-freeradius) for local server. Verified (docs.opnsense.org).
- CoA/Disconnect: no evidence of support — Unverified (assume No).
- Bandwidth: built-in traffic shaper; RADIUS bandwidth attrs not documented — Unverified.

## 7. Others (brief)

- **Cambium cnPilot / cnMaestro:** External Hotspot portal mode, Access Policy RADIUS, portal must POST to AP (or "External Portal Post Through cnMaestro"); CoA/Dynamic Authorization on UDP 3799 requires Guest Access on WLAN; cnMaestro can proxy CoA to AP. Cambium RADIUS dictionary provides bandwidth VSAs. Verified-ish (Cambium community/official PDFs) – Partial. Common in African WISPs.
- **Ruckus Unleashed / ZoneDirector / RUCKUS One:** Hotspot (WISPr) WLAN with external logon URL + RADIUS auth/accounting; Unleashed works like ZoneDirector. RUCKUS One: third-party WISPr portal with RADIUS. Partial.
- **Aruba Instant On:** external captive portal supported but **no RADIUS authentication/accounting for guest portal** (per Purple, vendor) — no paid-WiFi model possible. Unverified; HPE docs not found.

---

## 8. Captive portal detection, RFC 8908/8910, MAC randomisation

- **RFC 8910** (Sept 2020, Standards Track): DHCPv4 option **114**, DHCPv6 option 103, RA option 37 carry the Captive Portal API URI (replaces RFC 7710 code 160). **RFC 8908**: JSON API (`captive`, `user-portal-url`, `seconds-remaining`, `bytes-remaining`, `venue-info-url`), `application/captive+json`, must be HTTPS.
- **Apple:** iOS 14 / macOS 11+ read DHCP/RA captive options and process status automatically (Apple "How to modernize your captive network"). Developer forum: option 114 sometimes ignored on first join. Verified (Apple dev news).
- **Android 11+:** supports DHCP option 114 + Captive Portal API (subset); RA option not initially; venue-info-url supported. Custom-Tabs captive login requires RFC 8908 API. Verified (developer.android.com).
- **NAS support of option 114:** MikroTik (any DHCP option can be added via `/ip dhcp-server option` code 114 — generic capability, Partial); OpenWrt dnsmasq `dhcp_option 114,...` (generic, Partial); uspot/CoovaChilli/openNDS have no documented RFC 8908 API server — the API endpoint must be provided by the platform. UniFi/Omada: no documented support (Unverified).
- **Detection URLs:** Apple `http://captive.apple.com/hotspot-detect.html` (expects "Success"); Android `http://connectivitycheck.gstatic.com/generate_204` (+ `www.google.com/gen_204`, `clients3.google.com/generate_204`) expects 204; Windows 10+ `http://www.msftconnecttest.com/connecttest.txt` ("Microsoft Connect Test"), legacy `msftncsi.com/ncsi.txt`; Firefox `detectportal.firefox.com`. **Never** put these in the walled garden (device thinks it's online, no CNA pops); also don't block them outright (Android shows "Connected, no internet").
- **MAC randomisation:**
  - Android 10/11: persistent per-network randomised MAC by default (stable per SSID until factory reset). Android 12+: non-persistent (re-randomising) possible on some open networks / suggestion apps (config overlay; periodically re-randomised e.g. after 24 h at new connection, or DHCP lease expired + 4 h disconnected — AOSP text varies by version). Verified (source.android.com) / exact rules Partial.
  - iOS 14+: private address per SSID; **iOS 18 / macOS 15: "Rotating" mode, rotates every ~2 weeks, default for open/captive/WPA/OWE networks**; "Fixed" default for WPA2/WPA3. Verified (support.apple.com 102509).
  - **Impact:** MAC-based auto-reconnect (MikroTik `mac`/`mac-cookie`, UniFi/Omada authorised-MAC lists, RADIUS MAC-auth) will treat returning iOS 18 / some Android 12+ devices as new after rotation. Mitigation: voucher/username re-login, cookie-based login, account-based sessions, short lease + RADIUS-driven session state, and WPA2/3-secured SSIDs (Fixed MAC) or Passpoint for subscribers.

---

## 9. Evidence table

| # | Claim | URL | Pub date | Accessed | Reliability | Classification |
|---|---|---|---|---|---|---|
| 1 | RouterOS docs moved to manual.mikrotik.com; RADIUS supports UDP or RadSec, RadSec forces port 2083 + secret "radsec" | https://manual.mikrotik.com/docs/7.25/authentication-authorization-accounting/radius | 2026 (7.25 docs) | 2026-11-26 | High (official) | Verified |
| 2 | RadSec first added in v7.0 | https://mikrotikdocs.fyi/radius/ | n/a | 2026-11-26 | Low (3rd party) | Unverified |
| 3 | 7.15 Message-Authenticator change broke RadSec for some; downgrade 7.14.3 fixed | https://forum.mikrotik.com/t/radsec-issues-after-7-15-upgrade/176401 | 2024 | 2026-11-26 | Medium (forum) | Unverified |
| 4 | 7.20beta7 RadSec certificate verification fix | https://download.mikrotik.com/routeros/7.20beta7/CHANGELOG | 2025 | 2026-11-26 | High | Verified |
| 5 | 7.22 RadSec SSL CPU fix | https://download.mikrotik.com/routeros/7.22/CHANGELOG | 2026-03-09 | 2026-11-26 | High | Verified |
| 6 | `/radius incoming` accept default no, port 3799 | https://wiki.mikrotik.com/RADIUS_Client | legacy | 2026-11-26 | High (official, legacy) | Verified |
| 7 | CoA can change Mikrotik-Group/Recv-Limit/Xmit-Limit | https://forum.mikrotik.com/t/radius-coa-support/17400 | ~2010 | 2026-11-26 | Medium | Requires testing |
| 8 | Mikrotik-Rate-Limit = 14988/8; Recv/Xmit-Limit-Gigawords = 14/15 | https://manual.mikrotik.com/docs/authentication-authorization-accounting/user-manager | 2026 | 2026-11-26 | High | Verified |
| 9 | Mikrotik-Total-Limit 17 / -Gigawords 18 | https://forum.mikrotik.com/t/radius-limit-attributes/41051 | ~2010 | 2026-11-26 | Medium | Partial |
| 10 | Acct-Interim-Interval honoured for HotSpot only if radius-interim-update=received | https://manual.mikrotik.com/docs/7.25/authentication-authorization-accounting/radius | 2026 | 2026-11-26 | High | Verified |
| 11 | Hotspot login-by default cookie,http-chap; https needs ssl-certificate; html-directory-override; login.html/redirect.html | https://manual.mikrotik.com/docs/7.25/authentication-authorization-accounting/hotspot-captive-portal/ | 2026 | 2026-11-26 | High | Verified |
| 12 | Walled garden uses embedded proxy for HTTP | same as 11 | 2026 | 2026-11-26 | High | Verified |
| 13 | REST API added 7.1beta4 (2021-02-03) | https://forum.mikrotik.com/t/v7-1beta4-development-is-released/146644 | 2021-02-03 | 2026-11-26 | High (official announce) | Verified |
| 14 | REST via www service since 7.9 | https://manual.mikrotik.com/docs/7.25/developer-guides/rest-api | 2026 | 2026-11-26 | High | Verified |
| 15 | WireGuard introduced 7.1beta2 | https://habr.com/ru/post/516108 | 2020 | 2026-11-26 | Low-Med | Partial |
| 16 | Licence L4=200/L5=500/L6=unlimited hotspot users; $45/$95/$250; no upgrades; preinstalled on HW | https://manual.mikrotik.com/docs/getting-started/routeros-licensing/mikrotik-hardware/ | 2026 | 2026-11-26 | High | Verified |
| 17 | CHR Free 1Mbit, P1 1G $45, P10 10G $95, P-Unlimited $250, 60-day trial | https://manual.mikrotik.com/docs/getting-started/routeros-licensing/chr/chr-licensing/ | 2026 | 2026-11-26 | High | Verified |
| 18 | Stable 7.25.1 (Nov 2026); long-term 7.24.6 (2 Nov 2026) | https://download.mikrotik.com/routeros/latest-long-term.rss ; https://www.firmwarely.com/devices/mikrotik-routeros/ | 2026-11 | 2026-11-26 | Med-High | Partial |
| 19 | Warranty: claim via seller/distributor; RMA rma@mikrotik.com | https://mikrotik.com/warranty ; https://mikrotik.com/rma | n/a | 2026-11-26 | High (thin) | Partial |
| 20 | Warranty 12 months; void if non-MikroTik firmware/physical mod | https://warrantyvalet.com/how-to-claim-mikrotik-warranty | n/a | 2026-11-26 | Low | Unverified |
| 21 | OpenWrt 25.12.0 released 5 Mar 2026; 25.12.5 1 Jul 2026; 24.10 EOL after Sept 2026 | https://openwrt.org/releases/25.12/notes-25.12.5 | 2026-07-01 | 2026-11-26 | High | Verified |
| 22 | uspot: OpenWrt>=23.05, CoovaChilli-compatible, accounting with octets/gigawords, partial RFC5176 DAE (disconnect, Session/Idle-Timeout, Interim), WISPr bandwidth, no state persistence | https://github.com/f00b4r0/uspot/blob/next/README.md | 2025 | 2026-11-26 | High (upstream) | Verified |
| 23 | uspot interim/quotas merged; RadSec planned (GSoC 2025) | https://forum.openwrt.org/t/openwisp-gsoc-2025-improving-uspot-a-modern-captive-portal-for-openwrt/232715 | 2025 | 2026-11-26 | Medium | Partial |
| 24 | uspot removed from 24.10 package archive (BPF build failure) | https://lists.infradead.org/pipermail/openwrt-devel/2026-February/044567.html | 2026-02 | 2026-11-26 | Medium-High | Verified |
| 25 | openNDS v10 nftables-only; FAS; GPL | https://opennds.readthedocs.io/en/latest/faq.html ; https://manpages.debian.org/testing/opennds-daemon-common/ndsctl.1.en.html | 2025 | 2026-11-26 | Medium-High | Partial |
| 26 | openNDS has no native RADIUS | (absence in docs) | – | 2026-11-26 | Low | Unverified |
| 27 | coova-chilli package maintained, 1.8 (Jan 2026) | https://git.openwrt.org/feed/packages/atom/net/coova-chilli?h=master | 2026-01 | 2026-11-26 | High | Verified |
| 28 | nodogsplash last package page 21.02 v5.0.0 | https://openwrt.org/_export/xhtml/packages/pkgdata_owrt21_2/nodogsplash | 2021 | 2026-11-26 | Medium | Partial |
| 29 | UniFi hotspot auth types incl. RADIUS and External Portal Server | https://help.ui.com/hc/articles/115000166827 | n/a | 2026-11-26 | High | Verified |
| 30 | UniFi External Hotspot API AUTHORIZE_GUEST_ACCESS; API keys Network 9.1.105 | https://help.ui.com/hc/en-us/articles/31228198640023 | 2025-03 | 2026-11-26 | High | Verified |
| 31 | Legacy cmd/stamgr authorize-guest (minutes, up, down, megabytes, ap_mac) | https://gist.github.com/kishu27/65e73aa72534ff3784b845fba0639945 | n/a | 2026-11-26 | Low-Med | Unverified |
| 32 | UniFi RADIUS interim ~300 s; CoA needs 3799 + accounting | https://help.ui.com/hc/en-us/articles/360015268353 | n/a | 2026-11-26 | High | Verified |
| 33 | UniFi CoA Disconnect-ACK but client remains connected | https://mail-archive.com/packetfence-users%40lists.sourceforge.net/msg22140.html | ~2022 | 2026-11-26 | Low | Requires testing |
| 34 | UniFi RadSec since Network 8.4 | search excerpt (help.ui.com RADIUS) | 2024 | 2026-11-26 | Medium | Partial |
| 35 | Omada 7 portal auth types; PAP/CHAP; CHAP since 5.12; no RADIUS VLAN via portal | https://support.omadanetworks.com/en/document/111643/ | 2026 | 2026-11-26 | High | Verified |
| 36 | Omada External Portal API v6.2.10+: hotspot operator login, CSRF, extPortal/auth | https://support.omadanetworks.com/en/document/132060/ | 2026 | 2026-11-26 | High | Verified |
| 37 | Omada CoA/DM only for PPSK, MAC-auth, WPA-Ent, 802.1X | https://support.omadanetworks.com/en/document/13177/ | n/a | 2026-11-26 | High | Verified |
| 38 | Omada controller 6.3.0.111; Pro/Standard merged | https://static.tp-link.com/upload/software/2026/202610/20261016/Release%20Note%20for%20Omada%20Software%20Controller%20v6.3.0.111.pdf | 2026-10-16 | 2026-11-26 | High | Verified |
| 39 | pfSense CP RADIUS: Session-Timeout, WISPr bandwidth, interim | https://docs.netgate.com/pfsense/en/latest/captiveportal/captive-portal-configuration.html | n/a | 2026-11-26 | High | Verified |
| 40 | pfSense CP has no CoA/POD (open features #13625, #2573, #13844) | https://redmine.pfsense.org/issues/13625 | 2022–2026 | 2026-11-26 | High | Verified |
| 41 | pfSense CE/Plus merge at 26.10 | https://cybernews.com/security/pfsense-merges-ce-plus-editions-and-announce-changes/ | 2026 | 2026-11-26 | Medium | Partial |
| 42 | OPNsense CP RADIUS auth + accounting; always-send-accounting option | https://docs.opnsense.org/manual/captiveportal.html ; https://docs.opnsense.org/manual/how-tos/user-radius.html | n/a | 2026-11-26 | High | Verified |
| 43 | Cambium External Hotspot + RADIUS; CoA 3799 needs Guest Access | https://community.cambiumnetworks.com/t/configuring-dynamic-authorization-coa-on-cnpilot-e-series-device-for-guest-enabled-ssid/51736 | n/a | 2026-11-26 | Medium | Partial |
| 44 | Ruckus Unleashed Hotspot (WISPr) like ZoneDirector | https://support.ruckuswireless.com/articles/000014431 | n/a | 2026-11-26 | Medium | Partial |
| 45 | Aruba Instant On no RADIUS auth/acct on guest portal | https://support.purple.ai/hc/en-gb/articles/7580771060381 | n/a | 2026-11-26 | Low (vendor) | Unverified |
| 46 | RFC 8910 options 114 / 103 / RA 37 | https://www.rfc-editor.org/rfc/rfc8910.html | 2020-09 | 2026-11-26 | High | Verified |
| 47 | Apple iOS14 reads captive DHCP/RA options | https://developer.apple.com/news/?id=q78sq5rv | 2020 | 2026-11-26 | High | Verified |
| 48 | Android 11 captive portal API + option 114 | https://developer.android.com/about/versions/11/features/captive-portal | 2020 | 2026-11-26 | High | Verified |
| 49 | Detection URLs Apple/Android/Windows | https://firefox-source-docs.mozilla.org/networking/captive_portals.html ; https://isc.sans.edu/diary/33172 | 2026-07 | 2026-11-26 | Medium | Partial |
| 50 | Android MAC randomisation persistent (10/11), non-persistent cases (12+) | https://source.android.com/docs/core/connect/wifi-mac-randomization-behavior | n/a | 2026-11-26 | High | Verified |
| 51 | iOS 18 rotating private address ~2 weeks, default on open/captive networks | https://support.apple.com/en-nz/102509 | 2024 | 2026-11-26 | High | Verified |
