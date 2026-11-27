---
title: "Global Market Research"
subtitle: "HT Hotspot Manager — HTREASURE LTD feasibility study"
date: "26 November 2026"
---

# Summary

Outside Africa, the market splits in two:

- **High-income markets** (UK, EU, US, Canada, Australia) buy guest-Wi-Fi *marketing and compliance*. Purple, Cloud4Wi, IronWiFi, Tanaza and the UniFi/Omada built-in portals serve them. Customers acquire at a higher cost, but pay more and churn less.
- **Emerging voucher-Wi-Fi markets** (Philippines PisoWiFi, Indonesia RT/RW Net, India PM-WANI, Brazil *provedores*, Mexico *fichas*) look like the African use case. Each is served by entrenched local tools, and some carry regulatory risk.

**Recommendation:**

- Do not lead internationally.
- After the Africa launch, open **self-serve international sign-ups (UK first)**, positioned as a "multi-vendor, affordable, GDPR-ready portal for MSPs".
- Evaluate India PM-WANI and the Philippines as the next voucher-style markets.

Published "Wi-Fi hotspot market" sizes (US$5.3–7.8 bn for 2024/25, from IMARC, EMR, MRFR, GIA and GII summaries) are **low-reliability paid-report summaries** covering hardware and services broadly. No captive-portal-specific figure was found. They are not used in the forecast.

# 1. Market-by-market evidence

| Market | Demand evidence | Competition | Regulation | Fit |
|---|---|---|---|---|
| **United Kingdom** | Venues and MSPs need branded guest Wi-Fi with consent capture (UK GDPR/PECR) | Purple (paid tiers quote-only), IronWiFi ($13/AP/month, $65/venue minimum), Tanaza ($1.99/device), HotspotSystem ($9.90/location), UniFi/Omada free portals | UK GDPR + PECR (use an unticked opt-in box, since the ICO restricts soft opt-in); IPA retention only if a notice is served | **High**: HT's home jurisdiction; Stripe/Paddle billing |
| EU | Same as UK; multilingual | Same + Cloud4Wi | GDPR + ePrivacy; national retention laws | Medium (after the UK) |
| United States / Canada | Large SMB base; MSP channel | Same + many MSP tools | CALEA generally not applicable to venues serving patrons (FCC 06-56, to be verified); state privacy laws | Medium; high CAC |
| Australia | Similar to UK | Same | Privacy Act | Low-medium |
| **India** | **PM-WANI: 409,403 licence-free public hotspots (DoT, 28 Feb 2026)**; Public Data Office Aggregators (PDOAs) need portal, voucher and billing software | Domestic PDOA platforms | PDOA registration, KYC, log retention (Requires further investigation) | Medium-high, but needs local partner and compliance |
| Pakistan / Bangladesh | MikroTik hotspot and cable-net resellers common (background knowledge; not researched) | Local tools | Requires further investigation | Unknown |
| **Philippines** | **PisoWiFi** coin "vendo" hotspots widespread (arXiv 2604.02774, 2026) | LPB, AdoPiSoft (one-time licences) | Requires further investigation | Medium: price points very low; hardware-bundled software |
| Indonesia | **RT/RW Net** MikroTik + Mikhmon voucher resale | Mikhmon (abandoned), local | **High risk:** unlicensed resale illegal; 112 operators disciplined (Jan 2025) | Low until regulatory clarity |
| Brazil | Small providers hold 56.1% of fixed broadband (Anatel, Jul 2025) | Mature local ISP billing (IXC, SGP, MK-Auth; background knowledge) | Anatel | Low-medium (PPPoE billing focus, Portuguese) |
| Mexico | Micro-WISP *fichas* (printed time tickets) | Local vendors | Requires further investigation | Medium (Spanish) |
| Middle East / Caribbean | No evidence gathered | — | — | Requires further investigation |

# 2. Africa versus international comparison

| Dimension | Africa (NG/GH/KE) | International (UK/EU/US) | Emerging voucher markets (IN/PH/MX) |
|---|---|---|---|
| Addressable customers | Thousands of micro-operators (bottom-up; no published counts) | Very large SMB venue base | Very large (PM-WANI alone 409k hotspots) |
| Purchasing power | Low; ARPA ≈ US$7–13 | High; ARPA ≈ £15–40 | Very low |
| Competition | Young local SaaS (3% revenue share), abandoned OSS | Crowded, well-funded | Entrenched local tools |
| CAC (model assumption) | £30–60 via installers/communities | £110–220 via search/content | Unknown; partner-led |
| Regulatory complexity | Medium-high (licensing ambiguity, payments) | Medium (GDPR/PECR well understood) | Medium-high |
| Support load | High (low skill, outages) | Medium | High |
| Payment collection | Local gateways; FX risk | Stripe/Paddle; simple | Local |
| Margins | Thin; volume-dependent | Healthy | Thin |
| Retention | Risk of micro-business churn | Better | Unknown |
| HT advantage | Offline-first, agents, local payments, MikroTik | Multi-vendor, price, MSP white-label | Offline-first, MikroTik |

# 3. Prioritised international roadmap

| Order | Market | Timing | Entry mode |
|---|---|---|---|
| 1 | **UK** (self-serve + MSP partners) | Phase 4 (about month 12–15) | Stripe/Paddle billing; GDPR features; UniFi/Omada adapters (Phase 5) |
| 2 | Ireland / Netherlands / Nordics (English-friendly EU) | Phase 6 | Same |
| 3 | **India PM-WANI** (via PDOA partner) | Phase 6+ | Partnership; compliance study first |
| 4 | Philippines | Phase 6+ | Hardware partner bundling |
| 5 | US/Canada MSPs | Phase 6+ | Channel only |
| — | Indonesia | Defer | Until the licensing model is clear |

The UK is first because HTREASURE is UK-registered (legal and support proximity), payment collection is straightforward and willingness to pay is higher. It also supplies hard-currency revenue that hedges naira exposure.
