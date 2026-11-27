# HT Hotspot Manager: Africa, Global Markets and Payment Rails Research

Feasibility study input for HTREASURE LTD (UK). Compiled 2026-11-26. Access date for all sources: 2026-11-26.

## Method and limitations (read first)

- Research ran on WebSearch only, using the snippets the search tool returned. WebFetch to primary sites (cable.co.uk, lesafriques.com, tech-ish.com) failed because those hosts are blocked by the session network policy. No web-fetch sub-agent was available. So many figures are **secondary reports of primary datasets** and are labelled that way.
- Classification key: **VF** = Verified fact (an official or primary source states it directly). **UC** = Unverified claim (secondary or vendor source). **RE** = Reasonable estimate (derived by arithmetic from cited figures). **RFI** = Requires further investigation. **BK** = background knowledge, not re-sourced in this session. Treat BK as RFI before publishing.
- No figure below was invented. Where nothing was found, the field is `null` or marked "not found".
- Recommended next step: download ITU DataHub (internet %, fixed broadband per 100), World Bank WDI NY.GDP.PCAP.CD and SP.POP.TOTL, and the Cable.co.uk 2026 CSV directly, then replace the secondary figures.

---

## A. Africa country comparison

### A1. Core table

Sources: internet % from DataReportal Digital 2026 (Kepios; data from late 2025) unless noted. GDP per capita is 2024 current USD from secondary aggregators of World Bank and IMF data (UC; exact WB values may differ). Data price is the Cable.co.uk 2026 survey (June 2026) as reported second-hand. Population is derived as users / penetration (RE) unless noted.

| Country | Tier | Pop. (m) | Internet % | GDP pc USD (2024) | Fixed BB /100 | Mobile money | Data USD/GB | Starlink (2026) | Data protection law |
|---|---|---|---|---|---|---|---|---|---|
| Nigeria | 1 | ~240 (RE) | 45.5% (Oct 2025) | not found (current-$) | RFI (ITU) | Growing; bank transfer/USSD dominant (BK) | 0.39 (Cable 2026, UC) | Live | Nigeria Data Protection Act 2023 (BK) |
| Ghana | 1 | ~35 (RE) | 74.6% (end 2025) | ~2,400 (UC) | RFI | 78% adults hold MM acct (Findex 2024, via secondary, UC) | 0.40 (Cable 2026, UC) | Live | Data Protection Act 2012 (Act 843) (BK) |
| Kenya | 1 | ~58 (RE) | 40.5% (end 2025) | ~2,200 (UC) | RFI | 87% (Findex 2024, UC) | not found | Live; new sales paused in 7 counties since Jul 2026 (UC) | Data Protection Act 2019 (BK) |
| South Africa | 1 | ~65 (RE) | 79.6% (Oct 2025) | 6,253 (WB via TradingEconomics) | RFI | Low; cards/EFT dominate (BK) | 1.81 (2023 survey; 2026 not found) | **Not available**; licence blocked on B-BBEE 30% HDG rule (UC) | POPIA 2013 (BK) |
| Uganda | 1 | null | Conflicting: 21.8% (Oct 2026, Digital 2027 via MTN article, UC) vs 28% (Monitor) | ~1,220 (IMF via Worldometers, UC) | RFI | 68% (Findex 2024, UC) | not found (one secondary said ~USD 0.02, an outlier, RFI) | Conflicting: cleared 2026 / scheduled (UC) | Data Protection and Privacy Act 2019 (BK) |
| Tanzania | 1 | ~71 (RE) | 29.1% (Oct 2025); 31.2% (Oct 2026, UC) | ~1,200 (UC) | RFI | High (BK); Findex figure not found | not found | Listed "coming soon" (UC) | Personal Data Protection Act 2022 (BK) |
| Rwanda | 1 | null | 34% (start 2025, secondary); 31.7% (Oct 2026, UC) | ~1,090 (UC) | RFI | High (BK) | not found | Live (UC) | Law No. 058/2021 on personal data (BK) |
| Zambia | 2 | ~21.6 (RE from 7.13m/33%) | 33% (secondary, UC) | ~1,235 (UC) | RFI | 69% (Findex 2024, UC) | not found | Live (UC) | Data Protection Act 2021 (BK) |
| Zimbabwe | 2 | null | not found | ~2,650 (UC) | RFI | High, EcoCash-led (BK) | **43.75** (highest in Africa, Cable 2026, UC) | Live (UC) | Cyber and Data Protection Act 2021 (BK) |
| Botswana | 2 | null | not found | ~7,700 (UC) | RFI | Moderate (BK) | not found | Live (UC) | Data Protection Act 18 of 2024, in force Jan 2025 (VF via CIPIT/DLA Piper) |
| Malawi | 2 | null | not found | not found | RFI | Airtel/TNM (BK) | **0.38** (cheapest in Africa, Cable 2026, UC) | Live (UC) | Data Protection Act 2024; MACRA DPA launched 28 Jan 2025 (VF via CIPIT) |
| Ethiopia | 2 | ~136 (RE) | 21.7% (end 2025) | ~1,300 (UC) | RFI | telebirr-led (BK) | not found | Not live / date unspecified (UC) | Personal Data Protection Proclamation, gazetted 24 Jul 2024 (number 1321/2024 not confirmed) |
| Senegal | 2 | null | RFI (DataReportal page exists) | ~1,740 (UC) | RFI | 67% (Findex 2024, UC) | not found | Live (UC) | Law 2008-12 (BK) |
| Côte d'Ivoire | 2 | null | RFI | ~2,700 (UC) | RFI | High (BK); Findex figure not found | not found | Live since Jul 2026 (UC) | Law 2013-450 (BK) |
| Cameroon | 2 | null | RFI | ~1,760 (UC) | RFI | MTN/Orange (BK) | not found | "Coming soon" (UC) | Law No. 2024/017 of 23 Dec 2024; implementing decree pending (VF via DLA Piper) |
| Egypt | 2 | ~119 (DataReportal pop.) | 82.7% (Digital 2026, via AdOps Africa) | ~3,300 (UC) | RFI | Growing (Vodafone Cash, InstaPay) (BK) | not found (N. Africa avg 0.86, UC) | Unknown/not confirmed (UC) | Personal Data Protection Law 151/2020 (BK) |
| Morocco | 2 | ~38.5 (RE) | 92.2% (Digital 2026, via Wikipedia) | ~4,000 (UC) | RFI | Low-moderate (BK) | not found | Unknown/not confirmed (UC) | Law 09-08 (BK) |

Context figures:
- Cable.co.uk 2026 (June 2026, 237 countries, 5,603 plans): global average USD 2.59/GB, down from 8.18 in 2019 (UC, secondary).
- GSMA Mobile Economy Africa 2026: mobile contributed USD 240bn, 7.8% of GDP, in 2025 (UC, search snippet of GSMA). Mobile internet users in Africa were 416m (28%) in 2024 (GSMA Africa 2025).
- Findex 2025 (World Bank): 18% of adults in LMICs held a mobile money account in 2024, up from 3% a decade earlier (VF, World Bank/GSMA blog).
- Starlink: about 26 live African markets in Jun 2026, 28 by late Jul 2026, 30 by about Nov 2026 per one tracker (UC). Namibia rejected its licence in Mar 2026 (UC).

### A2. Payment rails by country (BK unless noted; confirm before use)

| Country | Main rails |
|---|---|
| Nigeria | Bank transfer (NIP), USSD, cards (Verve/Visa/MC), OPay, Moniepoint, PalmPay; Paystack and Flutterwave aggregate these |
| Ghana | MTN MoMo, Telecel Cash, AirtelTigo Money; GhIPSS; Paystack flat 1.95% (VF) |
| Kenya | M-Pesa (Daraja STK Push), Airtel Money, cards; Paystack M-Pesa 1.5% (VF) |
| South Africa | Cards, EFT / instant EFT (Ozow-type), SnapScan/Zapper; Paystack card 2.9% + R1 (VF) |
| Uganda | MTN MoMo (Open API), Airtel Money; Flutterwave |
| Tanzania | M-Pesa (Vodacom), Mixx by Yas (ex-Tigo Pesa), Airtel Money, HaloPesa |
| Rwanda | MTN MoMo (Open API), Airtel Money |
| Zambia | MTN MoMo, Airtel Money, Zamtel Kwacha |
| Zimbabwe | EcoCash, OneMoney, InnBucks; USD cash common |
| Botswana | Orange Money, MyZaka (Mascom), Smega (BTC); cards |
| Malawi | Airtel Money, TNM Mpamba |
| Ethiopia | telebirr, M-Pesa Ethiopia, CBE Birr |
| Senegal | Wave, Orange Money, Free Money / Mixx |
| Côte d'Ivoire | Orange Money, MTN MoMo, Moov Money, Wave; Paystack MM 1.95% (VF) |
| Cameroon | MTN MoMo, Orange Money |
| Egypt | InstaPay, Meeza cards, Vodafone Cash, Fawry |
| Morocco | Cards (CMI), bank transfer, m-wallets |

### A3. Hotspot / WISP ecosystem evidence

- **Kenya, Poa! Internet**: low-income Nairobi ISP. It reported ~21,000 subscribers (2017), 3,000+ public hotspots in Nairobi/Kiambu (2019, Wi-Fi NOW), and 12,000 homes connected (later report). It raised USD 28m led by Africa50. KES 10 bought about 1 hour unlimited (UC, press 2017-2019). This proves a model of pay-per-hour micro-pricing in informal settlements.
- **Kenya, TunapandaNET** (Kibera community network, Internet Society, 2018) (VF-ISOC).
- **South Africa, Zenzeleni** (Eastern Cape cooperative ISP; ICASA licence exemption; up to 4 Mbps for R25/month, News24 2023) (VF-press).
- **Nigeria**: NCC says all communication services need a licence (Licensing Regulations; 2025 draft adds class licence / general authorisation). It reportedly challenged Google Station for lacking an ISP licence (Techpoint, UC).
- **Uganda/Tanzania public Wi-Fi**: no source found this session (RFI).
- Anecdotal (BK, RFI): MikroTik voucher hotspots are common in Kenya, Nigeria, Uganda, Zambia and Zimbabwe, and local billing vendors sell M-Pesa-integrated hotspot billing. This is the most direct competitor class. Verify with a vendor scan.

### A4. Licensing for internet resale (brief)

- Nigeria: an ISP / Internet Service Provision licence (NCC) is required for communications services (VF, NCC regs). Whether a venue reselling vouchers needs its own licence is RFI.
- Kenya: Communications Authority of Kenya licensing applies (Application Service Provider / Network Facilities). Not sourced this session (RFI).
- South Africa: ICASA ECS/ECNS licences or exemption. Zenzeleni operates under an exemption (VF-press). The Starlink resale cease-and-desist shows active enforcement (UC).
- Tanzania (TCRA Application Services licence), Uganda (UCC), Rwanda (RURA): RFI.
- General point for the SaaS: HTREASURE as a software vendor is unlikely to be the licensee. Its venue/WISP customers are. The ToS should put licensing responsibility on the operator. Get local counsel per launch market.

---

## B. Payment providers

| Provider | Countries / eligibility | Fees (as found) | Settlement / currency | Split / subaccounts | Refunds | Webhook security | Class |
|---|---|---|---|---|---|---|---|
| **Paystack** (Stripe-owned) | Nigeria, Ghana, Kenya, South Africa, Côte d'Ivoire (Stripe "extended network"). Egypt/Rwanda: RFI | Ghana 1.95% flat (cards, MoMo, bank); Kenya local cards 2.9%, intl 3.8%, M-Pesa 1.5%; SA local cards 2.9% + R1 (ex VAT), EFT 2%, intl 3.1% + R1; CI local cards 3.2%, MoMo (Wave/MTN/Orange) 1.95%, intl 3.8% (ex VAT). Transfers: Ghana GHS 1 to MoMo, GHS 8 to bank; SA ZAR 3; Kenya M-Pesa payouts KES 20-60 (third-party) | Local currency settlement to local bank; merchant must be a registered local business (BK) | Yes: Subaccounts and Split Payments API (BK) | Yes, via Refunds API (BK) | HMAC-SHA512 `x-paystack-signature` + IP allowlist (BK) | Fees VF (support.paystack.com); others BK |
| **Flutterwave** | 33-34+ African countries + US/UK/EU (secondary) | Nigeria local 2.0% (1.4% + 0.6% platform), capped NGN 2,000 (since Apr 2025); Ghana cards 2.6%, MoMo/bank 2%; Kenya not found | Local and USD settlement (BK) | Yes, subaccounts / split (BK) | Yes (BK) | `verif-hash` secret header; v4 HMAC (BK) | UC (aggregators) |
| **M-Pesa Daraja** (Safaricom, Kenya) | Kenyan Paybill or Buy Goods till holder (KRA PIN, business docs, C2B application form) | API free; standard tariff applies. Buy Goods merchant fee 0.5% capped KES 200 (2017/2022 tariff). Aug 2026: free threshold raised to KES 500 (Standard, UC; new % not confirmed) | Settles into M-Pesa org account, then bank; KES only | No native split; done in-app | Reversal via Transaction Reversal API (BK) | No signed callbacks; use secret callback URL, IP allowlist, and Transaction Status query to verify (BK) | Tariff VF (Safaricom PDF), Aug 2026 change UC |
| **MTN MoMo Open API** | Uganda first; extended to Ghana, Zambia, Cameroon, Eswatini, CI, Benin, Rwanda, Guinea, Congo, SA, Liberia (Ericsson case study) | Portal free; transaction fees per commercial agreement (MTN FAQ) | Local currency per country entity | Disbursements API | Refund endpoint in Collections v2 (BK) | Callback URL; verify via GET status (BK) | VF (MTN/Ericsson) |
| **Airtel Money Open API** | Per-country (Uganda, Tanzania, Rwanda, Zambia, Malawi, Kenya, Nigeria, etc.); 400+ businesses in 14 countries on portal (pilot) | Negotiated | Local | Disbursement API | Refund API (BK) | Callback with hash option (BK) | UC |
| **Orange Money Web Payment** | Orange MEA markets (Orange says 13 countries for multi-country API); production list includes Mali, Cameroon, Senegal, Madagascar, Botswana, Guinea, Niger | Negotiated | XOF/XAF etc. | No | Limited | Notify URL + token | UC |
| **Wave Business API** | Senegal, Côte d'Ivoire, Uganda, Mali, Burkina Faso, Gambia; separate entity per country | 1% capped XOF 5,000 (vendor blogs, UC); bank cash-out XOF 250 | XOF | Payout API | Yes (BK) | HMAC signed webhooks (BK) | UC |
| **Stripe (UK entity)** | HTREASURE LTD is eligible as a UK company. Merchants in Nigeria/Kenya/Ghana/CI/SA **cannot open direct Stripe accounts**; they are served through Paystack (UC, consistent across secondary sources) | UK standard cards 1.5% + 20p; premium 1.9% + 20p; EEA 2.5% + 20p; intl 3.25% + 20p; +2% FX | GBP + multi-currency | Stripe Connect for platforms (UK prices not confirmed; US page shows USD 2 per active account/month for platform-handled pricing; payouts 0.25% + fixed) | Yes | `Stripe-Signature` HMAC-SHA256 | Card rates VF (stripe.com/gb/pricing mirror); Connect RFI |
| **PayPal** | Nigeria could not receive funds 2004 to Jan 2026. On 27 Jan 2026 PayPal launched receive via **Paga** wallet link, with early user complaints | Standard PayPal | NGN withdrawal via Paga | n/a | Yes | IPN / webhooks | VF-press (Nairametrics) |
| **Paddle** (MoR) | Global; sells to buyers worldwide and handles VAT/sales tax | 5% + 50c, no monthly fee | Payouts to UK bank | No (not a marketplace) | Yes | Signed webhooks | UC (secondary, consistent) |
| **Lemon Squeezy** (MoR, Stripe-owned since Jul 2024) | Global | 5% + 50c (one competitor says 7% + 50c); +1.5% intl, PayPal surcharges; sellers being moved to **Stripe Managed Payments** (+3.5% on Stripe fees) | | No | Yes | Signed webhooks | UC |

### B1. Implications for architecture
1. **Two-layer billing.** (a) HTREASURE bills operators for the SaaS subscription via Stripe UK (cards worldwide) or Paddle (MoR, for VAT simplicity). (b) Operators collect end-user voucher payments with **their own** local gateway credentials (Paystack / Flutterwave / Daraja / MoMo / Wave), configured per tenant. This avoids HTREASURE becoming a payment intermediary that needs local PSP licensing.
2. If revenue share on voucher sales is wanted, use Paystack/Flutterwave subaccounts and split payments. This needs a local Paystack entity or a partner (RFI).
3. Daraja callbacks are not signed. Always verify by querying transaction status before issuing a voucher.

---

## C. International markets

### C1. Demand evidence

| Market | Evidence | Class |
|---|---|---|
| **Philippines, PisoWiFi** | Coin-operated "vendo" hotspots, from PHP 1 for timed access, widely deployed in rural and semi-urban areas (arXiv 2604.02774, 2026). Starter kit PHP 6-9k; plug-and-play PHP 15-30k (TP-Link PH guide 2026, vendor). Software licensors: LPB, AdoPiSoft (one-time licence model). Pisonet replaced internet cafes in low-income areas (Wikipedia). Strong fit for low-price, one-off-licence or tiny-SaaS pricing plus GCash/Maya e-wallet top-up | VF existence; UC economics |
| **Indonesia, RT/RW Net** | Neighbourhood resale of home broadband via MikroTik + Mikhmon vouchers (many academic papers: JAMI 2022, Telkom Univ.). Kominfo/Komdigi with APJII cracking down on **illegal** RT/RW Net; 112 operators disciplined (Bisnis, Jan 2025). APJII claims Rp 100bn losses. Licensed RT/RW Net from ~Rp 159k (Katadata) | VF (press); regulatory risk high |
| **India, PM-WANI** | Licence-free Public Data Offices: 391,599 hotspots (26 Nov 2025); **409,403** (28 Feb 2026, DoT/PIB); 24.47m users. PDOAs need captive-portal / voucher / billing software. Strong structured market | VF (DoT) |
| **Brazil, provedores regionais** | ~53.9m fixed BB accesses end-2025 (Anatel). Small providers (PPP) at 55.5% share (Nov 2024), 56.1% (Jul 2025). TIC Provedores 2024: 45% microenterprises. Mature local ISP-billing competitors (e.g. IXC, SGP, MK-Auth) (BK) | VF (Anatel via Teletime) |
| **Mexico, fichas WiFi** | Micro-WISPs selling time-limited printed tickets (fichas) for cash. Syscom vendor guide says under USD 100 equipment (vendor, UC). Milenio covers WISPs as a profitable business in marginalised areas. No count of operators found (RFI) | UC |
| **Pakistan, Bangladesh** | Not researched in depth; MikroTik hotspot / cable-net resellers are common (BK, RFI) | RFI |
| **UK / EU / US / CA / AU** | Market is guest Wi-Fi marketing/analytics (Purple, etc.), not voucher resale. Venues pay for GDPR-compliant data capture and marketing integrations | UC |
| **Middle East, Caribbean** | No evidence gathered this session | RFI |

### C2. Market size (paid-report summaries, LOW reliability)
"Wi-Fi hotspot market" 2025 estimates: IMARC USD 7.5bn (2025) to 26.9bn by 2034 (14.73% CAGR). Expert Market Research USD 6.46bn (2025), 15.4% CAGR. MRFR USD 6.19bn (2025; internally inconsistent figures). GIA USD 6.7bn (2024) to 17.1bn by 2030 (17%). GII USD 5.34bn (2024), 9.94%. These cover hardware and services broadly. **No captive-portal-specific market figure was found.** Do not use them for SAM/SOM. Use bottom-up counts instead (PM-WANI PDOs, Brazil PPPs, PisoWiFi vendors).

### C3. Regulatory notes

- **UK GDPR + PECR (guest Wi-Fi marketing).** The ICO soft opt-in applies only if (1) you collect the details directly in the course of a sale or negotiation, (2) you market your own similar products, and (3) an opt-out is offered at collection and in every message. The ICO refused soft opt-in where a guest checkout gave no opt-out (Slaughter and May review of ICO enforcement). Free Wi-Fi login is arguably not a "sale", so explicit unticked opt-in consent is safest. Wi-Fi access should not be conditional on marketing consent (Purple vendor guidance, aligned with UK GDPR "freely given"). Product requirements: separate unticked consent box, consent log with timestamp/version, unsubscribe, retention limits, privacy notice, DPA with operators (HTREASURE = processor). (VF for ICO rules; UC for Wi-Fi application)
- **UK Investigatory Powers Act 2016.** Retention duties arise only when the Home Secretary serves a **retention notice** on a telecommunications operator (IPA Part 4; Notices Regime Code of Practice June 2025). Small venues are not under a general duty to retain logs unless served. However, "telecommunications operator" is broad under the IPA, so this is "not generally applicable" but not a formal exemption (VF statute; application RFI, needs counsel). Optional session log retention should be a configurable feature.
- **EU GDPR + ePrivacy.** Same consent logic as above. Also note the CJEU *McFadden* (C-484/14, 2016) ruling on open Wi-Fi and password protection (BK). Data retention is national and fragmented after the CJEU rulings (BK).
- **US CALEA.** 47 USC 1001 et seq. exempts equipment and services supporting "private networks". The FCC 2006 Second Report and Order (FCC 06-56) treated establishments that acquire broadband for their own patrons (examples: coffee shops, hotels, libraries) as not covered, but the upstream ISP connection is covered (Network World/EDUCAUSE commentary; Datto KB). Small venues are generally not CALEA-obligated. A WISP selling to the public **is** a broadband provider and is covered (BK). (UC; verify against FCC 06-56)
- **India PM-WANI**: PDOAs must register with DoT and follow KYC / authentication and log retention rules (BK, RFI).
- **Indonesia**: RT/RW Net resale without an ISP licence is illegal. Do not market the product as enabling unlicensed resale.

---

## Evidence table

All accessed 2026-11-26.

| # | Claim | Source URL | Pub. date | Country | Reliability | Class |
|---|---|---|---|---|---|---|
| 1 | Paystack fees GH/KE/ZA/CI | https://support.paystack.com/en/articles/2130306 | undated (live page) | GH, KE, ZA, CI | High | VF |
| 2 | Paystack transfers pricing | https://support.paystack.com/en/articles/2130370 | undated | multi | High | VF |
| 3 | Flutterwave NG 2% cap NGN 2,000 | https://apis.io/plans/flutterwave/flutterwave-plans-pricing/ ; https://makerstack.co/reviews/flutterwave-review/ | 2026 | NG | Medium-low | UC |
| 4 | Flutterwave Ghana fees | https://www.lilachbullock.com/flutterwave-in-ghana/ | n/d | GH | Low | UC |
| 5 | Stripe extended network = NG, GH, KE, ZA, CI via Paystack | https://docs.stripe.com/payments/countries/nigeria ; https://www.worldfirst.com/af/blog/business-banking-insights/stripe-review-africa/ | 2025-26 | Africa | Medium | UC |
| 6 | Stripe UK card pricing | https://stripe.com/gb/pricing | live | UK | High | VF |
| 7 | Stripe Connect per-account / payout fees | https://stripe.com/connect/pricing | live | US/EU | High (non-UK) | RFI for UK |
| 8 | Daraja STK requirements | https://dev.to/eric_muturi/requirements-for-m-pesa-online-payment-setup-in-kenya-2025-guide-2bjl | 2025 | KE | Low-medium | UC |
| 9 | M-Pesa Buy Goods 0.5% cap KES 200 | https://www.safaricom.co.ke/images/Downloads/the-mpesa-business-till-tariff.pdf ; https://techweez.com/2022/11/05/new-safaricom-tariffs-pay-bill-buy-goods/ | 2022 | KE | High (may be superseded) | VF |
| 10 | Aug 2026 merchant fee cut, KES 500 free threshold | https://www.standardmedia.co.ke/business/article/2001554316/safaricom-halves-m-pesa-merchant-fees-in-cbk-led-move | 2026-08-02 | KE | Medium | UC |
| 11 | MTN MoMo API country rollout | https://www.ericsson.com/en/cases/2023/mtn-mobile-money-open-apis ; https://www.mtn.co.ug/helppersonal/mtn-open-api/ | 2023 | multi | High | VF |
| 12 | Airtel developer portal 14 countries | https://www.uncdf.org/article/8241/airtel-money-and-uncdf-launch-open-apis-to-support-innovators-accelerate-digital-financial-inclusion ; https://thecondia.com/airtel-money-developer-portal-mtn-chenosis-api/ | 2022-24 | multi | Medium | UC |
| 13 | Orange Money WebPay | https://developer.orange.com/apis/om-webpay | live | Orange MEA | High | VF (coverage RFI) |
| 14 | Wave 1% fee | https://kolonell.com/en/blog/wave-1-percent-fee-real-merchant-margin-senegal-2026 | 2026 | SN, CI | Low (agency blog) | UC |
| 15 | PayPal Nigeria via Paga, 27 Jan 2026 | https://nairametrics.com/2026/01/27/paypal-returns-to-nigeria-through-paga-13-years-after-partnership-request/ | 2026-01-27 | NG | Medium-high | VF (press) |
| 16 | Paddle / LS 5% + 50c; LS to Stripe Managed Payments | https://checkoutpage.com/blog/paddle-pricing ; https://dodopayments.com/blogs/paddle-vs-lemon-squeezy/ ; https://techcrunch.com/2024/07/26/stripe-acquires-payment-processing-startup-lemon-squeezy/ | 2024-26 | Global | Medium | UC |
| 17 | Internet % NG/KE/TZ/ZA/GH/ET | https://datareportal.com/reports/digital-2026-nigeria (and -kenya, -tanzania, -south-africa, -ghana, -ethiopia) | 2025-11/12 | as named | High (Kepios) | VF |
| 18 | Egypt 82.7%, pop 119m | https://adops.africa/digital-2026-africa-media-plan/ | 2026 | EG | Medium | UC |
| 19 | Morocco 92.2% | https://en.wikipedia.org/wiki/Information_technology_in_Morocco | 2026 | MA | Medium | UC |
| 20 | Uganda 21.8%, KE 40.6%, RW 31.7%, TZ 31.2% (Oct 2026) | https://techjaja.com/mtn-uganda-mogo-smartphone-financing-partnership | 2026 | UG etc. | Medium-low | UC |
| 21 | GDP pc 2024 (various) | https://www.theglobaleconomy.com/rankings/gdp_per_capita_current_dollars/Africa/ ; https://www.worldometers.info/gdp/gdp-per-capita/?region=africa&year=2024&metric=nominal ; https://tradingeconomics.com/south-africa/gdp-per-capita-us-dollar-wb-data.html | 2025 | multi | Medium | UC |
| 22 | Cable.co.uk 2026: Malawi 0.38, Nigeria 0.39, Ghana 0.40, Zimbabwe 43.75, global 2.59 | https://lesafriques.com/en/2026/10/mobile-data-costs-across-africa-full-53-country-ranking-0-38-to-43-75-per-gb/ ; https://www.mappr.co/mobile-data-pricing-by-country/ | 2026-10 | multi | Medium (secondary of primary) | UC |
| 23 | SA 1GB USD 1.81 (2023) | https://www.news24.com/news24/tech-and-trends/gig-guide-the-countries-with-the-cheapest-and-most-expensive-data-and-how-sa-measures-up-20230927 | 2023-09-27 | ZA | Medium | UC |
| 24 | Starlink Africa status | https://tech.africa/starlink-africa/ ; https://data.spaceinafrica.com/penetration-analysis ; https://www.advanced-television.com/2026/03/27/starlink-now-working-in-27-african-nations/ | 2026 | multi | Medium | UC |
| 25 | Findex mobile money % | https://www.worldbank.org/en/publication/globalfindex/report ; https://businessfront.com/finance/insights/cash-digital-banked-african-countries/ | 2025 | multi | High (WB) / Low (secondary) | VF / UC |
| 26 | GSMA Africa 2025/26 | https://www.gsma.com/about-us/regions/africa/gsma_resources/the-mobile-economy-africa-report-2025/ | 2025 | Africa | High | VF |
| 27 | Poa Internet hotspots / funding | https://wifinowevents.com/news-and-blog/poa-internet-deploys-3000-public-wi-fi-hotspots-in-kenya/ ; https://www.africa50.com/our-funds/projects/poa-internet/ | 2019-22 | KE | Medium | VF (dated) |
| 28 | Zenzeleni / TunapandaNET | https://www.internetsociety.org/blog/2017/04/zenzeleni-do-it-yourself-how-a-rural-community-in-south-africa-became-a-telecommunication-operator/ ; https://www.news24.com/news24/tech-and-trends/news/r25-for-uncapped-wifi-zenzeleni-networks-bridging-digital-divide-in-rural-sa-20230706 | 2017-23 | ZA, KE | High | VF |
| 29 | NCC licence requirement | https://ncc.gov.ng/sites/default/files/2025-10/Draft-Licensing-Regulations-2025.pdf ; https://techpoint.africa/news/google-free-wi-fi-ncc-big-brother/ | 2025 | NG | High / Low | VF / UC |
| 30 | Botswana DPA 2024, Cameroon 2024/017, Malawi DPA 2024, Ethiopia PDP 2024 | https://cipit.strathmore.edu/understanding-botswanas-2018-and-2024-data-protection-acts/ ; https://www.dlapiperdataprotection.com/?c=CM&t=law ; https://cipit.strathmore.edu/review-of-the-malawi-data-protection-act-2024/ | 2024-25 | BW, CM, MW, ET | High | VF |
| 31 | PisoWiFi model and costs | https://www.tp-link.com/ph/blog/1123/piso-wifi-philippines-complete-operator-guide-2026/ ; https://arxiv.org/html/2604.02774v1 ; https://en.wikipedia.org/wiki/Pisonet | 2026 | PH | Medium (vendor) / High (paper) | VF existence; UC economics |
| 32 | RT/RW Net crackdown | https://teknologi.bisnis.com/read/20250104/101/1828801/rtrw-net-ilegal-ramai-di-pulau-jawa-112-oknum-ditertibkan-komdigi/2 ; https://katadata.co.id/amp/digital/teknologi/6704edba2a33c/rtrw-net-ilegal-disebut-merugikan-operator-seluler-rp-100-miliar-apa-itu/ | 2024-25 | ID | Medium-high | VF (press) |
| 33 | PM-WANI hotspots | https://www.dot.gov.in/static/uploads/2026/04/32bddfeaf26b0921914c8191c588633d.pdf ; https://telecomtalk.info/?p=1005923 | 2026 | IN | High | VF |
| 34 | Brazil PPP share | https://teletime.com.br/17/12/2025/numero-de-provedores-regionais-de-internet-desacelera-no-brasil/ ; https://agenciagov.ebc.com.br/noticias/202602/acesso-a-banda-larga-fixa-cresceu-2-7-em-dezembro-de-2025-em-comparacao-ao-mesmo-periodo-do-ano-anterior-segundo-anatel | 2025-26 | BR | High | VF |
| 35 | Mexico fichas micro-WISP | https://syscom.mx/blog/venda-acceso-a-internet-con-una-baja-inversion-inicial-micro-wisp ; https://amp.milenio.com/negocios/wisp-rentable-negocio-internet-zonas-marginadas-mexico | n/d | MX | Low (vendor) | UC |
| 36 | Wi-Fi hotspot market size | https://www.imarcgroup.com/wi-fi-hotspot-market ; https://www.marketresearch.com/Expert-Market-Research-v4220/Wi-Fi-Hotspot-Forecast-41484348 ; https://marketresearchfuture.com/reports/wi-fi-hotspot-market-32606 | 2025-26 | Global | Low (paid summaries) | UC |
| 37 | ICO soft opt-in rules | https://ico.org.uk/for-organisations/guide-to-pecr/guidance-on-direct-marketing-using-electronic-mail/how-do-we-comply-with-the-rules-on-sending-marketing-by-electronic-mail ; https://slaughterandmay.com/media/ffqd0nme/consents__records_and_disguises___lessons_from_ico_direct_marketing_enforcement_actions_3629pdf.pdf | live / n.d. | UK | High | VF |
| 38 | Guest Wi-Fi consent practice | https://www.purple.ai/guides/gdpr-compliance-guest-wifi | n/d | UK/EU | Low-medium (vendor) | UC |
| 39 | IPA retention notices | https://www.legislation.gov.uk/ukpga/2016/25/part/4/enacted ; https://assets.publishing.service.gov.uk/media/6842f5040392ed9b784c0134/Notices_Regime_Code_of_Practice_-_June_2025.pdf | 2016 / 2025-06 | UK | High | VF (application RFI) |
| 40 | CALEA private network / coffee shops | https://www.networkworld.com/article/855492/lan-wan-still-more-questions-about-the-fcc-order-on-net-wiretapping.html ; https://networkinghelp.datto.com/help/Content/kb/Networking/General%20Information/KB115005540103.html ; https://library.educause.edu/resources/2006/1/calea-and-private-networks-in-academia | 2006 / n.d. | US | Medium | UC (verify FCC 06-56) |
