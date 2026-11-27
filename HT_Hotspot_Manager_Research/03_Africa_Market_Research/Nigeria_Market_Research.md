---
title: "Nigeria Market Research"
subtitle: "HT Hotspot Manager — HTREASURE LTD feasibility study"
date: "26 November 2026"
---

# Summary

**Nigeria is a suitable launch market, but only on conditions.** Demand signals are strong:

- MikroTik is everywhere, and many dealers and MTCNA training centres serve it.
- Small hotspot-billing start-ups are multiplying.
- Power and WAN outages are chronic, which suits an offline-first product.
- Online payments infrastructure (Paystack, Flutterwave, Monnify) is mature.

Three things weaken the case:

- **Price sensitivity is high.** Local rivals charge about ₦8,000 per router per month or 3% of revenue.
- **The naira is volatile.**
- **Regulation is uncertain** around NCC hotspot licensing and CBN payment facilitation.

The product must be priced in NGN, sold through installers, and designed so that HTREASURE never collects end users' money.

| Indicator | Value | Date | Class |
|---|---|---|---|
| Official FX (NFEM close) | ₦1,394.01 / US$ | 23 Nov 2026 | Unverified (aggregator; verify at cbn.gov.ng) |
| NGN per GBP | ₦1,820.92 / £ | 26 Nov 2026 | Unverified (aggregator) |
| Headline inflation (NBS, rebased CPI) | 14.06% y/y (core 10.78%) | Oct 2026 | Verified (press reporting NBS) |
| Internet subscriptions (NCC) | 160.9 m | Sep 2026 | Verified (press reporting NCC) |
| Broadband penetration (NCC) | 59.05% (128.0 m) | Sep 2026 | Verified (press) |
| Licensed ISPs | 242 | Jul 2024 | Verified (press) |
| Mobile data price | ≈ US$0.39/GB (Cable.co.uk 2026) | Jun 2026 | Unverified (secondary) |
| Firm-level power outages | ≈ 32/month, avg 11.6 h (World Bank ES, round unclear) | c. 2014 | Unverified |

*Method:* desk research on 26 Nov 2026. Primary sites (ncc.gov.ng, cbn.gov.ng, paystack.com) could not be fetched directly from the research environment. Facts were taken from search extracts of the cited pages and press reports. Full sources are in `15_Research_Evidence/nigeria.md` and `Research_Evidence_Register.xlsx`.

# 1. Market structure and demand

**Connectivity context.**

- Broadband growth is mobile-led: penetration rose from 48.81% in August 2025 to 59.05% in September 2026, and fixed broadband remains thin.
- NCC approved a 50% telecom tariff increase on 20 January 2025, raising the 1 GB price floor to ₦431.25.
- Cheap mobile data per GB, about US$0.39, limits paid hotspots for casual users.
- Fixed-wireless and estate, hostel and campus Wi-Fi still compete on unlimited or high-volume use, shared cost and indoor coverage.

**Evidence of hotspot and voucher businesses** (all Unverified vendor claims unless noted):

- Wispot (Lagos): Paystack, Flutterwave and Monnify payments, agents with float, MikroTik RADIUS.
- WifiPadi: MikroTik and OpenWrt, operating in Nigeria, Ghana, Kenya, Cameroon and Uganda.
- Nickswifi, WiFiFlow (Kwara), Netzur (hotels), QuickNet.
- Wicrypt (Enugu): raised $2.1 m (Verified, press).
- Kenyan platforms (Centipid, XenFi) that publish Nigeria guides or pages.
- Jiji listings for "hotspot business setup" services show that installer demand exists.

**Gap:** no published customer counts or market share exist for any local vendor. **Market size must be built bottom-up and validated by interviews** (`14_Market_Validation`).

**Bottom-up serviceable market (Reasonable estimate; assumptions explicit).**

| Step | Assumption | Result |
|---|---|---|
| Licensed ISPs that run hotspot/WISP services | 242 licensed × 40% | ≈ 100 |
| Unlicensed or partner micro-operators (estates, hostels, cafés) running MikroTik voucher Wi-Fi | 15–30 per state capital × 37 + Lagos/Abuja uplift | ≈ 1,000–2,500 |
| Hospitality venues with managed guest Wi-Fi | Hotels and short-lets with ≥ 10 rooms willing to pay for portal software | ≈ 1,500–3,000 |
| **Serviceable obtainable (5 years, 10–25% share)** | | **≈ 300–1,400 paying organisations** |

This range sits **at or below the ~1,200-customer steady-state break-even** of the realistic financial model. **Nigeria alone is unlikely to sustain the product.** It is a good *launch and learning* market, but expansion to Ghana and Kenya, plus international self-serve customers, is required.

# 2. Customer segments (Nigeria)

| Segment | Attractiveness | Why |
|---|---|---|
| **Micro-WISPs and voucher operators (estates, hostels, communities)** | ★★★★★ | Revenue-generating, already on MikroTik, pain with Mikhmon (abandoned) and User Manager (reported v7 bugs), need agents and offline operation |
| **Networking installers / MSPs** | ★★★★★ | Channel: each brings 5–30 sites; earn recurring commission |
| Student accommodation / campus | ★★★★ | High user counts and seasonal demand; operators are often the same micro-WISPs |
| Hotels / guest houses / short-lets | ★★★ | Usually free guest Wi-Fi; lower willingness to pay; want branding and simple vouchers |
| Small licensed ISPs | ★★★ | Partners (hold the licence), but may prefer PPPoE billing (Splynx etc.) |
| Cyber cafés, churches, markets, transport terminals | ★★ | Fragmented, low spend; reach them through installers |
| NGOs / rural connectivity | ★★ | Grant-funded, project-based; good for case studies |

# 3. Pricing environment

| Reference point | Price | Source / class |
|---|---|---|
| QuickNet (NG) | ₦8,000/month for 1 router; ₦20,000 for 3 | Vendor page (low credibility host); Unverified |
| Centipid / XenFi | 3% of hotspot revenue, no monthly fee | Official pricing pages (search extract); Verified with caveat |
| MikroTik RouterOS licence | L4 $45 (200 hotspot users), L5 $95, L6 $250, one-off; User Manager included | Official; Verified (extract) |
| MikroTik hardware (retail NG) | hEX ₦86.5k–₦100k; hAP ac2 ₦185k; RB4011 ₦285k–₦330k | Jiji/Jumia/dealer listings; Unverified, mostly undated |
| Starlink Nigeria | Residential ≈ ₦57,000/month; Priority from ≈ ₦159,000; kit ≈ ₦590k–₦690k | Press 2026; Unverified |
| Hotspot retail prices | ₦100/hour, ₦500/day; ₦400/GB | Vendor examples; Unverified |

**Implication.** For an estate operator selling about ₦1.2 m a month, a 3% share costs about ₦36,000 a month, and two routers on QuickNet cost ₦16,000–₦20,000. **The HT Business edition at ₦17,000 per month for 2 gateways** (US$12 at the dated rate) is competitive. **Starter at ₦7,000** matches the per-router market. See `Regional_Pricing_Model.xlsx`.

# 4. Payments

| Gateway | Local fee (NGN) | Settlement | Split/subaccounts | Webhook security |
|---|---|---|---|---|
| Paystack | 1.5% + ₦100 (₦100 waived < ₦2,500), cap ₦2,000 | Next working day | Yes | HMAC-SHA512 signature |
| Flutterwave | 2.0%, cap ₦2,000 (third-party mirror) | — | Yes | Static `verif-hash`, so re-verify each transaction via API |
| Monnify | 1.5%, cap ₦2,000; payouts ₦10–₦40 | — | Yes | — |
| Interswitch | 1.5%, cap ₦2,000, plus 7.5% VAT | — | — | — |
| OPay | 1.5%, cap ₦2,000 (blog source) | — | — | — |

**Recommended model: operator-owned merchant accounts.** Each venue or WISP connects its own Paystack or Flutterwave keys, or a subaccount in its own name, and funds settle to the operator.

HTREASURE bills its own subscription separately:

- Stripe UK or Paddle for international card payers.
- A Paystack account held by a future Nigerian entity for NGN payers.

**Collecting end-user funds and redistributing them would resemble a CBN-licensed payment service (PSSP), which carries a reported ₦100 m minimum capital ⚖.** No evidence was found that a UK company can onboard as a Paystack or Flutterwave merchant for NGN collection without a Nigerian entity (Requires further investigation).

# 5. Regulation

- **NCC hotspot licensing.**
  - NCC's Wi-Fi hotspot guideline text says *"all commercial Wi-Fi Hotspot operators shall possess an ISP Licence"*, and hotspots must be registered.
  - An ISP licence is an Individual licence: ₦500,000 for 5 years, plus a 5% application charge. One table adds ₦500,000 per location.
  - A Class licence is ₦10,000.
  - The Draft Licensing Regulations 2025 were not gazetted as of this research.
  - In practice many venues operate under a licensed ISP partner (as in the Tizeti/Express Wi-Fi precedent). **This obligation sits with operators.** HT's terms must say so, and the product can help operators partner with licensed ISPs. ⚖
- **HT as a SaaS vendor:** no source places pure billing software under NCC licensing ⚖ (to be confirmed).
- **NDPA 2023 and GAID 2025** (GAID in force 19 Sep 2025):
  - HT is likely a processor for each operator and may itself qualify as a data controller/processor of major importance.
  - Registration fees: ₦250k (UHL), ₦100k (EHL) or ₦10k (OHL), renewed annually.
  - Compliance audit returns are due by 31 March.
  - Breaches must be reported to NDPC within 72 hours.
  - UK hosting is a cross-border transfer, needing a lawful basis plus a DPIA.
- **Starlink:** the standard ToS forbids resale unless authorised. Some versions allow hotspot resale on the **Priority** plan. HT onboarding should flag this.
- **Tax:** Nigerian VAT (7.5%) and non-resident digital-services rules were not researched ⚖.

# 6. Infrastructure realities and product implications

| Reality | Product response |
|---|---|
| Frequent power and WAN outages; about 71% of firms use generators (2014) | Hybrid edge keeps logins working offline. Fast recovery after power loss. Reconnect-storm handling. |
| CGNAT, dynamic IPs, Starlink | The gateway initiates a WireGuard tunnel to HT. No inbound ports needed. |
| Phone-first administration | PWA, low-bandwidth admin, WhatsApp receipts and support |
| Cash and agent sales | Reseller and agent float, cashier role, receipts |
| FX volatility | NGN price list, annual prepay, prepaid credits, indexation clause |
| Low technical skill | Installer channel, provisioning wizard with preview and rollback |

# 7. Partners and channels

- MikroTik certified trainers in Lagos and Abuja (MTCNA/MTCRE courses scheduled Oct 2026–Jan 2027).
- Dealers: Prestensys, Chert, Foretec, CrownCrystal, Ceetron.
- The 242 licensed ISPs, which can be licence partners for venues.
- ALTON, active in 2026, though mostly large operators. ISPAN activity was not found.
- Tech hubs (CcHub) and campus operators.

# 8. Decision: should Nigeria be the launch market?

**Yes, conditionally**, as the pilot and launch market, for these reasons:

1. MikroTik density and hotspot-business activity.
2. Offline-first is a genuine differentiator.
3. Mature payment APIs.
4. English-language market.
5. Nigeria is the largest addressable population.

Conditions:

- Paid-pilot evidence (≥ 10 paying organisations; median price ≥ ₦10,000/month).
- A Nigerian legal opinion on NCC/CBN/NDPA.
- A plan to enter **Ghana** (same payment stack, higher internet use at 74.6%) and **Kenya** (most mature hotspot market, but strong local competition) within 12–18 months of launch.

# 9. Matters requiring Nigerian legal advice ⚖

1. Whether each venue needs an ISP licence and hotspot registration, or can operate as a licensed ISP's agent.
2. Whether voucher agents need a Class licence.
3. Whether HT (a foreign SaaS) needs any NCC authorisation, and the ₦100 m foreign-participation capital point.
4. HT's NDPC tier, processor agreement terms and cross-border transfer basis.
5. CBN position on split payments and subaccounts.
6. Need for a Nigerian subsidiary for local merchant accounts and tax.
7. Data-retention and lawful-interception duties for hotspot logs.
8. Starlink Nigeria ToS on resale.
