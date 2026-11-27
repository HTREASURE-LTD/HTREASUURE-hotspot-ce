---
title: "Proposed System Architecture"
subtitle: "HT Hotspot Manager — HTREASURE LTD feasibility study"
date: "26 November 2026"
---

# Summary

A **new HTREASURE platform** is built as a **modular monolith**. The same codebase and container stack run in three places:

- **HT Cloud:** SaaS, multi-tenant (deployment Model B).
- **The HT Edge:** on-prem (Model A), or a local autonomous node synchronised with the cloud (Model C, hybrid).
- **Vendor adapters:** these configure customers' existing gateways. MikroTik comes first, OpenWrt/uspot second, then Omada and UniFi.

The gateway carries subscriber traffic. HT never does. FreeRADIUS 3.2 with the standard SQL schema is the authentication and accounting engine. No Kubernetes and no microservices are planned until measurable load requires them.

![System architecture](diagrams/system_architecture.svg)

# 1. Components

| # | Component | MVP implementation | Notes |
|---|---|---|---|
| 1 | Central management platform | Modular monolith: modules `tenancy`, `sites`, `gateways`, `catalogue`, `vouchers`, `access`, `sessions`, `payments`, `resellers`, `reports`, `notifications`, `billing`, `audit` | Clear module boundaries and an internal event bus, so modules can be extracted later |
| 2 | Captive portal engine | Server-rendered, lightweight (< 50 KB) per-site portal with branding, T&Cs, i18n; served from the edge (cached) and the cloud | Vendor-specific redirect handlers (MikroTik `link-login-only`, Omada/UniFi external portal APIs, uspot) |
| 3 | FreeRADIUS | 3.2.x, `sql` (PostgreSQL), `sqlcounter`, unlang policy; optional `rlm_rest` to the local HT policy endpoint | See `RADIUS_Integration_Architecture.md` |
| 4 | Database | PostgreSQL; schemas `ht`, `radius`, `sync`, `audit`; RLS | See `Database_Architecture.md` |
| 5 | Vendor adapters | Interface `GatewayAdapter { capabilities(), render_provisioning(), verify(), disconnect(), coa(), health() }` | MikroTik: `.rsc` + REST API (7.1+). uspot: UCI/ubus. Omada/UniFi: controller APIs. |
| 6 | Edge agent | Same image as cloud with `EDGE_MODE=1`; sync worker; local admin UI | Docker Compose on Debian 13/Ubuntu 24.04, amd64/arm64 |
| 7 | Billing and payment service | Operator payment connectors (Paystack, Flutterwave, later M-Pesa/MoMo/Stripe); HTREASURE subscription billing (Stripe/Paddle + Paystack NG entity) | Never stores card data; HT never holds end-user funds |
| 8 | Voucher service | Batch generation, HMAC-hashed codes, Ed25519 signatures for offline use, PDF/QR rendering | |
| 9 | Reporting and analytics | SQL views + materialised daily aggregates; CSV export | Read replica for cloud reports |
| 10 | Notifications | SMS (local aggregator), email, WhatsApp share links, web push | SMS is a pass-through cost |
| 11 | Device provisioning | Wizard: detect → preview → diff → backup → approve → apply → verify → rollback | |
| 12 | Secure tunnels | WireGuard hub in the cloud; gateway/edge-initiated | Solves CGNAT and dynamic IPs |
| 13 | Software updates | Signed manifests, channels (security/feature), admin approval, pre-upgrade backup, rollback | Integrates with the HTREASURE central version dashboard |
| 14 | Backup and recovery | Scheduled encrypted `pg_dump` + config; cloud WAL/PITR | |
| 15 | Monitoring and diagnostics | Prometheus-compatible metrics, structured logs, opt-in remote diagnostics bundle | |
| 16 | Multi-tenancy | Organisation hierarchy (platform → MSP → organisation → site) | |
| 17 | Reseller and MSP management | Reseller credit ledger, commissions, partner console (Phase 6 white-label) | |
| 18 | Customer self-service | End-customer portal (buy or top up, view usage), operator self-service billing | |

# 2. Deployment models

| | Model A — On-prem | Model B — Cloud SaaS | Model C — Hybrid |
|---|---|---|---|
| Where it runs | Edge only | Cloud only | Edge + cloud |
| Internet needed for admin | No (LAN) | Yes | No for essentials; yes for multi-site and online payments |
| Authentication during WAN outage | Yes | **No** (gateway cannot reach cloud RADIUS) | **Yes** |
| Online payments | Need WAN to gateway provider | Yes | Yes when online |
| Multi-site quotas | n/a | Exact | Exact online; bounded offline |
| Best for | Single-site, privacy-sensitive | Small venues with reliable WAN; international | African WISPs and voucher operators (default for Pro+) |

![Hybrid sync](diagrams/hybrid_sync.svg)

**Offline limitations (stated plainly):**

- New online payments cannot be verified while the WAN is down. Only cash and agent sales are recorded, flagged unverified until sync.
- Vouchers valid at several sites are **site-locked on first offline use**, preventing double spending.
- Edge autonomy is capped by `max_offline_hours` (default 72 h) and `max_offline_redemptions`.
- Cloud-side changes (new products, plan changes) do not reach a site until it reconnects.
- Cross-site usage counters may be briefly inconsistent and are reconciled on sync.

# 3. Technology stack evaluation

Scores are 1–5, weighted equally across the brief's criteria plus web-app productivity. Go scores within one point of Laravel and wins on resource use, so the recommendation uses both. Facts come from `15_Research_Evidence/oss_stack.md`. Version and end-of-life dates there are partly from search snippets and should be re-verified.

| Option | Security | Developer availability (NG/UK) | Hosting cost | Maintainability | Performance | Ecosystem | LTS | Resources | Deploy simplicity | Low-cost HW | Web-app productivity (MVP speed) | Total /55 |
|---|---|---|---|---|---|---|---|---|---|---|---|---:|
| **Laravel / PHP 8.4+** | 4 | 5 | 5 | 4 | 3 | 5 | 4 (Laravel 13: security fixes to Mar 2028) | 4 | 4 | 4 | 5 | **47** |
| Node.js / TypeScript (NestJS/Fastify) | 4 | 5 | 4 | 4 | 4 | 5 | 4 (Node LTS 30 months) | 3 | 4 | 3 | 4 | 44 |
| Python / FastAPI (or Django) | 4 | 4 | 4 | 4 | 3 | 5 | 4 | 3 | 4 | 3 | 4 | 42 |
| Go | 5 | 2 | 5 | 4 | 5 | 4 | 4 (two newest releases supported) | 5 | 5 | 5 | 2 | 46 |

**Recommendation: Laravel (PHP 8.4/8.5) for the platform, with small Go components where low resource use matters** (the edge sync agent and a router health prober). Reasons:

1. The largest pool of affordable developers in Nigeria and the UK. Marketplace listings show many Nigerian PHP developers; no survey data was found.
2. Batteries-included framework: auth, queues, scheduling, policies, i18n, migrations. This speeds up the MVP.
3. HTREASURE's existing standards (to be confirmed) and the GRASE domain knowledge are PHP-centric.

Go's static binaries are ideal on ARM edge devices, where PHP-FPM's memory overhead matters.

| Layer | Choice | Rationale |
|---|---|---|
| Frontend | **Vue 3 + Inertia (or Livewire for simple screens), PWA** | Small bundles for 3G; React is equally viable if HTREASURE's standards prefer it |
| Database | **PostgreSQL** (over MariaDB) | RLS for tenant isolation; partitioning for `radacct`; FreeRADIUS has a first-class PostgreSQL schema; strong JSONB |
| Cache/queue | **Valkey** (BSD-3) | Avoids Redis 8 licence complexity (RSAL/SSPL/AGPL tri-licence) |
| RADIUS | FreeRADIUS 3.2.x (GPL-2, separate process) | Industry standard; v4 not yet released |
| Reverse proxy | **Caddy or Traefik** at the edge (automatic TLS); **Nginx** in the cloud | Traefik MIT, Nginx BSD-2 |
| Tunnels | WireGuard (GPL-2 kernel / MIT tools) + RadSec | |
| Packaging | **Docker Compose** bundle + signed manifest; OVA for Proxmox/VMware/Hyper-V (Phase 4) | No Kubernetes at MVP |
| OS | Debian 13 (LTS to 2030) or Ubuntu Server 24.04/26.04 LTS; amd64 and arm64 | No Windows server components. Admin works in any browser, including on Windows 7–11, subject to browser support. |

# 4. Architectural decisions (ADR summary)

| ADR | Decision | Status |
|---|---|---|
| 001 | Clean-room new platform; GRASE is a functional reference and import source only | Proposed |
| 002 | Modular monolith; no microservices/Kubernetes until > 2,500 customers or a measured bottleneck | Proposed |
| 003 | FreeRADIUS standard schema retained; HT business data in separate schema | Proposed |
| 004 | PostgreSQL with RLS for tenant isolation | Proposed |
| 005 | Gateway-initiated WireGuard for management; RadSec for cloud RADIUS; no public RADIUS | Proposed |
| 006 | Operator-owned merchant accounts; HT never holds end-user funds | Proposed ⚖ |
| 007 | MikroTik first (RouterOS 7.22+), then OpenWrt/uspot (25.12), Omada, UniFi | Proposed |
| 008 | Laravel + Vue PWA; Go for edge-sync agent | Proposed |
| 009 | Hybrid edge as the default for paid African tiers | Proposed |

# 5. Editable sources

`diagrams/*.mmd` (Mermaid) and `diagrams/*.svg` (editable SVG). This document's Markdown source is alongside the PDF.
