# Open-Source Licensing and IP Assessment

**Prepared for:** HTREASURE LTD · **Date:** 2026-11-26
**Status:** This is an analyst's assessment, **not legal advice**. Items marked ⚖ need review by a qualified IP/open-source lawyer (England & Wales) before any commercial release.

---

## 1. Licences of the relevant components

| Component | Licence (as found) | Evidence | Classification |
|---|---|---|---|
| GRASE `grase-www-portal` (V3 and V4) | GPL-3.0-or-later | `debian/copyright` (Copyright 2008–2014 Timothy White). The V4 `composer.json` says `"license": "proprietary"`, which is a framework-skeleton default (see the audit, S7). | Verified fact (repo); the anomaly needs interpretation ⚖ |
| GRASE `grase-conf-*` packages | GPL-3.0-or-later (packaging text) | `debian/copyright`. The freeradius package leaves author fields as template placeholders. | Verified fact; authorship incomplete |
| GRASE translations | GPL-3 (inherits), with copyright held by individual translators | git history: third-party translation commits | Verified fact |
| CoovaChilli (GRASE fork and upstream) | GPL-2 (`COPYING`), with some files under other notices (see `LICENSE`) | Repo | Verified fact |
| FreeRADIUS server 3.x | GPL-2.0 (server). `libfreeradius-radius` historically LGPL-2.1. | See OSS register | Verify in register |
| Other foundations (RADIUSdesk, OpenWISP, daloRADIUS, PacketFence, openNDS, uspot) | See `15_Research_Evidence/oss_stack.md` and the table in section 7 | Web and repo research | See register |

## 2. What GPL-3 means for each HT option

| Scenario | Obligation triggered? | Notes |
|---|---|---|
| **Fork GRASE and sell it as on-prem software or an appliance** | **Yes.** Distributing object or source code requires providing the Corresponding Source under GPL-3 to recipients, with no further restrictions, plus Installation Information for "User Products" (GPL-3 §6). | An appliance sold to a consumer-type product category may be a "User Product", which triggers anti-tivoisation duties. HT could not lock the firmware against user modification. ⚖ |
| **Fork GRASE and run it only as SaaS** | **No source-disclosure duty** under GPL-3 (GPL-3 has no network clause; AGPL does). | Any later distribution, such as an edge agent installed on customer hardware, re-triggers the duty. Hybrid edge = distribution. |
| **Proprietary modules "linked" to a GRASE fork** | Likely creates a derivative work. Those modules would need to be GPL-3. | PHP include/require in the same process is generally treated as combination. ⚖ |
| **Proprietary service talking to a GPL program over a network API or protocol** | Generally **not** a derivative work if the separation is genuine: separate programs communicating through sockets, pipes or command lines at arm's length (FSF GPL FAQ, "mere aggregation"). | The instruction is correct that a microservice split **does not automatically** remove copyleft. Intimate data-structure sharing, or designing the pair as one program, can still make it a single work. ⚖ |
| **Clean-room new platform using GRASE as a functional reference** | **No GRASE obligation**, as long as no GRASE code or copyrightable expression (code, templates, CSS, translations, original docs) is copied. | Ideas, features, workflows and the *FreeRADIUS* schema are not GRASE's copyright. |
| **Reading a GRASE database for migration** | No obligation. Data is not code. | The importer is written independently. |

## 3. FreeRADIUS (GPL-2) — the realistic copyleft exposure

HT will use FreeRADIUS in every option. Analysis:

- **Running unmodified FreeRADIUS** in HT's cloud creates no obligation (no distribution).
- **Shipping FreeRADIUS in an edge appliance or Docker image** is distribution of GPL-2 software. HT must provide the source for the exact version it ships (a written offer or source alongside), keep its notices, and not impose further restrictions. This is routine and inexpensive. Using Debian/Alpine packages and pointing to the distribution's source packages may satisfy it, but HT should still keep its own source mirror. ⚖
- **HT configuration files** (`sites-available/*`, unlang policies): HT's own config files written for FreeRADIUS are generally HT's own work. Copying and editing *upstream default* config files means those files carry GPL-2. Keep HT's own policy files separate and clearly HT-authored.
- **HT business logic** talks to FreeRADIUS through SQL tables and/or `rlm_rest` (HTTP). This is a separate program communicating over standard interfaces, which is the strongest available separation argument. Do **not** write a proprietary C module (`rlm_ht`) linked into FreeRADIUS. That would be a derivative work.

## 4. Recommended licensing structure for HTREASURE LTD

**Recommendation:** a clean-room platform under an **open-core** model.

| Layer | Proposed licence | Rationale |
|---|---|---|
| **HT Edge Agent + Community Edition core** (portal, vouchers, single-site admin, MikroTik/OpenWrt adapters) | **AGPL-3.0** *or* **Apache-2.0**. This is a business decision, see below. | AGPL stops a competitor from hosting HT's core as a closed SaaS without sharing changes. Apache-2.0 maximises adoption and partner comfort. Either requires HT to own 100% of copyright (CLA or DCO plus assignment) so it can dual-license. |
| **Commercial modules** (multi-tenant cloud, reseller/MSP, payment connectors, white-label, advanced reporting, hybrid sync) | Proprietary (EULA/SaaS terms) | Kept in a separate repository and separate process. They integrate through documented APIs, with no shared in-process code with AGPL parts unless HT owns all of that code (an owner is not bound by its own licence). |
| **Third-party components** (FreeRADIUS GPL-2, PostgreSQL licence, WireGuard GPL-2 kernel / MIT tools, Nginx BSD-2, Traefik MIT, Valkey BSD-3) | As upstream | Ship them unmodified where possible and maintain an SBOM (SPDX or CycloneDX). |
| **Router configuration scripts generated for customers** (.rsc) | Output of HT software; HT's own terms | There are no copyleft issues. |
| **Contributor policy** | CLA (copyright licence with relicensing rights) or copyright assignment | Required to keep the dual-licence option open. ⚖ |

**Interim decision:** start with the community core **closed until the MVP is validated**, and publish it under AGPL-3.0 at Phase 4 if open-core is confirmed. Opening source is irreversible for released versions, so validate first. If HT does open the core early, publishing under AGPL-3.0 with a CLA keeps the most options open.

## 5. Trademarks and naming

- "GRASE" is the original project's name. Do **not** use "GRASE" in HT product names, domains or marketing beyond factual compatibility statements ("imports data from GRASE Hotspot"). ⚖
- "HT Hotspot Manager": conduct a UK IPO, EUIPO, WIPO Global Brand Database and Nigerian Trademarks Registry search before adoption, in classes 9, 38 and 42. Vendor marks (MikroTik, UniFi, Omada) may be used only nominatively ("works with MikroTik RouterOS"). ⚖
- No trademark search was performed in this study.

## 6. SBOM and compliance process (recommended)

1. Generate a CycloneDX SBOM per release (Syft for containers, `composer`/`npm`/`go` native tooling).
2. Use a licence allow-list in CI: permissive licences allowed; GPL/LGPL allowed only in separate-process components; AGPL only HT-owned.
3. Prepare a source-offer bundle for every distributed appliance or image (GPL-2 FreeRADIUS, WireGuard kernel module if any, BusyBox if Alpine).
4. Keep a NOTICE file of third-party attributions in the UI ("About → Licences").
5. Firmware: HT will **not** distribute modified vendor firmware. Only configuration is pushed to MikroTik, Omada and UniFi devices. For OpenWrt packages (GPL-2), the source-offer duty applies to any package HT builds.

## 7. Alternative foundations — licence implications

Licences were verified from cloned repositories on 2026-11-26 (`15_Research_Evidence/oss_stack.md`). Activity is commits in the last 12 months.

| Project | Licence | Activity (12 mo) | Implication for HT |
|---|---|---:|---|
| openwisp-radius / openwisp-controller | GPL-3.0 | 142 / 217 | A product built on it must be GPL-3 when distributed. SaaS-only use has no disclosure duty. |
| RADIUSdesk | GPL-3.0 | 153 (≈ 1 core developer) | Same as above. Key-person risk upstream. |
| daloRADIUS | GPL-2.0 | 141 | Known CVEs (CVE-2023-0048 RCE). Reference only. |
| PHPNuxBill | GPL-2.0 | 38 | Reference only |
| PacketFence | GPL-2.0 | 2,696 | Enterprise NAC; too heavy for target customers |
| openNDS | GPL-2.0-or-later | 177 | No native RADIUS. Not a fit as the HT core. |
| CoovaChilli (upstream) | GPL-2.0-or-later | 16 (1.10 released 2026-11-23) | Optional Linux-gateway adapter only |
| uspot (OpenWrt) | GPL-2.0 | 8 | Runs on the customer's router. HT only configures it, so no HT distribution of uspot code. |
| FreeRADIUS | GPL-2.0 (libraries LGPL-2.1+) | 4,333 | Used unmodified, out of process |
| Valkey / Redis 8 | BSD-3 / tri-licence (RSALv2, SSPLv1, AGPLv3) | — | Prefer Valkey to avoid AGPL/SSPL questions |
| Laravel, Traefik / Nginx / Docker Compose | MIT / MIT, BSD-2 / Apache-2.0 | — | Permissive |

**None of the candidate foundations is AGPL.** GPL-2 and GPL-3 foundations can be hosted as SaaS without disclosure. Shipping them on edge appliances, which HT's hybrid model requires, makes HT's combined product GPL. That is a further reason for a clean-room HT core that talks to GPL components only out of process.

## 8. Matters requiring professional legal advice ⚖

1. Whether the HT edge appliance is a GPL-3 "User Product" if any GPL-3 code is ever included (avoid this).
2. The adequacy of process separation between proprietary HT services and GPL-2 FreeRADIUS, specifically for `rlm_rest`/SQL integration and for distributing both in one Docker Compose bundle ("aggregate").
3. The choice of AGPL-3.0 versus Apache-2.0 for the community edition, and the CLA wording.
4. Trademark clearance for "HT Hotspot Manager" (UK, EU, Nigeria, and Kenya/Ghana/South Africa if expansion is planned).
5. GRASE contributor copyrights, if any GRASE material (including translations) is ever reused.
6. Customer-facing terms: liability caps for network outages, data-processing agreements (UK GDPR Art. 28, NDPA s.29).
