# HT Hotspot CE 3.8.2: security release (fork of GRASE Hotspot 3.8.1)

Base: upstream branch `hotfix/3.8.1-1804` (GRASE Hotspot 3.8.1 for Ubuntu 18.04, last upstream commit 2019-08-03).
The upstream project is in hiatus. **HT Hotspot CE** is HTREASURE LTD's GPL-3.0-or-later Community Edition fork. It is not affiliated with or endorsed by the GRASE project.

## Fixed

| ID | Area | Issue | Severity | Fix |
|---|---|---|---|---|
| HT-2026-01 | Captive portal `uam/automac.php` | Unvalidated JSONP `callback` reflected into response: reflected XSS / content injection on the portal origin | High | Callback restricted to a safe JS identifier (`Grase\Validate::jsonpCallback`); `application/javascript` + `nosniff` |
| HT-2026-02 | Captive portal `uam/hotspot.php` (`index.php`) | `reply`, `userurl` and `challenge` URL parameters rendered unescaped; `userurl` placed in `href` (incl. `javascript:` URLs) | High | Reply-Message HTML-escaped; `userurl` limited to http(s) and escaped in `portal.tpl`/`loggedin.tpl`; challenge limited to hex; `uamip`/`uamport` validated |
| HT-2026-03 | Admin authentication | Admin passwords stored as salted SHA-1 (`sha1salt`); non-constant-time comparison; weak salt source | High | bcrypt via `password_hash()` (fits existing `varchar(60)`); legacy hashes verified with `hash_equals` and **transparently upgraded on next successful login**; md5/crypt/arbitrary-function verification removed |
| HT-2026-04 | `radmin/sysstatus.php` | Page required **no login** and disclosed service status and gateway IP; used `split()` (fatal on PHP 7); piped ping output through a shell; pinged retired upstream VPN hosts | Medium | Requires admin login; values escaped/validated; shell-free parsing; `explode()`; retired hosts removed |
| HT-2026-05 | Admin `sessions.php` | `username` query parameter reflected unescaped (reflected XSS against admins) | Medium | HTML-escaped; pagination parameters cast to int and bounded |
| HT-2026-06 | Admin `passwd.php` | Admin usernames rendered unescaped across templates (stored XSS by another admin) | Low | New admin usernames restricted to `[A-Za-z0-9._@-]{1,50}`; messages escaped |
| HT-2026-07 | Admin `logview.php` | Shell/perl command built from DB values with `escapeshellcmd` only | Low | `acctid` must be numeric; timestamps cast to int; IP validated with `filter_var` and regex-escaped |
| HT-2026-08 | Dependency `smarty/smarty` 3.1.29 | Affected by 15 published advisories incl. code injection (e.g. CVE-2017-1000480, CVE-2021-26119/26120, CVE-2022-29221, CVE-2023-28447) | High | Updated to **3.1.48** (latest 3.1.x). All 49 GRASE templates compile under 3.1.48. |

## Known residual issues (not fixable in the 3.x line)

- **CVE-2024-35226** (Smarty code injection via a malicious `{extends}` attribute) has no 3.x fix. GRASE templates are shipped files, not user-authored, which limits exposure. Fully resolved by the 4.x line (Symfony/Twig).
- **PEAR MDB2 / PEAR Auth** are unmaintained, and Composer 2 can no longer install PEAR packages. Builds need the vendored `vendor/` directory or Composer 1.
- **Hotspot user passwords** remain `Cleartext-Password` in `radcheck`. This is inherent to CHAP with CoovaChilli. Vouchers are bearer secrets.
- The installer seeds a default `admin` account. **Change its password immediately after installation.** It is upgraded to bcrypt on first login.
- The 3.x line targets Ubuntu 18.04 and PHP 7.2, both past end of life. Treat 3.8.2 as a bridge release; plan to migrate to 4.x.

## Upgrading

1. Install the package as usual. No database migration is required.
2. Log in once with each admin account to upgrade its password hash, or reset the passwords.
3. If you embedded `automac.php` with a custom callback, it must be a plain JavaScript identifier, e.g. `myCallback` or `ns.handler`.

## Tests

```bash
make test-security      # or: php tests/security/ValidateTest.php && php tests/security/AdminPasswordHashTest.php
```
