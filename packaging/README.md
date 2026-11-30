# HT Hotspot CE packages (apt)

HT Hotspot CE installs on Ubuntu 24.04 LTS (noble) and 26.04 LTS (resolute) from its
own signed apt repository. There are two packages:

- **ht-hotspot-ce** (Architecture: all) — the app with its PHP libraries and web assets
  already built, and the setup and upgrade scripts. Its dependencies bring MariaDB,
  FreeRADIUS, Apache, PHP and the rest, so the machine never runs composer or npm.
- **coova-chilli** (amd64, one build per release) — CoovaChilli 1.10, the captive portal
  gateway. Ubuntu has no package for it, so it is built here instead of on each machine.

## Installing a hotspot from the repository

```
sudo install -d -m 0755 /etc/apt/keyrings
curl -fsSL https://htreasure-ltd.github.io/ht-hotspot-ce/ht-hotspot-ce.gpg | sudo tee /etc/apt/keyrings/ht-hotspot-ce.gpg > /dev/null
echo "deb [signed-by=/etc/apt/keyrings/ht-hotspot-ce.gpg] https://htreasure-ltd.github.io/ht-hotspot-ce $(. /etc/os-release; echo $VERSION_CODENAME) main" | sudo tee /etc/apt/sources.list.d/ht-hotspot-ce.list
sudo apt update
sudo apt install ht-hotspot-ce
sudo ht-hotspot-setup --wan eth0 --lan eth1      # your internet and hotspot interfaces
```

`ht-hotspot-setup` takes the same options as `tools/lab/setup-lab.sh` (`--check`, `--lan-ip`,
`--dns`, the Wi-Fi access point options, ...). Compare the key's fingerprint with the one
HTREASURE LTD publishes (`ht-hotspot-ce.fingerprint`) before trusting it.

**Updates:** `sudo apt update && sudo apt upgrade`. On a machine that is already set up the
package backs up first, applies the new version with the saved network settings, restarts
the services and checks them (`ht-hotspot-upgrade`). If that fails, apt says so and prints
the command that puts the backup back: `sudo ht-hotspot-upgrade --restore <backup folder>`.

**Going back to an earlier version:** `sudo apt install ht-hotspot-ce=<version>` (see
`apt list -a ht-hotspot-ce`), then restore the backup made before the upgrade if the
database changed.

**A machine installed from a git checkout** (setup-lab.sh / upgrade.sh) can move to the
package: add the repository and `sudo apt install ht-hotspot-ce`. Setup sees the existing
installation and applies the package version with the saved settings and data. From then on
use apt; do not also run upgrade.sh from the old checkout.

## Building the packages

On a machine (or container) of each Ubuntu release you support:

```
sudo apt install git composer nodejs npm php-cli php-xml php-intl php-mbstring php-curl \
    build-essential autoconf automake libtool gengetopt libssl-dev libjson-c-dev pkg-config dpkg-dev
git clone https://github.com/HTREASURE-LTD/ht-hotspot-ce.git && cd ht-hotspot-ce
packaging/build-debs.sh --chilli         # on 26.04: ht-hotspot-ce_*_all.deb + coova-chilli_*~resolute_amd64.deb
packaging/coova-chilli/build-deb.sh      # on 24.04: coova-chilli_*~noble_amd64.deb
```

The ht-hotspot-ce package is the same file for both releases, so build it once. The version
is the app version plus the commit time and hash (e.g. `4.0.0~alpha.1+202611300705.g1a2b3c4`),
so every newer commit is an upgrade for apt.

## Publishing the repository (GitHub Pages)

The repository is signed with **your** GPG key. Keep the private key offline or on your own
machine with a passphrase; it is never added to this git repository, and whoever has it can
publish software that every hotspot using the repository will install.

Once, create the key:

```
gpg --quick-generate-key "HT Hotspot CE packages <packages@your-domain>" rsa4096 sign 3y
gpg --armor --export-secret-keys "HT Hotspot CE packages" > ~/ht-hotspot-ce-signing-key.asc   # back this up somewhere safe, offline
```

For each release:

```
git worktree add ../ht-apt gh-pages          # first time: git worktree add -b gh-pages ../ht-apt
packaging/apt-repo/publish.sh --key "HT Hotspot CE packages" --debs packaging/dist --repo ../ht-apt
cd ../ht-apt && git add -A && git commit -m "Publish packages" && git push origin gh-pages
```

In the repository's GitHub settings, Pages serves the `gh-pages` branch at
`https://htreasure-ltd.github.io/ht-hotspot-ce/`. A private GitHub repository needs a plan
that allows Pages; otherwise host the folder on any HTTPS web server.
