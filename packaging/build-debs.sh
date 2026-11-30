#!/usr/bin/env bash
#
# Build the ht-hotspot-ce package (and, with --chilli, the coova-chilli package for
# this machine's Ubuntu release) from this checkout.
#
#   packaging/build-debs.sh [--chilli] [--out DIR]
#
# Needs: git, php (8.3+) with composer, node with npm, dpkg-deb; network access for
# composer and npm. The app package is "all" (the same file for 24.04 and 26.04):
# its dependencies (php-fpm, php-mysql, ...) pick each release's own PHP.
# coova-chilli is compiled, so build it once on each release (see packaging/README.md).
#
# Copyright (C) 2026 HTREASURE LTD. GPL-3.0-or-later.
set -Eeuo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUT="${ROOT}/packaging/dist"
CHILLI=0
while [[ $# -gt 0 ]]; do
    case "$1" in
        --out) OUT="$2"; shift 2 ;;
        --chilli) CHILLI=1; shift ;;
        -h|--help) sed -n '2,/^# Copyright/p' "$0" | sed 's/^# \{0,1\}//'; exit 0 ;;
        *) echo "Unknown option: $1" >&2; exit 1 ;;
    esac
done
log() { printf '\033[1;34m==>\033[0m %s\n' "$*"; }
mkdir -p "$OUT"
OUT="$(cd "$OUT" && pwd)"

if [[ -n "$(git -C "$ROOT" status --porcelain --untracked-files=no)" ]]; then
    echo "Commit or stash your changes first: the package is built from HEAD." >&2
    exit 1
fi
COMMIT="$(git -C "$ROOT" rev-parse HEAD)"
STAMP="$(TZ=UTC git -C "$ROOT" log -1 --format=%cd --date=format-local:%Y%m%d%H%M HEAD)"
APP_VERSION="$(tr -d '[:space:]' < "${ROOT}/files/usr/share/grase/symfony4/VERSION")"
# 4.0.0-alpha.1 -> 4.0.0~alpha.1 (sorts before 4.0.0), then the commit time so every build is newer
VERSION="${APP_VERSION/-/\~}+${STAMP}.g${COMMIT:0:7}"

STAGE="$(mktemp -d /tmp/ht-hotspot-deb.XXXXXX)"
cleanup() { [[ "$STAGE" == /tmp/ht-hotspot-deb.* ]] && rm -rf -- "$STAGE"; }
trap cleanup EXIT
PKG="${STAGE}/usr/share/ht-hotspot-ce"
mkdir -p "$PKG"

log "Exporting ${COMMIT:0:12} as ${VERSION}"
git -C "$ROOT" archive HEAD tools/lab files/usr/share/grase files/usr/share/dbconfig-common COPYING | tar -x -C "$PKG"
printf '%s\n' "$COMMIT" > "${PKG}/COMMIT"
printf '%s\n' "$VERSION" > "${PKG}/VERSION"

APP="${PKG}/files/usr/share/grase/symfony4"
cd "$APP"
log "PHP libraries (composer install --no-dev)"
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-progress --no-scripts
# No library history in the package (composer.json may prefer git checkouts)
find ./vendor -name .git -type d -prune -exec rm -rf -- {} +
APP_ENV=prod APP_SECRET=package-build php bin/console assets:install public --no-interaction --quiet
log "Web assets (npm ci + Encore)"
npm ci --ignore-scripts --no-audit --no-fund --loglevel=error
npx encore production >/dev/null
# Build-only files (relative to the app folder we are in)
rm -rf -- ./node_modules ./var ./tests
cd "$ROOT"

install -D -m 0755 packaging/ht-hotspot-ce/ht-hotspot-setup "${STAGE}/usr/sbin/ht-hotspot-setup"
install -D -m 0755 packaging/ht-hotspot-ce/ht-hotspot-upgrade "${STAGE}/usr/sbin/ht-hotspot-upgrade"
install -D -m 0644 tools/lab/README.md "${STAGE}/usr/share/doc/ht-hotspot-ce/README.md"
install -D -m 0644 COPYING "${STAGE}/usr/share/doc/ht-hotspot-ce/copyright"

mkdir -p "${STAGE}/DEBIAN"
SIZE="$(du -sk "${STAGE}/usr" | cut -f1)"
sed -e "s|@VERSION@|${VERSION}|" -e "s|@SIZE@|${SIZE}|" packaging/ht-hotspot-ce/control.in > "${STAGE}/DEBIAN/control"
install -m 0755 packaging/ht-hotspot-ce/postinst packaging/ht-hotspot-ce/postrm "${STAGE}/DEBIAN/"
(cd "$STAGE" && find usr -type f -print0 | sort -z | xargs -0 md5sum > DEBIAN/md5sums)

DEB="${OUT}/ht-hotspot-ce_${VERSION}_all.deb"
dpkg-deb --root-owner-group -Zxz --build "$STAGE" "$DEB" >/dev/null
log "Built ${DEB}"

if [[ "$CHILLI" == "1" ]]; then
    "${ROOT}/packaging/coova-chilli/build-deb.sh" --out "$OUT"
fi
