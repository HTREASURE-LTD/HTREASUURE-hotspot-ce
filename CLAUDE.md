# HT Hotspot CE

Open-source Wi-Fi hotspot management system (PHP, Symfony), maintained by HTREASURE LTD as a fork of GRASE Hotspot. GPL-3.0-or-later.

## Project documents

| Subject | Document |
|---|---|
| Overview and releases | `README.md` |
| Licence and credits | `NOTICE` |
| Test workflow | `.github/workflows/v4-tests.yml` |

## Commands

- In `files/usr/share/grase/symfony4/`: `composer install`, `composer audit`, `vendor/bin/phpunit` (needs MariaDB; see the test workflow)

<!-- BEGIN HTREASURE DEVELOPMENT STANDARDS -->
## Development standards

- **Start of a session:** read this file and the documents listed above, then check `git status` and recent commits. Continue from the last completed task; don't redo finished work.
- **Work selectively:** search first and read only what the task needs. Leave dependencies, generated files, binaries and build output out of routine inspection.
- **Quality:** finish what you start. Run the build and the relevant tests before proposing a change, and report only results you actually saw. Never skip tests or security checks to save time.
- **Documentation:** update the affected documents in the same change. Extend an existing document rather than adding a second one on the same subject.
- **Security:** never commit passwords, tokens, private keys, certificates or personal data. Report a suspected vulnerability privately to HTREASURE LTD, not in an issue, commit message or pull request.
- **This repository is public:** keep internal notes, plans, infrastructure details and session handovers out of it.
<!-- END HTREASURE DEVELOPMENT STANDARDS -->
