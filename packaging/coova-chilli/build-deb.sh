#!/usr/bin/env bash
#
# Build a coova-chilli package for this machine's Ubuntu release (Ubuntu has no
# coova-chilli package). Same version and options setup-lab.sh compiles from source.
#
#   packaging/coova-chilli/build-deb.sh [--out DIR]
#
# Needs: git build-essential autoconf automake libtool gengetopt libssl-dev
#        libjson-c-dev pkg-config dpkg-dev
#
# Copyright (C) 2026 HTREASURE LTD. GPL-3.0-or-later.
set -Eeuo pipefail

CHILLI_VERSION="1.10"
PKG_REVISION="1ht1"
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
OUT="${ROOT}/packaging/dist"
if [[ "${1:-}" == "--out" ]]; then OUT="$2"; fi
mkdir -p "$OUT"
OUT="$(cd "$OUT" && pwd)"
log() { printf '\033[1;34m==>\033[0m %s\n' "$*"; }

# shellcheck disable=SC1091
. /etc/os-release
CODENAME="${VERSION_CODENAME:?}"
ARCH="$(dpkg --print-architecture)"
VERSION="${CHILLI_VERSION}-${PKG_REVISION}~${CODENAME}"

WORK="$(mktemp -d /tmp/coova-chilli-deb.XXXXXX)"
cleanup() { [[ "$WORK" == /tmp/coova-chilli-deb.* ]] && rm -rf -- "$WORK"; }
trap cleanup EXIT
STAGE="${WORK}/stage"

log "Building CoovaChilli ${CHILLI_VERSION} for ${CODENAME}/${ARCH}"
git -c advice.detachedHead=false clone -q --depth 1 --branch "$CHILLI_VERSION" https://github.com/coova/coova-chilli.git "${WORK}/src"
cd "${WORK}/src"
./bootstrap > "${WORK}/build.log" 2>&1 || { tail -30 "${WORK}/build.log" >&2; exit 1; }
./configure -q --prefix=/usr --sysconfdir=/etc --localstatedir=/var \
    --enable-chilliquery --enable-json --enable-libjson --with-openssl >> "${WORK}/build.log" 2>&1 || { tail -30 "${WORK}/build.log" >&2; exit 1; }
# Serial build: coova-chilli 1.10 races on cmdline.h under make -j
make -s >> "${WORK}/build.log" 2>&1 || { tail -30 "${WORK}/build.log" >&2; exit 1; }
make -s install DESTDIR="$STAGE" >> "${WORK}/build.log" 2>&1 || { tail -30 "${WORK}/build.log" >&2; exit 1; }

cd "$STAGE"
# HT Hotspot CE runs chilli from its own systemd unit and writes /etc/chilli.conf
# itself: leave out the SysV script, the sample config and the libtool archives
rm -rf -- ./etc/init.d ./etc/chilli.conf
find . \( -name '*.la' -o -name '*.a' \) -delete
rm -rf -- ./usr/lib/python ./usr/include
install -D -m 0644 "${WORK}/src/COPYING" ./usr/share/doc/coova-chilli/copyright

# Runtime libraries the programs link against
mkdir -p "${WORK}/shlibs/debian"
printf 'Source: coova-chilli\n\nPackage: coova-chilli\nArchitecture: any\n' > "${WORK}/shlibs/debian/control"
# (libchilli, libbstring and libjson are CoovaChilli's own and ship in this package)
DEPENDS="$(cd "${WORK}/shlibs" && dpkg-shlibdeps -O --ignore-missing-info -l"${STAGE}/usr/lib" \
    $(find "${STAGE}/usr/sbin" "${STAGE}/usr/lib" -maxdepth 1 -type f -perm -u+x -printf ' -e%p') \
    | sed -n 's/^shlibs:Depends=//p')" || { echo "Could not work out coova-chilli's library dependencies" >&2; exit 1; }
[[ -n "$DEPENDS" ]] || { echo "Could not work out coova-chilli's library dependencies" >&2; exit 1; }

mkdir -p DEBIAN
SIZE="$(du -sk ./usr | cut -f1)"
cat > DEBIAN/control <<CONTROL
Package: coova-chilli
Version: ${VERSION}
Architecture: ${ARCH}
Maintainer: HTREASURE LTD <205366726+ifeoluwaopeyemioladejo@users.noreply.github.com>
Section: net
Priority: optional
Homepage: https://github.com/coova/coova-chilli
Installed-Size: ${SIZE}
Depends: ${DEPENDS}, iptables
Description: CoovaChilli captive portal access controller
 CoovaChilli ${CHILLI_VERSION} built for HT Hotspot CE: the gateway that sends hotspot
 customers to the login page and enforces their time, data and speed limits.
CONTROL
# Files under /etc are configuration: an upgrade keeps local changes
find etc -type f -printf '/%p\n' | sort > DEBIAN/conffiles
printf '#!/bin/sh\nset -e\n[ "$1" = configure ] && ldconfig\nexit 0\n' > DEBIAN/postinst
chmod 0755 DEBIAN/postinst
find usr -type f -print0 | sort -z | xargs -0 md5sum > DEBIAN/md5sums

DEB="${OUT}/coova-chilli_${VERSION}_${ARCH}.deb"
dpkg-deb --root-owner-group -Zxz --build "$STAGE" "$DEB" >/dev/null
log "Built ${DEB}"
