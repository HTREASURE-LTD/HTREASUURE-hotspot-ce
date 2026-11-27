# FreeRADIUS configuration for HT Hotspot CE

Installed by `tools/lab/setup-lab.sh` onto FreeRADIUS 3.2 (Ubuntu 26.04 or 24.04; config in `/etc/freeradius/3.0` on both).

- `perl_modules/`, `dictionary.hotspot`: the GRASE quota and expiry engine, taken unchanged from
  [GraseHotspot/grase-conf-freeradius](https://github.com/GraseHotspot/grase-conf-freeradius)
  (commit `f0111ed`, 2020-09-04). Copyright (C) Timothy White, GPL-3.0-or-later.
- `mods-available/hotspot-sql`, `mods-available/hotspot-perl`, `sites-available/hotspot`: HT Hotspot CE configuration (GPL-3.0-or-later).

Differences from upstream GRASE:
- RADIUS listens on 127.0.0.1 only; upstream GRASE listened on every interface.
- Login attempts are logged without the password (`[redacted]`); upstream stored the attempted password.
- It uses the stock FreeRADIUS 3.2 accounting queries. The app migration `Version20261127120000` adds the IPv6 columns those queries need.
