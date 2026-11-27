# Competitor Research: Wi-Fi Hotspot Management, Captive Portal and Voucher Billing

Access date for every source: 2026-11-26. Study focus: Africa (especially Nigeria) plus international markets.

## Method and limits (read first)

- **Network limit:** Direct page fetches (WebFetch, curl) were blocked in this sandbox for every vendor domain tried: hotspotsystem.com, ironwifi.com, tanaza.com, splynx.com, antamedia.com and powerlynx.app all failed DNS resolution. The web-fetch subagent type was also not available in this session.
- **How the data was gathered:** All data below comes from WebSearch result extracts. Each extract quotes or summarises the indexed text of the cited page. Where the indexed page is the vendor's own pricing or docs page, a figure is classed **Verified fact (official page, search extract)**. Re-check these by opening the page before publication, because a search index can lag the live page.
- **Dates:** Publication or last-updated dates are given only where the extract showed one. Otherwise the date is "n/v" (not visible).
- **Classifications:**
  - **VF** = Verified fact, taken from an official vendor page or doc via search extract.
  - **UC** = Unverified claim: vendor marketing, a third-party listing, or a forum user report.
  - **RFI** = Requires further investigation: sources conflict or no source was found.
- **Pricing rule:** No price was invented. "Not published" means no official figure was found.

---

## 1. MikroTik User Manager (RouterOS v7)

- **What it is:** The RADIUS server built into RouterOS. It provides central AAA for HotSpot, PPP, DHCP, wireless and RouterOS logins (VF, manual.mikrotik.com/docs/7.25/authentication-authorization-accounting/user-manager).
- **Licence:** Proprietary. It ships with RouterOS, and the limits follow the device licence level.
- **Pricing:** RouterOS licence levels, per the official licensing docs (VF; prices are one-off, in USD):

  | Level | Price | HotSpot active users | User Manager sessions |
  |---|---|---|---|
  | L1 (demo) | free | 1 | – |
  | L4 | $45 | 200 | 20 |
  | L5 | $95 | 500 | 50 |
  | L6 | $250 | unlimited | unlimited |

  CHR (virtual) tiers are separate: Free (1 Mbps upload per interface), P1 $45, P10 $95, P-Unlimited $250, with a 60-day trial. Sources: help.mikrotik.com/docs/x/1QEF and manual.mikrotik.com/docs/7.25/getting-started/routeros-licensing/chr/chr-licensing.
- **Free plan:** No. Most MikroTik hotspot routers ship with L4 or higher, so User Manager comes at no extra cost (RFI: the shipped level varies by model).
- **Hardware:** MikroTik RouterOS devices only. As a RADIUS server it can serve other NAS devices.
- **Payments:** Legacy PayPal fields exist (paypal-allowed, paypal-accept-pending) on older wiki pages (UC/RFI for v7, wiki.mikrotik.com/User_Manager). No African gateways.
- **Deployment:** On-premises, on the router. It works offline on the LAN because it runs locally.
- **Features:**
  - Multi-site: multiple routers can be pointed at one User Manager.
  - Vouchers: yes. A 2026 forum thread reports that printing multiple vouchers changed or was removed in 7.20 (UC).
  - Bandwidth and quota: profiles and limitations exist. Forum users report that time and byte limits are not enforced by default and need a Mikrotik-Total-Limit workaround (UC, forum.mikrotik.com threads "User Manager Hotspot uptime limit not enforced" and "Usermanager v7.6 profile limits not yet implemented").
  - Reseller and white-label: no.
  - API: RouterOS API and REST.
- **Africa adoption:** RFI. Indirect evidence is that every African billing SaaS found (Centipid, XenFi, Wispot, WifiPadi and others) targets MikroTik first.
- **Strengths:** Free with the hardware, local, works offline.
- **Weaknesses:** Basic UI, buggy v7 limits, no local payments, no marketing or analytics.

## 2. Splynx (and Powerlynx)

- **What it is:** ISP billing, CRM and RADIUS. The Splynx Hotspot add-on is retired, and its hotspot functions moved to the separate product Powerlynx (VF, splynx.com/blog/hotspot/hotspot-add-on-in-splynx-4-0/).
- **Licence:** Proprietary subscription.
- **Splynx pricing** (VF, splynx.com/pricing/; per active subscriber per month, USD):

  | Subscribers | Rate |
  |---|---|
  | First 1,000 | $0.55 |
  | 1,001–5,000 | $0.44 |
  | 5,001–10,000 | $0.33 |
  | Above 10,000 | $0.165 |

  The page's worked example is 2,000 subscribers = $990 plus a $140 maintenance fee, with 10% off for yearly payment.
  - Concurrent online hotspot users count as active customers (VF, Splynx Pricing Policy PDF, 2025-10).
  - A third-party listing says pricing starts at $255/month. This conflicts with the official tiers (UC).
- **Powerlynx pricing** (VF, powerlynx.app/pricing/ and powerlynx.app/llms.txt): $100/month covers up to 400 concurrent online users, then $0.25 per extra concurrent user in 100-user steps. APs and locations are not charged. Older pages show $25 for 100 users and "210 users" (RFI, stale pages).
- **Free plan:** Not published. A trial is likely (RFI).
- **Hardware:** MikroTik and other RADIUS NAS devices.
- **Payments:** Powerlynx lists Stripe, PayPal, Payfast, Netcash, 1Voucher, OTT Voucher, M-PESA, MTN MoMo, Paystack (added October 2025) and DPO Pay (UC/VF, Powerlynx blog and docs.powerlynx.app/finance/paystack.html).
- **Deployment:** Splynx offers cloud or self-hosted (RFI on the specific options). Powerlynx is cloud SaaS only, so it has no offline mode (RFI).
- **Features:**
  - Multi-site: yes.
  - Vouchers: yes (Powerlynx).
  - Bandwidth and quota: yes.
  - Reseller and white-label: Powerlynx markets itself to ISPs and MSPs (UC).
  - API: yes (Splynx REST API, RFI on detail).
- **Africa adoption:** Splynx publishes customer stories for Kenyan and South African operators (AfriQ Network Solutions, Mymanga, Wavex, Dreamnet) (UC, splynx.com/customers/). Powerlynx integrates with 1Voucher, which ITWeb reported as a South African launch (VF media, itweb.co.za). Powerlynx also runs an "Africa 2026" comparison blog.
- **Complaints:** No independent complaints found (RFI).
- **Strengths:** Mature ISP stack, African gateways, cleanly separated hotspot product.
- **Weaknesses:** Billing per subscriber or concurrent user gets costly at low African ARPU. Cloud dependency.

## 3. Antamedia HotSpot

- **What it is:** Windows PC hotspot software with a captive portal, vouchers and bandwidth control. Antamedia also sells a newer "Enterprise WiFi System" and Start Hotspot cloud.
- **Licence:** Perpetual ("lifetime licence and free support", UC from the vendor). The Enterprise WiFi System is billed annually (UC).
- **Pricing:** The V6 price list shows Standard $349 (sale $174), Premium $499 (sale $249) and Enterprise $799 (sale $399). This page may be stale (VF/RFI, antamedia.com/?p=3840). AlternativeTo cites $199–$1,499 one-off (UC).
- **Status:** An Antamedia page calls HotSpot PC software a "legacy solution... support will soon end" (VF/RFI, antamedia.com promo page, date n/v).
- **Free plan:** A demo or trial exists (RFI).
- **Hardware:** A Windows PC acting as gateway, or MikroTik/AP integration (RFI).
- **Payments:** PayPal and cards (RFI).
- **Deployment:** On-premises and works offline.
- **Features:**
  - Multi-site: via the Enterprise or cloud products (RFI).
  - Vouchers: yes.
  - Bandwidth and quota: yes.
  - Reseller: volume discounts of 20–40% via a reseller (UC, colormango.com).
  - API: RFI.
- **Africa adoption:** RFI. Historically popular with internet cafés.
- **Complaints:** Start Hotspot Cloud scores 1.0/5 on G2 from 2 reviews. Techjockey scores it 1.5/5 from 1 review (2020). Software Advice scores it 5/5 from 2 reviews (UC, small samples).
- **Strengths:** One-off price, works offline.
- **Weaknesses:** Windows-bound, legacy product, end of support signalled.

## 4. HotspotSystem

- **What it is:** Cloud hotspot service with a portal, vouchers, SMS and paid access, on MikroTik and other gateways.
- **Licence:** SaaS.
- **Pricing** (VF, hotspotsystem.com/pricing; USD, monthly subscriptions billed semi-annually, date n/v):
  - Basic: free forever, 100 sessions per location.
  - Basic Plus+: $9.90 per location.
  - Volume: from $79.90 per operator.
  - Pro (paid access): transaction fee on monthly sales of 25% (under $1k), 20% ($1k–5k), 15% ($5k–10k), with "Contact Us" above that.
  - Pay-per-use vouchers cost 2x the price of free voucher credits.
  - Conflicts: other pages show Plus+ "from $4.90", and an old FAQ gives a 500-session limit for Basic (RFI).
- **Free plan:** Yes (Basic) (VF).
- **Hardware:** MikroTik is the recommended gateway, and the guide asks for RouterOS long-term. Ubiquiti AirOS is listed with caveats (VF, hotspotsystem.com/de/supported-devices and the MikroTik guide).
- **Payments:** HotspotSystem handles the collection of paid access, which is why it charges a transaction fee. The specific gateways could not be confirmed (RFI). No Paystack or M-Pesa evidence found.
- **Deployment:** Cloud only. Offline operation depends on the gateway (RFI).
- **Features:**
  - Multi-site: yes, priced per location.
  - Vouchers: yes.
  - Bandwidth and quota: yes (RFI).
  - Reseller and white-label: a White Label reseller service exists (VF).
  - API: RFI.
- **Africa adoption:** RFI.
- **Strengths:** Freemium, MikroTik-native, white-label.
- **Weaknesses:** A 15–25% revenue share is heavy for paid Wi-Fi in Nigeria. No local payment rails were found.

## 5. Cloud4Wi

- **What it is:** Enterprise guest Wi-Fi, location marketing and MDU platform (Cloud4Wi also owns the Splash product).
- **Licence:** SaaS.
- **Pricing:** Not published.
  - Third-party figures conflict: $2,400/yr (Slashdot), $200/yr (PulseSignal; Software Advice UK gives "US$200, 30-day trial") and about $200/month (Gappsy) (UC/RFI).
  - Purple states that Cloud4Wi sells through an enterprise sales process (UC, competitor page).
- **Hardware:** Enterprise vendors such as Cisco Meraki, Aruba and Ruckus (RFI).
- **Payments:** Not a voucher billing focus (RFI).
- **Deployment:** Cloud only. No offline mode.
- **Features:** Multi-site yes; vouchers RFI; bandwidth RFI; reseller and white-label RFI; API yes (RFI).
- **Africa adoption:** None found.
- **Strengths:** Retail and enterprise marketing.
- **Weaknesses:** Opaque pricing, enterprise focus, not suited to small-ticket paid Wi-Fi.

## 6. Purple (purple.ai)

- **What it is:** Guest Wi-Fi with analytics and marketing, staff 802.1X/xPSK and multi-tenant products.
- **Licence:** SaaS.
- **Pricing:** Tiers are Connect, Capture and Engage. Connect is free ("for one venue or a thousand") (VF, purple.ai/guest-wifi/pricing). Capture and Engage prices were not visible in extracts, so they are not published here (RFI). Paid Guest Wi-Fi pricing is "based on your specific needs" (VF). A Purple Hub costs £69 (VF, UK page).
- **Free plan:** Yes (Connect).
- **Hardware:** Many vendors (Meraki, Aruba, Ruckus, UniFi and others) (RFI on the list).
- **Payments:** A paid Wi-Fi product exists via the partner pages (VF, partners.purple.ai/en-gb/paid-wifi). The gateways are RFI.
- **Deployment:** Cloud only. No offline mode.
- **Features:** Multi-site yes; vouchers RFI; bandwidth RFI; reseller via a partner programme (VF); API yes (RFI).
- **Africa adoption:** RFI.
- **Complaints:** Trustpilot (join.purple.ai) TrustScore 3.1/5, with complaints about slow communication and follow-up. Capterra averages 3.8 from 4 reviews. G2 averages 4.1 from 42 reviews (UC).
- **Strengths:** Brand, analytics, free entry tier.
- **Weaknesses:** Marketing-led, not a billing product, quote-based paid tiers.

## 7. IronWiFi

- **What it is:** Cloud RADIUS and captive portal for guest and employee Wi-Fi.
- **Licence:** SaaS subscription. There is no one-time licence (VF, IronWiFi help centre).
- **Pricing** (VF, ironwifi.com/pricing; USD per month, billed monthly or annually):
  - Guest Wi-Fi from $13 per AP.
  - Employee Wi-Fi from $6.50 per user.
  - Minimum of $65/month per venue, or $50/month on annual billing (VF, ironwifi.com/compare/mywifi/).
  - 14-day free trial. No free tier (TrustRadius).
  - Also sold through AWS Marketplace.
- **Hardware:** Vendor-agnostic, bring your own APs (VF, AWS listing).
- **Payments:** "Paid access" is advertised (UC, G2 seller profile). The gateways are RFI.
- **Deployment:** Cloud only. No offline mode.
- **Features:** Multi-site yes; vouchers yes (UC); bandwidth yes (RFI); white-label RFI; REST API yes (UC).
- **Africa adoption:** None found.
- **Complaints:** G2 shows 0 reviews (VF).
- **Strengths:** Strong RADIUS and identity features, transparent pricing.
- **Weaknesses:** The $65/venue floor is high for African SMEs. Cloud only.

## 8. Tanaza

- **What it is:** Hardware-agnostic cloud Wi-Fi management with a captive portal and vouchers. Devices must run TanazaOS (VF).
- **Licence:** SaaS.
- **Pricing** (VF, tanaza.com/tanaza-pricing-plans):
  - Basic: free, no time limit, up to 3 devices.
  - Pro: $1.99 per device per month, or $19.99 per device per year.
  - Contact sales above 100 devices.
- **Free plan:** Yes, 3 devices.
- **Hardware:** TanazaOS-compatible APs from several vendors. The supported list was not retrieved (RFI).
- **Payments:** A voucher add-on handles duration and fee. Online payment gateways are RFI.
- **Deployment:** Cloud only. The cloud may be needed for portal authentication (RFI).
- **Features:** Multi-site yes; vouchers yes (VF); bandwidth yes (RFI); MSP features RFI; API RFI.
- **Africa adoption:** RFI. Tanaza historically had African WISP partners.
- **Strengths:** Very cheap per device, freemium.
- **Weaknesses:** Requires firmware flashing, no African payments found.

## 9. UniFi (Ubiquiti) Hotspot Portal

- **What it is:** The guest portal and Hotspot Manager built into the UniFi Network application.
- **Licence:** Proprietary. No charge with the hardware.
- **Pricing:** The software has no subscription fee. Ubiquiti-hosted controllers start at "$29/month" according to Costbench (UC). The official price was not retrieved (RFI).
- **Hardware:** UniFi devices only.
- **Payments:** Stripe only, per the official help: "currently supported by Stripe" (VF, help.ui.com/hc/articles/115000166827). PayPal Payments Pro is a legacy method (UC, 2015).
- **Deployment:** Self-hosted, console or cloud. Offline behaviour: the controller must be reachable for the portal (RFI).
- **Features:**
  - Multi-site: yes.
  - Vouchers: yes, with custom expiry, bandwidth limits and data quotas (VF).
  - Bandwidth and quota: yes.
  - Reseller: no.
  - API: unofficial (RFI).
- **Africa adoption:** UniFi is widely sold in Africa (RFI). XenFi supports UniFi (UC).
- **Strengths:** Free, polished, vouchers included.
- **Weaknesses:** Stripe is not usable for most Nigerian merchants (RFI: Stripe availability in Nigeria). Third parties claim the built-in portal lacks a "secure payment integration" (UC, artofwifi.net).

## 10. TP-Link Omada (Portal and Hotspot Manager)

- **What it is:** The captive portal with voucher authentication and Hotspot Manager built into the Omada controller. Admins allocate time or traffic per voucher group (VF, tp-link.com/faq-915.html).
- **Licence:** Proprietary. Omada Cloud Essentials is free. Cloud Standard needs a per-device licence (VF, omadanetworks.com). The per-device price was not retrieved (RFI). The software controller requires the PC or server to run constantly.
- **Hardware:** TP-Link Omada devices only.
- **Payments:** No native payment found. Users have asked for card or PayPal support (UC, community.tp-link.com). Third-party add-ons exist, such as a GitHub GCash/Maya/ShopeePay portal.
- **Deployment:** Software, hardware or cloud controller. Vouchers need the controller running (VF).
- **Features:** Multi-site yes; vouchers yes; bandwidth and quota yes; reseller and white-label no; Open API (RFI).
- **Africa adoption:** XenFi supports Omada (UC).
- **Strengths:** Cheap hardware, free controller.
- **Weaknesses:** Manual print-and-cut voucher workflow (UC complaint), no payments.

## 11. RADIUSdesk

- **What it is:** Open-source RADIUS management (FreeRADIUS-based) with vouchers, permanent users, BYOD, top-ups and MESHdesk for OpenWrt mesh (VF, radiusdesk.com/wiki24).
- **Licence:** Open source. The exact licence was not confirmed (RFI).
- **Pricing:** Free to self-host. Commercial support is not published.
- **Hardware:** Any RADIUS NAS (MikroTik, CoovaChilli, OpenWrt).
- **Payments:** No built-in African gateways. A top-up API lets third parties integrate (VF).
- **Deployment:** On-premises or self-hosted cloud. Offline works if hosted locally.
- **Features:** Multi-site yes; vouchers yes; bandwidth and quota yes; multi-tenant realms or clouds (RFI); API yes.
- **Status:** The project describes itself as "very healthy as of May 2026" and the wiki was updated in 2026 (UC/VF).
- **Africa adoption:** The developer is South African (RFI).
- **Strengths:** Free, feature-rich.
- **Weaknesses:** Complex setup, thin documentation, no payments.

## 12. PacketFence

- **What it is:** Open-source NAC (Inverse, now Akamai) with a captive portal for guests (SMS, email, sponsor approval).
- **Licence:** GPL open source. Akamai launched a "PacketFence Cloud" managed service in August 2026 (VF, akamai.com blog 2026-08).
- **Pricing:** Free to self-host. Managed and support pricing is not published.
- **Version:** v15.1 (2026-05-20). A 15.2.0 guide is dated August 2026 (VF).
- **Fit:** An enterprise or campus NAC, not a voucher-billing tool. Paid-access billing is RFI.
- **Features:** On-premises; multi-site yes; API yes.
- **Africa adoption:** None found.
- **Strengths:** Strong security and NAC.
- **Weaknesses:** Heavy, not built for monetisation.

## 13. OpenWISP

- **What it is:** Open-source (Django) management for OpenWrt fleets, plus openwisp-radius and openwisp-wifi-login-pages. It supports captive portal registration, SMS verification, social login and "paid subscriptions" (UC).
- **Licence:** BSD/GPL mix (RFI). Free.
- **Version:** v25.10. Security advisories for Controller and RADIUS were published in October 2026; fix openwisp-radius 1.3.2 (VF, Google Groups).
- **Uspot:** OpenWISP's GSoC 2025 project improved uspot, which the OpenWISP blog calls a replacement for CoovaChilli, "no longer actively developed" (VF, openwisp.org blog).
- **Payments:** Subscription payments via a plugin (RFI). No African gateways found.
- **Deployment:** Self-hosted. Multi-tenant yes; API yes.
- **Strengths:** Modern stack, multi-tenant.
- **Weaknesses:** Complex, OpenWrt-centric, heavy for a small WISP.

## 14. openNDS

- **What it is:** Open-source captive portal daemon for OpenWrt and Linux, with FAS (Forwarding Authentication Service) for external portals and a voucher ThemeSpec added in 9.9.0 (VF, opennds.readthedocs.io).
- **Licence:** GPL. Free.
- **Version:** 10.x moved fully to nftables. 10.3.1 is in Debian. A third-party tracker lists a release dated 2026-01-10 (UC/RFI).
- **Deployment:** On-device and works offline.
- **Features:** Vouchers basic; no billing; no multi-site management.
- **Strengths:** Lightweight, runs on cheap OpenWrt routers.
- **Weaknesses:** A component, not a product.

## 15. CoovaChilli

- **What it is:** Open-source captive portal access controller using RADIUS and UAM. The historical base for GRASE and many others.
- **Licence:** GPL.
- **Status:** OpenWrt packages 1.6 (page modified December 2023) (VF, openwrt.org/packages/pkgdata/coova-chilli). OpenWISP describes it as "no longer actively developed" (VF). The coova.github.io site calls itself "pretty old" (VF). Treat it as stagnant.
- **Strengths:** Proven, RADIUS-standard.
- **Weaknesses:** Unmaintained, iptables era.

## 16. daloRADIUS

- **What it is:** Open-source PHP web UI for FreeRADIUS, with user, hotspot, accounting and basic billing modules.
- **Licence:** GPL (RFI).
- **Version:** Latest known is 2.2 beta, 2024-07-03 (UC, secondary source). The current release is RFI.
- **Strengths:** Free, widely used with MikroTik.
- **Weaknesses:** Dated UI, no modern payment integrations.

## 17. Mikhmon (MikroTik Hotspot Monitor)

- **What it is:** A self-hosted PHP app for MikroTik hotspot user and voucher generation, printing and reports, via the RouterOS API. Very popular in Southeast Asia and Africa (RFI on the latter).
- **Licence:** Open source (GitHub laksa19). Free.
- **Status:** The last changelog entry is V3.20, 2021-06-30 (VF, github.com/laksa19/mikhmonv3). Treat it as unmaintained. Forks and Docker images exist.
- **Features:** No payments; on-premises and works offline; multi-router yes.
- **Strengths:** Simple voucher printing.
- **Weaknesses:** Abandoned, no online payments, RouterOS API security exposure.

## 18. PHPNuxBill

- **What it is:** Open-source PHP MikroTik billing for Hotspot and PPPoE. Features include a voucher generator and printing, FreeRADIUS support, self-registration, balance, auto-renewal, multi-router support and a payment gateway plugin system (VF, github.com/hotspotbilling/phpnuxbill).
- **Licence:** Open source (GPL, RFI). Free.
- **Version:** 2025.3.13. Packagist was updated in April 2026 (VF).
- **Payments:** Plugin gateways. Community plugins reportedly include Paystack, Flutterwave and M-Pesa (RFI, not verified).
- **Deployment:** Self-hosted. Multi-router yes.
- **Strengths:** Free, active, plugins.
- **Weaknesses:** Developer-oriented, security and maintenance burden on the operator.

## 19. African / Nigerian / Kenyan hotspot billing SaaS

All claims in this section are vendor marketing (UC) unless marked otherwise.

| Name | Market | Model / Pricing (official page) | Hardware | Payments | Notes |
|---|---|---|---|---|---|
| **Centipid Billing** (centipidbilling.com) | Kenya-born, multi-country (NG, GH, ZA, KE, CI) | Hotspot: **3% of hotspot revenue**, no user limit. PPPoE: USD 0.25/0.20/0.15 per user per month by tier. 14-day trial. Optional MikroTik setup USD 10 one-off. "Verified 16 July 2026" on the page (VF, docs.centipidbilling.com/pricing) | MikroTik | M-Pesa (Daraja/STK), Paystack (changelog v3.8.4, 2025-08-04) | Active changelog in 2025–26; publishes a Nigeria ISP guide |
| **XenFi** (xenfi.net) | Kenya, Rwanda, Nigeria pages | **3% of each sale**, no monthly or setup fee (VF, xenfi.net/wifi-billing-system-kenya, /nigeria) | MikroTik, Ruijie, Omada, UniFi, plus cloud RADIUS | M-PESA, Airtel Money, cards, printed vouchers, agent app. Nigeria: bank transfer, card, USSD, wallet | Collects M-PESA on the operator's behalf (aggregator model) |
| **Wispot** (wispot.net, Pacifylabs Technologies Ltd) | Nigeria | Not published | MikroTik, NanoPi, OpenWrt | Paystack (direct to operator), Flutterwave, Monnify | Branded pages, printable vouchers, MikroTik RADIUS |
| **WifiPadi** (wifipadi.com) | NG, GH, KE, CM, UG | Priced in NGN; exact figures not retrieved (RFI) | MikroTik, OpenWrt | Operator's own Paystack account; settles to the operator's bank | – |
| **QuickNet Nigeria** (quicknet-2cc68.firebaseapp.com) | Nigeria | ₦8,000/month for 1 router; ₦20,000/month for 3 (UC, vendor page on a Firebase subdomain) | MikroTik | Paystack | Multi-tenant; low maturity signal |
| **Nickswifi / RuralConnect** (nickswifi.com, rcnetworks.xyz) | Africa | Not published | MikroTik (RuralConnect also Ruijie) | Paystack, offline vouchers | Near-identical copy, possibly one white-label codebase (RFI) |
| **NettPortal** (nettportal.com) | ISPs | Not published | MikroTik, Ruijie | RFI | Hotspot, PPPoE, vouchers |
| **WifiPay** (wifipay.co.ke) | Kenya | Starter, Growth and Enterprise tiers; figures not published in extracts; 7-day trial; 15% off annual | MikroTik | Mobile money, bank, card | – |
| **ISPMAN** (ispman.dev) | Kenya | 3% of hotspot revenue + KES 25 per active PPPoE account (VF via search extract, ispman.dev/pricing/KE) | MikroTik | M-Pesa | – |
| **Mobilink** (mobilink.co.ke) | Kenya | Not published | MikroTik | M-Pesa (RFI) | Targets small businesses |
| **NasRadius / Freeispradius** | Kenya | Not published | MikroTik | M-Pesa | Listing sites only |
| **MKController** (mkcontroller.com) | Brazil-origin, global | Free up to 150 voucher connections/month; device-based paid plans; Capterra "from US$3" (UC) | MikroTik | Pix, card, cash via reseller | Cloud MikroTik manager |
| **Pingota** (GitHub idesignwebdev) | Open source | Free | MikroTik | Paystack, M-Pesa | Open-source code |

- **Pricing norm in East Africa:** Billing is per active user per month, or a revenue share of about 3% (UC, veenetafrica blog 2026-04; corroborated by the official pages of Centipid, XenFi and ISPMAN).
- **Paystack:** Claims to process over 50% of online transactions in Nigeria (UC, Paystack's own claim).

---

## Market gaps

1. **Offline-first local operation with cloud sync.** Almost every Africa-focused billing product (Centipid, XenFi, Powerlynx, WifiPadi, Wispot) is cloud-only.
   - If the backhaul or the SaaS is down, new paid sessions and voucher validation stop.
   - On-premises tools work offline (User Manager, Mikhmon, PHPNuxBill, Antamedia), but they lack modern payments and are aging (Mikhmon 2021, Antamedia legacy) or buggy (User Manager v7 limits).
   - Gap: a box or VM that validates vouchers and enforces quotas locally, then syncs payments when online.
2. **Nigerian payment rails done properly.** The international platforms show no Paystack, Flutterwave, Monnify, USSD or bank-transfer support. UniFi supports Stripe only, Omada has no payments, and HotspotSystem, IronWiFi and Purple show no local rails.
   - Nigeria-native options (Wispot, WifiPadi, QuickNet) are small, publish little, and have no review footprint.
3. **Pricing aligned with low ARPU.** Revenue-share pricing is common:
   - HotspotSystem 15–25%; Centipid, XenFi and ISPMAN 3%.
   - Per-venue floors: IronWiFi $65/venue.
   - Per-subscriber and concurrent-user pricing: Splynx $0.55/subscriber, Powerlynx $100 for 400 concurrent users.
   - Gap: flat, naira-denominated or self-hosted pricing with no revenue share.
4. **Maintained open-source stack.** CoovaChilli is stagnant, daloRADIUS is in beta limbo and Mikhmon is abandoned. openNDS and uspot are maintained but are bare components.
   - Gap: a maintained, nftables-era, MikroTik and OpenWrt-agnostic open-core product. This is GRASE's natural slot.
5. **Agent and reseller voucher distribution.** Only XenFi (agent app), Powerlynx (1Voucher/OTT, South Africa only) and HotspotSystem (white-label) address cash or agent sales.
   - Gap: a Nigerian agent-network voucher sales model, such as POS agents or airtime-style resellers.
6. **Vendor-agnostic hardware with cheap routers.** Vendor portals are locked to their hardware (UniFi, Omada, MikroTik). Tanaza needs reflashing.
7. **Evidence vacuum.** None of the African vendors has independent reviews, customer counts or market-share data. This is an opportunity (no dominant brand) and a research risk (demand unproven).

---

## Evidence table

| # | Claim | URL | Pub/updated date | Accessed | Country | Reliability | Classification |
|---|---|---|---|---|---|---|---|
| 1 | RouterOS L4 $45 / 200 HotSpot users; L5 $95 / 500; L6 $250 / unlimited | https://help.mikrotik.com/docs/x/1QEF ; https://manual.mikrotik.com/docs/7.25/getting-started/routeros-licensing/mikrotik-hardware/ | n/v (manual 7.25) | 2026-11-26 | Global (LV) | High | VF |
| 2 | CHR Free (1 Mbps), P1 $45, P10 $95, P-Unl $250, 60-day trial | https://manual.mikrotik.com/docs/7.25/getting-started/routeros-licensing/chr/chr-licensing | n/v | 2026-11-26 | Global | High | VF |
| 3 | User Manager is a RouterOS RADIUS server for HotSpot/PPP/DHCP/Wireless | https://manual.mikrotik.com/docs/7.25/authentication-authorization-accounting/user-manager | n/v | 2026-11-26 | Global | High | VF |
| 4 | User Manager v7 uptime/byte limits not enforced without workaround | https://forum.mikrotik.com/t/user-manager-hotspot-uptime-limit-not-enforced/267385 | 2026 (n/v exact) | 2026-11-26 | Global | Low-Med (forum) | UC |
| 5 | Multi-voucher print no longer an option in 7.20 | https://forum.mikrotik.com/t/how-to-print-multiple-vouchers-in-routeros-7-20-user-manager/267939 | 2026 | 2026-11-26 | Global | Low-Med | UC |
| 6 | Splynx tiers $0.55/$0.44/$0.33/$0.165 per subscriber; 10% yearly discount | https://splynx.com/pricing/ | n/v | 2026-11-26 | Global (SK) | High | VF |
| 7 | Splynx counts concurrent hotspot users as active customers | https://splynx.com/wp-content/uploads/2025/10/Splynx-Pricing-Policy.pdf | 2025-10 | 2026-11-26 | Global | High | VF |
| 8 | Splynx Hotspot add-on retired; replaced by Powerlynx | https://splynx.com/blog/hotspot/hotspot-add-on-in-splynx-4-0/ | n/v | 2026-11-26 | Global | High | VF |
| 9 | Powerlynx $100/mo up to 400 concurrent users + $0.25 per extra user | https://powerlynx.app/pricing/ ; https://powerlynx.app/llms.txt | n/v | 2026-11-26 | Global | High (conflicting older pages) | VF |
| 10 | Powerlynx supports Paystack, M-PESA, MTN MoMo, DPO, 1Voucher, OTT | https://powerlynx.app/blog/african-payment-gateways-for-guest-wi-fi-m-pesa-mtn-momo-paystack-payfast-netcash-dpo-pay-1voucher-and-ott-voucher-on-powerlynx/ | n/v | 2026-11-26 | Africa | Medium (vendor) | UC |
| 11 | Splynx African customer stories (AfriQ, Mymanga, Wavex) | https://splynx.com/customers/africa/afriq-network-solutions-ltd/ | n/v | 2026-11-26 | KE/ZA | Medium (vendor) | UC |
| 12 | Antamedia V6 Standard $349, Premium $499, Enterprise $799 (sale prices lower) | https://antamedia.com/?p=3840 | n/v (possibly stale) | 2026-11-26 | Global (RS) | Medium | RFI |
| 13 | Antamedia HotSpot PC is legacy; support will soon end | antamedia.com promo page (via search) | n/v | 2026-11-26 | Global | Medium | RFI |
| 14 | Start Hotspot Cloud G2 1.0/5 (2 reviews) | https://www.g2.com/products/start-hotspot-cloud-wifi/reviews | n/v | 2026-11-26 | Global | Low (tiny sample) | UC |
| 15 | HotspotSystem Basic free (100 sessions/location), Plus+ $9.90/location, Volume from $79.90/operator, Pro fee 25/20/15% | https://www.hotspotsystem.com/pricing | n/v | 2026-11-26 | Global (HU) | High (conflicting $4.90 page) | VF |
| 16 | HotspotSystem white-label service; MikroTik recommended gateway | https://hotspotsystem.com/de/supported-devices ; https://hotspotsystem.com/mikrotik-gateway-guide | n/v | 2026-11-26 | Global | High | VF |
| 17 | Cloud4Wi pricing conflicting ($200/yr to $2,400/yr); not published officially | https://slashdot.org/software/p/Cloud4Wi/ ; https://getpulsesignal.com/pricing/cloud4wi | n/v | 2026-11-26 | Global (IT/US) | Low | RFI |
| 18 | Purple Connect tier is free; paid tiers quote-based | https://www.purple.ai/en-gb/guest-wifi/pricing | n/v | 2026-11-26 | UK/Global | High | VF |
| 19 | Purple Trustpilot TrustScore 3.1; communication complaints | https://ca.trustpilot.com/review/join.purple.ai | n/v | 2026-11-26 | Global | Medium | UC |
| 20 | IronWiFi guest $13/AP, employee $6.50/user per month | https://ironwifi.com/pricing | n/v | 2026-11-26 | Global (US) | High | VF |
| 21 | IronWiFi $65/venue/month minimum ($50 annual); 14-day trial | https://www.ironwifi.com/compare/mywifi/ | n/v | 2026-11-26 | Global | High | VF |
| 22 | Tanaza Basic free up to 3 devices; Pro $1.99/device/month or $19.99/device/year | https://www.tanaza.com/tanaza-pricing-plans ; https://www.tanaza.com/freemium-network-management-platform/ | n/v | 2026-11-26 | Global (IT) | High | VF |
| 23 | Tanaza devices must run TanazaOS | https://tanaza.com/wifi-network-manager | n/v | 2026-11-26 | Global | High | VF |
| 24 | UniFi hotspot payment supported by Stripe; vouchers with expiry, bandwidth, quota | https://help.ui.com/hc/articles/115000166827 | n/v | 2026-11-26 | Global (US) | High | VF |
| 25 | Built-in UniFi portal has no secure payment integration | https://artofwifi.net/unifi-captive-portal-software-for-paid-access | n/v | 2026-11-26 | Global | Low (competitor) | UC |
| 26 | Omada voucher auth requires the controller running; time/traffic per voucher group | https://www.tp-link.com/faq-915.html | n/v | 2026-11-26 | Global (CN) | High | VF |
| 27 | Omada Cloud Essentials free; Standard needs a device licence | https://www.omadanetworks.com/us/omada/omada-cloud-essentials/ | n/v | 2026-11-26 | Global | High | VF |
| 28 | Omada users must print and cut vouchers; no native payment | https://community.tp-link.com/en/home/forum/topic/613784 | 2023 | 2026-11-26 | Global | Low-Med | UC |
| 29 | RADIUSdesk features vouchers, permanent users, top-ups, MESHdesk | https://radiusdesk.com/wiki24/radiusdesk ; https://radiusdesk.com/docuwiki/2021/rd_topup | 2021–2026 | 2026-11-26 | ZA (dev) | High | VF |
| 30 | RADIUSdesk "very healthy as of May 2026" | radiusdesk.com news (via search) | 2026-05 | 2026-11-26 | ZA | Medium (self-report) | UC |
| 31 | PacketFence 15.1 released 2026-05-20; 15.2.0 guide Aug 2026 | https://www.packetfence.com/news/2026/packetfence-15-1-released/ ; https://packages.inverse.ca/PacketFence/doc/15.2.0/PacketFence_Installation_Guide.pdf | 2026-05-20 / 2026-08 | 2026-11-26 | CA/US | High | VF |
| 32 | Akamai PacketFence Cloud managed NAC service | https://www.akamai.com/blog/security/2026/aug/packetfence-cloud-network-access-control-managed-service | 2026-08 | 2026-11-26 | US | High | VF |
| 33 | OpenWISP v25.10 released; security advisories Oct 2026 (openwisp-radius ≥1.3.2) | https://forum.openwrt.org/t/openwisp-v25-10-is-out/242418 ; https://groups.google.com/g/openwisp/c/B6BuFeR2j5M | 2025-10 / 2026-10 | 2026-11-26 | IT/Global | High | VF |
| 34 | CoovaChilli no longer actively developed; uspot as replacement | https://openwisp.org/blog/gsoc-2025-enhancing-uspot-captive-portal-for-openwrt/ | 2025 | 2026-11-26 | Global | Medium-High | VF |
| 35 | CoovaChilli OpenWrt package 1.6, page modified Dec 2023 | https://openwrt.org/packages/pkgdata/coova-chilli | 2023-12 | 2026-11-26 | Global | High | VF |
| 36 | openNDS 10.x full nftables; voucher ThemeSpec since 9.9.0; FAS | https://opennds.readthedocs.io/en/latest/changelog.html ; https://opennds.readthedocs.io/en/latest/fas.html | 2024+ | 2026-11-26 | Global | High | VF |
| 37 | openNDS last release 2026-01-10 | https://releasealert.dev/debian-bookworm/opennds/collections | 2026-01-10 | 2026-11-26 | Global | Low (aggregator) | RFI |
| 38 | daloRADIUS 2.2 beta 2024-07-03 | Wikipedia FreeRADIUS mirror (via search) | 2024-07-03 | 2026-11-26 | Global | Low | RFI |
| 39 | Mikhmon v3 last changelog V3.20, 2021-06-30 | https://github.com/laksa19/mikhmonv3 | 2021-06-30 | 2026-11-26 | ID | High | VF |
| 40 | PHPNuxBill 2025.3.13; voucher, FreeRADIUS, multi-router, gateways | https://github.com/hotspotbilling/phpnuxbill/releases ; https://packagist.org/packages/hotspotbilling/phpnuxbill | 2025-03-13 / 2026-04 | 2026-11-26 | ID | High | VF |
| 41 | Centipid Hotspot 3% of revenue; PPPoE USD 0.25/0.20/0.15; 14-day trial; verified 16 July 2026 | https://docs.centipidbilling.com/pricing | 2026-07-16 | 2026-11-26 | KE / multi | High (official) | VF |
| 42 | Centipid added Paystack for hotspot (NG, GH, ZA, KE, CI) | https://roadmap.centipidbilling.com/changelog/2025-08-04-centipid-billing-v3-8-4-released | 2025-08-04 | 2026-11-26 | NG/KE | High | VF |
| 43 | XenFi 3% of each sale; no monthly/setup fee; MikroTik/Ruijie/Omada/UniFi | https://xenfi.net/wifi-billing-system-kenya ; https://xenfi.net/nigeria | n/v | 2026-11-26 | KE/RW/NG | Medium (vendor) | VF (price) / UC (features) |
| 44 | Wispot (Pacifylabs) Nigeria: Paystack, Flutterwave, Monnify, MikroTik/NanoPi/OpenWrt | https://wispot.net/ | n/v | 2026-11-26 | NG | Medium (vendor) | UC |
| 45 | WifiPadi live in NG, GH, KE, CM, UG; NGN pricing; operator's own Paystack | https://wifipadi.com/ | n/v | 2026-11-26 | NG | Medium (vendor) | UC |
| 46 | QuickNet ₦8,000/month 1 router; ₦20,000/month 3 routers | https://quicknet-2cc68.firebaseapp.com/ | n/v | 2026-11-26 | NG | Low (Firebase subdomain) | UC |
| 47 | ISPMAN 3% hotspot revenue + KES 25 per active PPPoE account | https://ispman.dev/pricing/KE | n/v | 2026-11-26 | KE | Medium | VF (search extract) |
| 48 | WifiPay 7-day trial; 15% off annual; Starter/Growth/Enterprise | https://wifipay.co.ke/pricing.php | n/v | 2026-11-26 | KE | Medium | VF (figures not published) |
| 49 | MKController free up to 150 voucher connections/month | https://mkcontroller.com/docs/voucher/pricing | n/v | 2026-11-26 | BR/Global | Medium | VF |
| 50 | Kenyan billing providers commonly charge per active user per month | https://veenetafrica.blogspot.com/2026/04/isp-billing-kenya.html | 2026-04 | 2026-11-26 | KE | Low (blog) | UC |
| 51 | Paystack processes >50% of online transactions in Nigeria | https://paystack.com (via search) | n/v | 2026-11-26 | NG | Low (self-claim) | UC |
| 52 | Pingota open-source MikroTik billing with Paystack and M-Pesa | https://github.com/idesignwebdev/Pingota | n/v | 2026-11-26 | Africa | Medium | VF (exists) |
