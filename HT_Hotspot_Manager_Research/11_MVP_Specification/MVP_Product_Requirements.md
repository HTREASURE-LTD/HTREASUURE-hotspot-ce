# HT Hotspot Manager — MVP Product Requirements

**Status:** Draft for approval · **Date:** 2026-11-26 · **Target:** end of Phase 2 (about week 30 after GO), then a Nigeria paid pilot (Phase 3)

## 1. Problem and target users

Small Nigerian internet operators (micro-WISPs, voucher Wi-Fi operators in estates, hostels and campuses, and the installers who set them up) run MikroTik routers. They sell access with vouchers, but their tools have problems:

- **Mikhmon** has had no release since 2021.
- **RouterOS User Manager** has reported bugs with time and data limits and with voucher printing.
- **Cloud-only Kenyan SaaS** products take about 3% of revenue.
- **Nigerian tools** are new and unproven.

All of these tools stop working when the internet link or the power fails.

**Primary persona:** "Tunde", who runs 3 MikroTik hAP routers covering an estate and sells ₦500–₦10,000 vouchers through 4 shop agents. He manages everything from an Android phone.

**Secondary personas:**

- Installer/MSP managing 10–30 client sites.
- Guest-house owner offering free or paid Wi-Fi.

## 2. Goals and non-goals

**Goals (MVP):**

- Sell and enforce time, data and speed-limited access on MikroTik through a vendor-neutral portal.
- Work fully on-premises without internet.
- Optionally back up and manage through the HT cloud.
- Be installable by a non-expert in under 60 minutes.

**Non-goals (MVP):**

- Native mobile apps.
- PPPoE subscriber billing (WISP fixed-line).
- Non-MikroTik vendors.
- White-label.
- International payments.
- URL logging.
- HTTPS interception.

## 3. Success metrics (pilot)

- ≥ 10 paying pilot organisations.
- ≥ 70% of admins active weekly.
- Voucher authentication success ≥ 99.5%.
- Quota overshoot ≤ 1 interim interval.
- Install time median ≤ 60 min.
- Monthly churn < 5%.
- Support tickets ≤ 1 per customer per month after onboarding.

## 4. MoSCoW backlog (MVP = Must; pilot = Must + selected Should)

### Must have

| # | Requirement | Acceptance criteria |
|---|---|---|
| M1 | **Admin dashboard (PWA)**: mobile-first, works on 3G (< 300 KB initial JS gzipped), light and dark themes, WCAG 2.2 AA | Lighthouse performance ≥ 80 on a mid-range Android profile; installable PWA |
| M2 | **MikroTik integration**: RouterOS 7.22+ (tested set pinned) | Generated `.rsc` configures hotspot profile, RADIUS, walled garden, external login page, interim updates, incoming CoA and a WireGuard tunnel |
| M3 | **Router provisioning wizard**: preview, diff vs current export, backup command, rollback script, explicit approval | Never runs `/system reset-configuration`. Never changes existing LAN addressing unless the admin chooses to. Never opens Winbox/API/SSH to WAN. Detects existing hotspot, RADIUS or WireGuard config and asks. Secrets are never echoed to logs. |
| M4 | **FreeRADIUS 3.2 auth/accounting** on PostgreSQL | PAP/CHAP. Standard `rad*` tables. `acctuniqueid` dedup. Stale-session closer. |
| M5 | **Captive portal**: vendor-neutral, branded, EN, T&Cs acceptance, mobile responsive, valid TLS | Works with iOS/Android/Windows/macOS captive detection. RFC 8910 option 114 advertised where supported. |
| M6 | **Vouchers**: single and bulk, batches, serials, expiry, first-use or fixed validity | 10,000 codes generated in < 10 s. Codes stored hashed. Uniqueness guaranteed. |
| M7 | **Printable vouchers**: PDF sheets (A4 and 58/80 mm thermal), QR code login link | QR opens the portal with the code prefilled |
| M8 | **Plans/limits**: time, data, speed, device count, idle timeout | Enforced on RouterOS per the compiled VSAs |
| M9 | **User management**: staff/guest/temporary accounts, enable/disable, reset, extend | |
| M10 | **Session monitoring**: active users, disconnect (DM), usage per user | Disconnect takes effect within 5 s on a LAN |
| M11 | **Basic reports**: sales by day/product/agent, usage, sessions, CSV export | |
| M12 | **Sites and gateways**: multiple routers per organisation, health/last-seen | |
| M13 | **Security baseline**: Argon2id, MFA (TOTP), RBAC (org admin, site manager, cashier), audit log, rate limiting, CSRF/XSS/SQLi defences, secure headers | Independent pen test with no open High/Critical findings |
| M14 | **Backup and restore**: encrypted, scheduled, one-click restore | Restore drill passes on fresh hardware |
| M15 | **Installer**: Docker Compose bundle for Debian 13/Ubuntu 24.04 (amd64/arm64), first-run wizard | Signed bundle and checksum verification |
| M16 | **Deployment modes**: on-prem (Model A) and cloud (Model B, single region) | Same codebase with a feature flag |
| M17 | **Signed updates**: manifest, admin approval, rollback | Separate security and feature notices |

### Should have (pilot, Phase 3)

| # | Requirement |
|---|---|
| S1 | **Paystack** (operator's own secret key or subaccount; HT never holds funds), with HMAC-SHA512 webhook verification and transaction re-query |
| S2 | **Flutterwave** (transaction re-verification via API because its webhooks use only a static hash) |
| S3 | **Hybrid edge sync** (Model C): store-and-forward, offline limits, conflict rules |
| S4 | **Reseller/agent accounts**: credit balance, commission, voucher sales from a phone, receipts (SMS/WhatsApp share) |
| S5 | **Cash and bank-transfer recording** with cashier role and reconciliation |
| S6 | **SMS OTP login** via a Nigerian SMS aggregator (DND-route aware) |
| S7 | **GRASE importer** (dry run + report) |
| S8 | **NGN pricing and invoicing** for HT subscriptions; prepaid credits |

### Could have (post-pilot)

M-Pesa/MoMo/Airtel Money · OpenWrt/uspot adapter · Omada/UniFi adapters · email OTP · French/Hausa/Yoruba/Igbo/Swahili UI · white-label · multi-tenant MSP console · public API and webhooks · usage-based "speed after quota" bundles · PPPoE subscriber module.

### Will not have (initial release)

Native mobile apps · Kubernetes/microservices · Windows server support · browsing history logging · TLS interception · storage of raw card data · HT collecting end-user funds on behalf of venues.

## 5. Payment provider decision for the first commercial release

**Include Paystack in the pilot (S1); do not block the MVP on it.**

Reasons:

- Paystack's local fee is 1.5% + ₦100 (waived under ₦2,500), capped at ₦2,000, with next-day settlement.
- It supports split payments and subaccounts, and its webhooks are HMAC-SHA512 signed (Nigeria research; verify live).
- Many target operators sell cash vouchers through agents, so cash and agent sales (S4/S5) may matter more than online card payments. The pilot will measure this.

## 6. Non-functional requirements

| Area | Requirement |
|---|---|
| Performance | Edge (N100, 8 GB): 1,000 auth/min sustained, 500 concurrent sessions accounted, portal p95 < 500 ms on the LAN |
| Availability | Cloud 99.5% monthly (MVP). Edge continues serving authentication during cloud or WAN outages. |
| Resilience | Survives abrupt power loss (fsync, journaling FS, crash-safe PostgreSQL settings) and recovers automatically on boot |
| Bandwidth | Admin and portal usable at 256 kbps. Sync is compressed and incremental. |
| Privacy | No URL logging. MACs hashed at rest. Configurable retention. DPA templates. |
| Observability | Health endpoint, structured logs, remote diagnostics bundle (opt-in) |
| i18n | All strings externalised (EN at MVP) |
| Supportability | "Diagnose router" button runs read-only checks via the RouterOS REST API (7.1+) |

## 7. Out-of-scope risks to track

NCC licensing obligations of operators (the product will display guidance; the obligation sits with the operator) · Starlink plan terms (the onboarding check warns that resale requires the Priority plan) · MAC randomisation (cookie/token re-login instead of MAC).
