---
title: "Final Investment Recommendation"
subtitle: "HT Hotspot Manager — HTREASURE LTD"
date: "26 November 2026"
---

# Decision: CONDITIONAL GO

**Proceed with a stage-gated investment.** Fund Phase 0 (validation) and Phase 1 (proof of concept) now:

- About 12 weeks of work.
- About **£25k cash** (legal opinions, hardware lab, pilot recruitment, part-time network engineer), plus founder time.

Commit the remainder of the roughly **£115k pre-revenue build** only once the Gate criteria in section 3 are met.

Build a **new HTREASURE platform with GRASE data-migration compatibility** (Option C+). Do not fork GRASE.

**Why not an unconditional GO?**

- In the **realistic** scenario the business is **not profitable within five years**. The 5-year cumulative operating loss is about £398k, and funding of about £393k beyond the assumed £120k starting capital would be required.
- At a blended subscription ARPA of about £9–12 a month, break-even needs about **1,200 paying organisations** at steady state, or about 1,840 once churn-replacement acquisition is included.
- Only the **optimistic** case is profitable: operating break-even in month 26, and a 5-year cumulative operating profit of about £872k.

The difference between those outcomes depends on a small number of unvalidated assumptions: price acceptance, growth rate and churn. A short, cheap validation programme can test all three.

**Why not NO-GO?**

- The market gap is real and verifiable:
  - Popular free tools are abandoned (Mikhmon: last release 2021) or reported buggy (RouterOS v7 User Manager).
  - GRASE itself is in hiatus.
  - African SaaS rivals are cloud-only and charge about 3% of revenue.
  - No platform combines offline-first operation, local payments, agent vouchers and multi-vendor support.
- Unit economics are healthy in the realistic case: about 81–84% gross margin, LTV:CAC about 4–5, CAC payback about 7–8 months.

# 1. Weighted option assessment (from `Fork_vs_Fresh_Development_Analysis.xlsx`)

| Option | Weighted score /10 | Rank |
|---|---:|---:|
| C+ New HT platform + GRASE migration (Option 4) | **7.70** | 1 |
| C New HT platform | 7.45 | 2 |
| D Alternative OSS foundation (OpenWISP / RADIUSdesk) | 5.95 | 3 |
| B Partial GRASE reuse | 4.35 | 4 |
| A Full GRASE fork | 3.40 | 5 |
| Abandon | baseline | — |

# 2. Answers to the 22 questions

**1. Is the hotspot management market commercially attractive?**
Moderately. Demand is evidenced in Nigeria and Kenya and in voucher-Wi-Fi economies elsewhere: India PM-WANI has 409k hotspots and the Philippines has PisoWiFi. Spending per customer is low, though, and competitors are numerous. It is attractive as a **niche, capital-light, partner-led** business, not as a venture-scale market. Published market-size figures are low-reliability and are not relied on.

**2. Is Africa a viable primary market?**
Yes, provided HT targets revenue-generating operators (micro-WISPs, voucher operators, installers), prices in local currency and leads with offline-first and local payments. Africa must be treated as several markets.

**3. Is Nigeria the best initial launch market?**
Yes, conditionally. It has MikroTik density, an active hotspot-business ecosystem, mature payment APIs (Paystack 1.5% + ₦100, capped at ₦2,000), chronic outages that reward offline-first design, and is English-speaking. The risks are naira volatility, licensing ambiguity and price sensitivity. Nigeria alone (≈ 300–1,400 obtainable organisations in 5 years) is probably **below break-even**, so Ghana and Kenya must follow within 12–18 months.

**4. Which African countries should be prioritised?**
Nigeria, then Ghana, Kenya and South Africa. Uganda and Zambia follow, then Francophone West Africa once a French UI exists. Egypt, Morocco and Ethiopia are deferred.

**5. Which customer segment offers the best opportunity?**
**MikroTik-based micro-WISPs and voucher Wi-Fi operators** (estates, hostels, communities), reached through **networking installers and MSPs**. Hospitality is secondary.

**6. Fork GRASE or develop a new platform?**
Develop a new platform. GRASE is in hiatus: its last commit (July 2021) was the hiatus notice, and its last tagged release was 3.8.0 in 2016. Its stack has reached end of life (PHP 7, Symfony 4, Smarty 3, PEAR MDB2), it has known security weaknesses (a reflected JSONP XSS and SHA-1 admin hashes), it is single-box and CoovaChilli-bound, and it is GPL-3 throughout.

**7. Which GRASE components should be retained?**
No code. Retain the **knowledge and compatibility** instead:

- the FreeRADIUS standard schema;
- the feature list (vouchers, groups, time and data limits, auto-MAC, cron maintenance jobs);
- the V4 legacy-migration logic, as a specification;
- a **GRASE database importer**, written from scratch.

**8. Which technology stack?**

- **Laravel (PHP 8.4+) modular monolith** with a **Vue 3 PWA**.
- **PostgreSQL** with row-level security.
- **Valkey**.
- **FreeRADIUS 3.2**.
- **WireGuard + RadSec**.
- **Docker Compose** on Debian 13 or Ubuntu LTS (amd64 and arm64).
- Small **Go** components for the edge sync agent.

**9. Which hardware vendor first?**
**MikroTik RouterOS 7.22+.** It offers hotspot, external portal, RADIUS, CoA/DM, `Rate-Limit` and `Total-Limit` attributes, the REST API, WireGuard and RadSec. **OpenWrt 25.12 + uspot** comes second, then TP-Link Omada and UniFi. Omada, pfSense and OPNsense lack hotspot CoA, and UniFi's CoA is unreliable.

**10. Cloud, on-prem or hybrid?**
**Hybrid** is the default for paid African tiers. **Cloud-only** suits small international venues. **On-prem** is the free Community edition and a paid maintenance edition.

**11. Should the core be open source?**
Yes, later. Publish the Community core at Phase 4, once demand is validated, under AGPL-3.0 or Apache-2.0 (legal decision), with a CLA so HTREASURE keeps the rights to dual-license. Until then, keep it closed.

**12. Which features should generate revenue?**
Cloud management, multi-gateway and multi-site, operator payment integrations, hybrid offline sync, reseller and agent module, SMS OTP, advanced reports, RBAC and MFA, the API, white-label and MSP console, SLA support, managed hosting, appliances, and migration and installation services.

**13. What should the regional pricing structure be?**
Price per gateway, with an included active-user allowance:

| Edition | Nigeria (NGN/month) | International (£/month) |
|---|---:|---:|
| Starter | 7,000 | 9 |
| Business | 17,000 | 19 |
| Professional | 40,500 | 39 |
| Multi-Site | 82,500 | 79 |
| MSP | 166,000 | 179 |

- Annual prepay at −15%.
- Regional price index: Ghana 1.0, Kenya 1.1, South Africa 1.6.
- These are hypotheses to be validated by the pricing interviews.

**14. How much initial investment is required?**

- **About £115k** to the end of the Nigeria pilot in the realistic case: about £61k cash plus about £54k of lead-engineer opportunity cost, including 20% contingency. The range is £88k (optimistic) to £153k (conservative).
- **The immediate commitment is about £25k cash** for Phases 0–1.
- Reaching self-sustainability in the realistic case would need roughly **£390k** of further funding over five years. The optimistic case needs about £109k.

**15. How long to MVP?**
About **30 weeks (≈ 7 months)** after GO.

**16. How long to commercial release?**
About **54 weeks (≈ 12–13 months)** after GO, at the end of Phase 4 (cloud commercial release). The Nigeria paid pilot starts around month 7.

**17. How many paying customers are needed to break even?**
About **1,200** at steady state, excluding acquisition spend (realistic Year-5 economics), and about **1,840** including churn-replacement CAC. It is about **570** if optimistic pricing and retention hold. The brief's simulator figure of 417 implies only about £2.5k a month of fixed costs, which cannot fund a development team.

**18. What are the projected profits over five years?**
Operating profit by year (£k):

| Scenario | Year 1 | Year 2 | Year 3 | Year 4 | Year 5 | 5-year cumulative |
|---|---:|---:|---:|---:|---:|---:|
| Conservative | −109 | −112 | −115 | −122 | −129 | −587 |
| Realistic | −103 | −96 | −84 | −71 | −43 | −398 |
| Optimistic | −95 | −46 | +69 | +294 | +650 | +872 |

Year-5 paying customers and revenue: about 406 / £26k (conservative), about 1,520 / £221k (realistic), about 4,665 / £1.18m (optimistic). These figures exclude the Year-0 investment, financing and VAT.

**19. Principal risks?**
Willingness to pay below about $7 ARPA. Strong local incumbents. Micro-operator churn. Naira depreciation (a −30% hit to Africa ARPA moves the realistic monthly result at 1,000 customers from −£1.0k to −£2.3k). Funding requirement. NCC licensing ambiguity for operators. CBN exposure if HT ever touches end-user funds. Differences in vendor RADIUS behaviour. Key-person dependency. See `Risk_Register.xlsx` (25 risks, 8 rated High).

**20. Can the platform sustain its own maintenance and development?**
Only beyond about 1,200–1,800 paying organisations, or at a higher ARPA from MSP and international customers. Below that, maintenance must be subsidised by HTREASURE or by services revenue.

**21. What competitive advantages can HTREASURE establish?**

1. Offline-first hybrid edge.
2. Local payments, with funds going straight to operators.
3. Agent and reseller voucher distribution with credit ledgers.
4. Multi-vendor adapters, so customers keep their routers.
5. Transparent NGN per-gateway pricing, below a 3% revenue share.
6. Safe, reversible MikroTik provisioning.
7. A migration path from GRASE, Mikhmon and User Manager.
8. A UK-based, GDPR/NDPA-aware vendor.

**22. Should HTREASURE proceed?**
**Yes, conditionally**, under the gates below.

# 3. Conditions (stage gates)

| Gate | When | Must be true to continue |
|---|---|---|
| **G0 → Phase 1** | Now | Board approves about £25k for Phases 0–1. UK and Nigerian legal opinions commissioned. 40 interviews scheduled. |
| **G1 → Phase 2 (MVP build)** | Week 12 | (a) PoC passes lab acceptance on RouterOS 7.22+: voucher auth, quota cut-off ≤ 1 interim interval, disconnect < 5 s. (b) ≥ 25 interviews completed, with H1 and H4 confirmed. (c) **≥ 5 paid-pilot commitments with deposits.** (d) No legal finding that blocks the operator-owned-payments model. |
| **G3 → Phase 4 (commercial release)** | About month 10 | ≥ 10 organisations paying; median price ≥ ₦10,000 per month; pilot churn ≤ 4% per month; ≥ 5 installer partners; pen test clean; NDPC position settled. |
| **Pivot triggers** | Any gate | Price acceptance below ₦7,000: shift to a licensed-ISP channel or a services bundle. Kenya or Ghana stronger: change launch country. International MSP demand stronger: lead with the UK. |
| **Stop** | Any gate | Fewer than 5 paid pilots after 12 weeks of recruitment, or a legal opinion that makes the model infeasible. |

# 4. Evidence quality statement

This recommendation rests on:

- A **verified static audit** of the GRASE repositories.
- **Desk research** (228 evidence rows: 136 verified facts, 65 unverified claims, 13 requiring further investigation).
- An **assumption-driven financial model**.

The research environment could not fetch most primary websites directly. Web figures (exchange rates, fees, competitor prices, vendor capabilities) come from search-engine extracts of the cited pages and **must be re-verified before external use or investment commitment.**

No customer interviews have yet been conducted. **The growth, price and churn assumptions are unvalidated, and that is the central reason this is a CONDITIONAL GO.**
