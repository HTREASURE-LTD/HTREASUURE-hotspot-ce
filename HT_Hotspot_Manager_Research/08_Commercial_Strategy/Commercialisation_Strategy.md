---
title: "Commercialisation Strategy"
subtitle: "HT Hotspot Manager — HTREASURE LTD feasibility study"
date: "26 November 2026"
---

# Summary

Recommended revenue strategy: **open-core plus cloud subscriptions priced per gateway, sold through installers**. Professional services, SMS pass-through margin and later managed appliances diversify revenue.

Revenue-share charging should be avoided as the primary model. It is the local norm (3%), but it requires HTREASURE to see or touch operators' payment flows, creates disputes, and can draw payment-regulation exposure.

Any optional usage-based fee must stay **below about 1–2% of a typical operator's hotspot revenue**. That keeps HT cheaper than the 3% incumbents without squeezing small African operators.

# 1. Business models evaluated

| Model | Verdict | Notes |
|---|---|---|
| 1. Open-core | **Yes, from Phase 4** | A free self-hosted Community edition (1 site, vouchers, MikroTik) acts as the funnel and the response to "free" Mikhmon and User Manager. HT must own 100% of the copyright (CLA) to keep dual-licensing open. Licence choice (AGPL-3.0 vs Apache-2.0) needs a legal decision. Keep the core closed until the pilot validates demand. |
| 2. Cloud SaaS | **Yes, core revenue** | Hosted management, multi-site, backup, reporting, remote admin |
| 3. Managed appliances | **Later (Phase 6), pilot only** | N100 mini-PC or ARM edge with the HT image. Import duties, shipping, warranty and replacement logistics in Nigeria are material, so use local distributors. Model gross margin about £35/unit (assumption). |
| 4. MSP / white-label | **Yes, Phase 6** | Highest ARPA; partner dashboards, white-label portal and domain, partner billing |
| 5. Paid on-prem edition | **Yes** | Annual licence with maintenance (updates, support) for operators who refuse cloud dependency |
| 6. Transaction-based | **Limited** | SMS/OTP margin and an *optional* "online payments convenience fee" no higher than 1%, charged to the operator. Never collect end-user funds. |
| 7. Professional services | **Yes, via partners** | Installation, migration (GRASE, Mikhmon, User Manager), training, custom integrations. HT takes a margin or certification fee; installers do most field work. |

# 2. Editions and provisional pricing

See `Regional_Pricing_Model.xlsx`. Prices are hypotheses for the pricing interviews. NGN amounts are converted at ₦1,394.01/$ (NFEM, 23 Nov 2026; Unverified aggregator) and rounded up to the nearest ₦500.

| Edition | Included gateways / monthly active users | Africa (US$) | Nigeria (NGN/mo) | International (£/mo) |
|---|---|---:|---:|---:|
| Community Self-Hosted | 1 / 100 | Free | Free | Free |
| Starter Cloud | 1 / 150 | 5 | 7,000 | 9 |
| Business | 2 / 500 | 12 | 17,000 | 19 |
| Professional | 5 / 1,500 | 29 | 40,500 | 39 |
| Multi-Site | 15 / 5,000 | 59 | 82,500 | 79 |
| MSP / White-Label | 50 / 20,000 | 119 | 166,000 | 179 |
| Enterprise | custom | custom | custom | custom |

**Assessment of the brief's illustrative prices:**

- The Africa $3–$5 Starter price is market-consistent: QuickNet charges ₦8,000 (about $5.7) per router.
- On its own, Starter cannot sustain the business. The realistic model needs a **blended ARPA of at least about US$10** with Business/Pro adoption.
- International £5–£9 Starter is below IronWiFi's minimum and comparable to HotspotSystem. **£9** is proposed.

**Charging unit.**

- **Per gateway, with an included active-user allowance and an overage of about $0.02 per extra user.** This matches how Nigerian rivals price (₦ per router), is easy to understand and scales with value.
- Per-site pricing under-charges multi-router sites.
- Pure per-active-user pricing punishes low-revenue venues.
- Revenue share is discussed above.
- Annual prepay at −15% and prepaid NGN credits mitigate FX and churn.

**Regional pricing** uses a price index (Nigeria 1.00, Ghana 1.00, Kenya 1.10, East Africa 0.90, South Africa 1.60, Francophone 1.00) rather than direct currency conversion.

# 3. What generates revenue (feature gating)

| Free (Community) | Paid (Cloud/Pro) | Paid add-ons / higher tiers |
|---|---|---|
| Single site, 1 gateway, vouchers, portal, local FreeRADIUS, basic reports | Cloud backup, remote admin, multiple gateways, payments integration, SMS OTP, reseller/agent module, hybrid offline sync, advanced reports, RBAC/MFA | Multi-site, white-label, MSP console, API/webhooks, SSO, SLA support, managed hosting, appliances |

# 4. Channels and distribution

1. **Installers and resellers (primary in Africa):** 20% recurring commission, NFR licences, training and certification, directory listing.
2. **Licensed small ISPs:** offer HT to the venues operating under their licence (fixes the licensing problem for venues).
3. **MikroTik community:** MTCNA trainers, dealers (Prestensys, Chert, Foretec), WhatsApp and Telegram groups.
4. **Direct self-serve (international):** content and SEO aimed at "MikroTik hotspot external portal", "UniFi voucher alternative", "GRASE replacement".
5. **Regional distribution agreements** for Kenya and Ghana after launch.

# 5. Payment architecture for HTREASURE's own billing

| Customer location | Collection | Notes |
|---|---|---|
| UK / international | Stripe UK (cards 1.5% + 20p, Unverified) or Paddle (≈ 5% + 50c, merchant of record, handles VAT) | Paddle simplifies global VAT; Stripe is cheaper |
| Nigeria | Paystack account of a **Nigerian subsidiary** (or partner reseller invoicing in NGN) | Needs legal and tax advice; the interim option is installers reselling and remitting |
| Kenya / Ghana | Paystack (KE/GH) through the local entity or a distributor | |

End-user payments for Wi-Fi access always settle to the **operator's own** merchant account.

# 6. Unit economics (realistic scenario, from `Five_Year_Financial_Forecast.xlsx`)

| Metric | Year 1 | Year 3 | Year 5 |
|---|---:|---:|---:|
| Blended subscription ARPA (£/month) | 9.09 | 10.26 | 11.93 |
| Gross margin | 84% | 81% | 81% |
| Blended CAC | £51 | £65 | £79 |
| LTV : CAC | 5.0 | 4.3 | 4.1 |
| CAC payback (months) | 6.7 | 7.8 | 8.1 |

Unit economics are healthy. **The problem is scale versus fixed cost:** about 1,200 paying organisations are needed to cover a lean £8.1k per month fixed base, rising to about 1,840 once churn-replacement acquisition is included.

# 7. Recommended diversified strategy

1. **Year 1:** Nigeria cloud plus on-prem subscriptions through installers, plus paid migration services.
2. **Year 2:** add Ghana and Kenya, the UK self-serve and MSP tier, and an SMS margin.
3. **Year 3+:** white-label MSP, managed appliances through distributors, paid on-prem maintenance, India and Philippines partnerships.

**Target revenue mix by Year 5:** about 70% subscriptions, 10% MSP/white-label premium, 10% services, 5% SMS/add-ons, 5% appliances.
