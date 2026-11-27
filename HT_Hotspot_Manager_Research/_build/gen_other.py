"""Generate non-financial-forecast workbooks for the HT Hotspot Manager study."""
import json, os, re, sys, glob
from openpyxl import Workbook
from openpyxl.styles import Font, PatternFill, Alignment
from openpyxl.formatting.rule import CellIsRule, ColorScaleRule, FormulaRule
from openpyxl.worksheet.datavalidation import DataValidation
from openpyxl.chart import BarChart, Reference
from openpyxl.utils import get_column_letter as L

ROOT = sys.argv[1]
RES = sys.argv[2]
FX_NGN_USD = 1394.01
FX_NGN_GBP = 1820.92
FX_NOTE = "NFEM close 23-Nov-2026 (₦1,394.01/$) and ₦1,820.92/£ 26-Nov-2026 via aggregators — unverified against cbn.gov.ng"

HDR = PatternFill("solid", fgColor="1F3864"); HF = Font(bold=True, color="FFFFFF")
INP = PatternFill("solid", fgColor="FFF2CC"); BLUE = Font(color="0000CC"); BOLD = Font(bold=True)
WRAP = Alignment(wrap_text=True, vertical="top")
GBP = '£#,##0;[Red]-£#,##0'; USD = '$#,##0.00'; NGN = '₦#,##0'; PCT = '0.0%'


def hdr(ws, row, vals, col=1):
    for i, v in enumerate(vals):
        c = ws.cell(row=row, column=col + i, value=v); c.fill, c.font = HDR, HF; c.alignment = WRAP


def widths(ws, w):
    for i, x in enumerate(w, 1):
        ws.column_dimensions[L(i)].width = x


def inp(c, fmt=None):
    c.fill, c.font = INP, BLUE
    if fmt: c.number_format = fmt


def readme(wb, title, lines):
    ws = wb.create_sheet("README", 0)
    ws["A1"] = title; ws["A1"].font = Font(bold=True, size=14)
    for i, t in enumerate(lines, 3):
        ws.cell(row=i, column=1, value=t).alignment = WRAP
    ws.column_dimensions["A"].width = 130


def out(sub, name):
    return os.path.join(ROOT, sub, name)


# ---------------------------------------------------------------- decision matrix
def decision_matrix():
    wb = Workbook(); ws = wb.active; ws.title = "Weighted_Matrix"
    crit = [("Long-term maintainability", 0.15), ("Security", 0.15), ("Development cost", 0.10),
            ("Time to market", 0.10), ("Licensing flexibility", 0.10), ("Scalability", 0.10),
            ("Hardware compatibility", 0.10), ("African market suitability", 0.10),
            ("Commercial differentiation", 0.05), ("Migration compatibility", 0.05)]
    opts = ["A: Full GRASE fork", "B: Partial GRASE reuse", "C: New HT platform",
            "C+: New HT platform + GRASE migration (Option 4)", "D: Alternative OSS foundation (OpenWISP/RADIUSdesk)"]
    scores = {
        "A: Full GRASE fork": [2, 2, 6, 6, 3, 2, 2, 3, 2, 10],
        "B: Partial GRASE reuse": [4, 4, 5, 5, 4, 4, 4, 4, 3, 8],
        "C: New HT platform": [9, 9, 4, 4, 9, 9, 8, 8, 8, 3],
        "C+: New HT platform + GRASE migration (Option 4)": [9, 9, 4, 4, 9, 9, 8, 8, 8, 8],
        "D: Alternative OSS foundation (OpenWISP/RADIUSdesk)": [6, 7, 7, 7, 4, 7, 6, 5, 4, 4],
    }
    ws["A1"] = "Fork vs Fresh — Weighted Decision Matrix (scores 1–10, yellow = editable)"; ws["A1"].font = Font(bold=True, size=13)
    hdr(ws, 3, ["Criterion", "Weight"] + opts)
    for i, (c, w) in enumerate(crit, 4):
        ws.cell(row=i, column=1, value=c)
        inp(ws.cell(row=i, column=2, value=w), PCT)
        for j, o in enumerate(opts):
            inp(ws.cell(row=i, column=3 + j, value=scores[o][i - 4]))
    ws.cell(row=14, column=1, value="Weight check (must be 100%)").font = BOLD
    ws["B14"] = "=SUM(B4:B13)"; ws["B14"].number_format = PCT
    ws.cell(row=15, column=1, value="WEIGHTED SCORE (out of 10)").font = BOLD
    ws.cell(row=16, column=1, value="Rank").font = BOLD
    for j in range(len(opts)):
        col = L(3 + j)
        ws[f"{col}15"] = f"=SUMPRODUCT($B$4:$B$13,{col}4:{col}13)"; ws[f"{col}15"].number_format = "0.00"; ws[f"{col}15"].font = BOLD
        ws[f"{col}16"] = f"=RANK({col}15,$C$15:$G$15)"
    ws.cell(row=17, column=1, value="Option 6 — Abandon: not scored; it is the baseline if no option clears the go/no-go criteria (see Final Recommendation).")
    ws.conditional_formatting.add("C4:G13", ColorScaleRule(start_type="num", start_value=1, start_color="F8696B",
                                                            mid_type="num", mid_value=5, mid_color="FFEB84",
                                                            end_type="num", end_value=10, end_color="63BE7B"))
    ch = BarChart(); ch.title = "Weighted score by option"
    ch.add_data(Reference(ws, min_col=3, max_col=7, min_row=15), from_rows=True, titles_from_data=False)
    ch.set_categories(Reference(ws, min_col=3, max_col=7, min_row=3)); ch.height, ch.width = 8, 20
    ws.add_chart(ch, "A20")
    widths(ws, [30, 9, 18, 18, 18, 22, 22])
    for c in range(3, 8):
        ws.cell(row=3, column=c).alignment = WRAP
    ws.row_dimensions[3].height = 48

    js = wb.create_sheet("Score_Justification")
    hdr(js, 1, ["Criterion", "A Fork", "B Partial", "C / C+ New", "D Alt OSS", "Evidence"])
    just = [
        ("Long-term maintainability", "PHP 7/Symfony 4/Smarty/PEAR MDB2 all EOL; ~1 maintainer historically; 1 commit since 2021", "Still carries legacy schema & Chilli coupling", "Modern supported stack, HT-owned design", "Depends on external project roadmap (OpenWISP: Django, active; RADIUSdesk: PHP/ExtJS)", "GRASE_Technical_Audit §2,§4; oss_stack.md"),
        ("Security", "S1 reflected JSONP XSS (V3), SHA-1 admin hashes (V3+V4), unmerged dependabot PRs", "Mixed old+new surface", "Secure-by-design: Argon2id, RBAC/MFA, tenant isolation", "Inherits upstream posture; generally reasonable but not HT-controlled", "Audit §5"),
        ("Development cost", "Lowest initial code effort but modernisation of ~21k lines is near-rewrite", "Moderate", "Highest initial build", "Lower build cost; integration & customisation effort", "Financial model Year0"),
        ("Time to market", "Working V3 exists but not commercially sellable without hardening", "Moderate", "~6–9 months to pilot-ready MVP", "Fast PoC; slower to differentiate", "Roadmap"),
        ("Licensing flexibility", "GPL-3 on all distributed derivatives; no proprietary in-process modules", "GPL-3 contamination risk on reused parts", "HT owns copyright → open-core/dual-licence possible", "GPL-3 (RADIUSdesk, openwisp-radius) constraints on distribution", "Licensing assessment"),
        ("Scalability", "Single-box, single-tenant gateway design", "Partially", "Multi-tenant cloud + edge by design", "OpenWISP scales; RADIUSdesk multi-tenant", "Audit §3"),
        ("Hardware compatibility", "CoovaChilli on own Linux box only; no MikroTik/UniFi/Omada", "Possible with new adapters", "Adapter architecture: MikroTik, OpenWrt(uspot), UniFi, Omada", "OpenWISP: OpenWrt-centric; RADIUSdesk: MikroTik+OpenWrt", "hardware.md"),
        ("African market suitability", "No payments, no mobile money, no offline-hybrid", "Same", "Paystack/Flutterwave/M-Pesa, offline edge, mobile-first, NGN", "Not designed for local payments/reseller vouchers", "competitors.md gaps; nigeria.md"),
        ("Commercial differentiation", "Commodity, unmaintained", "Low", "Offline-first + local payments + reseller agents + multi-vendor", "Hard to differentiate on someone else's core", "Market gaps"),
        ("Migration compatibility", "Native", "High", "C: none / C+: importer for GRASE DB", "Low", "Audit §7"),
    ]
    for i, r in enumerate(just, 2):
        for j, v in enumerate(r):
            js.cell(row=i, column=1 + j, value=v).alignment = WRAP
    widths(js, [26, 40, 30, 40, 40, 26])
    readme(wb, "Fork vs Fresh Development Analysis", [
        "Weighted scoring of the six strategic options in the mandate. Weights are the provisional weights in the brief (editable).",
        "Result: Option C+ (new HTREASURE platform with a GRASE data importer) ranks first. Option A (full fork) ranks last.",
        "Scores are analyst judgements informed by the evidence in 01_GRASE_Technical_Audit, 02_Licensing_and_IP, 07_Hardware_Compatibility and 15_Research_Evidence.",
        "Change any yellow cell — weighted totals and ranks recalculate.",
    ])
    wb.save(out("16_Final_Recommendation", "Fork_vs_Fresh_Development_Analysis.xlsx"))


# ---------------------------------------------------------------- competitors
def competitors():
    d = json.load(open(os.path.join(RES, "competitors.json")))
    wb = Workbook(); ws = wb.active; ws.title = "Competitors"
    keys = ["name", "category", "status", "licence", "pricing_summary", "free_plan", "hardware", "payments", "cloud", "onprem",
            "offline", "multisite", "vouchers", "bandwidth_quota", "reseller_whitelabel", "api", "africa_adoption",
            "strengths", "weaknesses", "complaints", "source_urls"]
    hdr(ws, 1, [k.replace("_", " ").title() for k in keys])
    for i, c in enumerate(d, 2):
        for j, k in enumerate(keys):
            v = c.get(k)
            if isinstance(v, list): v = "\n".join(map(str, v))
            ws.cell(row=i, column=1 + j, value=v).alignment = WRAP
    ws.freeze_panes = "B2"; ws.auto_filter.ref = f"A1:{L(len(keys))}{len(d) + 1}"
    widths(ws, [28, 22, 14, 22, 48, 22, 24, 26, 8, 8, 10, 12, 14, 20, 20, 12, 26, 34, 34, 34, 50])

    cmp = wb.create_sheet("Price_Comparison")
    cmp["A1"] = "Illustrative monthly cost to an operator under competitor price points (inputs editable; USD)"; cmp["A1"].font = BOLD
    hdr(cmp, 3, ["Operator profile", "Gateways", "Active users / subscribers", "Hotspot revenue (NGN/mo)",
                 "Centipid / XenFi (3% revenue)", "Splynx ($0.55/sub)", "Powerlynx ($100 ≤400 conc.)", "QuickNet NG (₦8,000/router)",
                 "Tanaza ($1.99/device)", "IronWiFi ($65 min/venue)", "HotspotSystem ($9.90/location)"])
    cmp["A2"] = "FX NGN per USD"; inp(cmp.cell(row=2, column=3, value=FX_NGN_USD), "#,##0.00"); cmp["D2"] = FX_NOTE
    prof = [("Café / guest house", 1, 60, 150000), ("Estate / voucher operator", 3, 400, 1200000),
            ("Small WISP (PPPoE+hotspot)", 5, 300, 4500000), ("Student hostel / campus", 2, 1500, 3000000)]
    for i, (n, g, u, rev) in enumerate(prof, 4):
        cmp.cell(row=i, column=1, value=n)
        for j, v in enumerate((g, u, rev)):
            inp(cmp.cell(row=i, column=2 + j, value=v), "#,##0")
        cmp.cell(row=i, column=5, value=f"=D{i}*0.03/$C$2")
        cmp.cell(row=i, column=6, value=f"=C{i}*0.55")
        cmp.cell(row=i, column=7, value=f"=MAX(1,ROUNDUP(C{i}*0.25/400,0))*100")
        cmp.cell(row=i, column=8, value=f"=B{i}*8000/$C$2")
        cmp.cell(row=i, column=9, value=f"=B{i}*1.99")
        cmp.cell(row=i, column=10, value=f"=MAX(65,B{i}*13)")
        cmp.cell(row=i, column=11, value=f"=B{i}*9.9")
        for c in range(5, 12): cmp.cell(row=i, column=c).number_format = USD
    cmp["A9"] = ("Notes: Powerlynx assumes 25% of active users concurrent. Prices from competitors.md (search-extract of official pages, accessed 2026-11-26; "
                 "re-verify live). Tanaza/HotspotSystem/IronWiFi are not like-for-like (no local payments). Splynx counts subscribers, so it is mainly a WISP comparison.")
    cmp["A9"].alignment = WRAP; cmp.merge_cells("A9:K11")
    widths(cmp, [30, 10, 14, 16, 16, 14, 16, 16, 14, 14, 16])

    gaps = wb.create_sheet("Market_Gaps")
    txt = open(os.path.join(RES, "competitors.md")).read()
    m = re.search(r"## Market gaps\n(.*?)\n## ", txt, re.S)
    for i, line in enumerate((m.group(1) if m else "").strip().splitlines(), 1):
        gaps.cell(row=i, column=1, value=line).alignment = WRAP
    gaps.column_dimensions["A"].width = 140
    readme(wb, "Competitor Analysis", [
        "28 products: commercial SaaS, router-embedded, open-source and African/Nigerian/Kenyan hotspot billing platforms.",
        "Source: 15_Research_Evidence/competitors.md (full narrative and 50+ row evidence table, accessed 2026-11-26).",
        "LIMITATION: vendor pages could not be fetched directly from the research environment; prices are taken from search-engine extracts of official pages and must be re-verified before external use.",
        "No customer numbers or market-share figures were found or invented.",
    ])
    wb.save(out("05_Competitor_Analysis", "Competitor_Analysis.xlsx"))


# ---------------------------------------------------------------- hardware
def hardware():
    d = json.load(open(os.path.join(RES, "hardware.json")))
    wb = Workbook(); ws = wb.active; ws.title = "Capability_Records"
    keys = ["vendor", "product", "capability", "supported", "min_version", "method_notes", "source_url", "classification"]
    hdr(ws, 1, [k.replace("_", " ").title() for k in keys])
    for i, r in enumerate(d, 2):
        for j, k in enumerate(keys):
            ws.cell(row=i, column=1 + j, value=r.get(k)).alignment = WRAP
    ws.auto_filter.ref = f"A1:H{len(d) + 1}"; ws.freeze_panes = "D2"
    widths(ws, [14, 24, 26, 11, 14, 60, 50, 16])
    green = PatternFill("solid", fgColor="C6EFCE"); red = PatternFill("solid", fgColor="FFC7CE"); amber = PatternFill("solid", fgColor="FFEB9C")
    rng = f"D2:D{len(d) + 1}"
    ws.conditional_formatting.add(rng, CellIsRule(operator="equal", formula=['"Yes"'], fill=green))
    ws.conditional_formatting.add(rng, CellIsRule(operator="equal", formula=['"No"'], fill=red))
    ws.conditional_formatting.add(rng, CellIsRule(operator="equal", formula=['"Partial"'], fill=amber))

    mx = wb.create_sheet("Matrix", 0)
    prods = []
    for r in d:
        p = f"{r['vendor']} — {r['product']}"
        if p not in prods: prods.append(p)
    caps = []
    for r in d:
        if r["capability"] not in caps: caps.append(r["capability"])
    mx["A1"] = "Hardware capability matrix (cell = Supported / min version). Detail & sources on Capability_Records."; mx["A1"].font = BOLD
    hdr(mx, 2, ["Capability"] + prods)
    idx = {(f"{r['vendor']} — {r['product']}", r["capability"]): r for r in d}
    for i, c in enumerate(caps, 3):
        mx.cell(row=i, column=1, value=c).font = BOLD
        for j, p in enumerate(prods):
            r = idx.get((p, c))
            if r:
                v = r["supported"] + (f" ({r['min_version']})" if r.get("min_version") not in (None, "", "n/a") else "")
                cell = mx.cell(row=i, column=2 + j, value=v)
                cell.alignment = WRAP
                cell.fill = {"Yes": green, "No": red, "Partial": amber}.get(r["supported"], PatternFill())
    widths(mx, [30] + [20] * len(prods))
    mx.row_dimensions[2].height = 45; mx.freeze_panes = "B3"

    pri = wb.create_sheet("Vendor_Priority")
    hdr(pri, 1, ["Priority", "Vendor / platform", "Why", "Minimum version for HT support", "Key gap / test required"])
    rows = [
        (1, "MikroTik RouterOS v7", "Most common WISP/hotspot router in Nigeria/Kenya; full RADIUS+CoA+quota+REST+WireGuard; low cost", "7.22+ recommended (RadSec fixes); 7.1+ for WireGuard/REST", "Bench-test CoA/DM, Total-Limit-Gigawords, interim update behaviour, RadSec"),
        (2, "OpenWrt 25.12 + uspot", "Low-cost hardware, open, RADIUS with gigawords, disconnect", "OpenWrt 25.12", "CoA limited to timeouts; clients lost on restart"),
        (3, "TP-Link Omada (controller 6.2.10+)", "Popular in hospitality; external portal API", "Controller 6.2.10+", "No hotspot CoA/DM; controller required"),
        (4, "Ubiquiti UniFi (Network 9.1+)", "Popular in hotels/international", "Network Application 9.1+ (API keys)", "CoA unreliable; RADIUS bandwidth undocumented"),
        (5, "Cambium cnPilot / cnMaestro", "WISP presence in Africa; RADIUS+CoA", "Requires further investigation", "Lab test"),
        (6, "pfSense / OPNsense", "Linux/BSD gateways for MSPs", "Current", "No CoA; quota enforcement only at logout (pfSense)"),
    ]
    for i, r in enumerate(rows, 2):
        for j, v in enumerate(r): pri.cell(row=i, column=1 + j, value=v).alignment = WRAP
    widths(pri, [8, 30, 50, 34, 50])
    readme(wb, "Hardware Compatibility Matrix", [
        "Capabilities per vendor relevant to HT's vendor-adapter architecture: external portal, RADIUS auth/acct, CoA/DM, bandwidth, quota, walled garden, API, controller, RadSec, WireGuard.",
        "Source: 15_Research_Evidence/hardware.md (accessed 2026-11-26). Vendor docs were read via search extracts; 'Verified' means an official documentation excerpt was seen.",
        "EVERY capability must be confirmed in the HT hardware lab (Phase 1) before being advertised. Minimum versions are provisional.",
    ])
    wb.save(out("07_Hardware_Compatibility", "Hardware_Compatibility_Matrix.xlsx"))


# ---------------------------------------------------------------- pricing
def pricing():
    wb = Workbook(); ws = wb.active; ws.title = "Editions"
    ws["A1"] = "Regional pricing — editions (hypotheses for validation, not approved retail prices)"; ws["A1"].font = Font(bold=True, size=13)
    ws["A3"] = "NGN per USD"; inp(ws.cell(row=3, column=2, value=FX_NGN_USD), "#,##0.00")
    ws["A4"] = "NGN per GBP"; inp(ws.cell(row=4, column=2, value=FX_NGN_GBP), "#,##0.00")
    ws["C3"] = FX_NOTE
    ws["A5"] = "NGN rounding step"; inp(ws.cell(row=5, column=2, value=500), "#,##0")
    ws["A6"] = "Annual prepay discount"; inp(ws.cell(row=6, column=2, value=0.15), PCT)
    hdr(ws, 8, ["Edition", "Included gateways", "Included monthly active users", "Africa target USD/mo (brief)",
                "Proposed Africa USD/mo", "Proposed Nigeria NGN/mo (rounded)", "NGN annual prepay", "International GBP/mo (brief)",
                "Proposed International GBP/mo", "Key features"])
    eds = [
        ("Community Self-Hosted", 1, 100, "Free", 0, "Free", 0, "Single site, vouchers, MikroTik adapter, local FreeRADIUS, no cloud"),
        ("Starter Cloud", 1, 150, "$3–$5", 5, "£5–£9", 9, "1 gateway, vouchers, portal branding, basic reports, cloud backup"),
        ("Business", 2, 500, "$8–$15", 12, "£15–£25", 19, "Local payments (operator's own Paystack/Flutterwave keys), SMS OTP, quotas, CoA"),
        ("Professional", 5, 1500, "$20–$35", 29, "£29–£49", 39, "Hybrid offline edge, reseller/agent vouchers, API, multi-admin RBAC"),
        ("Multi-Site", 15, 5000, "$40–$75", 59, "£59–£99", 79, "Multi-site, central reporting, remote diagnostics"),
        ("MSP / White-Label", 50, 20000, "$75–$150+", 119, "£99–£249+", 179, "Multi-tenant partner console, white-label portal & domain, partner billing"),
        ("Enterprise", None, None, "Custom", None, "Custom", None, "SLA, on-prem HA, SSO, custom integrations"),
    ]
    for i, (n, g, u, ta, pa, ti, pi, f) in enumerate(eds, 9):
        ws.cell(row=i, column=1, value=n).font = BOLD
        ws.cell(row=i, column=2, value=g); ws.cell(row=i, column=3, value=u)
        ws.cell(row=i, column=4, value=ta)
        if pa is not None:
            inp(ws.cell(row=i, column=5, value=pa), USD)
            ws.cell(row=i, column=6, value=f"=CEILING(E{i}*$B$3,$B$5)").number_format = NGN
            ws.cell(row=i, column=7, value=f"=CEILING(F{i}*12*(1-$B$6),$B$5)").number_format = NGN
            inp(ws.cell(row=i, column=9, value=pi), '£#,##0')
        ws.cell(row=i, column=8, value=ti)
        ws.cell(row=i, column=10, value=f).alignment = WRAP
    widths(ws, [24, 11, 13, 14, 14, 18, 16, 14, 14, 70])

    rg = wb.create_sheet("Regional_Factors")
    rg["A1"] = "Regional price index (Nigeria = 1.00). Apply to Africa USD list. Factors are assumptions informed by GDP per capita & competitor prices."; rg["A1"].font = BOLD
    hdr(rg, 3, ["Region / country", "Price index", "Currency", "Business edition USD equiv.", "Rationale"])
    fac = [("Nigeria", 1.0, "NGN", "Launch market; local competitors ₦8k/router or 3% revenue"),
           ("Ghana", 1.0, "GHS", "Similar purchasing power; Paystack 1.95%"),
           ("Kenya", 1.1, "KES", "Mature WISP/hotspot market; M-Pesa; strong local competition (Centipid, ISPMAN)"),
           ("Uganda / Tanzania / Rwanda", 0.9, "UGX/TZS/RWF", "Lower ARPU; MoMo/Airtel"),
           ("South Africa", 1.6, "ZAR", "Higher purchasing power; Powerlynx competition; no Starlink"),
           ("Francophone West Africa (CI, SN, CM)", 1.0, "XOF/XAF", "Requires French UI; Orange Money/Wave"),
           ("North Africa (EG, MA)", 1.1, "EGP/MAD", "Requires Arabic/French; regulatory review"),
           ("South/South-East Asia (PH, ID, PK, BD, IN)", 0.9, "local", "Voucher Wi-Fi culture (PisoWiFi, RT/RW Net) but regulatory risk (Indonesia)"),
           ("Latin America", 1.4, "local", "Provedores; Spanish/Portuguese"),
           ("UK / EU / US / CA / AU", 2.0, "GBP/EUR/USD", "Use International GBP list instead; shown for comparison")]
    for i, (n, f, c, r) in enumerate(fac, 4):
        rg.cell(row=i, column=1, value=n); inp(rg.cell(row=i, column=2, value=f), "0.00"); rg.cell(row=i, column=3, value=c)
        rg.cell(row=i, column=4, value=f"=Editions!$E$11*B{i}").number_format = USD
        rg.cell(row=i, column=5, value=r).alignment = WRAP
    widths(rg, [40, 12, 14, 16, 80])

    mo = wb.create_sheet("Pricing_Model_Comparison")
    mo["A1"] = "Which charging unit? Monthly HT revenue per operator profile under alternative models (USD). Yellow = editable."; mo["A1"].font = BOLD
    mo["A3"] = "Per site (USD/site)"; inp(mo.cell(row=3, column=2, value=10), USD)
    mo["A4"] = "Per gateway (USD/gateway)"; inp(mo.cell(row=4, column=2, value=6), USD)
    mo["A5"] = "Per monthly active user (USD/user)"; inp(mo.cell(row=5, column=2, value=0.04), '$0.000')
    mo["A6"] = "Per-user minimum (USD)"; inp(mo.cell(row=6, column=2, value=4), USD)
    mo["A7"] = "Revenue share on online voucher sales"; inp(mo.cell(row=7, column=2, value=0.02), PCT)
    mo["A8"] = "Share of sales paid online (vs cash/agent)"; inp(mo.cell(row=8, column=2, value=0.4), PCT)
    mo["A9"] = "Hybrid: base per gateway + per user above included"; inp(mo.cell(row=9, column=2, value=4), USD)
    mo["A10"] = "Hybrid: included users per gateway"; inp(mo.cell(row=10, column=2, value=150), "#,##0")
    mo["A11"] = "Hybrid: per additional user"; inp(mo.cell(row=11, column=2, value=0.02), '$0.000')
    hdr(mo, 13, ["Profile", "Sites", "Gateways", "Monthly active users", "Hotspot revenue NGN/mo",
                 "Per site", "Per gateway", "Per active user", "Revenue share", "Hybrid", "Revenue-share % of operator revenue (Hybrid)",
                 "Lowest competitor cost (USD, from Competitor_Analysis)"])
    prof = [("Café / guest house", 1, 1, 60, 150000, 5.7), ("Estate / voucher operator", 1, 3, 400, 1200000, 17.2),
            ("Small WISP", 3, 5, 300, 4500000, 28.7), ("Student hostel / campus", 2, 2, 1500, 3000000, 11.5),
            ("Multi-site MSP (10 venues)", 10, 12, 2500, 6000000, 68.9)]
    for i, (n, s, g, u, rev, lc) in enumerate(prof, 14):
        mo.cell(row=i, column=1, value=n)
        for j, v in enumerate((s, g, u, rev)): inp(mo.cell(row=i, column=2 + j, value=v), "#,##0")
        mo.cell(row=i, column=6, value=f"=B{i}*$B$3")
        mo.cell(row=i, column=7, value=f"=C{i}*$B$4")
        mo.cell(row=i, column=8, value=f"=MAX($B$6,D{i}*$B$5)")
        mo.cell(row=i, column=9, value=f"=E{i}*$B$8*$B$7/Editions!$B$3")
        mo.cell(row=i, column=10, value=f"=C{i}*$B$9+MAX(0,D{i}-C{i}*$B$10)*$B$11")
        mo.cell(row=i, column=11, value=f"=J{i}/(E{i}/Editions!$B$3)").number_format = '0.00%'
        inp(mo.cell(row=i, column=12, value=lc), USD)
        for c in range(6, 11): mo.cell(row=i, column=c).number_format = USD
    mo["A21"] = ("Interpretation: Per-gateway pricing is simple and maps to how Nigerian rivals sell (₦/router). Per-active-user pricing scales with value but punishes "
                 "low-revenue venues. Revenue share aligns with local competitors (3%) but requires HT to see payment volumes and invites disputes, and HT "
                 "must not hold customer funds. RECOMMENDATION: Hybrid — price per gateway with an included active-user allowance, plus a small overage, billed "
                 "monthly in NGN or prepaid credits. Keep HT's software price below ~1–2% of a typical operator's hotspot revenue.")
    mo["A21"].alignment = WRAP; mo.merge_cells("A21:L24")
    widths(mo, [42, 8, 9, 12, 14, 11, 11, 12, 12, 11, 16, 18])
    readme(wb, "Regional Pricing Model", [
        "Editions, NGN conversion at the dated exchange rate (editable), regional price indices and a charging-unit comparison.",
        f"FX: {FX_NOTE}.",
        "Prices are HYPOTHESES for the pricing-sensitivity interviews in 14_Market_Validation — not approved retail prices.",
        "The 'Lowest competitor cost' column is copied from Competitor_Analysis.xlsx Price_Comparison and must be updated if that changes.",
    ])
    wb.save(out("08_Commercial_Strategy", "Regional_Pricing_Model.xlsx"))


# ---------------------------------------------------------------- infrastructure
def infra():
    wb = Workbook(); ws = wb.active; ws.title = "Cloud_Cost"
    ws["A1"] = "Cloud control-plane cost model (GBP/month). Unit prices are ASSUMPTIONS — verify against current provider price lists before budgeting."; ws["A1"].font = BOLD
    hdr(ws, 3, ["Input", "Value", "Unit", "Note"])
    ins = [("App node (4 vCPU / 8 GB VPS)", 25, "GBP/mo", "e.g. Hetzner/OVH/DigitalOcean class; verify"),
           ("DB node (8 vCPU / 32 GB, NVMe)", 70, "GBP/mo", "Managed PostgreSQL ~2–3× this"),
           ("RADIUS/edge-sync node (2 vCPU / 4 GB)", 12, "GBP/mo", ""),
           ("Object storage for backups (per TB)", 6, "GBP/TB/mo", ""),
           ("Monitoring/logging SaaS base", 40, "GBP/mo", "Or self-hosted"),
           ("Transactional email per 1,000", 0.8, "GBP", ""),
           ("Customers per app node", 1500, "customers", "Must be validated by load test"),
           ("Customers per DB node (primary)", 6000, "customers", "Accounting write load dominates"),
           ("Customers per RADIUS/sync node", 2000, "customers", ""),
           ("Avg monthly active hotspot users per customer", 240, "users", "1.6 sites × 150"),
           ("Sessions per user per month", 20, "sessions", ""),
           ("Accounting storage per session (rows incl. interim, indexes)", 4, "KB", "Interim updates every 5–15 min"),
           ("Raw accounting retention", 12, "months", "Then aggregate; see Data Retention policy"),
           ("Backup multiplier (snapshots + WAL)", 3, "×", ""),
           ("Emails per customer per month", 30, "emails", "Receipts, alerts"),
           ("Environments overhead (staging, CI)", 1.25, "×", "")]
    for i, (n, v, u, note) in enumerate(ins, 4):
        ws.cell(row=i, column=1, value=n); inp(ws.cell(row=i, column=2, value=v)); ws.cell(row=i, column=3, value=u); ws.cell(row=i, column=4, value=note)
    hdr(ws, 22, ["Paying customers", "App nodes (min 2 HA)", "DB nodes (primary+replica)", "RADIUS/sync nodes (min 2)", "Accounting storage (GB)",
                 "Backup storage (TB)", "Compute cost", "Storage cost", "Monitoring+email", "TOTAL /mo (incl. env overhead)", "Cost per customer /mo"])
    for i, n in enumerate([50, 100, 250, 500, 1000, 2500, 5000, 10000, 25000], 23):
        ws.cell(row=i, column=1, value=n).number_format = "#,##0"
        ws.cell(row=i, column=2, value=f"=MAX(2,ROUNDUP(A{i}/$B$10,0))")
        ws.cell(row=i, column=3, value=f"=2*MAX(1,ROUNDUP(A{i}/$B$11,0))")
        ws.cell(row=i, column=4, value=f"=MAX(2,ROUNDUP(A{i}/$B$12,0))")
        ws.cell(row=i, column=5, value=f"=A{i}*$B$13*$B$14*$B$15*$B$16/1024/1024").number_format = "#,##0.0"
        ws.cell(row=i, column=6, value=f"=E{i}*$B$17/1024+0.1").number_format = "0.00"
        ws.cell(row=i, column=7, value=f"=B{i}*$B$4+C{i}*$B$5+D{i}*$B$6").number_format = GBP
        ws.cell(row=i, column=8, value=f"=F{i}*$B$7").number_format = GBP
        ws.cell(row=i, column=9, value=f"=$B$8+A{i}*$B$18*$B$9/1000").number_format = GBP
        ws.cell(row=i, column=10, value=f"=(G{i}+H{i}+I{i})*$B$19").number_format = GBP
        ws.cell(row=i, column=11, value=f"=J{i}/A{i}").number_format = '£#,##0.00'
    ws["A33"] = ("Compare 'Cost per customer' with Assumptions!host_pc (£0.60 realistic) and infra_base (£250) in Five_Year_Financial_Forecast.xlsx. "
                 "SMS is pass-through (charged to operators) and excluded.")
    ws["A33"].alignment = WRAP; ws.merge_cells("A33:K34")
    widths(ws, [50, 12, 14, 14, 14, 12, 12, 12, 14, 18, 16])

    hw = wb.create_sheet("Edge_Hardware_Sizing")
    hw["A1"] = "Edge / on-prem control-plane sizing by concurrent users (REASONABLE ESTIMATES — must be validated by load testing in Phase 1–2)"; hw["A1"].font = BOLD
    hdr(hw, 3, ["Concurrent users", "Auth peak (req/s, est.)", "Accounting msgs/s (interim 10 min)", "Minimum spec (HT edge: FreeRADIUS+PostgreSQL+portal)",
                "Recommended spec", "Example hardware class", "Gateway throughput note"])
    sz = [(50, "2 cores / 2 GB / 16 GB SSD", "4 cores / 4 GB / 64 GB SSD", "ARM64 SBC (e.g. Raspberry Pi 5 class) or N100 mini-PC", "Gateway (MikroTik/OpenWrt) carries traffic; HT edge only sees RADIUS/portal"),
          (100, "2 cores / 4 GB / 32 GB SSD", "4 cores / 8 GB / 128 GB SSD", "Intel N100 mini-PC", "Same"),
          (500, "4 cores / 8 GB / 128 GB SSD", "4 cores / 16 GB / 256 GB NVMe", "N100/N305 mini-PC or Proxmox VM", "MikroTik hAP ax²/RB5009 class for traffic"),
          (1000, "4 cores / 8 GB / 256 GB NVMe", "8 cores / 16 GB / 512 GB NVMe", "Ryzen/Core i5 mini-PC or VM", "RB5009/CCR2004 class gateway"),
          (5000, "8 cores / 16 GB / 512 GB NVMe", "8–16 cores / 32 GB / 1 TB NVMe, RAID1", "1U server or HA VM pair", "CCR2116 class or multiple gateways"),
          (10000, "16 cores / 32 GB / 1 TB NVMe RAID1", "2× (16 cores / 64 GB) HA + replica", "Server pair or cloud", "Multiple CCR-class gateways / BNG")]
    for i, (n, mn, rc, ex, gw) in enumerate(sz, 4):
        hw.cell(row=i, column=1, value=n).number_format = "#,##0"
        hw.cell(row=i, column=2, value=f"=ROUNDUP(A{i}*0.02,0)")
        hw.cell(row=i, column=3, value=f"=ROUND(A{i}/600,2)")
        for j, v in enumerate((mn, rc, ex, gw)): hw.cell(row=i, column=4 + j, value=v).alignment = WRAP
    hw["A11"] = ("Basis: peak auth assumes 2% of concurrent users authenticate per second during a reconnect storm (e.g. after a power cut). "
                 "Control-plane capacity is distinct from gateway throughput: HT never forwards subscriber traffic in the recommended architecture.")
    hw["A11"].alignment = WRAP; hw.merge_cells("A11:G13")
    widths(hw, [12, 14, 16, 36, 36, 34, 40])

    dp = wb.create_sheet("Deployment_Options")
    hdr(dp, 1, ["Option", "Supported OS / platform", "Use case", "Status for MVP"])
    for i, r in enumerate([
        ("Docker Compose single server", "Debian 13 / Ubuntu Server 24.04 LTS, amd64 + arm64", "On-prem Community/Professional edge", "MVP"),
        ("Virtual appliance (OVA/qcow2)", "Proxmox VE, KVM, VMware ESXi, Hyper-V", "MSPs, hotels with servers", "Phase 4"),
        ("Managed hardware appliance", "N100 mini-PC with HT image (Debian base)", "Plug-and-play for installers", "Phase 6 (pilot earlier)"),
        ("Cloud SaaS (HT-hosted)", "Linux VPS/dedicated, EU/UK region; Africa region later", "Starter/Business/Multi-site", "MVP (single region)"),
        ("Hybrid (cloud + edge)", "Edge as above + WireGuard to cloud", "Professional+", "Phase 3 pilot"),
        ("Multi-server HA", "PostgreSQL primary/replica, 2+ app nodes behind load balancer", "> 2,500 customers", "Phase 4+"),
        ("Windows server components", "Not supported", "—", "Not planned: Linux containers only; admin via browser/PWA on any OS"),
    ], 2):
        for j, v in enumerate(r): dp.cell(row=i, column=1 + j, value=v).alignment = WRAP
    widths(dp, [32, 50, 34, 40])
    readme(wb, "Infrastructure Cost Model", [
        "Cloud control-plane cost by customer count, edge hardware sizing by concurrent users, and supported deployment options.",
        "All unit prices and capacity ratios are assumptions (yellow) — replace with quotes and load-test results.",
    ])
    wb.save(out("09_Financial_Models", "Infrastructure_Cost_Model.xlsx"))


# ---------------------------------------------------------------- roadmap
def roadmap():
    wb = Workbook(); ws = wb.active; ws.title = "Roadmap"
    ws["A1"] = "Development & release roadmap (durations/effort are estimates; yellow editable)"; ws["A1"].font = Font(bold=True, size=13)
    ws["A2"] = "Blended person-week cost (GBP)"; inp(ws.cell(row=2, column=3, value=900), GBP)
    hdr(ws, 4, ["Phase", "Name", "Duration (weeks)", "Effort (person-weeks)", "Start week", "End week", "Cost (GBP)",
                "Dependencies", "Deliverables", "Acceptance criteria", "Risks", "Commercial milestone / gate"])
    ph = [
        ("0", "Research & feasibility", 4, 4, "—", "This study; legal opinions; 20+ customer interviews", "Board approval; ≥3 paid-pilot LOIs", "Interviewee bias; legal cost", "GATE 0: CONDITIONAL GO criteria met"),
        ("1", "Proof of concept", 8, 12, "0", "FreeRADIUS 3.2 + PostgreSQL; MikroTik hotspot external portal; voucher auth; accounting; Rate-Limit & Total-Limit enforcement; CoA/Disconnect; .rsc generator v0", "Voucher login on RouterOS 7.22+ in lab; quota cut-off within 1 interim interval; disconnect < 5 s; 1,000 auth/min sustained on N100", "RouterOS quirks; CoA reliability", "Demo to pilot partners"),
        ("2", "MVP", 18, 40, "1", "Admin PWA; tenants/sites; vouchers PDF/QR; users; reports; installer (Compose); backup/restore; RBAC+MFA; audit log; security review", "All Must-haves in MVP_Product_Requirements pass; pen-test with no High findings open; restore tested", "Scope creep", "Beta sign-ups; pricing validated"),
        ("3", "African commercial pilot (Nigeria)", 12, 20, "2", "Paystack/Flutterwave per-operator keys; NGN billing; hybrid offline edge; reseller/agent vouchers; WhatsApp support", "≥10 paying pilot sites; ≥70% weekly active admins; offline 24 h test passes; churn < 5%/mo", "FX; power; installer quality", "GATE 3: ≥10 paying customers, ≥₦X MRR, NPS ≥ 30"),
        ("4", "Cloud commercial release", 12, 24, "3", "Multi-tenant SaaS; subscription billing (Stripe/Paddle + Paystack); multi-site; remote admin; status page; docs", "99.5% monthly uptime; onboarding < 30 min self-serve", "Support load", "Public launch Nigeria + Ghana"),
        ("5", "Hardware expansion", 10, 16, "4", "OpenWrt/uspot adapter; Omada; UniFi; Cambium (evaluate)", "Each adapter passes HT conformance suite", "Vendor API changes", "Installer partner programme"),
        ("6", "International expansion", 16, 30, "5", "Stripe/PayPal; FR/PT/AR/SW UI; MSP/white-label; managed appliances; enterprise SSO", "First 25 international customers; 3 MSP partners", "CAC higher than modelled", "Kenya/South Africa/UK entry"),
    ]
    for i, (p, n, d, e, dep, dl, ac, rk, ms) in enumerate(ph, 5):
        ws.cell(row=i, column=1, value=p); ws.cell(row=i, column=2, value=n).font = BOLD
        inp(ws.cell(row=i, column=3, value=d)); inp(ws.cell(row=i, column=4, value=e))
        ws.cell(row=i, column=5, value=1 if i == 5 else f"=F{i - 1}+1")
        ws.cell(row=i, column=6, value=f"=E{i}+C{i}-1")
        ws.cell(row=i, column=7, value=f"=D{i}*$C$2").number_format = GBP
        for j, v in enumerate((dep, dl, ac, rk, ms)): ws.cell(row=i, column=8 + j, value=v).alignment = WRAP
    ws.cell(row=12, column=2, value="TOTAL").font = BOLD
    ws["C12"] = "=SUM(C5:C11)"; ws["D12"] = "=SUM(D5:D11)"; ws["G12"] = "=SUM(G5:G11)"; ws["G12"].number_format = GBP
    ws["B13"] = "Weeks to MVP (end of Phase 2)"; ws["C13"] = "=F7"
    ws["B14"] = "Weeks to commercial release (end of Phase 4)"; ws["C14"] = "=F9"
    widths(ws, [6, 30, 10, 12, 8, 8, 12, 10, 50, 45, 26, 32])
    # Gantt
    g = wb.create_sheet("Gantt")
    g["A1"] = "Gantt (weeks; auto from Roadmap)"; g["A1"].font = BOLD
    g.cell(row=2, column=1, value="Phase")
    for w in range(1, 105):
        c = g.cell(row=2, column=1 + w, value=w); c.font = Font(size=7); g.column_dimensions[L(1 + w)].width = 2.2
    for i in range(7):
        r = 3 + i
        g.cell(row=r, column=1, value=f"=Roadmap!A{5 + i}&\" \"&Roadmap!B{5 + i}")
        for w in range(1, 105):
            g.cell(row=r, column=1 + w, value=f"=IF(AND({w}>=Roadmap!$E${5 + i},{w}<=Roadmap!$F${5 + i}),1,\"\")")
    g.conditional_formatting.add("B3:CZ9", CellIsRule(operator="equal", formula=["1"], fill=PatternFill("solid", fgColor="2F5597"), font=Font(color="2F5597")))
    g.column_dimensions["A"].width = 36
    # backlog
    b = wb.create_sheet("MoSCoW_Backlog")
    hdr(b, 1, ["ID", "Item", "MoSCoW", "Phase", "Notes"])
    items = [
        ("Web admin dashboard (PWA, mobile-first, light/dark)", "Must", 2), ("MikroTik adapter + .rsc provisioning with preview/rollback", "Must", 1),
        ("FreeRADIUS 3.2 auth/acct on PostgreSQL", "Must", 1), ("Vendor-neutral captive portal (branding, T&Cs, i18n EN)", "Must", 1),
        ("Voucher generation, batches, serials, PDF + QR", "Must", 2), ("Time / data / speed / device limits", "Must", 1),
        ("Session accounting + active users + disconnect (CoA/DM)", "Must", 1), ("Basic reporting (sales, usage, sessions)", "Must", 2),
        ("Sites & gateways management", "Must", 2), ("Secure deployment: TLS, WireGuard mgmt tunnel, RBAC, MFA, audit log", "Must", 2),
        ("Backup & restore (encrypted)", "Must", 2), ("Installation wizard (Docker Compose)", "Must", 2),
        ("Local (on-prem) and cloud deployment", "Must", 2), ("Paystack (operator-owned keys, split/subaccount)", "Should", 3),
        ("Flutterwave", "Should", 3), ("Hybrid offline edge with store-and-forward sync", "Should", 3),
        ("Reseller/agent accounts, credit, commissions, POS", "Should", 3), ("SMS OTP (local aggregator)", "Should", 3),
        ("GRASE database importer", "Should", 3), ("Cash/bank-transfer payment recording", "Should", 2),
        ("Multi-tenant SaaS & subscription billing", "Should", 4), ("M-Pesa / MTN MoMo / Airtel Money", "Could", 5),
        ("OpenWrt/uspot adapter", "Could", 5), ("Omada / UniFi adapters", "Could", 5), ("French / Hausa / Yoruba / Igbo / Swahili UI", "Could", 6),
        ("White-label MSP console", "Could", 6), ("Email OTP / social login", "Could", 4), ("Native mobile apps", "Won't (initial)", "—"),
        ("Browsing-history / URL logging", "Won't", "—"), ("HTTPS interception / TLS impersonation", "Won't", "—"),
        ("Kubernetes / microservices", "Won't (initial)", "—"), ("Windows server support", "Won't", "—"),
    ]
    for i, (n, m, p) in enumerate(items, 2):
        for j, v in enumerate((f"B-{i - 1:03d}", n, m, p)): b.cell(row=i, column=1 + j, value=v)
    widths(b, [8, 60, 16, 8, 40])
    readme(wb, "Development Roadmap", ["Phases 0–6 with duration, effort, cost, dependencies, deliverables, acceptance criteria, risks and commercial gates.",
                                       "Start/end weeks and costs are formulas. Edit durations/effort/rate (yellow)."])
    wb.save(out("12_Development_Roadmap", "Development_Roadmap.xlsx"))


# ---------------------------------------------------------------- risks
def risks():
    wb = Workbook(); ws = wb.active; ws.title = "Risk_Register"
    hdr(ws, 1, ["ID", "Category", "Risk", "Likelihood (1–5)", "Impact (1–5)", "Score", "Rating", "Mitigation", "Owner", "Trigger / KRI", "Status"])
    R = [
        ("Commercial", "Willingness to pay below modelled ARPA; operators prefer 3% revenue-share or free tools (Mikhmon, User Manager)", 4, 5, "Paid-pilot gate; hybrid per-gateway pricing; free Community edition as funnel", "CEO", "<10 paying pilots after 12 weeks"),
        ("Commercial", "Strong incumbents in Kenya/SA (Centipid, ISPMAN, Powerlynx/Splynx) and Nigeria (Wispot, WifiPadi)", 4, 4, "Differentiate on offline-first, multi-vendor, agent vouchers; Nigeria first", "CEO", "Win/loss ratio"),
        ("Commercial", "High churn of micro-operators (business failure, power, FX)", 4, 4, "Annual prepay discount, prepaid credits, success onboarding", "CS", "Monthly churn > 4%"),
        ("Financial", "NGN depreciation erodes GBP revenue", 4, 4, "Local price indexation clause, prepaid credits, cost base partly in NGN", "CFO", "NGN/USD moves > 15% in a quarter"),
        ("Financial", "Funding requirement exceeds available capital (realistic case not profitable within 5 years)", 4, 5, "Stage-gated spend; keep fixed costs lean; partner-led sales", "CEO", "Cash < 6 months runway"),
        ("Regulatory", "Venues/HT treated as needing NCC ISP licence; HT liable if customers resell without licence", 3, 4, "Customer T&Cs place licensing duty on operator; partner with licensed ISPs; Nigerian counsel opinion", "Legal", "NCC enforcement notices"),
        ("Regulatory", "Payment facilitation without CBN licence if HT collects end-user funds", 3, 5, "Operator-owned merchant keys/subaccounts only; HT never holds funds", "Legal", "Any design that routes funds via HT"),
        ("Regulatory", "NDPA/GDPR non-compliance (cross-border transfer, DCPMI registration, breach 72h)", 3, 4, "DPIA, SCC/transfer basis, NDPC registration, data minimisation, DPA templates", "DPO", "Audit findings"),
        ("Regulatory", "Starlink terms prohibit resale on non-Priority plans", 4, 3, "Portal warns/blocks; T&Cs; target Priority-plan operators only", "Product", "Customer using residential Starlink"),
        ("Technical", "Vendor RADIUS behaviour differs (CoA, quotas, interim) → billing errors", 4, 4, "Hardware lab conformance suite; capability flags per adapter", "CTO", "Reconciliation variance > 1%"),
        ("Technical", "MikroTik RouterOS changes break integration (e.g. v7.20 voucher changes, RadSec regressions in 7.15)", 3, 4, "Version-aware scripts, pinned tested versions, canary sites", "CTO", "New RouterOS release"),
        ("Technical", "Offline edge quota bypass or double-redemption across sites", 3, 4, "Site-bound vouchers offline; signed vouchers; conservative offline limits; reconciliation", "CTO", "Duplicate redemption alerts"),
        ("Technical", "MAC randomisation breaks MAC re-login", 5, 2, "Cookie/token re-login, vouchers, WPA2/3 SSIDs; don't rely on MAC", "Product", "Support tickets"),
        ("Technical", "Captive-portal detection/HTTPS issues on new OS versions", 3, 3, "RFC 8910/8908 support; test matrix per release", "QA", "OS release"),
        ("Security", "Compromise of cloud control plane affects all tenants", 2, 5, "Tenant isolation, MFA, least privilege, pen tests, bug bounty later, signed updates", "CTO", "Security incidents"),
        ("Security", "Insecure router provisioning (exposed API/Winbox, weak RADIUS secrets)", 3, 4, "Scripts never open management to WAN; WireGuard; per-NAS secrets; RadSec", "CTO", "Config audit fails"),
        ("Security", "Supply chain / dependency vulnerabilities", 3, 4, "SBOM, Dependabot/Renovate, signed releases, reproducible builds", "CTO", "Critical CVE"),
        ("Legal/IP", "Accidental GPL code copying from GRASE into proprietary modules", 2, 4, "Clean-room policy, code review, licence scanning", "CTO", "Scanner hit"),
        ("Legal/IP", "Trademark conflict with 'HT Hotspot Manager'", 2, 3, "Clearance search before launch", "Legal", "Search result"),
        ("Operational", "Support demand exceeds capacity (low-skill customers, power outages)", 4, 3, "Installer partners as 1st line; WhatsApp support; self-diagnostics", "CS", "Tickets per customer > 1/mo"),
        ("Operational", "Key-person dependency on lead engineer", 4, 4, "Documentation, second developer, code ownership", "CEO", "—"),
        ("Operational", "Hardware appliance logistics/import duties/warranty into Nigeria", 3, 3, "Defer appliances; use local distributors; BYO hardware", "Ops", "—"),
        ("Market", "Data-price falls (Nigeria ~$0.39/GB) reduce demand for paid hotspots", 3, 3, "Focus on WISPs/estates/campuses where fixed-wireless beats mobile", "CEO", "Pilot usage trends"),
        ("Market", "Power outages reduce hotspot uptime/revenue for customers", 4, 2, "Offline edge, low-power hardware, UPS guidance", "Product", "—"),
        ("Vendor", "Dependence on payment gateways (fee changes, account freezes)", 3, 3, "Multi-gateway abstraction; operator-owned accounts", "CTO", "Fee change notices"),
    ]
    for i, (cat, r, l, im, mit, own, kri) in enumerate(R, 2):
        ws.cell(row=i, column=1, value=f"R-{i - 1:02d}"); ws.cell(row=i, column=2, value=cat); ws.cell(row=i, column=3, value=r).alignment = WRAP
        inp(ws.cell(row=i, column=4, value=l)); inp(ws.cell(row=i, column=5, value=im))
        ws.cell(row=i, column=6, value=f"=D{i}*E{i}")
        ws.cell(row=i, column=7, value=f'=IF(F{i}>=15,"High",IF(F{i}>=8,"Medium","Low"))')
        ws.cell(row=i, column=8, value=mit).alignment = WRAP; ws.cell(row=i, column=9, value=own); ws.cell(row=i, column=10, value=kri).alignment = WRAP
        ws.cell(row=i, column=11, value="Open")
    n = len(R) + 1
    ws.conditional_formatting.add(f"G2:G{n}", CellIsRule(operator="equal", formula=['"High"'], fill=PatternFill("solid", fgColor="FFC7CE")))
    ws.conditional_formatting.add(f"G2:G{n}", CellIsRule(operator="equal", formula=['"Medium"'], fill=PatternFill("solid", fgColor="FFEB9C")))
    ws.conditional_formatting.add(f"G2:G{n}", CellIsRule(operator="equal", formula=['"Low"'], fill=PatternFill("solid", fgColor="C6EFCE")))
    ws.auto_filter.ref = f"A1:K{n}"; ws.freeze_panes = "D2"
    widths(ws, [7, 12, 60, 11, 10, 7, 9, 55, 9, 28, 9])
    hm = wb.create_sheet("Heat_Map")
    hm["A1"] = "Count of risks by Likelihood (rows) × Impact (columns)"; hm["A1"].font = BOLD
    for im in range(1, 6): hm.cell(row=2, column=1 + im, value=im).font = BOLD
    for l in range(5, 0, -1):
        r = 3 + (5 - l); hm.cell(row=r, column=1, value=l).font = BOLD
        for im in range(1, 6):
            hm.cell(row=r, column=1 + im, value=f"=COUNTIFS(Risk_Register!$D$2:$D${n},{l},Risk_Register!$E$2:$E${n},{im})")
    hm.conditional_formatting.add("B3:F7", ColorScaleRule(start_type="num", start_value=0, start_color="FFFFFF", end_type="max", end_color="F8696B"))
    readme(wb, "Risk Register", ["Score = Likelihood × Impact. Rating: High ≥ 15, Medium 8–14, Low < 8. Edit yellow cells."])
    wb.save(out("13_Risk_Register", "Risk_Register.xlsx"))


# ---------------------------------------------------------------- evidence register
def parse_tables(md):
    txt = open(md).read()
    idx = txt.find("vidence table")
    if idx < 0: return [], []
    lines = [l for l in txt[idx:].splitlines() if l.strip().startswith("|")]
    if len(lines) < 3: return [], []
    head = [h.strip() for h in lines[0].strip().strip("|").split("|")]
    rows = []
    for l in lines[2:]:
        cells = [c.strip() for c in l.strip().strip("|").split("|")]
        if set("".join(cells)) <= set("-: "): continue
        rows.append(cells)
    return head, rows


ABBR = [("RFI", "Requires further investigation"), ("VF", "Verified fact"), ("UC", "Unverified claim"), ("RE", "Reasonable estimate"),
        ("BK", "Unverified claim (background knowledge)"), ("CALC", "Calculated result")]


def norm(v):
    t = (v or "").strip().strip("*")
    low = t.lower()
    for full in ("Requires further investigation", "Verified fact", "Unverified claim", "Reasonable estimate", "Calculated result", "Assumption"):
        if low.startswith(full.lower()[:8]): return full + (t[len(full):] if len(t) > len(full) else "")
    if low.startswith("verified"): return "Verified fact"
    if low.startswith("unverified"): return "Unverified claim"
    for a, full in ABBR:
        if t.upper().startswith(a): return full
    return t


def evidence():
    wb = Workbook(); ws = wb.active; ws.title = "Evidence_Register"
    cols = ["Ref", "Workstream", "Claim / finding", "Source URL", "Publication date", "Date accessed", "Country", "Reliability", "Classification", "Limitations"]
    hdr(ws, 1, cols)
    r = 2
    own = [
        ("GRASE audit", "grase-www-portal README: project in hiatus; invites forking via mailing list", "https://github.com/GraseHotspot/grase-www-portal", "2021-07-15 (commit)", "Global", "High", "Verified fact"),
        ("GRASE audit", "Last tagged release 3.8.0 (2016-01-10); V4 (Symfony 4) changelog 4.0.0 UNRELEASED", "https://github.com/GraseHotspot/grase-www-portal", "2016-01-10 / 2019-10-04", "Global", "High", "Verified fact"),
        ("GRASE audit", "GRASE licensed GPL-3.0-or-later per debian/copyright (© 2008–2014 Timothy White)", "https://github.com/GraseHotspot/grase-www-portal/blob/master/debian/copyright", "2014", "Global", "High", "Verified fact"),
        ("GRASE audit", "V3 automac.php reflects unvalidated JSONP callback (XSS)", "https://github.com/GraseHotspot/grase-www-portal/blob/master/files/usr/share/grase/www/uam/automac.php", "n/a", "Global", "High (static review)", "Verified fact"),
        ("GRASE audit", "Admin password hashing uses salted SHA-1 (V3 MDB2_Salt, V4 Sha1Salted)", "https://github.com/GraseHotspot/grase-www-portal", "n/a", "Global", "High (static review)", "Verified fact"),
        ("GRASE audit", "GRASE CoovaChilli fork last commit 2016-11-10; GPL-2", "https://github.com/GraseHotspot/coova-chilli", "2016-11-10", "Global", "High", "Verified fact"),
        ("GRASE audit", "grase-conf-freeradius last commit 2020-09-04; FreeRADIUS 3.0 + rlm_perl quota modules", "https://github.com/GraseHotspot/grase-conf-freeradius", "2020-09-04", "Global", "High", "Verified fact"),
        ("Financial model", "Realistic scenario: 5-year cumulative operating loss; steady-state break-even ≈1,200 paying customers (≈1,840 incl. churn-replacement CAC)", "09_Financial_Models/Five_Year_Financial_Forecast.xlsx", "2026-11-26", "Multi", "Model output", "Calculated result"),
    ]
    for ws_, claim, url, pub, ctry, rel, cls in own:
        for j, v in enumerate((f"E-{r - 1:04d}", ws_, claim, url, pub, "2026-11-26", ctry, rel, cls, "Static repo review; not a pen test" if "audit" in ws_ else "")):
            ws.cell(row=r, column=1 + j, value=v)
        r += 1
    files = [("competitors.md", "Competitors"), ("nigeria.md", "Nigeria"), ("africa_global_payments.md", "Africa/Global/Payments"),
             ("hardware.md", "Hardware"), ("oss_stack.md", "OSS & stack")]
    for f, name in files:
        p = os.path.join(RES, f)
        if not os.path.exists(p): continue
        head, rows = parse_tables(p)
        hl = [h.lower() for h in head]

        def g(cells, *keys):
            for k in keys:
                for i, h in enumerate(hl):
                    if k in h and i < len(cells): return cells[i]
            return ""
        for cells in rows:
            vals = (f"E-{r - 1:04d}", name, g(cells, "claim", "finding"), g(cells, "url", "source"), g(cells, "pub"),
                    g(cells, "access") or "2026-11-26", g(cells, "country"), g(cells, "reliab"), g(cells, "class"), g(cells, "limit", "note"))
            vals = list(vals); vals[8] = norm(vals[8])
            for j, v in enumerate(vals):
                ws.cell(row=r, column=1 + j, value=v).alignment = WRAP
            r += 1
    ws.auto_filter.ref = f"A1:J{r - 1}"; ws.freeze_panes = "C2"
    widths(ws, [8, 18, 70, 50, 14, 12, 12, 14, 18, 30])
    sm = wb.create_sheet("Summary")
    hdr(sm, 1, ["Classification", "Count"])
    for i, c in enumerate(["Verified fact", "Calculated result", "Reasonable estimate", "Assumption", "Unverified claim", "Requires further investigation"], 2):
        sm.cell(row=i, column=1, value=c)
        sm.cell(row=i, column=2, value=f'=COUNTIF(Evidence_Register!$I:$I,"{c}*")')
    sm.cell(row=9, column=1, value="Total rows"); sm.cell(row=9, column=2, value=f"=COUNTA(Evidence_Register!$A:$A)-1")
    widths(sm, [32, 10])
    readme(wb, "Research Evidence Register", [
        "Consolidated evidence rows from all research workstreams (accessed 2026-11-26). Narrative evidence files are in this folder (*.md).",
        "IMPORTANT LIMITATION: the research environment's network policy blocked direct fetching of most third-party sites (incl. cbn.gov.ng, ncc.gov.ng, paystack.com, mikrotik.com). "
        "Most web facts were taken from search-engine extracts of the cited pages. Rows marked 'Verified fact' from web sources mean an extract of the primary page was seen; "
        "re-verify by opening the URL before relying on any figure externally.",
        "Classification abbreviations used in source files: VF = Verified fact, UC = Unverified claim, RE = Reasonable estimate, RFI = Requires further investigation, BK = background knowledge (not verified this session).",
    ])
    wb.save(out("15_Research_Evidence", "Research_Evidence_Register.xlsx"))
    return r - 2


if __name__ == "__main__":
    decision_matrix(); competitors(); hardware(); pricing(); infra(); roadmap(); risks()
    print("evidence rows", evidence())
