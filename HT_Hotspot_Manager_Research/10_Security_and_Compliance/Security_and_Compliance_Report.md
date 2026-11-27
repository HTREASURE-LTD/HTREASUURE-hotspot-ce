---
title: "Security and Compliance Report"
subtitle: "HT Hotspot Manager — HTREASURE LTD feasibility study"
date: "26 November 2026"
---

# Summary

HT Hotspot Manager handles identities, payment events and network control for many tenants. Its main risks are:

- **Cross-tenant data exposure.**
- **Compromise of routers through provisioning.**
- **Abuse of payment webhooks.**
- **Regulatory non-compliance** (NDPA, UK/EU GDPR, POPIA, Kenya DPA, telecom and payment rules).

The controls below are mandatory for the MVP. Items marked ⚖ need professional legal or regulatory advice.

# 1. Security architecture controls

| Area | Control |
|---|---|
| Transport | TLS 1.2+ (1.3 preferred) everywhere, HSTS, valid certificates on portal domains. **No HTTPS interception or TLS impersonation.** |
| RADIUS | RadSec (TLS) or RADIUS inside WireGuard only. Per-NAS 32+ character random secrets, stored encrypted. `Message-Authenticator` required (Blast-RADIUS CVE-2024-3596, fixed in FreeRADIUS ≥ 3.2.5). Never expose UDP 1812/1813/3799 publicly. |
| Management tunnels | WireGuard, initiated by the gateway or edge (works behind CGNAT). Per-device keys. Key rotation on decommission. |
| Identity | Argon2id password hashing. TOTP MFA (mandatory for org admins and platform staff). WebAuthn later. Session timeouts. Device/session list with revoke. |
| Authorisation | RBAC: platform admin, org admin, site manager, WISP operator, reseller, cashier, support (time-boxed and audited access to tenant data), end customer. Object-level checks on every API call. |
| Tenant isolation | `org_id` on every row plus PostgreSQL Row-Level Security. Separate DB roles. Automated cross-tenant access tests in CI. |
| Secrets | Envelope encryption (KMS or age). No secrets in logs, URLs or `.rsc` previews (secrets are shown masked and inserted only at apply time). Rotation runbooks. |
| Web app | OWASP ASVS L2 target. CSRF tokens / SameSite cookies, output encoding and CSP (no inline script), parameterised queries/ORM, SSRF allow-lists for webhooks and router API calls, rate limiting and brute-force lockout (portal, admin, voucher entry), strict redirect allow-list on the captive portal (no open redirects via `dst`/`link-orig`). |
| Vouchers | High-entropy codes (≥ 40 bits for printed codes; rate limiting compensates for short codes). Stored as HMAC hashes. Ed25519-signed offline vouchers. Single-use state machine. |
| Payments | No card data stored or processed by HT (PCI DSS SAQ-A scope only for hosted checkout). Webhook signature verification (Paystack HMAC-SHA512) **and** server-side re-verification by reference (mandatory for Flutterwave and M-Pesa, whose callbacks are not signed). Idempotency keys. |
| Router provisioning | Generated scripts never open management services to the WAN, never factory-reset, never install unofficial firmware, and always show a preview, diff and backup command before admin approval, with a rollback script. API credentials use least privilege (a dedicated RouterOS group). |
| Supply chain | Dependabot/Renovate. `composer audit`/`npm audit`/`govulncheck` per stack. CycloneDX SBOM per release. Container image scanning (Trivy/Grype). Pinned base images. |
| Releases and updates | Signed release artefacts and update manifests (Sigstore/cosign or minisign). Separate security and feature channels. Admin approval before apply. Automatic DB backup before upgrade. Rollback. |
| Logging and audit | Append-only audit log (who, what, when, tenant). Security events forwarded to monitoring. No browsing history or URL logs. |
| Backups and DR | Encrypted backups (edge and cloud), off-site copy, quarterly restore drills. RPO 24 h (edge) / 15 min (cloud). RTO 4 h (cloud). |
| Incident response | Documented IR plan, severity matrix, 72-hour regulator notification workflow (NDPA s.40, UK GDPR Art. 33), customer notification templates, security advisory history page. |
| Testing | SAST, DAST in CI. Independent penetration test before the pilot and annually after. Bug bounty after Phase 4. |

# 2. Privacy by design

- **Data minimisation.** Collect only what access control and billing need: voucher code, optional phone or email for OTP and receipts, session accounting. **Do not log URLs or DNS queries.**
- MAC addresses are hashed at rest after a session ends. Remember that MAC randomisation (iOS 14+/18, Android 10+/12) makes MACs unreliable identifiers anyway.
- Configurable retention (defaults in `Database_Architecture.md` §6). Deletion and export tools for data-subject requests.
- Marketing consent is separate, opt-in and unticked (UK ICO position on the soft opt-in for Wi-Fi sign-ups).
- Role split: **the operator (venue/WISP) is the controller** of end-user data, and **HTREASURE is the processor**. HTREASURE is controller only for its own customer (billing) data. A DPA template is provided to every customer.

# 3. Regulatory requirements (by jurisdiction)

| Law / regime | Relevance to HT | Key obligations | Advice needed |
|---|---|---|---|
| **UK GDPR + DPA 2018 + PECR** | HTREASURE is UK-established | Art. 28 processor terms, records of processing, DPIA for large-scale monitoring, ICO fee registration, 72 h breach notification, international transfer mechanisms (IDTA/Addendum) | ⚖ DPA templates; transfer risk assessments |
| **EU GDPR + ePrivacy** | EU customers | Same; EU representative (Art. 27) if no EU establishment and processing is not occasional | ⚖ |
| **Nigeria NDPA 2023 + GAID 2025** | Nigerian end-user data | Possible DCPMI registration (₦10k/₦100k/₦250k tiers), annual compliance audit returns by 31 March, DPO, DPIA, 72 h breach notice to NDPC, cross-border transfer basis (UK hosting) | ⚖ tier, transfer basis, whether to host in-country |
| **South Africa POPIA** | SA expansion | Information Officer registration with the Information Regulator, operator agreements, cross-border conditions (s.72) | ⚖ |
| **Kenya Data Protection Act 2019** | Kenya expansion | ODPC registration of controllers/processors (thresholds), DPIA, cross-border restrictions | ⚖ |
| Ghana Act 843; Uganda DPPA; Rwanda Law 058/2021; Tanzania PDPA 2022 | Expansion | Registration with national DP authorities; some have localisation tendencies | ⚖ per country |
| **Telecommunications** | Operators reselling access | Nigeria NCC: commercial hotspot operators need an ISP licence and hotspot registration (guideline text); Class licence for some retail activity. UK: generally no licence for venue Wi-Fi; IPA retention only if a notice is served. US: CALEA generally not applicable to patron Wi-Fi (verify). | ⚖ who bears the licence; HT terms allocate it to operators |
| **Payments** | Operators' end-user payments | HT never holds funds; operators use their own merchant accounts. Avoids CBN PSSP licensing (₦100 m reported minimum capital) and UK EMR/PSR authorisation. | ⚖ confirm the split/subaccount model |
| **Consumer protection** | End-user terms on portal | Clear pricing, refunds policy, T&Cs (Nigeria FCCPA 2018; UK CRA 2015/DMCC Act 2024) | ⚖ templates |
| **Lawful interception / retention** | Requests to operators or HT | Retain only what the law requires; legal-request procedure; transparency | ⚖ Nigeria Cybercrimes Act / NCC |

# 4. Compliance roadmap

| Phase | Activity |
|---|---|
| 0 | Legal opinions (UK and Nigeria). DPA and ToS templates. Trademark search. DPIA draft. Choice of hosting region (UK/EU at MVP; evaluate Africa-region hosting for NDPA, e.g. Lagos/Johannesburg data centres). |
| 2 | ICO fee registration. Security policies. Pen test. SBOM pipeline. IR plan. |
| 3 | NDPC registration (if DCPMI). Nigerian processor addendum. Pilot DPIA sign-off. |
| 4 | ISO 27001-aligned ISMS (certification optional, later). Status page. Advisory history. |
| 6 | Per-country registrations (Kenya ODPC, SA Information Regulator) before launch. |

# 5. Residual risks

- Ambiguity over NCC licensing for venues (operator-side).
- Cross-border transfer basis for Nigerian data hosted in the UK.
- Payment-provider account freezes affecting operators.
- Vendor firmware vulnerabilities outside HT's control. HT can only recommend and pin tested firmware versions.
