# OSS foundations and tech stack: research notes for the GRASE successor feasibility study

Access date for all sources: 2026-11-26. Classifications: **VF** = Verified fact (primary source or repository data read directly), **UC** = Unverified claim (secondary source or a search-engine summary only), **RFI** = Requires further investigation.

How the data was gathered:
- Repositories were cloned blob-less (`--filter=blob:none`) into `scratchpad/src2/`. No code was run.
- Metrics come from `git log` on the default branch:
  - last commit: `git log -1 --format=%ci`
  - commits in the last 12 months: `--since=2025-11-26`
  - contributors in the last 2 years: unique author emails `--since=2024-11-26`. This over-counts when one person uses several emails.
- **Limitation:** WebFetch could not resolve grasehotspot.org, groups.google.com, freeradius.org, lists.freeradius.org or php.net (`ENOTFOUND`). The sandbox's network allow-list blocks them. Those sources are known only through search-engine snippets, so they are classified UC or RFI.

---

## Part 1: GRASE web presence, status, forks and security

### 1.1 grasehotspot.org
- **Reachability: RFI.** The site could not be fetched from this sandbox because of DNS/allow-list blocking. This says nothing about whether the site is up publicly. Search engines still index `https://grasehotspot.org/2021/07/02/project-hiatus/` ("Project Hiatus"). Someone needs to check the site manually from an unrestricted network.
- **Support channel:** a Google Group at `groups.google.com/a/grasehotspot.org/g/grase-hotspot`. The README links to it as the mailing list (`https://grasehotspot.org/support/mailing-list`). **VF** for the README link; **UC** for the group content.

### 1.2 What maintainer Tim White has said
- **README (VF, read from the clone):** "This project is in Hiatus. Please discuss on the mailing list … if you wish to fork and continue development."
- **Last commit:** 2021-07-15 by Tim White. The repository has 1,215 commits in total; the first was 2010-05-03. **VF** (git log).
- **"Project Hiatus" blog post, 2021-07-02:** development ceased because of limited time. It points forkers to the mailing list and to a GitLab copy at gitlab.com/grase/grase-www-portal. **UC** (search snippet).
- **Google Group thread "Development Hiatus", July/Aug 2021** (https://groups.google.com/a/grasehotspot.org/g/grase-hotspot/c/QOaPnxI6bWs). Tim White reportedly said:
  - the repositories are archived on GitHub and GitLab;
  - the stable 3.8 release runs only on older Ubuntu, and the V4 beta runs on 18.04 and probably 20.04;
  - he has "no intention of shutting down the apt repos or letting the domain expire";
  - he might revisit V4 and Ubuntu 20.04+ support if time allows;
  - forkers would need to run their own apt repo with their own keys.

  **UC** (search snippets; the page could not be fetched).
- **Other threads:** "Offer to host grase hotspot" (https://groups.google.com/a/grasehotspot.org/g/grase-hotspot/c/IH4m6rJURBU) and "packages.grasehotspot.org not reachable" (…/c/QXAoZnEmn5A). Their content was not retrieved: **RFI**.
- **Ubuntu 22.04 install failure (2023 thread):** a user reported unmet dependencies, including php5. **UC**.
- **No later statement found:** no post after 2021 announces a resumption. **UC** (absence of evidence in search results).

### 1.3 Forks
- **Fork count:** cached GitHub pages show roughly 20–23 forks. **UC**.
- **Named forks found:**
  - `alexschomb/grase-www-portal`, seen through a mirror domain. Activity unknown: **RFI**.
  - A SourceForge project, `sourceforge.net/projects/hotspot`, that describes itself as a fork and update of the Debian Grase package. **UC/RFI**.
- **No active community fork was found.**
- **Related organisation repo:** `GraseHotspot/Demo-Docker` showed activity in April 2024. **UC**.

### 1.4 Security advisories
- **GRASE:** no CVE found that names GRASE. Searches only returned Java "HotSpot" false matches. **UC** (absence of evidence). The code is unmaintained, targets PHP 5/7-era Ubuntu, and gets no security fixes. **VF** (the last-commit date shows it).
- **CoovaChilli:** no CVE found in search. **RFI**: check NVD for "coova".
  - The 1.10 tag (2026-11-23) removed MatrixSSL support and fixed the "redir: only take the UAM challenge from the daemon RPC reply" issue. **VF** (git log).
- **FreeRADIUS:**
  - **3.2.11 / 3.0.29, released 2026-11-26** (doc/ChangeLog, urgency=high): "Many security fixes. All previous versions of 3.2 are deprecated, and should not be used." Specific fixes listed include:
    - DHCP relay overflow
    - EAP-FAST bounds checks
    - EAP-SIM identity-length fix
    - PEAP/SoH removed

    **VF** (repo ChangeLog).
  - **3.2.10 / 3.0.28 (June 2026):** "bug fixes for a number of overflows and memory leaks" (https://lists.freeradius.org/pipermail/freeradius-users/2026-June/106203.html). **UC**.
  - **CVE-2026-127030** (EAP-FAST stack overflow) and **CVE-2026-127029** (EAP-SIM): seen on access.redhat.com and the Debian security tracker. **UC/RFI**: the IDs have an unusual format, so confirm them on cve.org.
  - **CVE-2024-3596 "Blast-RADIUS":** a MitM forgery against RADIUS/UDP. Distributions fixed it in FreeRADIUS 3.2.5. Mitigations are to require Message-Authenticator and to use RADIUS/TLS. Sources: https://blastradius.fail/, https://security-tracker.debian.org/tracker/CVE-2024-3596. **VF** (multiple primary trackers). This is directly relevant to any NAS↔RADIUS path over the internet; use RadSec or a WireGuard tunnel.
  - **CVE-2022-41859/41860/41861:** fixed in Debian 11 by DLA-4232-1 (June 2025). **UC**.
  - **ChangeLog note on CHAP/MS-CHAP:** the 3.2.11 ChangeLog warns that CHAP-Password and MS-CHAP sent over RADIUS/UDP "can be cracked in milliseconds". **VF**.
- **daloRADIUS:**
  - **CVE-2023-0048:** RCE through the mail settings `config_mail_smtp_fromemail` field, CVSS 8.3, tested on 1.3 (https://www.sonicwall.com/blog/daloradius-web-management-rce, https://kos0ng.gitbook.io/notes/research/2023/cve-2023-0048).
  - **CVE-2023-0046:** code injection (https://vulners.com/cve/CVE-2023-0046).

  **UC** (secondary sources; NVD not fetched).

---

## Part 2: Alternative OSS foundations

Repository metrics below are **VF** (read from the clones on 2026-11-26). Full data is in `oss.json`.

| Project | Licence (from LICENSE/headers) | Last commit | Commits 12m | Contributors 2y (emails) | Language / stack | Key features |
|---|---|---|---|---|---|---|
| GRASE grase-www-portal | GPL-3.0-or-later (debian/copyright; no root LICENSE) | 2021-07-15 | 0 | 0 | PHP, Smarty | Vouchers, Chilli/FreeRADIUS glue |
| RADIUSdesk rdcore | GPL-3.0 | 2026-10-30 | 153 | 8 (effectively 1 main dev) | PHP CakePHP 4, ExtJS | Vouchers, top-ups, realms/"clouds", MikroTik setup, Passpoint |
| openwisp-radius | GPL-3.0 | 2026-11-21 | 142 | 25 | Python ≥3.11, Django/DRF | REST API, self-registration, SMS, batch users, social/SAML, per-org, CoA (`coa.py`) |
| openwisp-controller | GPL-3.0 | 2026-11-21 | 217 | 37 | Python, Django | OpenWrt config management, multi-tenant, VPN templates, PKI |
| daloRADIUS | GPL-2.0 | 2026-11-26 | 141 | 23 | PHP PDO, MariaDB | FreeRADIUS SQL admin, batch users, billing rates, disconnect user, TOTP |
| PacketFence | GPL-2.0 | 2026-11-26 | 2,696 | 33 | Perl, Go, JS | Enterprise NAC, captive portal, 802.1X |
| openNDS | GPL-2.0-or-later | 2026-11-26 | 177 | 6 (Rob White ~98%) | C, shell | OpenWrt captive portal, FAS API |
| CoovaChilli | GPL-2.0-or-later | 2026-11-23 | 16 | 8 | C | UAM portal, RADIUS, WISPr, CoA/DM |
| uspot | GPL-2.0 | 2026-10-28 | 8 | 4 | ucode, C/eBPF | OpenWrt ≥23.05 portal, RADIUS/UAM, RFC8908, limited RFC5176 |
| PHPNuxBill | GPL-2.0 | 2026-10-25 | 38 | 19 | PHP ≥8.2, Smarty | Vouchers, payment-gateway plugins, MikroTik Hotspot/PPPoE/VPN, RADIUS, SMS/WhatsApp |
| Mikhmon v3 | GPL-2.0 | 2023-05-01 | 0 | 0 | PHP | RouterOS-API voucher management (no RADIUS) |
| FreeRADIUS server | GPL-2.0 (src/lib LGPL-2.1+) | 2026-11-26 | 4,333 (master); 742 (v3.2.x) | 31 | C | AAA, SQL, EAP, RadSec, CoA |

Notes:
- **RADIUSdesk:** the README states GPL v3.0 and NLnet NGI0 Entrust funding. Controllers include `VouchersController`, `TopUpsController`, `CloudsController` and `RealmsController`. **VF**.
- **PacketFence ownership:** Akamai acquired Inverse on 2021-02-01 (https://www.packetfence.org/news/2021/akamai-acquires-inverse.html). **UC**.
- **openNDS packaging:** moved into the OpenWrt packages feed in August 2026 (https://git.openwrt.org/feed/packages/atom/net/opennds?h=master). **UC**.

### 2.1 Commercial suitability and copyleft
- **Every candidate is copyleft. None uses AGPL.**
  - GPL-2.0 or GPL-3.0 obligations apply only when software is **distributed**: shipping an appliance or image, or handing code to customers. When distributing, you must provide the corresponding source for the GPL components and any derivative works under the same licence.
  - **SaaS:** running modified GPL code on your own servers for customers is not distribution, so you are not required to release modifications. This is the "ASP loophole". **VF** (GPL-2.0/3.0 licence text; GPLv3 §0 "convey").
- **AGPL network clause (AGPL-3.0 §13):** if you modify AGPL software and users interact with it over a network, you must offer them the source. Among these projects it matters only for **Redis 8+ if used under the AGPLv3 option**. Unmodified use is low-risk. Prefer Valkey (BSD-3) or Redis under a licence you have reviewed. **VF** (licence texts in the clones).
- **Appliance model** (shipping FreeRADIUS, CoovaChilli or openNDS on hardware):
  - You must provide or offer source for those GPL packages. GPLv3 components (openwisp, RADIUSdesk, GRASE) also carry the "installation information" (anti-tivoisation) duty for user products under GPLv3 §6.
  - Proprietary add-ons are safe when they run as **separate programs** that communicate through RADIUS, SQL, HTTP or REST rather than linking. **UC** (FSF GPL FAQ position on "aggregate" vs "derivative"; not fetched).
- **Forking a GPL web app** such as daloRADIUS or RADIUSdesk into a product:
  - SaaS: allowed, with no source release required.
  - Selling on-prem: the whole modified application must stay GPL.
  - Mixing GPL-2.0-only code with GPL-3.0 code is incompatible. daloRADIUS's LICENSE is the GPLv2 text; whether it is "only" or "or later" must be checked in file headers. **RFI**.
- **FreeRADIUS:**
  - An independent application that talks to it over the RADIUS protocol, or shares a SQL database with it, is not a derivative work.
  - Custom `rlm_*` modules compiled into the server are derivative works and fall under GPL-2.0.
  - `src/lib` (libfreeradius-radius) is LGPL-2.1+ in v3.2.x. **VF** (COPYRIGHT file and headers); the legal interpretation is **UC**.

### 2.2 Fit summary (analyst judgement)
- **Most active, multi-tenant, API-first:** OpenWISP (radius + controller). It is OpenWrt-centric, and its MikroTik support is not native.
- **Closest functional successors to GRASE for MikroTik and voucher billing:** RADIUSdesk (bus-factor risk) and PHPNuxBill.
- **daloRADIUS** is a viable FreeRADIUS admin UI but has a CVE history.
- **Router-side options:** openNDS or uspot on OpenWrt, CoovaChilli (low activity), or the MikroTik native hotspot with RADIUS.
- **Avoid as a foundation:** GRASE and Mikhmon (inactive), and PacketFence (enterprise NAC, too heavy for this use).

---

## Part 3: Tech stack facts

| Item | Fact | Source | Class |
|---|---|---|---|
| PHP policy | 2 years active support + 2 years security support | https://www.php.net/supported-versions.php (snippet), https://endoflife.date/PHP | UC (php.net not fetchable) |
| PHP 8.2 | EOL 2026-12-31 | as above | UC |
| PHP 8.3 | Security support to 2027-12-31 | as above | UC |
| PHP 8.4 | Active support to 2026-12-31; security support to 2028-12-31 | as above | UC |
| PHP 8.5 | Released 2025-11-20; security support to 2029-12-31 | as above | UC |
| PHP 8.6 | Scheduled for 2026-11-19; release not confirmed | as above | RFI |
| Laravel | Licence is MIT | laravel/framework LICENSE.md | VF |
| Laravel 13 | Released 2026-03-17; PHP 8.3–8.5; bug fixes to about Q3 2027 (2027-09-30); security fixes to 2028-03-17 | https://laravel.com/docs/13.x/releases, https://endoflife.date/laravel | UC |
| Laravel support policy | 18 months of bug fixes, 2 years of security fixes; no LTS releases | as above | UC |
| Laravel 12 | Security-only until 2027-02-24 | as above | UC |
| Node.js 24 | Active LTS; EOL 2028-04-30 | https://github.com/nodejs/release | UC |
| Node.js 26 | LTS from October 2026; EOL April 2029 | https://nodejs.org/en/blog/announcements/evolving-the-nodejs-release-schedule | UC |
| Node.js 27+ | One major release per year from 27 onward | as above | UC |
| Node.js 22 | Maintenance LTS; EOL date not confirmed | — | RFI |
| Python 3.10 | EOL 2026-10-01; 3.10.22 is the final release | https://www.python.org/downloads/release/python-31022/ | UC |
| Python 3.14 | Current version (3.14.8) | as above | UC |
| Python 3.11 | EOL 2027-10 under the 5-year policy | — | RFI |
| Go | Each major release is supported until two newer majors exist | https://go.dev/doc/devel/release | VF (official text via snippet) |
| Go versions | 1.26 released Feb 2026; 1.27 released Aug 2026 | https://endoflife.date/go | UC |
| PostgreSQL | One major release per year; 5-year support | https://www.postgresql.org/support/versioning | UC |
| PostgreSQL 18 | Released 2025; EOL around November 2030 | https://www.postgresql.org/support/versioning | UC |
| PostgreSQL 19 | Expected around September 2026 | — | RFI |
| MariaDB 11.8 LTS | GA 2025-06-04; community EOL 2028-06-04 | https://mariadb.org/11-8-lts-released/ | UC |
| MariaDB 11.4 LTS | Community EOL 2029-05-29 | as above | UC |
| MariaDB 12.3 | Newest LTS | as above | UC |
| MariaDB 10.6 | EOL 2026-07-06 | https://mariadb.org/mariadb-server-10-6-reaches-end-of-life-on-july-6th/ | UC |
| Redis 7.2.4 | Last BSD-licensed release | https://redis.io/legal/licenses/, https://www.theregister.com/2025/05/01/redis_returns_to_open_source/ | UC |
| Redis 7.4+ | RSALv2/SSPLv1 dual licence (from March 2024) | as above | UC |
| Redis 8 | Tri-licence RSALv2 / SSPLv1 / AGPLv3 (May 2025) | redis/redis LICENSE.txt | VF |
| Valkey | BSD-3-Clause; Linux Foundation project | valkey-io/valkey COPYING; https://www.infoq.com/news/2025/05/redis-agpl-license | VF (licence) / UC (governance) |
| FreeRADIUS current releases | 3.2.11 and 3.0.29 tagged 2026-11-26; the v3.2.x branch VERSION file now reads 3.2.12 | git tags and VERSION file | VF |
| FreeRADIUS v4 | master VERSION is 4.0; "in development, not officially released" (alpha) | https://freeradius.org/4.0/alpha.html; May 2026 list post | VF (repo) / UC (docs) |
| FreeRADIUS licence | GPL-2.0; src/lib is LGPL-2.1+ | COPYRIGHT and LICENSE files | VF |
| Debian 13 trixie | Released 2025-08-09; full support to 2028-08-09; LTS to 2030-06-30; ELTS to 2035-06-30 | https://www.debian.org/releases/trixie/ | UC |
| Ubuntu 26.04 LTS | Released 2026-04-23; standard support to April or May 2031 | https://documentation.ubuntu.com/release-notes/26.04/ | UC |
| Ubuntu 24.04 LTS | Standard support expected to about April 2029 | https://ubuntu.com/about/release-cycle | RFI (not confirmed) |
| WireGuard | wireguard-tools is GPL-2.0 (COPYING); the kernel module is GPL-2.0 as part of Linux | WireGuard/wireguard-tools COPYING | VF |
| wireguard-go | MIT | — | RFI |
| Docker Compose | Apache-2.0 | docker/compose LICENSE | VF |
| Traefik | MIT | traefik/traefik LICENSE.md | VF |
| nginx | 2-clause BSD-style licence | nginx/nginx LICENSE | VF |
| Stack Overflow Survey 2025 | JavaScript 66%; HTML/CSS 62%; SQL 59% | https://stackoverflow.co/company/press/archive/stack-overflow-2025-developer-survey/ | VF (official press release) |
| Stack Overflow Survey 2025 | Python about 57.9% (+7 points); TypeScript 43.6% | https://dev.to/adilsoukaini/stack-overflow-developer-survey-2025-takeaways-for-founders-3cio | UC |
| Stack Overflow Survey 2025 | PHP and Go usage percentages not retrieved; Go reported "+2 pp" | https://survey.stackoverflow.co/2025/technology | RFI |
| Nigeria PHP/Laravel talent | No survey or census found. Proxies: Arc lists "298 vetted PHP programmers in Nigeria"; Upwork and Indeed NG show active PHP/Laravel listings (Lagos, Abuja, Ibadan) | https://arc.dev/hire-developers/php/nigeria, https://ng.indeed.com/q-php-laravel-developer-jobs.html | UC (platform marketing) |

---

## Evidence table (key items)

| # | Claim | URL / source | Pub date | Accessed | Class |
|---|---|---|---|---|---|
| E1 | GRASE README: project in hiatus | github.com/GraseHotspot/grase-www-portal (README, clone) | 2021-07-15 | 2026-11-26 | VF |
| E2 | GRASE last commit 2021-07-15; 1,215 commits | git log | 2021-07-15 | 2026-11-26 | VF |
| E3 | GRASE licence GPL-3.0-or-later | debian/copyright in repo | 2010–2014 | 2026-11-26 | VF |
| E4 | "Project Hiatus" blog post | https://grasehotspot.org/2021/07/02/project-hiatus/ | 2021-07-02 | 2026-11-26 (snippet only) | UC |
| E5 | Tim White's mailing-list statements (apt repo and domain kept, fork welcome) | https://groups.google.com/a/grasehotspot.org/g/grase-hotspot/c/QOaPnxI6bWs | 2021-07/08 | 2026-11-26 (snippet) | UC |
| E6 | grasehotspot.org reachability | WebFetch ENOTFOUND (sandbox) | — | 2026-11-26 | RFI |
| E7 | No active GRASE fork identified | web search | — | 2026-11-26 | UC |
| E8 | FreeRADIUS 3.2.11 "many security fixes; all previous 3.2 deprecated" | repo doc/ChangeLog, tag release_3_2_11 | 2026-11-26 | 2026-11-26 | VF |
| E9 | Blast-RADIUS CVE-2024-3596 | https://blastradius.fail/; https://security-tracker.debian.org/tracker/CVE-2024-3596 | 2024-07-09 | 2026-11-26 | VF |
| E10 | CVE-2026-127029/127030 (FreeRADIUS EAP-SIM, EAP-FAST) | https://access.redhat.com/security/cve/CVE-2026-127030 | 2026 | 2026-11-26 (snippet) | RFI |
| E11 | daloRADIUS CVE-2023-0048 / 0046 | https://www.sonicwall.com/blog/daloradius-web-management-rce; https://vulners.com/cve/CVE-2023-0046 | 2023-01 | 2026-11-26 | UC |
| E12 | No CoovaChilli or GRASE CVEs found | web search | — | 2026-11-26 | UC |
| E13 | Licences and metrics for all 12 projects | cloned repositories | 2026-11-26 | 2026-11-26 | VF |
| E14 | Redis 8 tri-licence including AGPLv3 | redis/redis LICENSE.txt; https://www.theregister.com/2025/05/01/redis_returns_to_open_source/ | 2025-05-01 | 2026-11-26 | VF |
| E15 | Valkey BSD-3-Clause | valkey-io/valkey COPYING | 2024– | 2026-11-26 | VF |
| E16 | Laravel 13 dates and policy | https://laravel.com/docs/13.x/releases | 2026-03-17 | 2026-11-26 (snippet) | UC |
| E17 | PHP version dates | https://www.php.net/supported-versions.php, https://endoflife.date/PHP | rolling | 2026-11-26 (snippet) | UC |
| E18 | Debian 13 support dates | https://www.debian.org/releases/trixie/ | 2025-08-09 | 2026-11-26 (snippet) | UC |
| E19 | Ubuntu 26.04 LTS release | https://lists.ubuntu.com/archives/ubuntu-announce/2026-April/000323.html | 2026-04-23 | 2026-11-26 (snippet) | UC |
| E20 | SO Survey 2025: JS 66% | https://stackoverflow.co/company/press/archive/stack-overflow-2025-developer-survey/ | 2025-07-29 | 2026-11-26 | VF |
| E21 | SO Survey 2025: TypeScript 43.6%, Python 57.9% | https://dev.to/adilsoukaini/stack-overflow-developer-survey-2025-takeaways-for-founders-3cio | 2025 | 2026-11-26 | UC |
| E22 | Go support policy | https://go.dev/doc/devel/release | rolling | 2026-11-26 | VF |
| E23 | Python 3.10 EOL 2026-10-01 | https://www.python.org/downloads/release/python-31022/ | 2026-10 | 2026-11-26 (snippet) | UC |
| E24 | MariaDB 11.8 LTS EOL 2028-06-04 | https://mariadb.org/11-8-lts-released/ | 2025-06 | 2026-11-26 (snippet) | UC |
| E25 | Nigeria talent proxies | https://arc.dev/hire-developers/php/nigeria | n/a | 2026-11-26 | UC |
| E26 | Akamai acquired Inverse (PacketFence) | https://www.packetfence.org/news/2021/akamai-acquires-inverse.html | 2021-02-01 | 2026-11-26 | UC |

Open items:
- Fetch grasehotspot.org, the Google Group, php.net, freeradius.org/security and the full Stack Overflow survey table from an unrestricted network.
- Confirm the CVE-2026-1270xx IDs.
- Check the daloRADIUS file headers for GPL-2.0-only vs or-later.
- Confirm Ubuntu 24.04 end-of-support and Node.js 22 EOL dates.
