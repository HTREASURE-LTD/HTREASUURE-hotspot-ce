# HT Hotspot CE

**HT Hotspot CE** (Community Edition) is a free, open-source Wi-Fi hotspot management system: captive portal, vouchers, time/data limits and user administration on top of FreeRADIUS and CoovaChilli.

It is a maintained fork of [GRASE Hotspot](https://grasehotspot.org/) by Timothy White. Upstream development went into hiatus in 2021, and the upstream README invited forks. HT Hotspot CE is maintained by HTREASURE LTD and released under the **GNU GPL v3.0 or later**, the same licence as GRASE.

> HT Hotspot CE is an independent fork. It is not affiliated with or endorsed by the original GRASE Hotspot project.

## Releases

| Line | Branch | Stack | Status |
|---|---|---|---|
| **4.x** | `v4/modernise` | PHP 8.3–8.5, Symfony 7.4 LTS, Doctrine 3, MariaDB 10.11–11.8, Ubuntu 26.04 LTS (recommended) / 24.04 LTS / Debian 13 | `4.0.0-alpha.1`. See [UPGRADING-4.0](files/usr/share/grase/symfony4/UPGRADING-4.0.md) |
| **3.8.x** | `security/3.8.2` | PHP 7.2, Ubuntu 18.04 (end of life) | `3.8.2` security bridge release. See `SECURITY-3.8.2.md` on that branch |

New installs should use 4.x. 3.8.2 is only for existing 3.x systems until they can migrate.

## Security fixes over upstream

- Captive portal reflected XSS and JSONP injection.
- Open redirect via the `Host` header.
- Salted SHA-1 admin passwords, now upgraded to bcrypt/argon2 on next login.
- Unauthenticated status page.
- Shell argument injection via interface names.
- PHP object injection via the audit log storage format.
- Missing login CSRF protection and brute-force throttling.
- Shared `APP_SECRET`.
- Vulnerable Smarty 3.1.29.

Full details are in the documents linked above.

## Reporting security issues

Please report vulnerabilities privately to HTREASURE LTD rather than opening a public issue.

## Credits and licence

- GRASE Hotspot © 2008–2021 Timothy White and contributors (GPL-3.0-or-later).
- CoovaChilli © its authors (GPL-2.0).
- HT Hotspot CE changes © 2026 HTREASURE LTD (GPL-3.0-or-later).

See [NOTICE](NOTICE), [COPYING](COPYING) and [debian/copyright](debian/copyright).
