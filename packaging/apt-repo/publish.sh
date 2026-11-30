#!/usr/bin/env bash
#
# Build (or update) the signed HT Hotspot CE apt repository from .deb files.
#
#   packaging/apt-repo/publish.sh --key KEY --debs DIR --repo DIR
#
#   --key KEY    your GPG signing key (its ID or e-mail; it must be in your keyring)
#   --debs DIR   folder with the new .deb files (packaging/build-debs.sh output)
#   --repo DIR   the repository folder to create or update (e.g. a gh-pages checkout)
#
# The repository has one suite per Ubuntu release: noble (24.04) and resolute (26.04).
# ht-hotspot-ce (Architecture: all) is in both; each coova-chilli build goes to the
# release it was built for (its version ends in ~noble or ~resolute). Earlier versions
# stay in pool/, so "apt install ht-hotspot-ce=<version>" can go back to one.
#
# The private key never leaves your machine and is never written to the repository;
# only the public key (ht-hotspot-ce.gpg / .asc) is.
#
# Needs: apt-utils (apt-ftparchive), gnupg, dpkg-dev
#
# Copyright (C) 2026 HTREASURE LTD. GPL-3.0-or-later.
set -Eeuo pipefail

KEY="" DEBS="" REPO=""
SUITES=(noble resolute)
ARCHES=(amd64)
while [[ $# -gt 0 ]]; do
    case "$1" in
        --key) KEY="$2"; shift 2 ;;
        --debs) DEBS="$2"; shift 2 ;;
        --repo) REPO="$2"; shift 2 ;;
        -h|--help) sed -n '2,/^# Copyright/p' "$0" | sed 's/^# \{0,1\}//'; exit 0 ;;
        *) echo "Unknown option: $1" >&2; exit 1 ;;
    esac
done
die() { echo "publish.sh: $*" >&2; exit 1; }
log() { printf '\033[1;34m==>\033[0m %s\n' "$*"; }
[[ -n "$KEY" && -n "$DEBS" && -n "$REPO" ]] || die "--key, --debs and --repo are required (see --help)"
[[ -d "$DEBS" ]] || die "no folder $DEBS"
command -v apt-ftparchive >/dev/null || die "apt-ftparchive is missing: sudo apt install apt-utils"
gpg --list-secret-keys "$KEY" >/dev/null 2>&1 || die "no secret key '$KEY' in your GPG keyring"

mkdir -p "$REPO"
REPO="$(cd "$REPO" && pwd)"
cd "$REPO"

log "Adding packages to pool/"
shopt -s nullglob
added=0
for deb in "$DEBS"/*.deb; do
    name="$(dpkg-deb -f "$deb" Package)"
    case "$name" in
        ht-hotspot-ce|coova-chilli) ;;
        *) echo "  skipping $(basename "$deb") (not an HT Hotspot CE package)"; continue ;;
    esac
    dest="pool/main/${name:0:1}/${name}"
    mkdir -p "$dest"
    if [[ ! -e "${dest}/$(basename "$deb")" ]]; then
        cp "$deb" "$dest/"
        echo "  $(basename "$deb")"
        added=$((added + 1))
    fi
done
[[ "$added" -gt 0 ]] || echo "  (no new packages; re-signing the indexes)"

for suite in "${SUITES[@]}"; do
    for arch in "${ARCHES[@]}"; do
        dir="dists/${suite}/main/binary-${arch}"
        mkdir -p "$dir"
        # All of pool/, less the coova-chilli builds for other releases
        apt-ftparchive --arch "$arch" packages pool \
            | awk -v suite="$suite" 'BEGIN { RS = ""; ORS = "\n\n" }
                /(^|\n)Package: coova-chilli\n/ && $0 !~ ("\nVersion: [^\n]*~" suite "(\n|$)") { next }
                { print }' > "${dir}/Packages"
        gzip -9nkf "${dir}/Packages"
    done
    log "Signing ${suite}"
    apt-ftparchive \
        -o APT::FTPArchive::Release::Origin="HT Hotspot CE" \
        -o APT::FTPArchive::Release::Label="HT Hotspot CE" \
        -o APT::FTPArchive::Release::Suite="$suite" \
        -o APT::FTPArchive::Release::Codename="$suite" \
        -o APT::FTPArchive::Release::Architectures="${ARCHES[*]}" \
        -o APT::FTPArchive::Release::Components="main" \
        -o APT::FTPArchive::Release::Description="HT Hotspot CE packages for Ubuntu ${suite}" \
        release "dists/${suite}" > "dists/${suite}/Release.new"
    mv "dists/${suite}/Release.new" "dists/${suite}/Release"
    gpg --batch --yes --local-user "$KEY" --armor --detach-sign --output "dists/${suite}/Release.gpg" "dists/${suite}/Release"
    gpg --batch --yes --local-user "$KEY" --clearsign --output "dists/${suite}/InRelease" "dists/${suite}/Release"
    printf '  %s: %s\n' "$suite" "$(grep -c '^Package:' "dists/${suite}/main/binary-amd64/Packages") package versions"
done

log "Public key"
gpg --export "$KEY" > ht-hotspot-ce.gpg
gpg --armor --export "$KEY" > ht-hotspot-ce.asc
gpg --with-colons --fingerprint "$KEY" | awk -F: '$1 == "fpr" { print $10; exit }' > ht-hotspot-ce.fingerprint
echo "  fingerprint $(cat ht-hotspot-ce.fingerprint)"
# GitHub Pages: serve files as they are
touch .nojekyll
log "Repository ready in ${REPO}"
