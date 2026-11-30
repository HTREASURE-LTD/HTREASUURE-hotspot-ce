# HT Hotspot CE: lab setup and test guide

`setup-lab.sh` builds a complete test hotspot on **one Ubuntu 26.04 LTS machine with two network interfaces** (24.04 LTS also works). Use a dedicated mini PC or a VM, **never a production server**: the script reconfigures networking.

```
 Internet / router ── [WAN] HT Hotspot CE gateway [LAN] ── access point ── phones / laptops
                         MariaDB 11.8 · FreeRADIUS 3.2 · CoovaChilli 1.10 · Apache + PHP 8.5
```

## What you need

- A PC, mini PC or VM with **2 network ports** and Ubuntu Server 26.04 LTS (or 24.04 LTS), with SSH access through the **WAN** port.
- A Wi-Fi **access point** (or a router in AP/bridge mode) with its **own DHCP turned off**, plugged into the **LAN** port.
- A phone and a laptop to test with.
- About 15 minutes. The script downloads packages and builds CoovaChilli from source.

VM users: give the VM two NICs. The LAN NIC needs a bridged or internal network that the AP (or a second test VM) can reach.

## Supported releases

| Ubuntu | PHP | MariaDB | FreeRADIUS |
|---|---|---|---|
| **26.04 LTS** (recommended) | 8.5 | 11.8 | 3.2.8 |
| 24.04 LTS | 8.3 | 10.11 | 3.2.5 |

The script detects the release and picks the matching packages. Other releases are refused.

## Install with apt (recommended)

HT Hotspot CE is packaged for Ubuntu 24.04 and 26.04: add its signed apt repository, then
`sudo apt install ht-hotspot-ce` and `sudo ht-hotspot-setup --wan <internet> --lan <hotspot>`.
Updates come with `sudo apt upgrade` (backup first, then the new version is applied and
checked). See [packaging/README.md](../../packaging/README.md) for the repository, the
commands and how the packages are built and published. The steps below install from a git
checkout instead.

## Install

```bash
git clone https://github.com/HTREASURE-LTD/ht-hotspot-ce
cd ht-hotspot-ce
ip -br link                                  # find your interface names
sudo ./tools/lab/setup-lab.sh --wan enp1s0 --lan enp2s0
sudo -u www-data php /usr/share/grase/symfony4/bin/console grase:first-run   # create the admin account
```

Options:
- `--lan-ip 10.1.0.1` sets the hotspot gateway address (the network is /24).
- `--dns "1.1.1.3 1.0.0.3"` sets the client DNS servers.
- `--steps app,freeradius` re-runs individual steps.

Re-running is safe. Secrets are kept in `/etc/ht-hotspot-ce/lab.env` and the log is at `/var/log/ht-hotspot-ce-setup.log`. To upgrade later, use `upgrade.sh` (see *Upgrading*).

**Safety checks.** The script refuses to use the interface carrying the default route, or the one your SSH session uses, as the LAN.

## Upgrading

```bash
cd ~/ht-hotspot-ce
sudo ./tools/lab/upgrade.sh                  # latest version of this branch
sudo ./tools/lab/upgrade.sh --ref <tag>      # a specific release, branch or commit
```

The script:
1. Refuses to run if the checkout has local changes.
2. Runs the new version's pre-flight checks (`setup-lab.sh --check`: interfaces, Wi-Fi adapter, no DHCP client on the hotspot LAN). If one fails, it stops **before changing anything** and says how to fix it.
3. Shows the list of changes and asks before going on.
4. Backs up the database and all HT Hotspot CE configuration to `/var/backups/ht-hotspot-ce/<date-time>/`. It keeps the last 5 backups (`--keep N` to change).
5. Updates the checkout and re-runs `setup-lab.sh` with the same network settings (saved in `/etc/ht-hotspot-ce/network.env`). Database migrations run. Users, groups, history, secrets and the admin login are kept.
6. Restarts the services and checks them: services running (including the Wi-Fi access point), the hotspot LAN has no address of its own, database schema up to date, admin page answering.

Setup waits up to 5 minutes when Ubuntu's automatic updates are using the package manager, and a package-list refresh that cannot reach the mirror gives up after 10 minutes instead of hanging.

If anything fails, it prints the command that puts everything back:

```bash
sudo ./tools/lab/upgrade.sh --restore /var/backups/ht-hotspot-ce/<date-time>
```

A restore **replaces** the database with the backup, so anything recorded after it (new users, sessions) is lost. On Proxmox, also take a snapshot before big upgrades: `pct snapshot <CTID> pre-upgrade`.

Other options: `--steps app` re-applies only part of the install, `--no-pull --force` re-applies the current code, `--yes` skips the questions.

The first time, if your checkout predates `upgrade.sh`, run `git pull` once by hand. Then run `sudo ./tools/lab/upgrade.sh --force`.

## What it sets up

| Component | Details |
|---|---|
| MariaDB | Database `grase`, user `grase` (random password), stock install schema + all migrations |
| App | `/usr/share/grase/symfony4`, `APP_ENV=prod`, unique `APP_SECRET`, assets built with Encore |
| FreeRADIUS 3.2 | Site `hotspot` on **127.0.0.1 only**, SQL module, GRASE Perl quota engine, attempted passwords **not** logged |
| CoovaChilli 1.10 | Built from source, `/etc/chilli.conf`, systemd unit `ht-hotspot-chilli`, DHCP on the LAN |
| Network | IP forwarding, firewall + NAT unit `ht-hotspot-nat` (`/usr/local/sbin/ht-hotspot-firewall`: hotspot LAN traffic only through CoovaChilli), LAN interface with no IP (netplan `60-ht-hotspot-lan.yaml`) |
| Apache + PHP-FPM | App at `/grase`, `/` redirects there; `www-data` may run `chilli_query` via sudo |
| Cron | `grase:cron:runner` every 5 minutes |

## Test checklist

Before you start, in the admin (`http://<gateway WAN IP>/grase/`):
- Create a **group "Test 50MB"** with a 50 MB data limit.
- Create a **group "Test 10min"** with a 10-minute time limit.
- Create one user in each.

| # | Test | How | Pass if |
|---|---|---|---|
| 1 | Portal redirect | Join the AP's Wi-Fi with a phone | The phone shows **"Sign in to network"** by itself and opens the login page. Opening any `http://` site also lands there |
| 1b | HTTPS redirect | Before logging in, open an `https://` site that is not in the browser's HSTS list (e.g. `https://example.com`) | Certificate warning, then the login page after accepting it (see *HTTPS and captive portals* below) |
| 2 | Login | Log in with the 10-minute user | Internet works; user appears on **Sessions** |
| 3 | Time limit | Wait 10 minutes | Disconnected; logging in again is refused with a time-limit message |
| 4 | Data limit | Log in as the 50 MB user, download about 60 MB | Cut off around 50 MB |
| 5 | Admin disconnect | Sessions → log the client out | Client loses access within seconds and is redirected to the portal |
| 6 | Wrong password | Enter a bad password at the portal | Clear error, no access; `radpostauth` shows `[redacted]`, not the password |
| 7 | Free login | Settings: enable the auto-create ("accept terms") group, then use the portal's free-login button | Access without a voucher |
| 8 | Power cut | Pull the gateway's power, boot again | All services start; users can log in; no accounts lost |
| 9 | Admin security | 5 wrong admin passwords | Login throttled; failures listed in **Audit log** |
| 10 | Upgrade | Restore a real GRASE 4.0-dev/3.x database dump, run `grase:db:upgrade-migration-metadata` then `doctrine:migrations:migrate` | Users and history intact; old admin passwords work and are re-hashed |

Record the results, and any errors with the diagnostics output below, in the release issue.

## HTTPS and captive portals

No captive portal can redirect an `https://` page invisibly. HTTPS exists to stop exactly that. HT Hotspot CE handles HTTPS the same way commercial hotspots do:

1. **Automatic sign-in (main path).** When a phone joins the Wi-Fi it checks a plain-HTTP address (Android `connectivitycheck.gstatic.com`, Apple `captive.apple.com`, Windows `msftconnecttest.com`). CoovaChilli redirects that check, and the phone pops up **"Sign in to network"** with the login page. Users never need to type an address.
2. **HTTPS interception (`redirssl`).** If someone opens an `https://` site before logging in, CoovaChilli answers with the certificate in `/etc/ht-hotspot-ce/tls/` and redirects to the login page. The browser first shows a certificate warning. Sites with HSTS (Google, Facebook, banks) cannot be clicked through. Their page fails, and the phone's own sign-in prompt is the way in.
3. **Captive Portal API (RFC 8910/8908), not yet enabled.** Newer Android and iOS can read the login address straight from the DHCP lease, avoiding both problems. CoovaChilli 1.10 supports it (`captiveportalapi_uri`), but phones only accept it with a **valid HTTPS certificate on a real hostname** (for example `portal.<your-domain>`). This needs a domain name and a certificate, so it is left for deployment.

Users with Android "Private DNS" or iCloud Private Relay turned on may not get the sign-in prompt until they log in.

## Paid access (Paystack / Flutterwave)

Customers can buy a plan on the login page and pay in naira; they get a voucher
and are logged in once the provider confirms the full amount.

1. **Settings > Payments**: switch it on and paste a secret key. Start with a
   **test** key (`sk_test_…` for Paystack, `FLWSECK_TEST-…` for Flutterwave);
   the page shows "Test mode" until you use live keys. Keys are never shown
   again, logged, or listed under Advanced settings.
2. **Payments > Plans for sale**: add plans (name, price in ₦, group). The
   group sets the voucher's time, data and speed limits.
3. Test with the provider's test cards from a phone on the hotspot.

`chilli.conf` lets customers reach `.paystack.com`, `.paystack.co` and
`.flutterwave.com` before logging in. Some banks show a one-time-password page
on their own domain; if a card payment stops there, bank transfer or USSD on
the checkout page still works. Webhooks are optional and need the gateway to
be reachable from the internet (HTTPS); the customer's return to the portal
confirms payments without them.

## Wi-Fi adapter as the hotspot LAN

If `--lan` is a Wi-Fi adapter (a USB dongle such as `wlx…`), setup runs it as an
access point with hostapd, so phones connect straight to it:

```bash
sudo ./setup-lab.sh --wan wlp1s0 --lan wlx7cc2c60b633e --ap-ssid "HT Hotspot" --yes
```

- The network is open by default; the captive portal does the login. Add
  `--ap-pass 'at-least-8-chars'` for WPA2, `--ap-open` to remove it again.
- `--ap-country` (default `NG`) and `--ap-channel` (default `6`) set the radio rules.
- Settings are kept in `/etc/ht-hotspot-ce/ap.env`, so re-runs and `upgrade.sh` keep them.
- The adapter must support AP mode: `iw phy $(cat /sys/class/net/<iface>/phy80211/name) info`
  must list `* AP` under "Supported interface modes". Setup checks this and stops if not.
- Ubuntu may already configure the adapter as a Wi-Fi client in
  `/etc/netplan/50-cloud-init.yaml`. Setup stops and tells you to delete that
  interface's entry (keep your internet interface), run `sudo netplan apply`, and
  re-run. It never edits that file itself.
- Service: `ht-hotspot-ap` (`journalctl -u ht-hotspot-ap`). `--no-ap` leaves the
  adapter to you.

A wired LAN port to a separate access point usually gives better range and speed.

## Site visits

**Sessions > Site visits** shows which sites logged-in customers opened: voucher, device
(MAC), site name, when and how often. Filter by voucher, site and dates; download as CSV.

- The gateway runs its own DNS resolver for hotspot clients (`ht-hotspot-dns`, dnsmasq on
  `tun0`), forwarding to the DNS servers you chose. The firewall sends every hotspot DNS
  query there, whatever server a device asks, and refuses DNS over TLS (port 853).
- `/usr/local/sbin/ht-hotspot-site-visits` (cron, every minute) reads new lines of
  `/var/log/ht-hotspot-ce/dns.log` and files each query under the session that had that IP.
  Queries before login are not kept. One row per voucher, site and hour.
- Most sites use HTTPS: you see the site (`facebook.com`), not the pages. Phones also look up
  sites in the background. A VPN, or a browser's own secure DNS set to a fixed provider, is
  not recorded.
- Superadmins can switch recording off and set how long records are kept (default 90 days).
  While it is on, the login page says: "This Wi-Fi keeps a record of the websites visited,
  for N days." Check what the law requires of you (in Nigeria, the NDPA 2023).
## Walled garden

**Settings > Walled garden** lists sites customers can open before they log in (your
website, a menu, a bank's payment page). Enter a domain (it includes its subdomains), a
link, an IPv4 address or an IPv4 network.

- An added site works at once; nobody is logged out (CoovaChilli reloads its settings).
- A removed site keeps working until CoovaChilli restarts. The page shows a
  **Restart gateway now** button for that, which logs everyone out (their time and data
  are kept; remembered devices reconnect by themselves).
- Up to 25 sites. The list is kept in `/etc/ht-hotspot-ce/walled-garden.list` and in the
  database, and re-applied by setup and upgrades.
- The web app applies changes through `/usr/local/sbin/ht-hotspot-walled-garden` (allowed
  in `/etc/sudoers.d/ht-hotspot-ce`), which checks every entry again.

## Two-step login for staff

Each staff member can turn on **Two-step login** in their account menu (top right): after
the password they type a 6-digit code from an authenticator app (Google Authenticator,
Microsoft Authenticator, Authy...). They get 8 one-time recovery codes for a lost phone.

- Superadmins can **require** it for all staff and **reset** it for someone who lost their
  phone (Admin > Staff accounts). Five wrong codes log the person out; each code works once.
- Secrets are stored encrypted with a key derived from `APP_SECRET` in
  `/usr/share/grase/symfony4/.env.local`. If you rotate `APP_SECRET`, everyone has to set
  two-step login up again (recovery codes still work).
- Locked out completely (lost phones and recovery codes)? On the server:
  `sudo -u www-data php /usr/share/grase/symfony4/bin/console grase:two-step:reset <username>`
## Devices per voucher

In **Groups**, "Devices at the same time" limits how many phones or laptops can be online
with one account of that group at once (empty = no limit). A second device gets "This
voucher is already in use on another device" on the login page.

- Sent to FreeRADIUS as `Simultaneous-Use` (radgroupcheck). Setup replaces FreeRADIUS's
  stock count query (`tools/lab/freeradius/simul-queries.conf`): it counts only *other*
  devices with a session that reported in the last 3 minutes, so a phone that reconnects
  is never refused because of its own old session, and a session that died without
  logging off stops counting after 3 minutes.
## Blocked sites

**Settings > Blocked sites** lists domains hotspot customers cannot open (each includes
its subdomains). Add several at once, or use the ready-made lists (betting, video
streaming, computer and phone updates). Adult and malware sites are already filtered by
the default DNS servers (1.1.1.3 / 1.0.0.3).

- The hotspot DNS (`ht-hotspot-dns`) answers blocked names with the gateway. Plain
  `http://` sites then show a "blocked" page; `https://` sites fail with the browser's own
  error (a certificate can't be faked).
- Changes apply at once: `/usr/local/sbin/ht-hotspot-blocklist` (sudo, validates every
  domain) writes `/etc/ht-hotspot-ce/dnsmasq-blocked.conf`, checks it with
  `dnsmasq --test` and restarts the hotspot DNS (under a second; nobody is logged out).
- Payment providers and walled-garden sites can't be blocked. Up to 2000 domains.

## Opening hours

Settings > Opening hours limits the Wi-Fi to set hours per day. Outside them
the portal says the Wi-Fi is closed and shows today's hours; anyone online at
closing time is logged out then (FreeRADIUS `Login-Time` on every group, which
also cuts the session timeout to closing time). Vouchers keep their remaining
time and data. Hours that close after midnight (22:00 to 02:00) carry on into
the next day. Changes apply from each customer's next login.

FreeRADIUS uses the server's clock, so set the server to your time zone first:

```
sudo timedatectl set-timezone Africa/Lagos
sudo systemctl restart freeradius
```

The page warns when the server is still on UTC.

## Free daily trial

**Settings > Free trial** puts a "Try free for N minutes" box on the login page. Each phone
gets its own free account (by its Wi-Fi MAC address, no password to type) in the "Free trial"
group, limited to N minutes per day (FreeRADIUS `Max-Daily-Session`, reset at midnight) and
the trial speed you set. When the day's time is used up, the phone is told to use a voucher,
buy access or come back tomorrow. Customers accept your terms of use first, if you set any.

## Voucher by SMS (Termii)

**Settings > SMS** texts a paid voucher to the customer. Enter your Termii API key (it is
saved on the hotspot only and never shown again), your approved sender ID and the route
(DND reaches numbers on Do-Not-Disturb, which most Nigerian lines are). Use "Send test" to
check it. The pay form on the portal then has an optional phone number; once the payment is
confirmed the customer gets one SMS with the voucher (or, for a top-up, which voucher was
topped up). If an SMS fails, the payment still completes and the voucher is on the
customer's screen; Payments shows "SMS sent" or "SMS failed" for each one. The hotspot
needs internet access to reach Termii (it is the server that sends, not the customer).

### By WhatsApp

**Send vouchers by** chooses SMS, WhatsApp, or both. WhatsApp messages go through Termii's
WhatsApp channel from the WhatsApp number linked to your Termii account: first connect a
WhatsApp device in the Termii dashboard, then enter its **WhatsApp device name** exactly as
the dashboard shows it. WhatsApp alone needs no SMS sender ID. With both, the customer gets
the voucher twice and it counts as sent if either one arrives; Payments shows "SMS sent",
"WhatsApp sent" or "SMS + WhatsApp sent", and the badge's tooltip has each one's result.
WhatsApp messages keep accented letters (SMS turns them plain to fit one message).

## Daily sales email

**Settings > Daily email** emails the day's sales to up to 5 addresses at a time you choose
(server time). The email has the day's total and payments, top-ups, sales by plan, the day
before for comparison, customers, sessions and data used, and any failed payments or
voucher SMS. It is sent through your own email account over SMTP. For Gmail: server
`smtp.gmail.com`, STARTTLS, port 587, your Gmail address, and an app password (Google
Account > Security > App passwords). The password is saved on the hotspot only and never
shown again. "Preview" shows today's email and "Send today's email now" sends it at once.
Cron checks every 5 minutes and sends it once a day; if sending fails (no internet, wrong
password) it tries again on the next run. From the command line:
`sudo -u www-data php bin/console grase:daily-email:send --now [--date YYYY-MM-DD]`.


## Email alerts

**Settings > Email alerts** emails you when something goes wrong, through the same SMTP
server as the daily email (set that up first). Checked every 5 minutes by cron
(`grase:alerts:run`):

- the nightly backup failed, or the last one is more than 36 hours old;
- disk space is running low;
- CoovaChilli, FreeRADIUS or MariaDB stopped (if MariaDB itself is down the hotspot cannot
  read its settings, so that email only goes out if it comes back);
- online payments keep failing (3 or more in 24 hours and none succeeded);
- online sales today are far below normal: under the share you set (default 30%) of the
  average for the same weekday up to the same time over the last 4 weeks. It needs 2 weeks
  of online sales, and stays quiet while normal by that time is under N2,000. Cashier
  voucher sales are not counted (the hotspot does not know which printed vouchers were sold).

You get one email when a problem starts (or gets worse), a reminder once a day while it
lasts, and one when it is fixed. Leave "Send alerts to" empty to use the daily email's
recipients. "Send a test alert" sends a sample with whatever is wrong right now.

## Nightly backup

Every night at 02:17, `/usr/local/sbin/ht-hotspot-backup` saves the database and the
configuration to `/var/backups/ht-hotspot-ce/nightly/<date-time>/` and keeps the newest 14.
The dashboard's System health panel shows the last result. When a backup fails, the panel
shows the reason (for example `Unknown database`, `Can't connect to local server`, or not
enough disk space), and the same line goes to the system log (`journalctl -t ht-hotspot-backup`).
A failed attempt leaves nothing behind, so it never pushes out a good backup. To run one now
and see the result: `sudo /usr/local/sbin/ht-hotspot-backup`.

**Admin > Backups** lists the nightly backups and those upgrade.sh made, has a "Back up now"
button, and downloads any backup as one `.tar` file (database, settings and the software
version). Keep downloads safe: they hold every password and key. To restore a downloaded
backup (on this machine, or a new one set up with setup-lab.sh):

```
sudo mkdir -p /var/backups/ht-hotspot-ce/restore
sudo tar -xf ht-hotspot-backup-YYYYMMDD-HHMMSS.tar -C /var/backups/ht-hotspot-ce/restore
sudo ./tools/lab/upgrade.sh --restore /var/backups/ht-hotspot-ce/restore
```

Nightly backups made before this version have no `commit` file, so upgrade.sh will not
restore them as they are (the page marks them "older format").

## Cashier end-of-day report

**Vouchers > End of day** shows, for a day, every voucher batch each staff account made:
time, plan, how many, price each and value, and how many have been used. The total per
cashier is the cash they should hand over. Cashiers see only their own; admins see everyone
or pick one cashier. **Print** opens an A4 sheet per cashier with the batches, the cash
expected, and lines for the cash counted, the difference and two signatures. Batches made
without a price are listed but not counted; online payments are on the Payments page.

## Portal languages

The captive portal (login, payment and blocked-site pages) is in English, Nigerian Pidgin,
Yoruba, Hausa and Igbo. Customers pick a language at the top of the page; the choice is
remembered on their phone for a year. Without a choice, the phone's own language is used
when it is one of these, else English. Your own text (business name, welcome message, plan
names, terms) is shown as you wrote it. Admin pages stay in English.

The Pidgin, Yoruba, Hausa and Igbo wording has not yet been checked by native speakers:
`docs/portal-translations-review.csv` lists every message with the English and the four
translations, for a reviewer to correct. The texts are in
`files/usr/share/grase/symfony4/translations/{messages+intl-icu,js}.<pcm|yo|ha|ig>.xlf`.

## Portal announcement

**Settings > Announcement** puts a short message (up to 280 characters) under your name and
welcome message on the login page: an offer ("Weekend 2 GB now ₦800"), news, or a notice.
Choose how it looks (offer in your accent colour, information, or notice) and, if you like,
the first and last day to show it (server time). It is shown as plain text, exactly as
written, in every portal language.

## Fair use

**Settings > Fair use** slows customers who use a lot of data in an hour, so one heavy user
cannot fill the internet line. Set the allowance per hour (e.g. 500 MB), the slow speed
(e.g. 512/256 kbps) and for how long (e.g. 30 minutes); apply it always, or only while the
line is busy (its download rate above a share of the line speed you enter). Every minute
`grase:fair-use:run` (cron) samples each logged-in session's data use, slows sessions over
the allowance with `chilli_query update` and puts the plan's own speed back when the time is
up. A slowed customer keeps their time and data limits; after a slowdown their allowance
starts again. The page lists who is slowed now (with "Restore now") and recent slowdowns.

## Customer feedback

After logging in, customers see "How is the Wi-Fi?" with five stars and an optional comment
(once a day per phone, in their portal language). Only customers who are online can send it:
the hotspot finds their session from the address the request comes from, so every rating
belongs to a real voucher, and sending again the same day replaces the earlier rating.
**Reports > Feedback** shows the average and number of ratings for the last 30 days (with the
30 days before), how many of each star, the average per week, and recent feedback (all, with
comments, or 1–2 stars only). A superadmin can switch the question off there.

## Diagnostics

```bash
systemctl status ht-hotspot-chilli freeradius apache2 php8.5-fpm   # php8.3-fpm on 24.04
sudo journalctl -u ht-hotspot-chilli -f          # gateway log
sudo chilli_query list                            # connected clients and their state
sudo systemctl stop freeradius && sudo freeradius -X   # watch each RADIUS request, Ctrl-C then start the service again
tail -f /usr/share/grase/symfony4/var/log/prod.log
radtest <user> <password> 127.0.0.1 0 "$(sudo grep RADIUS_SECRET /etc/ht-hotspot-ce/lab.env | cut -d= -f2)"
```

Common problems:
- **Running in a container (LXC/LXD/Incus, Proxmox CT).** Use a VM or bare metal if you can. In a container, the host must pass in `/dev/net/tun`, or CoovaChilli cannot start; the script stops and prints the exact host settings. `npm WARN tar TAR_ENTRY_ERROR EINVAL ... fchown` came from npm running as root in an unprivileged container; the asset build now runs as `www-data`, which avoids it.
- **Script shows `[1]+ Stopped`.** The job was suspended (Ctrl+Z), not failed. Type `fg` to resume it, or `kill %1` and run it again. To stop it, use Ctrl+C.
- **No portal redirect.** Check that the AP's DHCP is off (clients must get a `10.1.0.x` address) and that `chilli_query list` shows the client.
- **Login fails, "Reject" in `freeradius -X`.** Check the user's limits or expiry, and that FreeRADIUS reads the user from SQL.
- **No internet after login.** Check `sysctl net.ipv4.ip_forward` is 1 and `sudo iptables -t nat -S POSTROUTING` shows the MASQUERADE rule on the WAN interface.

### Proxmox: clients that are VMs on the same host

A VM (or another container) on the same Proxmox host used as a hotspot client
gets an IP address, shows as `dnat` in `chilli_query list`, and is never sent
to the login page. Its virtual network card leaves TCP/UDP checksums for the
receiver to fill in; CoovaChilli copies packets as they are, so the gateway
drops them (`nstat -az | grep TcpInCsumErrors` keeps going up). Phones on Wi-Fi
through a physical access point are not affected.

Fix: on the **Proxmox host**, turn off TX checksum offload on the CT's veth
interfaces. To test once: `ethtool -K veth<CTID>i1 tx off`. To keep it across
restarts, install the hookscript (100 = your CT ID):

```
mkdir -p /var/lib/vz/snippets
cp tools/lab/proxmox/ht-hotspot-hook.sh /var/lib/vz/snippets/
chmod 755 /var/lib/vz/snippets/ht-hotspot-hook.sh
pct set 100 --hookscript local:snippets/ht-hotspot-hook.sh
```

## Limitations (lab only)

- The admin and portal use plain HTTP. Add TLS before any real deployment.
- The admin interface is reachable from the WAN side. Firewall it if the WAN is untrusted.
- Not a replacement for proper Debian packaging, which is still to do for 4.x.

## Credits

FreeRADIUS quota modules (`freeradius/perl_modules`) are from GRASE Hotspot by Timothy White (GPL-3.0-or-later); see `freeradius/README.md`. CoovaChilli is GPL-2.0 and is built from https://github.com/coova/coova-chilli.
