# HT Hotspot CE 4.0: modernised stack

The unreleased upstream GRASE 4.0 work (Symfony 4.4, PHP 7.1, 2020) has been ported to a supported stack.
Upstream GRASE Hotspot is in hiatus. **HT Hotspot CE** is HTREASURE LTD's GPL-3.0-or-later Community Edition fork. Original copyright belongs to Timothy White and the GRASE contributors. HT Hotspot CE is not affiliated with or endorsed by the GRASE project.

## Platform

| Component | Before (upstream 2020) | Now |
|---|---|---|
| PHP | ^7.1.3 | >= 8.3 (Ubuntu 24.04 / Debian 13) |
| Symfony | 4.4 | 7.4 LTS |
| Doctrine ORM / DBAL / Migrations | 2.x / 2.x / 1.x | 3.x / 3.x / 3.x |
| Database | MySQL 5.7 | MariaDB 10.11 (MySQL 8 should work, untested) |
| Front-end build | Encore 0.30, node-sass 4 | Encore 5, Dart Sass, webpack 5 (Node 20/22) |

## Removed dependencies

- `api-platform/api-pack`: only used by the advanced-settings table, now served by `/settings/advanced/data`.
- `sensio/framework-extra-bundle`, `sensiolabs/security-checker`, `nelmio/cors-bundle`: abandoned or unneeded. Use `composer audit` instead of the security checker.
- `appaydin/pd-menu`: replaced by a small built-in menu (`src/Menu`).
- `pnz/twig-extension-number`, `twig/extensions`: replaced by `App\Twig\GraseExtension` (`format_bytes`, `truncate`) and twig/intl-extra (`format_datetime`).

## Security changes

- **Login**: CSRF token required. Throttled after 5 failed attempts per 15 minutes. Successes and failures are written to the audit log.
- **Passwords**: legacy GRASE `sha1salt` hashes are verified in constant time and upgraded automatically on the next successful login. New hashes use Symfony's `auto` algorithm (bcrypt/argon2).
- **Sessions**: the session stores only a password-hash fingerprint (crc32c), never the full hash.
- **`APP_SECRET`**: no longer committed. Each install generates its own with `bin/console grase:generate-secret`.
- **`APP_ENV`** now defaults to `prod`, so the debug profiler is never exposed by default.
- **Captive portal**:
  - The pre-login redirect no longer trusts the `Host` header (open redirect fixed).
  - Unsafe JSONP callbacks are rejected with HTTP 400.
  - The CHAP challenge is validated.
- **Shell commands**: interface names (admin-editable settings) and MAC addresses are validated and quoted before reaching `ip` / `chilli_query`.
- **Session logout** (`/session/logoutmac`) is POST-only (CSRF-protected).
- **Audit log** `context`/`extra` columns are converted from PHP-serialized data (Doctrine `array` type, an object-injection risk) to JSON.
- **Menu**: group names in the menu are HTML-escaped. Previously they were rendered `|raw`.
- **Advanced settings**: values are HTML-escaped before DataTables renders them.

## Bugs fixed while porting

- `getAccountingMonths()` contained hard-coded debug months (`2020-01`, `2019-11`) that the monthly accounting condenser would always process.
- Logging out a hotspot session redirected to a non-existent route (`grase_sessions`) and crashed.
- `DateIntervalEnhanced` wrote to the read-only `days` property.

## Upgrade steps (existing 4.0-dev installs)

```bash
cd /usr/share/grase/symfony4
composer install --no-dev --optimize-autoloader
npm ci --ignore-scripts && npx encore production
bin/console grase:generate-secret                    # once; keeps an existing secret
bin/console grase:db:upgrade-migration-metadata      # once; safe to re-run
bin/console doctrine:migrations:migrate -n
bin/console cache:clear
```

`grase:db:upgrade-migration-metadata` converts the `migration_versions` table from doctrine/migrations 1.x format (bare `20191004103642` versions) to 3.x format. **Without it, Doctrine would try to re-run every migration against your live database.**

Fresh installs: load `files/usr/share/dbconfig-common/data/grase-db/install/mysql`, then run the same steps.

## Never run `doctrine:schema:update`

The ORM mapping does not describe the full FreeRADIUS schema. Unmapped FreeRADIUS tables (`nas`, `radgroupcheck`, `radgroupreply`, …) are excluded via `schema_filter`.

`doctrine:schema:validate` still reports pre-existing drift inherited from upstream: column lengths, indexes, and mapped relations that would add foreign keys from `radacct` to `users`. Adding those keys would break FreeRADIUS accounting for unknown users. Only change the schema through reviewed migrations.

## Known issues

- `npm audit` reports 5 moderate advisories in AdminLTE 3's optional plugins (summernote, moment, tempusdominus). None of these is imported, and none appears in the built bundles. AdminLTE 4 / Bootstrap 5 is a separate UI migration.
- Bootstrap 4 SCSS emits Dart Sass deprecation warnings at build time. They are harmless.
- The Debian packaging for 4.x (`debian/control`) is still the upstream placeholder and needs completing before a `.deb` release.
- Not yet tested on real hotspot hardware. CoovaChilli, FreeRADIUS and `chilli_query` integration need a lab run.

## Tests

```bash
DATABASE_URL="mysql://user:pass@127.0.0.1:3306/grase_test?serverVersion=10.11.0-MariaDB" vendor/bin/phpunit
```

There are 41 tests: unit, admin login and session, password upgrade, CSRF, throttling, every admin page, the captive portal, and access control. The database must contain the install SQL plus migrations.
