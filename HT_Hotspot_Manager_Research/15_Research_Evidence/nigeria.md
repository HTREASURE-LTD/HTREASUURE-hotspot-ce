# Nigeria Market & Regulatory Research — HT Hotspot Manager feasibility

Access date for all sources: **2026-11-26**. Researcher: automated desk research.

## Method and limitations (read first)

- Evidence was gathered with web search only. Direct page fetches failed in this session: ncc.gov.ng, cbn.gov.ng, paystack.com and withinnigeria.com all returned DNS failures in the sandbox, so I could not open primary documents myself. Every figure below comes from search-result extracts of the named URL. Where the URL is a primary source (ncc.gov.ng, ndpc.gov.ng, paystack.com docs, monnify.com, starlink.com), reliability is rated "High (primary, via search extract)". It should still be re-checked by opening the page before anyone relies on it.
- Classifications used: **VF** = Verified fact (stated in a primary or multiple consistent sources); **CR** = Calculated result; **RE** = Reasonable estimate; **UC** = Unverified claim (single secondary source / marketing); **RFI** = Requires further investigation.
- Publication dates are given where the search extract showed them; "n.d." means no date was visible.
- **Nothing here is legal advice.** Items marked ⚖ need confirmation by Nigerian counsel (telecoms/NCC, data protection/NDPC, payments/CBN).

---

## 1. NCC licensing: internet resale, hotspots and WISPs

### 1.1 Which licence applies
- **Commercial Wi-Fi hotspot operators need an ISP licence.** NCC's Wi-Fi hotspot conditions in the 2.4 GHz ISM guidelines, summarised by Lexology and quoted in an ITU case study, say "all commercial Wi-Fi Hotspot operators shall possess an ISP Licence". The same text says Wi-Fi hotspots must be **registered and authorised by the NCC**. [VF for the guideline text; the ITU case study is about 2004, so whether the rule is still current is RFI ⚖]
  - https://www.lexology.com/library/detail.aspx?g=c0b274b5-2e23-42e2-940f-f69bf168bb76 (n.d.)
  - https://www.itu.int/ITU-D/treg/case_studies/licensing/nigeria_cs.pdf (c. 2004)
- An NCC draft from January 2026 (60 GHz licence-exempt band guidelines) repeats that "all Wi-Fi Hotspots/PP links shall be registered and authorised by the Commission". It also says authorised hotspots shall be **reported annually** and that equipment must be **type-approved**. It is a draft and covers the 60 GHz band only, but it shows NCC's current thinking. [VF that the draft says this]
  - https://ncc.gov.ng/sites/default/files/2026-01/Draft-Guidelines-for-the-use-of-60-GHz-License-Exempt-Band-for-Multi-Gigabit-Wireless-Systems.pdf (Jan 2026)
- **ISP licence = Individual licence, 5-year term.** NCC fee tables list "Internet Services (ISP) | 5 Years | ₦500,000". One NCC table adds a footnote: "Plus ₦500,000 for each approved location of service". The current fee page says its fee structure took effect in January 2007 and is still in force. [VF in substance; whether ₦500k is still current is RFI because the 2025 regulation review may change it]
  - https://ncc.gov.ng/licence-fees-pricing ; https://ncc.gov.ng/licensing-regulation/licensing/fees-pricing (n.d.)
- **Application charges:** a non-refundable administrative charge of **5% of the licence fee** is paid on submission through the Licensing Application Management System. The licence fee itself is paid on approval; one law-firm guide says within 30 days. [VF, NCC FAQ] https://ncc.gov.ng/licensing-regulation/licensing/licensing-faq
- **Class licence:** a registration-only general authorisation with a flat **₦10,000** fee. [VF, NCC FAQ] Per a law-firm guide, Class licences include "sales and installation of terminal equipment", which lists **Wi-Fi bundle sales to end consumers** as a covered activity. [UC: law-firm marketing guide] https://tcorporatelegaladvisory.com/sales-and-installation-of-terminal-equipment-licenses/ (2026)
- **Foreign participation and capital:** one legal guide says there is no minimum share capital for an ISP licence, but a company with foreign participation needs **₦100,000,000** minimum share capital. [UC/RFI ⚖] (quoted in search for ncc ISP licence; source: legal-practice guide surfaced via globallawexperts.com)
- **ISP numbers:** Nairametrics reported in July 2024 that licensed ISPs had fallen to **242** as operators failed to renew. https://nairametrics.com/2024/07/09/nigerias-isps-shrink-to-242-as-struggling-operators-fail-to-renew-licence [VF, press]

### 1.2 Who needs a licence? (venue vs voucher reseller vs SaaS)
- **A venue that sells paid Wi-Fi** is, on the guideline text, a "commercial Wi-Fi hotspot operator", so on that literal reading it needs an ISP licence plus registration of each hotspot. [RE ⚖. In practice many venues resell under an upstream licensed ISP's authorisation. Whether that model is acceptable to NCC is RFI.]
- **A voucher reseller** (selling access codes on behalf of a licensed operator) may fall under a Class licence (terminal equipment / Wi-Fi bundle sales) or need no licence if it acts as the licensee's agent. [RFI ⚖]
- **The SaaS vendor itself** (HT Hotspot Manager, UK) supplies software and does not provide connectivity. No source found brings pure SaaS billing software under NCC licensing. [RE ⚖. Confirm, especially if the vendor collects end-user money; see §3.6.]
- **Precedent models in Nigeria:**
  - Facebook/Tizeti Express Wi-Fi paid local entrepreneurs a **15% commission**, with Tizeti holding the ISP licence. [VF, press: naijatechguide.com/express-wifi-facebook.html]
  - iWayAfrica "Mini" gave the hotspot operator **90%** of revenue. [UC]
  - These show the common "licensed ISP + retail partner" pattern.

### 1.3 2024–2026 NCC changes
- **July 2025:** NCC published a Consultation Paper on reviewing the Licensing Regulations 2019, with comments due 29 Aug 2025. https://ncc.gov.ng/sites/default/files/2025-07/NCC-Consultation-Paper-on-the-Licensing-Regulations.pdf [VF]
- **October 2025:** NCC published Draft Licensing Regulations 2025, which define Individual and Class licences. https://ncc.gov.ng/sites/default/files/2025-10/Draft-Licensing-Regulations-2025.pdf [VF]
- **December 2025:** Report of the Public Inquiry on Subsidiary Legislations, proposing new Regulations 29–31 for new services. https://ncc.gov.ng/sites/default/files/2025-12/Report-of-the-Public-Inquiry-on-Subsidiary-Legislations---December-2025.pdf [VF]
- **Gazetting:** I found no evidence that the 2025 Licensing Regulations had been gazetted by Nov 2026. NCC's regulations page still lists them as a draft. [RFI]
- **July 2025 draft General Authorisation Framework:** includes a regulatory sandbox, proof-of-concept route and Interim Service Authorisation. https://techeconomy.ng/ncc-unveils-new-authorisation-framework-to-drive-innovation-in-nigerias-telecom-sector [VF, press]
- **Internet Code of Practice:** a 2026 industry article says it "tightens oversight of public Wi-Fi providers". https://www.ebconsults.ng/ncc-licence-nigeria/ [UC]
- **Tariffs:** NCC approved a 50% telecom tariff increase on 20 Jan 2025 (see §5).

### 1.4 Starlink in Nigeria
- **Authorisation:** Starlink entered Nigeria officially in January 2023 under an **NCC ISP licence**. [VF, press: techcabal / nairametrics 2024 coverage]
- **Oct 2024 tariff dispute:** NCC said a Starlink price rise breached ss.108 and 111 of the NCA 2003 and Starlink's licence conditions. It threatened sanctions, then withdrew the statement. Starlink reversed the rise.
  - https://techcabal.com/2024/10/08/ncc-backtracks-on-claim/ (8 Oct 2024)
  - https://techcabal.com/2024/10/25/starlink-reverses-price-increase-in-nigeria/ (25 Oct 2024) [VF]
- **Dec 2024:** Residential plan price rose from ₦38,000 to **₦75,000/month**. https://nairametrics.com/2024/12/29/starlink-nigeria-increases-subscription-price-again-to-n75000-per-month (29 Dec 2024) [VF, press]
- **2026 pricing** (reported; the official naira kit price shows only at checkout):
  - Residential: **₦57,000/month**, per a review checked on 25 Oct 2026 (some reports give ₦57k–₦75k).
  - Roam: from ₦38,000.
  - Priority (business): from about **₦159,000**.
  - Kit: about ₦590k–₦690k (one report says ₦669,000; Mini ₦480,000). Resellers ask ₦750k–₦900k.
  - Sources: https://www.talktalknigeria.com/home/2026/8/15/669000-to-join-57000-a-month-to-stay-starlinks-2026-price-list-lands-on-a-country-still-vexed-about-6000-data (15 Aug 2026); https://zuralink.ng/starlink-price-in-nigeria/ (Oct 2026). [UC: secondary, figures disagree; check starlink.com/ng]
- **Subscribers:** NCC Q2 2026 data reportedly shows **98,642 Starlink subscribers**. [UC, single secondary source]
- **Resale terms:** Starlink's standard ToS has a "No Resale or Unauthorized Agency" clause: "You may not resell access to the Services … as a stand-alone, integrated or value-added service … unless authorized by Starlink". Some versions add: "If you purchase a **Priority Plan**, you may resell access to the Services as community Wi-Fi or a 'hotspot' to third-parties, such as to hotel guests". Residential is for personal/household use.
  - https://www.starlink.com/legal/documents/DOC-1020-91087-64 ; https://www.starlink.com/public-files/Starlink_ToS_3.17.25.pdf [VF that the clause exists; whether the Nigeria-specific ToS has the same carve-out is RFI]
- **Implication:** hotspot venues on Starlink Residential would breach the ToS. The product should recommend Priority/business plans and say so in onboarding. [RE]

---

## 2. Data protection: NDPA 2023 and GAID 2025

| Topic | Finding | Classification / source |
|---|---|---|
| Legal basis | Nigeria Data Protection Act 2023 (NDPA), enforced by the Nigeria Data Protection Commission (NDPC). The General Application and Implementation Directive (GAID) 2025 was issued 20 Mar 2025 and took effect **19 Sep 2025**. | VF. https://ndpc.gov.ng/wp-content/uploads/2025/07/NDP-ACT-GAID-2025-MARCH-20TH.pdf ; https://regulations.ai/regulations/RAI-NG-NA-GAIGNXX-2025 |
| DCPMI registration | Data controllers/processors of major importance (DCPMI) must register. There are 3 tiers with these registration fees: **UHL ₦250,000; EHL ₦100,000; OHL ₦10,000** (annual renewal). There is reportedly also **₦5,000 per processor engaged** in a 12-month period. | VF for the tiers (DataGuidance, Banwo & Ighodalo, Michalsons all agree). UC for the ₦5,000 (Michalsons only). https://www.michalsons.com/blog/nigeria-data-protection-act-ndpa-controller-and-processor-registration/77465 ; https://ndpc.gov.ng/Files/registration.pdf |
| Tier thresholds | Commonly cited as UHL >5,000 data subjects in 6 months, EHL >1,000, OHL >200, plus sector criteria. My searches did **not** confirm the numeric thresholds. The NDPC FAQ says OHL entities with fewer than 200 data subjects don't file audit returns. | RFI. https://ndpc.gov.ng/faqs/ |
| Applicability to the SaaS | A hotspot SaaS storing guest identifiers (phone, email, MAC, session logs) for Nigerian venues is likely a **processor** for each venue (controller), and may itself be a DCPMI. The UK vendor's status as a foreign processor of Nigerian residents' data needs confirmation. ⚖ | RE ⚖ |
| Compliance Audit Returns (CAR) | Filed annually by **31 March** (UHL/EHL). Late filing reportedly adds 50% of the filing fee. The 2025 returns deadline was reportedly extended to **30 May 2026**. Audit fees reportedly ₦100k–₦1m, and Mondaq says NDPC raised filing fees recently. | VF for the 31 Mar deadline (NDPC FAQ). UC for the extension and the fee figures. https://www.mondaq.com/nigeria/data-protection/1739110/ ; https://stackweaver.cloud/insights/ndpc-compliance-audit-return/ ; https://venvera.com/learn/ndpa/requirements-explained |
| Breach notification | NDPA s.40: notify NDPC **within 72 hours** of becoming aware of a breach likely to risk data subjects' rights. Notify data subjects "immediately" where the risk is high. A processor must notify the controller without undue delay. | VF (multiple law-firm reviews: KPMG, PwC, DLA Piper). https://www.dlapiperdataprotection.com/index.html?c=NG&t=law |
| Cross-border transfer | NDPA Part VIII, ss.41–43. Transfer is allowed only on a recognised basis: adequacy (s.42 / Commission decision), a Commission-approved instrument (e.g. BCRs, contractual clauses), or s.43 derogations such as consent or contract necessity. GAID Schedule 5 gives adequacy guidance. Reportedly a **DPIA is mandatory** for cross-border transfers under GAID. **Hosting in the UK/EU is a cross-border transfer.** Whether the UK is recognised as adequate is RFI ⚖. | VF for the framework. UC for the DPIA article number. https://www.legal500.com/developments/thought-leadership/cross-border-data-transfers-an-overview-of-legal-requirements-and-compliance-mechanisms-in-nigeria/ |
| Other GAID duties | DPO designation, privacy notice, DPIA, annual audit by a licensed Data Protection Compliance Organisation (DPCO) for higher tiers. | VF in substance (LawPavilion, Banwo & Ighodalo). https://www.banwo-ighodalo.com/grey-matter/synoptic-analysis-of-the-nigeria-data-protection-act-general-application-and-implementation-directive-gaid-2025/ |
| Lawful interception / retention | NCC and the Cybercrimes Act may require ISPs/hotspot operators to retain user identification and traffic data. The duty sits with venues/ISPs, but the SaaS may be asked for logs. | RFI ⚖ (not researched in depth) |

---

## 3. Payment gateways

### 3.1 Fee schedule (local NGN collections)
| Gateway | Local fee | Cap | Other | Source / class |
|---|---|---|---|---|
| **Paystack** | **1.5% + ₦100**; the ₦100 is waived under ₦2,500 | **₦2,000** per transaction | International cards 3.9% + ₦100 (from Paystack page; RFI). Education rates conflict (₦300 flat vs 0.7% capped at ₦1,500). | VF. https://paystack.com/pricing ; https://support.paystack.com/hc/en-us/articles/360009881920 |
| **Flutterwave** | **2.0%** (described as 1.4% + 0.6% platform fee). Some 2026 blogs quote 1.4%. | **₦2,000** (raised Apr 2025) | Transfers ₦10 (≤₦5,000), about ₦25–₦50 above that | UC: only a third-party mirror of flutterwave.com/ng/pricing was readable. https://kelaenderkoe.pages.dev/float-https-flutterwave.com/ng/pricing ; RFI on flutterwave.com/ng/pricing |
| **Monnify** (Moniepoint) | **1.5%** | **₦2,000** | Disbursement ₦10 (<₦10k), ₦20 (₦10k–<₦50k), ₦40 (≥₦50k). An apis.io listing says 0.5%/₦500, which conflicts. | VF (monnify.com official). https://monnify.com/pricing |
| **Interswitch (Quickteller Business)** | **1.5%** local cards | **₦2,000** | International 3%. Fees subject to 7.5% VAT. | VF (official pricing page via search). https://merchant.quickteller.com/pricing |
| **OPay Business** | 1.5% local cards | ₦2,000 | Settles to an OPay merchant wallet | UC (third-party blog). https://awajis.com/online-payment-gateways-in-nigeria/ |
| **Remita** (SystemSpecs) | Not published | – | Positioned for organisations, government collections and bulk disbursements | RFI |

**Calculated:** per-voucher fee on Paystack for a ₦500 voucher = 1.5% × 500 = **₦7.50** (the ₦100 is waived under ₦2,500), i.e. 1.5%. For a ₦3,000 voucher, 45 + 100 = **₦145**, i.e. 4.8%. [CR] So for Paystack, vouchers between ₦2,500 and about ₦6,700 carry a high effective rate because of the flat ₦100. Monnify, Interswitch and OPay have no flat component on these figures. [CR]

### 3.2 Settlement
- **Paystack:** automated payouts the **next working day (T+1)** in Nigeria; weekend transactions settle Monday. "Payout on Demand" is available. [VF] https://support.paystack.com/hc/en-us/articles/360012149479 ; https://website-v4.paystack.co/payouts
- **Flutterwave:** T+1 local per reviews; T+5 international. [UC]
- Monnify / Interswitch: not confirmed. [RFI]

### 3.3 Split payments and subaccounts: can money go straight to the venue?
- **Paystack Subaccounts / Multi-split:** a subaccount is a venue's **own bank account**. Payments split by percentage or a fixed `transaction_charge` (kept by the main account). `bearer` / `bearer_type` sets who pays the Paystack fee. Splits work on recurring charges via `split_code`. **But** the main integration (the SaaS) is the Paystack merchant of record, and settlement to subaccounts is run by Paystack from the main merchant's integration. [VF, Paystack docs] https://paystack.com/docs/payments/split-payments ; https://paystack.com/docs/payments/multi-split-payments/
- **Flutterwave Subaccounts:** split between one or more bank accounts using split_type/split_value; Flutterwave says splits are processed in real time. [VF, Flutterwave docs] https://developer.flutterwave.com/docs/collecting-payments/split-payments
- **Monnify:** sub-accounts are not on by default (email support to enable). Splits by percentage or fixed amount, with `feePercentage` setting the fee share. [VF] https://developers.monnify.com/docs/collections/manage-payments/transaction-splitting
- **Alternative "venue-owned merchant" model:** each venue opens its **own** Paystack/Flutterwave account and pastes its API keys into HT Hotspot Manager. Funds never touch the SaaS. This is technically straightforward because both offer per-merchant secret keys and webhooks. **This model avoids the SaaS being a merchant aggregator** (see §3.6). [RE]
- **Recommendation for the study:** support per-venue own keys first. Offer split payments only once there is a Nigerian entity and legal sign-off. [RE ⚖]

### 3.4 Recurring billing (for the SaaS's own subscription fees)
- Paystack Subscriptions API: card and **Direct Debit (Nigeria only)**; intervals hourly to annually; **failed charges are not retried** by Paystack. Charge Authorization supports merchant-initiated charges. [VF, Paystack docs] https://paystack.com/docs/payments/subscriptions/ ; https://paystack.com/docs/v2/payments/recurring
- Flutterwave has Payment Plans. [RFI, not checked in this session]

### 3.5 Webhook signing
- **Paystack:** the legacy `x-paystack-signature` is an HMAC-SHA512 of the raw body keyed with the secret key. Newer docs reportedly describe a timestamped `Paystack-Signature` header with a `whsec_` signing secret and mark the legacy header deprecated. [VF for the legacy scheme (widely documented). UC for the new header; check https://paystack.com/docs/v2/developer-tools/integration/webhooks]
- **Flutterwave:** a static `verif-hash` header equal to the dashboard "secret hash". It is **not** an HMAC over the body, so re-verify each transaction via the API. [VF] https://developer.flutterwave.com/docs/webhooks
- Monnify: transaction-hash header (HMAC-SHA512). [RFI, not checked]

### 3.6 Can a UK company be a merchant? And CBN rules
- **Paystack** offers Starter and Registered Business accounts; requirements vary by country. A Nigerian Registered Business needs CAC registration, a corporate bank account and, for some categories, a SCUML certificate. I found **no source confirming Paystack will onboard a UK-registered company to collect NGN locally**. Paystack's "for Global Brands" programme suggests a separate route for international companies. [RFI] https://support.paystack.com/en/articles/2125506 ; https://paystack.com/ci/internationals
- **Flutterwave:** Nigerian onboarding has Starter / Registered / Other Entity accounts (BVN, NIN, CAC, SCUML). No confirmation for a UK entity collecting NGN. [RFI] Flutterwave obtained a Nigerian microfinance banking licence in Apr 2026. [VF, press] https://techcabal.com/2026/04/02/flutterwave-mfb/
- **Practical implication:** a Nigerian subsidiary (CAC-registered Ltd) or a local reseller/partner will very likely be needed to be a merchant. Note the **₦100m foreign-participation capital** point for an ISP licence (§1.1); different rules apply to an ordinary company. [RE ⚖]
- **CBN licensing:** collecting funds on behalf of merchants and redistributing them ("merchant service aggregation and collections") is a **Payment Solution Service Provider (PSSP)** activity. Minimum share capital is **₦100m**, held as a refundable escrow deposit with CBN; the bundle of PSSP + PTSP + Super-agent is ₦250m. Sources date from the 2020–21 licence categorisation circulars.
  - https://www.pwc.com/ng/en/assets/pdf/cbn-circular-payment-service-providers.pdf ; https://tonbofa.com/new-licence-categorization-for-the-nigerian-payments-system/ [VF for the 2020/21 rules; current position after any 2024–26 changes is RFI ⚖]
- **Risk:** if HT Hotspot Manager is the merchant of record for venue sales and pays venues out, it may be acting as an **unlicensed aggregator**. Using licensed PSPs' split features (where the PSP does the settlement) reduces but may not remove this risk. The "venue's own merchant account" model largely avoids it. ⚖ Nigerian payments counsel must review this. [RE ⚖]

---

## 4. Exchange rate and inflation

| Metric | Value | Date | Source | Class |
|---|---|---|---|---|
| NGN/USD official (NFEM, CBN-reported weighted close) | **₦1,394.01 / $1** | close Mon **23 Nov 2026** (reported 25 Nov 2026) | withinnigeria.com aggregating CBN/NFEM, https://www.withinnigeria.com/2026/11/25/dollar-to-naira-today-november-25-2026-nfem-cbn-and-black-market-rates/ | UC→VF-pending: secondary aggregator. cbn.gov.ng was unreachable here; verify at https://www.cbn.gov.ng/rates/ExchRateByCurrency.html |
| NGN/USD prior week | ₦1,389.73 | week ending 20 Nov 2026 | withinnigeria.com 22 Nov 2026 | UC |
| NGN/USD parallel market | ₦1,445–₦1,460 | 25 Nov 2026 | same | UC |
| NGN/GBP official (CBN) | **₦1,820.92 / £1** (buy ₦1,819.61) | **26 Nov 2026** | https://nairatoday.com/ ; https://www.ngnrates.com/ ; abokiforex.app gives ₦1,821.19 | UC (aggregators; consistent with each other) |
| Implied GBP/USD | 1,820.92 / 1,394.01 = **1.306** | mixed dates (23 vs 26 Nov) | – | CR (sanity check only) |
| NBS headline CPI inflation (y/y) | **14.06%** | **October 2026** (published Nov 2026) | https://von.gov.ng/nigerias-headline-inflation-falls-to-14-06-in-october/ ; https://www.vanguardngr.com/2026/11/nigerias-inflation-rate-drops-to-14-06-in-october/ | VF (multiple outlets citing NBS) |
| Details | Sep 2026: 14.63%; Oct 2025: 18.97%; m/m 0.43%; food 19.13%; core 10.78%; CPI index 147.0 | Oct 2026 | same | VF |
| Rebasing | CPI rebased to **base year 2024** (weights 2023, 934 items, COICOP 2018), first published Feb 2025 for Jan 2025 (24.48%). The series is not directly comparable with the pre-2025 2009-base figures (Dec 2024: 34.80%). | Feb 2025 | https://niser.gov.ng/v2/wp-content/uploads/2025/05/NISER-Brief-_-CONSUMER-PRICE-INDEX-REBASING-AND-COST-OF-LIVING-REALITY-IN-NIGERIA_new2.pdf ; https://tradingeconomics.com/nigeria/inflation-cpi/news/448299 | VF |

---

## 5. Market

### 5.1 Subscribers and broadband (NCC, September 2026 data)
- Active telecom subscriptions: **200,337,097**; teledensity **92.41%**.
- Internet subscriptions: **160,911,376**, of which mobile is about 160.4m.
- Broadband subscriptions: **128,020,463**; **penetration 59.05%**. The NCC target is 70%.
- Sources: https://gazettengr.com/nigerias-telecom-subscriptions-surpass-200-million-for-first-time-since-april-2024/ ; https://www.thisdaylive.com/2026/11/13/nigerias-telecoms-subscriptions-cross-200m-milestone-maintain-steady-growth/ ; https://www.thisdaylive.com/2026/11/26/ncc-set-to-meet-70-broadband-penetration-target-with-new-policy-implementation/ (Nov 2026) [VF, press citing NCC; NCC page not opened]
- Trend: 48.81% (Aug 2025) → 53.07% (Jan 2026) → 57.4% (Jul 2026) → 59.05% (Sep 2026). Growth is mobile-led and fixed broadband remains limited. [VF, press]
- Subscriptions are not unique users. [note]

### 5.2 Mobile data prices
- NCC approved a **50% tariff rise** on 20 Jan 2025. The 1GB floor moved from ₦287.50 to **₦431.25**. MTN's 1GB price was reported at ₦350 (from ₦200), and the industry 1GB average at about ₦575. All figures are from Feb 2025.
  - https://techcabal.com/2025/02/11/mtn-nigeria-raises-internet-prices/ ; https://www.zikoko.com/citizen/mtn-raises-data-prices/ [VF for the 50%/floor; individual bundle prices are UC]
- 2026 bundle prices were not confirmed. [RFI] The tariff rise lifted MTN Nigeria to a record ₦5.2tn revenue (FY2025). https://techcabal.com/2026/02/26/tariff-hikes-power-mtn-to-₦5-2-trillion-record-revenue/
- **Comparator hotspot prices:**
  - Fiam WiFi: ₦400/GB (UC).
  - Tizeti Express Wi-Fi bundles from ₦50 (UC).
  - Vendor example prices: ₦100/hour, ₦500/day (UC, vendor example).

### 5.3 Hotspot/voucher businesses and competitors in Nigeria
| Vendor | Notes | Source | Class |
|---|---|---|---|
| **Wispot** (Pacifylabs Technologies Ltd, Ikeja, Lagos) | Time/data plans, vouchers, MikroTik RADIUS, Paystack/Flutterwave/Monnify, sales agents with float, multi-location dashboard. Pricing not found. | https://wispot.net/ | UC (vendor site) |
| **WifiPadi** | MikroTik + OpenWrt; NG, GH, KE, CM, UG; per-location monthly pricing; 21-day trial | https://wifipadi.com/ | UC |
| **Nickswifi** | WISP billing + MikroTik hotspot, Paystack, vouchers | https://nickswifi.com/portal | UC |
| **WiFiFlow** (Kwara State) | Guest Wi-Fi billing for hostels, ISPs and cafés; naira portal | https://wififlow.tech/ | UC |
| **Xceednet** (India) | Cloud hotspot, Nigeria landing page | https://www.xceednet.com/wifi-hotspot-management-solution-nigeria | UC |
| **Netzur** | Hotel Wi-Fi hotspot solutions in Nigeria | https://netzur.com/hotel-wifi-hotspot-solutions-in-nigeria-netzur/ | UC |
| **Mobilink** (Kenya) | Lists Nigeria | https://mobilink.co.ke/ | UC |
| **Centipid** | Hotspot billing for Wi-Fi ISPs | https://centipidbilling.com/solutions/hotspot | UC |
| **Wicrypt** (Enugu) | Campus-born Wi-Fi sharing/monetisation; raised $2.1m (wifinowglobal) | https://techcabal.com/2026/01/21/wicrypt-startup-selling-internet/ | VF (press) |
| **Media King** (Croatia) | Chose Nigeria for its first African cloud public-Wi-Fi rollout (Apr 2026) | https://techcabal.com/2026/04/07/media-king-picks-nigeria-as-first-stop-in-africa-wifi-rollout/ | VF (press) |
| Tizeti / Express Wi-Fi | Community hotspot partners | naijatechguide.com | VF (press) |

**Competitor pricing was not found for any of these. [RFI: mystery-shop the vendors.]** The "hotspot business setup" services advertised on Jiji show that installer demand exists (e.g. https://jiji.ng/ibadan/computer-and-it-services/hotspot-business-setup-bp5uByjfBROQLOD3gYpsNq7I.html). **No installer price evidence was found.** [RFI]

### 5.4 MikroTik prices in Nigeria (NGN, retail listings; most listing dates not visible)
| Model | Price(s) | Source | Class |
|---|---|---|---|
| hAP ac2 | **₦185,000** (Jumia category snapshot) | https://www.jumia.com.ng/slp/access-point-router | UC (single snapshot, n.d.) |
| hAP ac3 | no clean price found; hAP ax3 ₦178,000 (Jiji) | jiji.ng | RFI |
| hAP ax2 (ac2 successor) | ₦119,000 (used) – ₦149,500 | jiji.ng listings | UC |
| hAP ac lite | ₦75,000 | jiji.ng | UC |
| hEX RB750Gr3 | ₦86,500 (Jiji, Ceetron); ₦95,000 (Prestensys); ₦100,000 (Foretec) | https://jiji.ng/ikeja/networking-products/mikrotik-router-rb750gr3-hex-akNvpQpcIL6B9MLdCu3tb89m.html ; https://prestensys.com/rb750gr3-mikrotik-gigabit-port-router ; https://foreteconline.com/routers/ | UC |
| RB4011iGS+RM | ₦285,000 (Jiji); ₦330,000 (Prestensys); the wireless variant ₦380,000–₦697,200 | jiji.ng ; prestensys.com ; crowncrystaltech.com | UC |

- **Distributors/dealers seen:** Prestensys (Lagos), Chert.ng, Foretec Online, CrownCrystal, Ceetron Technologies (Ikeja); MikroTik products also appear on Jumia. [VF that the listings exist]
- **MikroTik prevalence:** the many dealers, Nigerian MTCNA courses and the fact that every local hotspot vendor targets MikroTik indicate wide use. No quantitative share data was found. [RE]

### 5.5 SME SaaS spending ability
- There is no Nigeria-specific willingness-to-pay survey. Indicators:
  - A Techeconomy practitioner piece: "willingness and ability to pay full value for software are low". [UC, opinion] https://techeconomy.ng/go-to-market-strategies-for-launching-saas-products-in-nigeria/
  - Zoho prices "well below" global levels in Nigeria and grew 70% y/y there (Dec 2025). [VF, press] https://techcabal.com/2025/12/01/how-zoho-achieved-70-year-on-year-growth-in-nigeria/
  - FX and card restrictions (2019–23) hindered paying for foreign SaaS. [VF, press]
- **Implication:** price in NGN, collect locally, and consider a revenue-share model like the 10–15% commission precedents (Express Wi-Fi, iWayAfrica). [RE]

---

## 6. Electricity reliability
- World Bank Enterprise Survey analysis of 2,916 Nigerian firms: **about 32 outages per month, averaging 11.6 hours each**. The survey round is not stated; it is likely 2014. [UC on the round; RFI: pull the 2024/2025 Nigeria ES round from enterprisesurveys.org]
- 2014 World Bank estimate: about **71% of Nigerian firms use generators**, as do nearly half of households. [VF, cited by Works in Progress / World Bank] https://worksinprogress.co/issue/every-generator-is-a-policy-failure
- A ThisDay-cited report puts business outages at about **239 hours/month** (2019). https://thisdaylive.com/index.php/2019/01/21/the-cost-of-darkness-to-businesses [UC]
- **Relevance:**
  - Venue routers, APs and ONTs/Starlink go down during outages, so the SaaS must tolerate offline routers: local voucher validation on the MikroTik, RADIUS fallback, and clean session resync.
  - UPS/inverter/solar adds hardware cost for venues.
  - The cloud must handle burst re-authentication when power returns. [RE]

---

## 7. Partner channels
- **MikroTik training:** MikroTik's calendar lists MTCNA/MTCRE/MTCWE courses in **Lagos** (26 Oct 2026, 29 Oct 2026, 11 Jan 2027) and **Abuja** (9 Nov 2026; MTCINE/MTCNA/MTCRE/MTCSE/MTCWE). These are run by certified trainers/partners who can be found via https://mikrotik.com/training?region=africa . There is a Nigeria consultant list at mikrotik.com/consultants, which MikroTik says it has not verified. Neonetwireless Nig Ltd (Surulere, Lagos) advertises MTCNA. [VF for the calendar entries; RFI for trainer names] https://mikrotik.com/training/partners ; https://neonetwirelessng.blogspot.com
- **ALTON** (Association of Licensed Telecommunications Operators of Nigeria; chair Gbenga Adebayo) is active in 2026 policy engagement with NCC. Its members are mostly larger operators. https://www.itedgenews.africa/tag/alton-nigeria/ [VF]
- **ISPAN** (Internet Service Providers' Association of Nigeria): no 2026 activity found in search. [RFI] It is a natural channel to the 242 licensed ISPs, many of which run hotspot/WISP networks.
- **Licensed small ISPs/WISPs** (the 242 licensed ISPs) are the strongest channel because they already hold the licence hotspot venues need. Venues can operate under them, as in the Tizeti model. [RE]
- **Tech hubs:** not researched in depth. CcHub (Lagos), Wennovation, and campus Wi-Fi operators (cf. Wicrypt in Enugu) are candidates. [RFI]
- **Hardware dealers** (Prestensys, Chert, Foretec, Ceetron) are candidates for bundling. [RE]

---

## 8. Matters needing Nigerian legal advice (⚖ summary)
1. Whether each paying venue needs its own ISP licence and hotspot registration, or can operate as an agent or retail partner of a licensed ISP. Also the current status of the 2.4 GHz hotspot guideline and of the 2025 Licensing Regulations.
2. Whether a voucher reseller needs a Class licence.
3. Whether a foreign SaaS vendor needs any NCC authorisation, and the ₦100m foreign-participation point.
4. NDPA/GAID: the vendor's DCPMI tier, a processor-agreement template, the cross-border transfer basis for UK/EU hosting, and the DPIA.
5. CBN: whether collecting voucher revenue and splitting or settling to venues makes the vendor a PSSP or aggregator. Prefer the venue-own-merchant-account model.
6. Whether Paystack or Flutterwave will onboard a UK entity, or whether a CAC subsidiary is needed. Also VAT (7.5%) and the Nigerian tax on non-resident digital services (SEP / VAT on foreign digital services); these were not researched. [RFI]
7. Data retention and lawful-interception duties for hotspot logs.
8. Starlink Nigeria ToS: whether venue resale is permitted under Priority plans.

---

## Evidence table

| # | Claim | Value | Source URL | Pub. date | Accessed | Reliability | Class |
|---|---|---|---|---|---|---|---|
| 1 | Commercial Wi-Fi hotspot operators need an ISP licence; hotspots must be registered with NCC | rule | https://www.lexology.com/library/detail.aspx?g=c0b274b5-2e23-42e2-940f-f69bf168bb76 ; https://www.itu.int/ITU-D/treg/case_studies/licensing/nigeria_cs.pdf | n.d. / c.2004 | 2026-11-26 | Medium | VF (currency RFI) |
| 2 | Hotspots registered, reported annually; type approval (draft) | rule | https://ncc.gov.ng/sites/default/files/2026-01/Draft-Guidelines-for-the-use-of-60-GHz-License-Exempt-Band-for-Multi-Gigabit-Wireless-Systems.pdf | Jan 2026 | 2026-11-26 | High (primary draft) | VF |
| 3 | ISP licence fee, 5-year term | ₦500,000 (+₦500k per location in one table) | https://ncc.gov.ng/licence-fees-pricing | 2007 schedule, n.d. | 2026-11-26 | High (primary, via search) | VF / RFI on currency |
| 4 | Admin charge on application | 5% of licence fee | https://ncc.gov.ng/licensing-regulation/licensing/licensing-faq | n.d. | 2026-11-26 | High | VF |
| 5 | Class licence fee | ₦10,000 | same | n.d. | 2026-11-26 | High | VF |
| 6 | Foreign participation minimum share capital (ISP) | ₦100m | legal guide (globallawexperts.com) | n.d. | 2026-11-26 | Low | UC ⚖ |
| 7 | Licensed ISPs count | 242 | https://nairametrics.com/2024/07/09/nigerias-isps-shrink-to-242-as-struggling-operators-fail-to-renew-licence | 9 Jul 2024 | 2026-11-26 | Medium | VF |
| 8 | Draft Licensing Regulations 2025, not gazetted | status | https://ncc.gov.ng/sites/default/files/2025-10/Draft-Licensing-Regulations-2025.pdf | Oct 2025 | 2026-11-26 | High | VF / RFI |
| 9 | Starlink holds an NCC ISP licence; entered Jan 2023 | – | https://techcabal.com/2024/10/08/ncc-backtracks-on-claim/ | Oct 2024 | 2026-11-26 | Medium | VF |
| 10 | Starlink residential price (2026) | ₦57,000/mo; Priority from ~₦159,000; kit ~₦590k–690k | https://www.talktalknigeria.com/home/2026/8/15/... ; https://zuralink.ng/starlink-price-in-nigeria/ | Aug/Oct 2026 | 2026-11-26 | Low–Medium | UC |
| 11 | Starlink no-resale clause; Priority hotspot carve-out | ToS text | https://www.starlink.com/public-files/Starlink_ToS_3.17.25.pdf | 17 Mar 2025 | 2026-11-26 | High (primary) | VF (NG version RFI) |
| 12 | GAID effective date | 19 Sep 2025 | https://ndpc.gov.ng/wp-content/uploads/2025/07/NDP-ACT-GAID-2025-MARCH-20TH.pdf | 20 Mar 2025 | 2026-11-26 | High | VF |
| 13 | DCPMI registration fees | UHL ₦250k / EHL ₦100k / OHL ₦10k | https://www.michalsons.com/blog/nigeria-data-protection-act-ndpa-controller-and-processor-registration/77465 ; https://ndpc.gov.ng/Files/registration.pdf | 2024 | 2026-11-26 | Medium–High | VF |
| 14 | CAR filing deadline | 31 March annually | https://ndpc.gov.ng/faqs/ | n.d. | 2026-11-26 | High | VF |
| 15 | 2025 CAR extended | to 30 May 2026 | https://stackweaver.cloud/insights/ndpc-compliance-audit-return/ | 2026 | 2026-11-26 | Low | UC |
| 16 | Breach notice to NDPC | 72 hours (s.40 NDPA) | https://www.dlapiperdataprotection.com/index.html?c=NG&t=law | n.d. | 2026-11-26 | High | VF |
| 17 | Cross-border transfer bases | ss.41–43 NDPA; GAID Sch.5 | https://www.legal500.com/developments/thought-leadership/cross-border-data-transfers-... | n.d. | 2026-11-26 | Medium | VF |
| 18 | Paystack local fee | 1.5% + ₦100 (waived <₦2,500), cap ₦2,000 | https://paystack.com/pricing | current | 2026-11-26 | High | VF |
| 19 | Paystack settlement | T+1 working day | https://support.paystack.com/hc/en-us/articles/360012149479 | n.d. | 2026-11-26 | High | VF |
| 20 | Paystack split/subaccounts, bearer | feature | https://paystack.com/docs/payments/split-payments | current | 2026-11-26 | High | VF |
| 21 | Paystack subscriptions: card + Direct Debit, no retry | feature | https://paystack.com/docs/payments/subscriptions/ | current | 2026-11-26 | High | VF |
| 22 | Paystack webhook: HMAC-SHA512 (`x-paystack-signature`) | feature | https://paystack.com/docs/v2/developer-tools/integration/webhooks | current | 2026-11-26 | High | VF (new header UC) |
| 23 | Flutterwave local fee | 2% cap ₦2,000 | mirror of flutterwave.com/ng/pricing | 2025/26 | 2026-11-26 | Low–Medium | UC |
| 24 | Flutterwave webhook `verif-hash` static | feature | https://developer.flutterwave.com/docs/webhooks | current | 2026-11-26 | High | VF |
| 25 | Flutterwave split payments | feature | https://developer.flutterwave.com/docs/collecting-payments/split-payments | current | 2026-11-26 | High | VF |
| 26 | Monnify fee | 1.5% cap ₦2,000; payout ₦10/20/40 | https://monnify.com/pricing | current | 2026-11-26 | High | VF |
| 27 | Monnify sub-accounts | off by default | https://developers.monnify.com/docs/collections/manage-payments/transaction-splitting | current | 2026-11-26 | High | VF |
| 28 | Interswitch QT Business fee | 1.5% cap ₦2,000; intl 3%; +7.5% VAT | https://merchant.quickteller.com/pricing | current | 2026-11-26 | High | VF |
| 29 | OPay Business fee | 1.5% cap ₦2,000 | https://awajis.com/online-payment-gateways-in-nigeria/ | n.d. | 2026-11-26 | Low | UC |
| 30 | PSSP min. share capital | ₦100m (escrow) | https://www.pwc.com/ng/en/assets/pdf/cbn-circular-payment-service-providers.pdf | 2020/21 | 2026-11-26 | Medium–High | VF (currency RFI) |
| 31 | UK entity eligibility at Paystack/Flutterwave | not confirmed | – | – | 2026-11-26 | – | RFI |
| 32 | NGN/USD NFEM | **₦1,394.01** (23 Nov 2026 close) | https://www.withinnigeria.com/2026/11/25/dollar-to-naira-today-november-25-2026-nfem-cbn-and-black-market-rates/ | 25 Nov 2026 | 2026-11-26 | Medium | UC (verify on CBN) |
| 33 | NGN/GBP CBN | **₦1,820.92** (26 Nov 2026) | https://nairatoday.com/ ; https://www.ngnrates.com/ | 26 Nov 2026 | 2026-11-26 | Medium | UC |
| 34 | Implied GBP/USD | 1.306 | – | – | 2026-11-26 | – | CR |
| 35 | Headline inflation | 14.06% (Oct 2026); 14.63% (Sep) | https://von.gov.ng/nigerias-headline-inflation-falls-to-14-06-in-october/ | Nov 2026 | 2026-11-26 | High (state media citing NBS) | VF |
| 36 | CPI rebased to 2024 base | Jan 2025 = 24.48% | https://tradingeconomics.com/nigeria/inflation-cpi/news/448299 | Feb 2025 | 2026-11-26 | High | VF |
| 37 | Internet subscriptions | 160,911,376 (Sep 2026) | https://gazettengr.com/nigerias-telecom-subscriptions-surpass-200-million-for-first-time-since-april-2024/ | Nov 2026 | 2026-11-26 | Medium–High | VF |
| 38 | Broadband penetration | 59.05%; 128,020,463 subs (Sep 2026) | https://www.thisdaylive.com/2026/11/26/ncc-set-to-meet-70-broadband-penetration-target-with-new-policy-implementation/ | 26 Nov 2026 | 2026-11-26 | Medium–High | VF |
| 39 | Teledensity / total subs | 92.41% / 200,337,097 | https://www.thisdaylive.com/2026/11/13/nigerias-telecoms-subscriptions-cross-200m-milestone-maintain-steady-growth/ | 13 Nov 2026 | 2026-11-26 | Medium–High | VF |
| 40 | 50% tariff rise; 1GB floor | ₦287.50 → ₦431.25 | https://www.zikoko.com/citizen/mtn-raises-data-prices/ ; https://techcabal.com/2025/02/11/mtn-nigeria-raises-internet-prices/ | Feb 2025 | 2026-11-26 | Medium | VF |
| 41 | Competitors: Wispot, WifiPadi, Nickswifi, WiFiFlow, Xceednet, Netzur, Centipid, Mobilink | names | see §5.3 | 2026 | 2026-11-26 | Low (vendor sites) | UC |
| 42 | hAP ac2 price | ₦185,000 | https://www.jumia.com.ng/slp/access-point-router | n.d. | 2026-11-26 | Low | UC |
| 43 | hEX RB750Gr3 price | ₦86,500–₦100,000 | jiji.ng / prestensys.com / foreteconline.com | n.d. | 2026-11-26 | Low–Medium | UC |
| 44 | RB4011 price | ₦285,000–₦330,000 | jiji.ng / prestensys.com | n.d. | 2026-11-26 | Low–Medium | UC |
| 45 | Firm outages | ~32/month × 11.6 h | World Bank ES (via search; round unclear) | likely 2014 | 2026-11-26 | Medium | UC / RFI |
| 46 | Firms with generators | ~71% | https://worksinprogress.co/issue/every-generator-is-a-policy-failure (citing WB 2014) | n.d. | 2026-11-26 | Medium | VF |
| 47 | MikroTik MTCNA courses in Lagos/Abuja | dates Oct 2026 – Jan 2027 | https://mikrotik.com/training?region=africa | current | 2026-11-26 | High | VF |
| 48 | Express Wi-Fi retailer commission | 15% | https://www.naijatechguide.com/express-wifi-facebook.html | n.d. | 2026-11-26 | Medium | VF (historic) |
| 49 | Zoho 70% y/y growth in Nigeria; low local pricing | – | https://techcabal.com/2025/12/01/how-zoho-achieved-70-year-on-year-growth-in-nigeria/ | 1 Dec 2025 | 2026-11-26 | Medium | VF |
| 50 | SME SaaS willingness to pay | no survey found | – | – | 2026-11-26 | – | RFI |
| 51 | Installer charges | no evidence found | – | – | 2026-11-26 | – | RFI |
