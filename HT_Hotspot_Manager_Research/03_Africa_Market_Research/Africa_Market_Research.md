---
title: "Africa Market Research"
subtitle: "HT Hotspot Manager — HTREASURE LTD feasibility study"
date: "26 November 2026"
---

# Summary

Africa is a **viable primary market for a low-cost, offline-capable, MikroTik-first hotspot platform**, but it is not one market. Rankings below weigh verified commercial signals (hotspot and WISP ecosystems, payment rails, competition, regulation, purchasing power) more heavily than population.

**Recommended order:**

1. **Nigeria** (launch).
2. **Ghana** (same payment stack, high internet use).
3. **Kenya** (largest proven hotspot market, but crowded).
4. **South Africa** (highest purchasing power, but different payment rails, no Starlink and an established Powerlynx/Splynx presence).

Everything else follows demand signals from partners.

*Method and limitations:* desk research on 26 Nov 2026. Most primary pages (ITU, World Bank, Cable.co.uk) could not be fetched from the research environment. Many figures are secondary reports of primary datasets and are marked as such. GDP per capita figures are aggregator values (Unverified). Sources: `15_Research_Evidence/africa_global_payments.md`, `africa_countries.json`.

# 1. Country comparison

| Country | Tier | Internet use | Data US$/GB (Cable 2026) | Mobile money (Findex 2024) | Starlink | Main payment rails | Data protection law |
|---|---|---|---|---|---|---|---|
| Nigeria | 1 | 45.5% (Oct 2025) | 0.39 | growing; bank transfer/USSD dominant | Live | Transfer, USSD, cards, OPay/Moniepoint; Paystack, Flutterwave | NDPA 2023 |
| Ghana | 1 | 74.6% (end 2025) | 0.40 | 78% of adults | Live | MTN MoMo, Telecel Cash; Paystack 1.95% | Act 843 (2012) |
| Kenya | 1 | 40.5% (end 2025) | n/f | 87% | Live (sales paused in 7 counties, Jul 2026, Unverified) | M-Pesa (Daraja), Airtel; Paystack M-Pesa 1.5% | DPA 2019 |
| South Africa | 1 | 79.6% (Oct 2025) | 1.81 (2023) | low | **Not available** (B-BBEE licence issue) | Cards, EFT; Paystack 2.9% + R1 | POPIA |
| Uganda | 1 | 21.8–28% (conflicting) | n/f | 68% | Conflicting reports | MTN MoMo, Airtel | DPPA 2019 |
| Tanzania | 1 | 29.1% (Oct 2025) | n/f | high | "Coming soon" | M-Pesa, Mixx, Airtel, HaloPesa | PDPA 2022 |
| Rwanda | 1 | ≈ 32–34% | n/f | high | Live | MTN MoMo, Airtel | Law 058/2021 |
| Zambia | 2 | ≈ 33% | n/f | 69% | Live | MTN, Airtel, Zamtel | DPA 2021 |
| Zimbabwe | 2 | n/f | **43.75** (highest) | high (EcoCash) | Live | EcoCash, USD cash | CDPA 2021 |
| Botswana | 2 | n/f | n/f | moderate | Live | Orange Money, cards | DPA 2024 (Verified) |
| Malawi | 2 | n/f | **0.38** (lowest) | Airtel/TNM | Live | Airtel Money, Mpamba | DPA 2024 (Verified) |
| Ethiopia | 2 | 21.7% | n/f | telebirr | Not live | telebirr, M-Pesa ET | PDP Proclamation 2024 |
| Senegal | 2 | n/f | n/f | 67% | Live | Wave, Orange Money | Law 2008-12 |
| Côte d'Ivoire | 2 | n/f | n/f | high | Live (Jul 2026) | Orange, MTN, Moov, Wave; Paystack MM 1.95% | Law 2013-450 |
| Cameroon | 2 | n/f | n/f | MTN/Orange | Coming soon | MTN MoMo, Orange | Law 2024/017 (Verified) |
| Egypt | 2 | 82.7% | n/f | growing | Unconfirmed | InstaPay, Fawry, Vodafone Cash | PDPL 151/2020 |
| Morocco | 2 | 92.2% | n/f | low | Unconfirmed | Cards (CMI), transfer | Law 09-08 |

*n/f = not found in sources accessible during this study (Requires further investigation: ITU DataHub / World Bank WDI download).*

# 2. Ranking by commercial opportunity

Scores are 1–5 and unweighted. This is an analyst's judgement from the evidence above and in `competitors.md`.

| Rank | Country | Hotspot/WISP ecosystem | Payment API fit | Competition (5 = weak) | Purchasing power | Regulatory clarity | Language/ops fit | Notes |
|---:|---|:-:|:-:|:-:|:-:|:-:|:-:|---|
| 1 | Nigeria | 4 | 5 | 3 | 2 | 2 | 5 | Launch; MikroTik density; offline need |
| 2 | Ghana | 3 | 5 | 4 | 3 | 3 | 5 | Paystack stack reused; English |
| 3 | Kenya | 5 | 4 | 1 | 3 | 3 | 5 | Poa! Internet, Centipid, ISPMAN: proven but crowded |
| 4 | South Africa | 4 | 3 | 2 | 4 | 3 | 5 | Powerlynx (Paystack/MoMo/DPO) incumbent; no Starlink |
| 5 | Uganda | 3 | 4 | 3 | 2 | 3 | 4 | MoMo API; Kenyan vendors expanding |
| 6 | Zambia | 3 | 3 | 4 | 2 | 3 | 4 | High mobile money (69%) |
| 7 | Tanzania | 3 | 3 | 3 | 2 | 2 | 3 | Swahili; Starlink pending |
| 8 | Rwanda | 2 | 4 | 4 | 2 | 4 | 3 | Small, well-governed |
| 9 | Côte d'Ivoire / Senegal | 3 | 4 | 4 | 3 | 3 | 2 | Requires French UI; Wave and Orange APIs |
| 10 | Cameroon, Zimbabwe, Botswana, Malawi | 2 | 2–3 | 4 | 2 | 2–3 | 2–4 | Partner-led only |
| — | Egypt, Morocco, Ethiopia | 2 | 2 | 3 | 3 | 1–2 | 1–2 | Arabic/French/Amharic; regulatory review needed; defer |

# 3. Most attractive customer segments (Africa-wide)

1. **Micro-WISPs and voucher operators on MikroTik.** These are the Nigerian estate and hostel operators, Kenyan "Wi-Fi hotspot" ISPs and Ugandan and Zambian community resellers. They earn revenue from Wi-Fi, so they can pay.
2. **Installers and MSPs.** They are the channel, carry multi-site needs and earn commission.
3. **Student accommodation and campuses.** These have high user density.
4. Hospitality (hotels, guest houses, short-lets): branded free or paid Wi-Fi, but lower willingness to pay.
5. Community networks, NGOs and rural connectivity: project-funded, with case-study value.

# 4. Infrastructure requirements and how they shape the product

| Requirement | Evidence | Design response |
|---|---|---|
| Unreliable electricity | Nigeria: ≈ 32 outages/month for firms (WB ES, round unclear) | Edge survives abrupt power loss; low-power N100/ARM edge; reconnect storms |
| Internet outages and expensive backhaul | Widespread; Starlink in about 30 markets | Local authentication and vouchers with no cloud dependency; compressed sync |
| CGNAT and dynamic IPs (mobile, Starlink) | Common | Gateway-initiated WireGuard; RadSec |
| Low-cost hardware | MikroTik hEX ≈ ₦86.5k–₦100k; hAP ≈ ₦75k–₦185k | MikroTik-first; OpenWrt/uspot second; no enterprise controllers needed |
| Mobile-first admins and limited expertise | Qualitative | PWA; wizards; WhatsApp-integrated receipts and support |
| FX depreciation and inflation | NGN at ₦1,394/$ (Nov 2026); NBS inflation 14.06% | Local-currency pricing; prepaid credits; indexation |
| Limited international card access | Stripe does not onboard Nigerian/Kenyan/Ghanaian merchants directly (Unverified) | Local gateways (Paystack, Flutterwave, M-Pesa, MoMo); operator-owned accounts |
| Price sensitivity | Rivals charge 3% of revenue or about US$5.7 per router | Hybrid per-gateway pricing; free Community edition |
| Resale regulation | Nigeria: ISP licence wording; Indonesia-style crackdowns elsewhere | Operator bears licensing duty; partner with licensed ISPs ⚖ |

# 5. Payment rails for expansion

| Provider | Countries / fees (search extracts of official pages) |
|---|---|
| Paystack | NG 1.5% + ₦100 (cap ₦2,000); GH 1.95%; KE cards 2.9%, M-Pesa 1.5%; ZA 2.9% + R1; CI cards 3.2%, MoMo 1.95% |
| Flutterwave | NG 2% (cap ₦2,000); GH 2–2.6%; KE not found |
| M-Pesa Daraja (KE) | STK Push; callbacks are **not signed**, so re-query transaction status; merchant tariffs cut Aug 2026 (new rate not confirmed) |
| MTN MoMo Open API | Uganda, Ghana, Rwanda, Zambia, Cameroon, CI and others |
| Wave / Orange Money | Senegal, CI (Francophone phase) |

# 6. Conclusion

- **Africa is viable as the primary market** if HT targets revenue-generating operators through installers, prices locally and keeps fixed costs lean.
- Population alone is a poor guide. Ghana and Kenya offer better near-term commercial signals than Ethiopia or Egypt despite smaller populations.
- Nigeria, Ghana and Kenya together give a serviceable market large enough to pass the realistic break-even of about 1,200 paying organisations. Nigeria alone probably does not (see the Nigeria report).
