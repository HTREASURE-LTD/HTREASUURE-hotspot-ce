# HT Hotspot Manager — Customer and Market Validation Plan

**Date:** 2026-11-26 · **Duration:** 8–10 weeks (Phase 0 extension, running alongside the Phase 1 PoC) · **Budget:** about £3,000–£5,000 (travel, incentives, landing page, small ad tests)

> Principle: website traffic, social-media likes, waitlist sign-ups and free downloads are **not** evidence of willingness to pay. Only signed paid-pilot commitments, deposits or prepayments count toward the GO gate.

## 1. Hypotheses to test

| # | Hypothesis | Evidence that would confirm it | Kill signal |
|---|---|---|---|
| H1 | Nigerian voucher operators and micro-WISPs with 1–10 MikroTik routers have unmet needs (offline operation, agent sales, reliable quotas) | ≥ 60% of 25 interviewees rank one of these as a top-3 pain | < 30% |
| H2 | They will pay a flat or per-gateway fee in NGN (₦7,000–₦17,000/month for 1–2 gateways) instead of a 3% revenue share | ≥ 40% choose flat/per-gateway in a forced-choice pricing exercise, and Van Westendorp acceptable range includes ₦10k | Most prefer revenue share below 2% |
| H3 | Installers/MSPs will resell HT for a 20% recurring commission | ≥ 5 installers sign a reseller LOI | < 2 |
| H4 | Offline-first matters: outages happen weekly | ≥ 50% report weekly WAN or power outages affecting sales | < 20% |
| H5 | Cash and agent sales dominate over online payments | Measured share of cash vs online sales in pilot | Informs Paystack priority, not a kill signal |
| H6 | International SMB venues want a cheap, multi-vendor portal | ≥ 5 UK/EU venues or MSPs agree to a paid beta at £9–£19 | < 2 |

## 2. Target interview sample (minimum 40 interviews)

| Segment | Count | Where to find them |
|---|---:|---|
| Nigerian micro-WISPs / voucher Wi-Fi operators | 15 | MikroTik MTCNA training centres (Lagos, Abuja), WhatsApp/Telegram MikroTik Nigeria groups, Jiji/Jumia sellers of MikroTik gear, ALTON contacts |
| Networking installers / MSPs (Nigeria) | 8 | Same, plus LinkedIn and Nairaland tech threads |
| Hotels / guest houses / short-lets (Nigeria) | 5 | Lagos/Abuja hospitality associations, Booking.com listings |
| Student hostels / campus Wi-Fi operators | 4 | Off-campus hostel operators in Lagos, Ibadan, Nsukka, Zaria |
| Licensed small ISPs (potential partners) | 3 | NCC ISP licensee list |
| Existing GRASE users | 3 | GRASE mailing list/Google Group (with moderator permission), GitHub forks |
| Kenya / Ghana operators (comparison) | 4 | Kenyan MikroTik communities, Centipid/ISPMAN user forums |
| International venues / MSPs (UK/EU) | 5 | r/msp, UK hospitality IT installers |

## 3. Customer interview questionnaire (45 min, semi-structured)

**A. Context (5 min)**

1. Describe your Wi-Fi business: number of sites and routers, models, users per day, years operating.
2. Who are your customers? What do they buy (hourly, daily, weekly or monthly bundles; data or time)?
3. Roughly what are your monthly sales from Wi-Fi access? *(Ask for a range, and only if they are comfortable.)*

**B. Current workflow (15 min)**

4. Walk me through selling one voucher, from creating it to the customer getting online.
5. Which tools do you use (User Manager, Mikhmon, PHPNuxBill, Centipid, Wispot, spreadsheets)? What do you pay for them?
6. How do customers pay: cash, transfer, POS, Paystack/Flutterwave link, agents? What percentage of sales is each?
7. What happens when your internet link or power goes down? How often does that happen? What does it cost you?
8. What breaks most often? Tell me about the last time something went wrong.
9. How do you handle agents or shops selling vouchers? How do you track their money?

**C. Priorities (10 min)**

10. If you could fix one thing tomorrow, what would it be?
11. Rank these: offline operation, agent sales, online payments, quota accuracy, remote management from phone, multi-router dashboard, printing, SMS login, reports.
12. Who decides on and pays for software in your business?

**D. Pricing (10 min)** — see section 5.

**E. Commitment (5 min)**

13. Would you join a 3-month pilot at ₦X/month, with the first month free? *(Record yes/no and deposit.)*
14. Who else should I talk to?

## 4. Competitor comparison questionnaire (embedded, 5 min)

For each tool they have used (User Manager, Mikhmon, PHPNuxBill, Centipid, XenFi, Wispot, WifiPadi, Splynx/Powerlynx, UniFi/Omada vouchers):

- When did you start and stop using it?
- What did you pay?
- Best feature?
- Worst problem?
- Why did you switch, or why did you stay?
- Rate reliability 1–5, ease of use 1–5 and support 1–5.

## 5. Pricing sensitivity questionnaire

1. **Van Westendorp**, for "software to run 2 routers with vouchers, agents and offline operation": at what monthly price in NGN would it be (a) so cheap you'd doubt the quality, (b) a bargain, (c) getting expensive, (d) too expensive to consider?
2. **Forced choice between equal-value options:**
   - (i) ₦12,000/month flat for 2 routers.
   - (ii) 2% of online voucher sales, no monthly fee.
   - (iii) ₦25 per active user per month.
   - (iv) ₦120,000 per year prepaid.
3. **Add-on willingness:** SMS OTP (pass-through + margin), cloud backup, multi-site dashboard, white-label.
4. **Payment method for the HT subscription:** card, transfer, USSD, prepaid credit, or through installer.

## 6. Landing page proposal (validation only; no commercial announcement until approved)

- **Status:** to be built only after HTREASURE approval. Use a non-indexed staging domain or a subpath of an existing HTREASURE domain. **No new domain is registered in this study.**
- **Content:**
  - Headline: "Run your MikroTik Wi-Fi vouchers even when the internet is down."
  - 3 benefits.
  - A 90-second demo video from the PoC.
  - A price anchor of ₦X/month.
  - A **"Join paid pilot — refundable ₦5,000 deposit"** call to action, using a Paystack payment link (operator = HTREASURE's Nigerian entity if one exists; otherwise defer).
- **Metric:** deposits paid, not sign-ups.

## 7. Beta registration and pilot programme

| Item | Design |
|---|---|
| Pilot size | 10–15 organisations, about 25–40 sites |
| Duration | 12 weeks |
| Price | 50% discount on the list price for 6 months. Refundable deposit. |
| Support | WhatsApp group + weekly call. Installer partner on-site. |
| Data captured | Weekly active admins, vouchers sold, cash vs online share, outage hours and offline auths, tickets, NPS at weeks 4 and 12 |
| Exit interview | Would you pay full price? Why or why not? |

## 8. Early-adopter programme

The first 50 paying customers get lifetime founder pricing (−30%), a roadmap vote and a case-study opt-in.

## 9. Reseller / installer recruitment

- Target 10 installers in Lagos, Abuja, Port Harcourt and Ibadan, sourced from MTCNA/MTCRE alumni and MikroTik distributors.
- **Offer:**
  - 20% recurring commission.
  - Free NFR (not-for-resale) licences.
  - Co-branded voucher templates.
  - Listing in an HT installer directory.
- **Requirements:** complete HT installer training (2 hours online) and meet a first-line support SLA.

## 10. Go / no-go criteria (end of Phase 3 pilot)

**GO to Phase 4 (cloud commercial release) only if ALL of the following are met:**

1. ≥ 10 organisations paying (not discounted to zero) at the end of the pilot, with ≥ ₦150,000 total MRR.
2. Median accepted price ≥ ₦10,000 per organisation per month, equivalent to an Africa ARPA of at least $7. **Below this, the realistic financial case does not close.**
3. Pilot monthly logo churn ≤ 4%.
4. ≥ 5 installer/reseller partners signed, at least 3 of them with a paying customer.
5. Technical: auth success ≥ 99.5%, quota overshoot ≤ 1 interval, zero data-loss incidents, pen test High/Critical findings closed.
6. A Nigerian legal opinion is received confirming the NCC and CBN position of the operator-owned-merchant model.

**PIVOT if:**

- Demand is confirmed but price acceptance is below ₦7,000. Pivot options: a revenue-share model, a bundle with an installer's services, or targeting licensed ISPs as the channel.
- Kenya or Ghana interviews show markedly stronger willingness to pay. Pivot the launch country.

**NO-GO if** fewer than 5 paid pilots after 12 weeks of active recruitment, or if the legal opinion makes operator payment collection infeasible without a licence.
