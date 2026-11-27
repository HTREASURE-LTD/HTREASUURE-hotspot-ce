---
title: "Executive Feasibility Report"
subtitle: "HT Hotspot Manager — Technical feasibility, market research and commercial strategy for HTREASURE LTD"
date: "26 November 2026"
---

# 1. Recommendation at a glance

| Question | Answer |
|---|---|
| **Decision** | **CONDITIONAL GO.** Fund validation and a proof of concept now (about £25k cash, about 12 weeks). Release the remaining build budget only when the paid-pilot gates are met. |
| Development approach | **New HTREASURE platform with GRASE migration compatibility** (weighted score 7.70/10). A full GRASE fork scores lowest (3.40). |
| Launch market | **Nigeria**, followed by Ghana and Kenya within 12–18 months; UK self-serve from Phase 4 |
| Primary customers | MikroTik-based micro-WISPs and voucher Wi-Fi operators, sold through installers and MSPs |
| First hardware | MikroTik RouterOS 7.22+; then OpenWrt 25.12 + uspot; then Omada and UniFi |
| Deployment | Hybrid (local edge + cloud) by default; also cloud-only and on-prem |
| Stack | Laravel (PHP 8.4+) modular monolith, Vue PWA, PostgreSQL, Valkey, FreeRADIUS 3.2, WireGuard/RadSec, Docker Compose; Go edge agent |
| Pricing | Per gateway in local currency: Nigeria ₦7,000 (Starter) to ₦40,500 (Pro); UK £9–£79 |
| Investment to pilot | About £115k realistic, of which about £61k is cash (range £88k–£153k) |
| Time to MVP / commercial release | About 7 months / about 12–13 months after GO |
| Break-even | About 1,200 paying organisations (realistic, steady state); about 570 optimistic |
| 5-year result | Realistic: −£398k cumulative operating result. Optimistic: +£872k. Conservative: −£587k. |

# 2. What we found

## 2.1 GRASE Hotspot

- The project is officially **in hiatus**. The README invites forking via the mailing list.
- The last commit (15 July 2021) was that notice.
- The last tagged release was 3.8.0 in 2016. V4 (a Symfony 4 rewrite) was never released.
- About 97% of commits come from one author.
- The licence is **GPL-3.0-or-later**.
- The stack has reached end of life: PHP 7, Symfony 4, Smarty 3, PEAR MDB2, and a CoovaChilli fork last touched in 2016.
- The static review found a reflected JSONP XSS (V3) and salted SHA-1 admin password hashing (V3 and V4).
- The architecture is single-box and single-tenant, bound to CoovaChilli, with no payments, no multi-site and no external router support.
- **Conclusion:** use GRASE as a functional reference and an import source only. See `01_GRASE_Technical_Audit`.

## 2.2 Licensing

- Forking GRASE would make every distributed derivative GPL-3. That includes appliances and edge agents, and adds anti-tivoisation duties for consumer-type devices.
- A clean-room platform owned 100% by HTREASURE keeps open-core and dual-licensing options open.
- FreeRADIUS (GPL-2) is used unmodified as a separate process, so source-offer duties apply only when it is shipped.
- None of the alternative OSS foundations is AGPL. They are mostly GPL-2 or GPL-3.
- Legal advice is required on several items (see `02_Licensing_and_IP`).

## 2.3 Market

- **Competitors.** 28 products were reviewed:
  - Local African SaaS (Centipid, XenFi, ISPMAN) charge **about 3% of hotspot revenue**, are cloud-only and are young.
  - Nigerian tools (Wispot, WifiPadi, QuickNet at ₦8,000 per router) do not publish customer evidence.
  - Splynx/Powerlynx charge per subscriber or per concurrent user.
  - International tools (Purple, IronWiFi, Tanaza, HotspotSystem) target guest-Wi-Fi marketing.
  - The free tools are abandoned (Mikhmon) or stale (daloRADIUS, CoovaChilli).
- **Gaps HT can fill:**
  - Offline-first operation with modern local payments.
  - Agent and reseller voucher channels.
  - Flat local-currency pricing.
  - Multi-vendor support.
  - A maintained successor to GRASE.
- **Nigeria:**
  - 59% broadband penetration (NCC, Sep 2026), largely mobile.
  - Chronic power and WAN outages.
  - Mature payment APIs.
  - MikroTik ubiquitous.
  - But high price sensitivity, ₦1,394/$ (Nov 2026) and NCC wording that requires commercial hotspot operators to hold an ISP licence. The licence obligation sits with the operator ⚖.
- **Africa ranking:** Nigeria, Ghana, Kenya, South Africa, then Uganda and Zambia.
- **International:** UK first, as a hard-currency hedge. India PM-WANI and the Philippines are later voucher-style opportunities. Indonesia is a regulatory red flag.

## 2.4 Technology

- MikroTik supports everything HT needs: external portal, RADIUS, CoA/DM, rate and total limits, the REST API, WireGuard and RadSec. Use 7.22+.
- OpenWrt's **uspot** is the right second target.
- Omada, pfSense and OPNsense lack hotspot CoA.
- The proposed architecture:
  - A cloud modular monolith plus an identical local edge stack.
  - FreeRADIUS with the standard schema.
  - Vendor adapters.
  - Gateway-initiated WireGuard, which works behind CGNAT and Starlink.
  - Signed updates.
  - Funds always settling directly to operators.
- See `06_Architecture`.

## 2.5 Financials (from `09_Financial_Models`)

| Scenario | Year-5 paying customers | Year-5 revenue | Year-5 operating profit | 5-year cumulative operating result | Funding needed beyond £120k capital |
|---|---:|---:|---:|---:|---:|
| Conservative | 406 | £26k | −£129k | −£587k | £621k |
| Realistic | 1,520 | £221k | −£43k | −£398k | £393k |
| Optimistic | 4,665 | £1.18m | +£650k | +£872k | £109k |

- Unit economics (realistic): gross margin 81–84%, LTV:CAC 4–5, CAC payback 7–8 months, infrastructure cost about £0.35 per customer per month at 1,000 customers.
- **The constraint is scale versus a lean fixed base of about £8.1k a month.**
- The brief's simulator (£8 ARPA, 417 break-even customers) understated fixed costs.

# 3. Why CONDITIONAL GO

The opportunity is real, but the realistic case loses money for five years. Profitability depends on three unvalidated assumptions:

1. A median price of at least ₦10,000 per organisation per month.
2. Growth to more than 1,500 paying organisations.
3. Monthly churn of 3% or less.

A 12-week validation and PoC programme (about £25k) can test all three before the main investment. **Gate G1** (week 12) requires at least 5 paid-pilot deposits and a working PoC. **Gate G3** (about month 10) requires at least 10 paying organisations, a median price of at least ₦10,000 and churn of 4% or less. The plans are in `14_Market_Validation` and `16_Final_Recommendation`.

# 4. Immediate next steps (for approval)

1. Approve Phase 0–1 funding (about £25k cash plus founder time).
2. Commission legal opinions:
   - UK: open-source licensing, ToS and DPA, trademark clearance for "HT Hotspot Manager".
   - Nigeria: NCC, CBN, NDPA and tax.
3. Buy the lab hardware: MikroTik hAP ax²/hEX/RB5009, an OpenWrt device, an N100 mini-PC. **(Not purchased in this study.)**
4. Run 40 customer interviews and recruit 5–10 paid pilots.
5. Build the PoC: FreeRADIUS, the MikroTik portal, vouchers, quotas and CoA.
6. Re-verify all web-sourced figures from primary sources. The research environment could not open most primary sites directly.
7. Decide on creating `HTREASURE-LTD/ht-hotspot-manager`. **No repository was created in this study.**

# 5. Deliverables index

| Folder | Deliverable |
|---|---|
| 00 | Executive_Feasibility_Report (this document) |
| 01 | GRASE_Technical_Audit.md |
| 02 | Open_Source_Licensing_Assessment.md |
| 03 | Africa_Market_Research, Nigeria_Market_Research |
| 04 | Global_Market_Research |
| 05 | Competitor_Analysis.xlsx |
| 06 | Proposed_System_Architecture, Database_Architecture.md, RADIUS_Integration_Architecture.md, diagrams (.mmd/.svg) |
| 07 | Hardware_Compatibility_Matrix.xlsx |
| 08 | Commercialisation_Strategy, Regional_Pricing_Model.xlsx |
| 09 | Five_Year_Financial_Forecast.xlsx, Break_Even_Analysis.xlsx, Infrastructure_Cost_Model.xlsx |
| 10 | Security_and_Compliance_Report |
| 11 | MVP_Product_Requirements.md |
| 12 | Development_Roadmap.xlsx |
| 13 | Risk_Register.xlsx |
| 14 | Customer_Validation_Plan.md |
| 15 | Research_Evidence_Register.xlsx + research evidence files |
| 16 | Fork_vs_Fresh_Development_Analysis.xlsx, Final_Investment_Recommendation |

*Limitations:* desk research only, with no customer interviews. Most web facts come from search extracts because of the research environment's network policy. The financial model is assumption-driven. Every figure is classified in the evidence register.
