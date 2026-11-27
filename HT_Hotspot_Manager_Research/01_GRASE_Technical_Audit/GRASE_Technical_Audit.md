# GRASE Hotspot — Technical Audit

**Prepared for:** HTREASURE LTD — HT Hotspot Manager feasibility study
**Audit date:** 2026-11-26
**Method:** Source repositories were cloned from `github.com/GraseHotspot/*` and read statically. No GRASE code was executed. Findings come from `git log`, `debian/*` metadata, `composer.json` files and code inspection. Where the web evidence register (see `15_Research_Evidence`) adds to or contradicts this, the register wins.

---

## 1. Summary

| Question | Finding | Classification |
|---|---|---|
| Is GRASE maintained? | No. The `grase-www-portal` README says: *"This project is in Hiatus. Please discuss on the mailing list … if you wish to fork and continue development."* The last commit (2021-07-15) is the one that added that notice. | Verified fact (repo) |
| Latest stable release | `3.8.0`, the last tag, dated 2016-01-10. Later V3 work (3.8.1 hotfix branches) and V4 are untagged. | Verified fact (repo) |
| V4 status | Rewrite on Symfony 4 (`files/usr/share/grase/symfony4`, about 10.7k PHP lines). Changelog entry `4.0.0 UNRELEASED` (2019-10-04). Last substantive commits are from July 2020. It was never released. | Verified fact (repo) |
| Activity since 2021 | One commit (the hiatus notice). 145 commits in 2020. | Verified fact (repo) |
| Contributors | About 1,180 of 1,215 commits are by the original author (Tim White), with a handful of small third-party contributions (translations, logo, minor fixes). | Verified fact (repo) |
| Licence | GPL-3.0-or-later according to `debian/copyright` (Copyright 2008–2014 Timothy White). See the licensing assessment for anomalies. | Verified fact (repo) |
| Maintainer permission to fork | The README invites forking via the mailing list. The GPL already grants the right to fork. No separate grant of any relicensing right exists. | Verified fact / legal interpretation |
| Recommendation | Use GRASE only as a **functional reference** and a **data-migration source**. Do not fork it. | Analyst conclusion |

## 2. Repositories examined

| Repository | Last commit | Commits | Purpose | Licence evidence |
|---|---|---:|---|---|
| `grase-www-portal` | 2021-07-15 | 1,215 | Admin UI (`radmin`), captive portal pages (`uam`), V4 Symfony app, cron | `debian/copyright`: GPL-3+ |
| `grase-conf-freeradius` | 2020-09-04 | 86 | FreeRADIUS 3.0 site, SQL config, Perl quota and expiry modules | `debian/copyright`: GPL-3+ (author fields left as template placeholders) |
| `grase-conf-dnsmasq` | 2019-12-27 | 12 | DNS/DHCP config | GPL-3+ (packaging) |
| `grase-conf-squid3` | 2015-11-06 | 28 | Squid proxy for URL logging | GPL-3+ (packaging) |
| `grase-conf-openvpn` | 2020-06-06 | 34 | Removed: *"no longer offering a VPN service"* | — |
| `coova-chilli` (GRASE fork) | 2016-11-10 | 912 | Fork of CoovaChilli (upstream authors David Bird *et al.*) | GPL-2 (`COPYING`) |
| `grase-repo` (this repository) | 2020-02-08 (changelog 1.8 UNRELEASED) | 22 | Installs the apt source and the GRASE signing key | GPL-3+ |

These repository names were also tried and either do not exist or are not public: `grase`, `grase-v4`, `grase-docs`, `grase-conf-hostapd`, `grase-hotspot-ansible`, `grase-www-portal-ext-libs`. The project website and mailing-list status are covered in the web evidence register.

### 2.1 This repository (`grase-repo`)
It contains only Debian packaging and three GPG public keys (`key/grase.hotspot*.gpg`) that point APT at `packages.grasehotspot.org`. It has **no product value** for HT Hotspot Manager. The key expiry was extended in 2017 and again in 2020 (changelog 1.7 and 1.8). If the apt server or the key lapses, existing GRASE installs can no longer be upgraded. That is a migration opportunity, not a reuse opportunity.

## 3. Architecture (V3 as shipped; V4 as developed)

```
Client device ──Wi-Fi──► CoovaChilli (tun, DHCP, UAM redirect, walled garden)
                              │ RADIUS auth/acct (localhost)
                              ▼
                         FreeRADIUS 3.0 ── rlm_perl (SQLCounter.pm, SQLExpire.pm)
                              │ SQL
                              ▼
                         MySQL/MariaDB (radius + radmin DBs)
                              ▲
     Admin browser ──► Apache + PHP (radmin: Smarty 3 + PEAR MDB2/Auth)   [V3]
                       Symfony 4 + Doctrine + API Platform + AdminLTE      [V4]
     Captive portal ─► PHP 'uam' pages (CHAP via JS/no-JS, auto-MAC, TOS login)
     Optional: Squid3 transparent proxy for URL logs; dnsmasq DNS/DHCP
```

The whole design assumes **one Linux box is the gateway**. CoovaChilli owns the LAN interface. There is no support for external NAS devices such as MikroTik, UniFi or Omada, no multi-site support and no multi-tenancy.

## 4. Component classification

Key: **R** reusable without significant modification · **RM** reusable after modernisation · **FR** functional reference only · **OB** obsolete / replace · **SEC** security-sensitive · **LIC** licensing-sensitive

| Component | Evidence | Classification | Notes |
|---|---|---|---|
| PHP V3 admin (`www/radmin`, about 10.9k lines excluding vendor) | Smarty 3.1, PEAR MDB2, PEAR Auth, custom classes | **OB, SEC, LIC** | Its end-of-life stack and security findings (section 5) make modernising it uneconomic. |
| PEAR MDB2 / PEAR Auth | `DatabaseConnections.class.php`, `Auth/Container/MDB2_Salt.php` | **OB, SEC** | PEAR MDB2 is unmaintained. Admin passwords use salted SHA-1 (`salt . sha1(salt . pw)`). |
| V4 Symfony 4 app (about 10.7k lines) | `symfony4/composer.json`: `php ^7.1.3`, Symfony ^4.0, API Platform 1.x | **FR, LIC** | Symfony 4 and PHP 7 are both past end of life. A port to a current framework is close to a rewrite. The best ideas worth borrowing are the entity model, the commands and the legacy-DB migrator. |
| `MigrateLegacyV3DatabaseCommand` | V4 command | **FR** | Useful as a specification for HT's GRASE import tool. |
| Cron / maintenance commands (expire users, clear stale sessions, condense accounting, clear post-auth) | V4 `src/Command/*` | **FR** | These are the right feature list for HT's scheduled jobs. Re-implement them. |
| FreeRADIUS config (`default.grase`, `sql.conf.grase`) | FreeRADIUS 3.0 layout | **RM, LIC** | Configuration patterns are reusable *as knowledge*. HT should derive its config from upstream FreeRADIUS 3.2 defaults (GPL-2 config files) and not copy GRASE's GPL-3 files. |
| Perl quota/expiry modules (`SQLCounter.pm`, `SQLExpire.pm`, about 450 lines) | `rlm_perl` computing remaining time/data into `Session-Timeout`, ChilliSpot octet limits | **FR, LIC** | Replace them with native FreeRADIUS `sqlcounter` and unlang, or with an HT policy service. GRASE's attributes are ChilliSpot-specific, while HT needs per-vendor VSAs (for example `Mikrotik-Total-Limit`). |
| `dictionary.grase` | Custom attributes | **FR** | Use only for migration mapping. |
| Standard RADIUS SQL tables (`radcheck`, `radreply`, `radgroup*`, `radusergroup`, `radacct`, `radpostauth`, `nas`) | FreeRADIUS upstream schema | **R** (as a FreeRADIUS schema, not GRASE code) | Keeping these tables makes GRASE migration straightforward. |
| GRASE-specific tables (`radusercomment`, `mtotacct`, `groupattribute`, settings, auth/admin log) | Queries in `DatabaseFunctions.class.php` | **FR** | These are mapping sources for migration. |
| CoovaChilli (GRASE fork) | Last commit 2016. Upstream `coova/coova-chilli` is covered in the OSS register. | **OB as primary**, optional adapter | HT must not depend on it. It could be an optional "Linux gateway" adapter if upstream remains viable. |
| Captive portal pages (`www/uam`) | JS CHAP login against Chilli `uamport`, no-JS fallback, auto-MAC login | **FR, SEC** | They are tied to the Chilli UAM protocol. HT needs a vendor-neutral portal. |
| Voucher/batch generation | Batch create, uniqueness check, print tickets with custom CSS. TCPDF was removed in 3.8.0. | **FR** | HT needs PDF/QR vouchers, serials and reseller attribution. |
| Squid URL logging + log viewer | `logview.php` runs `gunzip … | perl` via `exec()` | **OB, SEC** | Logging users' URLs conflicts with HT's data-minimisation principle (NDPA/GDPR). Drop it. |
| dnsmasq config | Package | **OB** | Out of scope when the NAS is MikroTik or OpenWrt. |
| Debian packaging (`debian/`, `config-package-dev` diversions, `ucf`) | Debhelper 7 era | **OB** | Replace with a signed Docker Compose bundle and/or modern `.deb` packages and signed manifests. |
| APT repo and signing keys (`grase-repo`) | 3 GPG keys | **OB, SEC** | HT will need its own signing infrastructure. |
| Translations (about 17 locales, gettext `.po`) | `locale/` | **RM, LIC** | Translators hold copyright in their translations (GPL-3). Reuse requires keeping the GPL or obtaining permission. Create HT's strings from scratch. |
| sudo rule (`www-data ALL=NOPASSWD: /usr/sbin/chilli_query`) | `sudo/grase-www-portal` | **SEC** | This is acceptable in narrow scope, but HT should avoid web-to-root privilege paths entirely. |
| Backup/recovery | No dedicated mechanism found. Relies on DB dumps. | **Gap** | HT must provide this. |
| Upgrade mechanism | apt upgrade + `Upgrade.php` / Doctrine migrations | **FR** | HT needs signed, approval-gated updates with rollback. |

## 5. Security observations (static review only, not a penetration test)

| # | Location | Observation | Severity (indicative) | Status |
|---|---|---|---|---|
| S1 | `www/uam/automac.php` (V3) | `echo $_GET['callback'] . '(' … ')'` reflects an unvalidated JSONP callback: reflected XSS / content injection on the portal origin. V4's `UamController` uses Symfony `JsonResponse::setCallback()`, which validates the callback name. | High for V3 | Fixed in unreleased V4 only |
| S2 | `www/radmin/Auth/Container/MDB2_Salt.php`, V4 `Service/Sha1Salted.php` | Admin password hashing uses salted SHA-1, with salts from `md5(uniqid(rand()))`. This is not a memory-hard KDF. | High | Present in V3 and V4 |
| S3 | `radcheck` `Cleartext-Password` | Hotspot user passwords are stored in plaintext. This is inherent to CHAP with CoovaChilli. | Medium (by design) | HT should prefer PAP over TLS-protected portal paths with hashed secrets where the vendor allows it. Vouchers are bearer tokens anyway. |
| S4 | Legacy SQL built by string concatenation through MDB2 | Several queries interpolate variables into SQL. A full taint review was not performed. | Requires further investigation | — |
| S5 | `logview.php` `exec()` of a generated perl command; `sysstatus.php` `shell_exec("ps … $pid")` | Shell execution from the web tier. Inputs appear to be internally derived, but this is a risky pattern. | Medium | — |
| S6 | Stack end of life | PHP 7.x, Symfony 4, Smarty 3.1, PEAR, and a CoovaChilli fork last touched in 2016. Open Dependabot branches (chart.js, ws, elliptic, url-parse …) were never merged. | High (unpatched dependencies) | Unmaintained |
| S7 | `symfony4/composer.json` `"license": "proprietary"` | This is a Symfony skeleton default that contradicts GPL-3 in `debian/copyright`. It is a metadata defect, not a grant, but it creates SBOM ambiguity. | Licensing hygiene | — |

These items are recorded for HTREASURE's internal decision-making. Publicly reporting S1 and S2 to the GRASE maintainer through the mailing list would be good practice, but it is optional given the hiatus.

## 6. Feature inventory to carry forward (functional reference)

User and group management with time, data and expiry limits · batch vouchers with printable tickets · "Free access"/TOS auto-login · auto-MAC login for devices · session monitor with auto refresh · DHCP lease view · monthly accounting condensation · stale-session cleanup · reports (Google Charts) · multi-language portal · admin audit log · first-run wizard · network settings UI · legacy V3→V4 DB migration.

**Gaps relative to the HT requirements:** multi-tenant, multi-site, external NAS vendors, payments, resellers, cloud/hybrid sync, offline edge, SMS/email OTP, CoA/disconnect, signed updates, backup/restore, RBAC/MFA, QR/PDF vouchers, API-first design.

## 7. Migration compatibility (recommended scope)

HT Hotspot Manager should ship a **GRASE importer**:

1. Read a `mysqldump` of the GRASE `radius` and `radmin` databases (MySQL 5.x/MariaDB).
2. Map `radcheck`/`radreply`/`radusergroup`/`radgroup*` to HT users, vouchers and policies, converting ChilliSpot attributes to HT's vendor-neutral policy model.
3. Import `radusercomment`, group definitions and settings, and optionally summarise `radacct`/`mtotacct` history.
4. Import admin accounts **without** their SHA-1 hashes, forcing a password reset.
5. Produce a dry-run report before committing.

The importer is written from scratch against the documented schema and does not copy GRASE code, so it carries no GPL obligation from GRASE.

## 8. Audit limitations

- This was a static review only. No runtime testing, fuzzing or dependency CVE scan (`composer audit`/`npm audit`) was performed, because the stack is not being adopted.
- Repositories that may exist under other names, and mailing-list content, depend on the web research in `15_Research_Evidence`.
- Line counts exclude `vendor/` and `node_modules/`.
