"""Generate formula-driven financial workbooks for HT Hotspot Manager."""
import sys
from openpyxl import Workbook
from openpyxl.styles import Font, PatternFill, Alignment, Border, Side
from openpyxl.worksheet.datavalidation import DataValidation
from openpyxl.formatting.rule import CellIsRule
from openpyxl.chart import LineChart, BarChart, Reference
from openpyxl.utils import get_column_letter as L

OUT = sys.argv[1]
FX_USD_PER_GBP = float(sys.argv[2]) if len(sys.argv) > 2 else 1.33
FX_NGN_PER_USD = float(sys.argv[3]) if len(sys.argv) > 3 else 1450.0
FX_DATE = sys.argv[4] if len(sys.argv) > 4 else "VERIFY"

BLUE = Font(color="0000CC")  # input
BOLD = Font(bold=True)
HDR = PatternFill("solid", fgColor="1F3864")
HFONT = Font(bold=True, color="FFFFFF")
INP = PatternFill("solid", fgColor="FFF2CC")
CALC = PatternFill("solid", fgColor="E2EFDA")
thin = Side(style="thin", color="BBBBBB")
BOX = Border(left=thin, right=thin, top=thin, bottom=thin)
GBP = '£#,##0;[Red]-£#,##0'
GBP2 = '£#,##0.00;[Red]-£#,##0.00'
PCT = '0.0%'


def hdr(ws, row, values, col=1):
    for i, v in enumerate(values):
        c = ws.cell(row=row, column=col + i, value=v)
        c.fill, c.font = HDR, HFONT
        c.alignment = Alignment(wrap_text=True, vertical="center")


def widths(ws, w):
    for i, x in enumerate(w, 1):
        ws.column_dimensions[L(i)].width = x


def note_sheet(wb, title, lines):
    ws = wb.create_sheet(title, 0)
    ws["A1"] = title.replace("_", " ")
    ws["A1"].font = Font(bold=True, size=14)
    for i, t in enumerate(lines, 3):
        ws.cell(row=i, column=1, value=t).alignment = Alignment(wrap_text=True)
    ws.column_dimensions["A"].width = 120
    return ws


# --------------------------------------------------------------------------
# Assumptions: (key, label, unit, cons, real, opt, classification, note)
# --------------------------------------------------------------------------
A = [
    ("hdr", "SCENARIO-INDEPENDENT INPUTS"),
    ("fx_usd_gbp", "FX: USD per GBP", "USD", FX_USD_PER_GBP, FX_USD_PER_GBP, FX_USD_PER_GBP, "Verified fact", f"Spot rate, see evidence register ({FX_DATE})"),
    ("fx_ngn_usd", "FX: NGN per USD (official NFEM)", "NGN", FX_NGN_PER_USD, FX_NGN_PER_USD, FX_NGN_PER_USD, "Verified fact", f"CBN/NFEM, see evidence register ({FX_DATE})"),
    ("start_cash", "Starting capital available (Month 0)", "GBP", 120000, 120000, 120000, "Assumption", "Founder/company funding to be confirmed by HTREASURE"),
    ("hdr", "YEAR 0 — PRE-REVENUE BUILD (Phase 0–3, ~9–12 months)"),
    ("dev_lead", "Lead engineer opportunity cost (monthly)", "GBP/mo", 4500, 4500, 4500, "Assumption", "Internal time valued at market contract rate even if AI-assisted"),
    ("dev_months", "Build months before commercial launch", "months", 12, 10, 8, "Reasonable estimate", "PoC 2–3 mo + MVP 4–5 mo + pilot 2–3 mo"),
    ("net_eng", "Network/RADIUS engineer (contract, monthly)", "GBP/mo", 2500, 2500, 2500, "Assumption", "0.5 FTE senior MikroTik/FreeRADIUS contractor"),
    ("net_months", "Network engineer months", "months", 8, 6, 5, "Assumption", ""),
    ("jr_dev", "Nigeria-based developer (monthly, full-time)", "GBP/mo", 1100, 1100, 1100, "Assumption", "Mid-level remote developer; verify salary benchmarks"),
    ("jr_months", "Nigeria developer months in build", "months", 8, 6, 5, "Assumption", ""),
    ("pentest", "Independent security review / pen test", "GBP", 8000, 6000, 5000, "Reasonable estimate", "Scoped web+API test, UK/EU provider"),
    ("legal_y0", "Legal: OSS licensing, ToS/DPA, trademark search & filing", "GBP", 7000, 5000, 4000, "Reasonable estimate", "UK solicitor + Nigerian counsel for NCC/NDPA opinion"),
    ("lab", "Hardware test lab (MikroTik, OpenWrt, UniFi, Omada, mini-PC)", "GBP", 3500, 3000, 2500, "Reasonable estimate", "~10 devices; prices to verify"),
    ("brand", "Brand, landing page, docs site", "GBP", 2500, 2000, 1500, "Assumption", ""),
    ("pilot", "Nigeria pilot: travel, installer fees, pilot incentives", "GBP", 6000, 5000, 4000, "Assumption", ""),
    ("contingency", "Contingency on Year-0 costs", "%", 0.25, 0.20, 0.15, "Assumption", ""),
    ("hdr", "CUSTOMER ACQUISITION & GROWTH (paying customers = billed accounts)"),
    ("new_y1", "Gross new paying customers per month — Year 1", "cust/mo", 3, 6, 12, "Assumption", "Requires validation (see 14_Market_Validation)"),
    ("new_y2", "Gross new paying customers per month — Year 2", "cust/mo", 8, 20, 45, "Assumption", ""),
    ("new_y3", "Gross new paying customers per month — Year 3", "cust/mo", 14, 40, 100, "Assumption", ""),
    ("new_y4", "Gross new paying customers per month — Year 4", "cust/mo", 20, 60, 160, "Assumption", ""),
    ("new_y5", "Gross new paying customers per month — Year 5", "cust/mo", 25, 80, 220, "Assumption", ""),
    ("churn", "Monthly logo churn", "%/mo", 0.045, 0.03, 0.02, "Assumption", "SMB SaaS in price-sensitive markets; higher than global SMB norm"),
    ("africa_y1", "Africa share of NEW customers — Year 1", "%", 0.95, 0.90, 0.85, "Assumption", "Nigeria-first launch"),
    ("africa_y5", "Africa share of NEW customers — Year 5", "%", 0.80, 0.65, 0.55, "Assumption", "International expansion from Phase 6; linear interpolation"),
    ("cac_af", "CAC per new customer — Africa", "GBP", 60, 40, 30, "Assumption", "Installer referrals, WhatsApp/community marketing, demos"),
    ("cac_int", "CAC per new customer — International", "GBP", 220, 150, 110, "Assumption", "Paid search/content; self-serve"),
    ("hdr", "PRICING / REVENUE"),
    ("arpa_af_usd", "Africa ARPA (subscription, USD/month)", "USD/mo", 7, 10, 13, "Assumption", "Blended mix of Starter/Business/Pro/Multi-site; see Regional_Pricing_Model"),
    ("arpa_int_gbp", "International ARPA (subscription, GBP/month)", "GBP/mo", 16, 22, 30, "Assumption", ""),
    ("ngn_depr", "Annual NGN depreciation vs USD (applies to Africa revenue)", "%/yr", 0.20, 0.12, 0.05, "Assumption", "Africa prices billed in local currency; see FX history"),
    ("af_uplift", "Annual local-currency price increase (Africa)", "%/yr", 0.08, 0.10, 0.12, "Assumption", "Partially offsets depreciation"),
    ("int_uplift", "Annual price increase (International)", "%/yr", 0.00, 0.03, 0.05, "Assumption", ""),
    ("other_rev", "Other recurring revenue per customer (SMS margin, add-ons)", "GBP/mo", 0.20, 0.50, 1.00, "Assumption", ""),
    ("svc_margin", "Professional-services gross margin per new customer", "GBP", 10, 25, 40, "Assumption", "Setup/migration; most installs done by partners"),
    ("hw_attach", "Appliance attach rate (share of new customers)", "%", 0.03, 0.08, 0.15, "Assumption", "Model 3 — managed appliances"),
    ("hw_margin", "Gross margin per appliance sold", "GBP", 20, 35, 50, "Assumption", "Net of shipping, warranty reserve"),
    ("hdr", "VARIABLE COSTS"),
    ("pay_fee", "Payment processing on subscription revenue", "%", 0.05, 0.035, 0.03, "Reasonable estimate", "Paystack/Flutterwave local ~1.5%+fixed; MoR 5%+; blend"),
    ("host_pc", "Cloud hosting per customer", "GBP/mo", 0.90, 0.60, 0.40, "Reasonable estimate", "See Infrastructure_Cost_Model"),
    ("support_pc", "Support cost per customer (tooling, SMS/WhatsApp, 3rd-line)", "GBP/mo", 0.80, 0.50, 0.30, "Assumption", "Excludes salaried support staff (fixed)"),
    ("channel_share", "Share of customers acquired through resellers/installers", "%", 0.60, 0.50, 0.40, "Assumption", ""),
    ("channel_comm", "Reseller commission on subscription revenue (recurring)", "%", 0.25, 0.20, 0.20, "Assumption", ""),
    ("hdr", "FIXED OPERATING COSTS (from launch)"),
    ("team_dev", "Engineering team cost (monthly, from launch)", "GBP/mo", 6000, 6000, 6000, "Assumption", "Lead + Nigeria developer"),
    ("dev_step", "Additional developer per N customers", "cust", 600, 800, 1000, "Assumption", ""),
    ("dev_step_cost", "Cost of each additional developer", "GBP/mo", 1500, 1500, 1500, "Assumption", "Nigeria/remote mid-senior"),
    ("sup_n", "Customers per support FTE", "cust", 250, 350, 500, "Assumption", "Mobile/WhatsApp-first support"),
    ("sup_cost", "Support FTE cost (Nigeria-based)", "GBP/mo", 650, 600, 550, "Assumption", ""),
    ("infra_base", "Base infrastructure (HA pair, backups, monitoring, staging)", "GBP/mo", 350, 250, 200, "Reasonable estimate", "See Infrastructure_Cost_Model"),
    ("tools", "SaaS tools (CI, error tracking, helpdesk, email)", "GBP/mo", 250, 200, 150, "Assumption", ""),
    ("insurance", "Professional indemnity + cyber insurance", "GBP/mo", 150, 120, 100, "Assumption", "Quote required"),
    ("accounting", "Accounting, payroll, company admin", "GBP/mo", 200, 150, 150, "Assumption", ""),
    ("compliance", "Compliance (NDPC registration/audit, DPO, ICO fee, legal retainer)", "GBP/mo", 300, 200, 150, "Assumption", ""),
    ("mkt_base", "Base marketing (content, events, partner enablement)", "GBP/mo", 600, 800, 1200, "Assumption", "In addition to CAC"),
    ("sec_maint", "Security maintenance (annual pen test amortised, scanning)", "GBP/mo", 500, 400, 350, "Assumption", ""),
    ("hdr", "TAX (indicative)"),
    ("tax", "UK corporation tax on positive annual profit (simplified)", "%", 0.25, 0.25, 0.25, "Verified fact", "Main rate 25% (gov.uk); small-profits rate ignored — conservative"),
]

ROW = {}


def build_assumptions(wb):
    ws = wb.create_sheet("Assumptions")
    ws["A1"] = "Assumptions (yellow = editable input). Active column follows Controls!C4."
    ws["A1"].font = BOLD
    hdr(ws, 3, ["Key", "Assumption", "Unit", "Conservative", "Realistic", "Optimistic", "ACTIVE", "Classification", "Source / note"])
    r = 4
    for a in A:
        if a[0] == "hdr":
            ws.cell(row=r, column=2, value=a[1]).font = BOLD
            r += 1
            continue
        key, label, unit, c, re_, o, cls, note = a
        ws.cell(row=r, column=1, value=key)
        ws.cell(row=r, column=2, value=label)
        ws.cell(row=r, column=3, value=unit)
        for j, v in enumerate((c, re_, o)):
            cell = ws.cell(row=r, column=4 + j, value=v)
            cell.fill, cell.font = INP, BLUE
            if unit.startswith("%") or unit == "%":
                cell.number_format = PCT
        act = ws.cell(row=r, column=7, value=f"=CHOOSE(Controls!$C$5,D{r},E{r},F{r})")
        act.fill, act.font = CALC, BOLD
        if unit.startswith("%"):
            act.number_format = PCT
        ws.cell(row=r, column=8, value=cls)
        ws.cell(row=r, column=9, value=note)
        ROW[key] = r
        r += 1
    widths(ws, [14, 62, 10, 13, 13, 13, 13, 20, 70])
    ws.freeze_panes = "C4"
    return ws


def V(key):
    return f"Assumptions!$G${ROW[key]}"


def build_controls(wb):
    ws = wb.create_sheet("Controls", 0)
    ws["A1"] = "HT Hotspot Manager — Five-Year Financial Forecast"
    ws["A1"].font = Font(bold=True, size=14)
    ws["B3"] = "Scenario"
    ws["C3"] = "Realistic"
    ws["C3"].fill, ws["C3"].font = INP, Font(bold=True, color="0000CC")
    dv = DataValidation(type="list", formula1='"Conservative,Realistic,Optimistic"', allow_blank=False)
    ws.add_data_validation(dv)
    dv.add("C3")
    ws["D3"] = "← choose Conservative / Realistic / Optimistic"
    ws["B5"] = "Scenario index"
    ws["C5"] = '=MATCH(C3,{"Conservative","Realistic","Optimistic"},0)'
    ws["B4"] = "(index used by Assumptions!G)"
    ws["B7"] = "Model currency: GBP. Africa subscriptions are priced in USD-equivalent local currency and eroded by NGN depreciation net of local price increases."
    ws["B8"] = "This is a scenario model, not a validated forecast. All growth, price and cost inputs are assumptions pending market validation (Phase 0/3)."
    widths(ws, [3, 34, 18, 60])
    return ws


def build_monthly(wb):
    ws = wb.create_sheet("Monthly")
    cols = ["Month", "Year", "New customers", "Churned", "Paying customers (end)", "Africa share of new",
            "Africa customers", "Intl customers", "Africa ARPA (GBP)", "Intl ARPA (GBP)",
            "Subscription revenue", "Other recurring revenue", "Services + appliance margin", "TOTAL REVENUE",
            "Payment fees", "Hosting (variable)", "Support (variable)", "Reseller commission", "GROSS PROFIT",
            "CAC spend", "Engineering", "Support staff", "Other fixed", "OPERATING PROFIT", "Cumulative cash",
            "MRR (subscription)"]
    hdr(ws, 1, cols)
    for m in range(1, 61):
        r = m + 1
        p = r - 1
        f = {}
        f["A"] = m
        f["B"] = f"=ROUNDUP(A{r}/12,0)"
        f["C"] = f"=CHOOSE(B{r},{V('new_y1')},{V('new_y2')},{V('new_y3')},{V('new_y4')},{V('new_y5')})"
        f["D"] = "=0" if m == 1 else f"=E{p}*{V('churn')}"
        f["E"] = f"=C{r}-D{r}" if m == 1 else f"=E{p}-D{r}+C{r}"
        f["F"] = f"={V('africa_y1')}+({V('africa_y5')}-{V('africa_y1')})*(B{r}-1)/4"
        f["G"] = f"=C{r}*F{r}" if m == 1 else f"=G{p}*(1-{V('churn')})+C{r}*F{r}"
        f["H"] = f"=E{r}-G{r}"
        f["I"] = f"={V('arpa_af_usd')}/{V('fx_usd_gbp')}*((1+{V('af_uplift')})*(1-{V('ngn_depr')}))^(B{r}-1)"
        f["J"] = f"={V('arpa_int_gbp')}*(1+{V('int_uplift')})^(B{r}-1)"
        f["K"] = f"=G{r}*I{r}+H{r}*J{r}"
        f["L"] = f"=E{r}*{V('other_rev')}"
        f["M"] = f"=C{r}*({V('svc_margin')}+{V('hw_attach')}*{V('hw_margin')})"
        f["N"] = f"=K{r}+L{r}+M{r}"
        f["O"] = f"=K{r}*{V('pay_fee')}"
        f["P"] = f"=E{r}*{V('host_pc')}"
        f["Q"] = f"=E{r}*{V('support_pc')}"
        f["R"] = f"=K{r}*{V('channel_share')}*{V('channel_comm')}"
        f["S"] = f"=N{r}-O{r}-P{r}-Q{r}-R{r}"
        f["T"] = f"=C{r}*F{r}*{V('cac_af')}+C{r}*(1-F{r})*{V('cac_int')}"
        f["U"] = f"={V('team_dev')}+INT(E{r}/{V('dev_step')})*{V('dev_step_cost')}"
        f["V"] = f"=MAX(1,ROUNDUP(E{r}/{V('sup_n')},0))*{V('sup_cost')}"
        f["W"] = (f"={V('infra_base')}+{V('tools')}+{V('insurance')}+{V('accounting')}+{V('compliance')}"
                  f"+{V('mkt_base')}+{V('sec_maint')}")
        f["X"] = f"=S{r}-T{r}-U{r}-V{r}-W{r}"
        f["Y"] = f"=Year0!$C$20+X{r}" if m == 1 else f"=Y{p}+X{r}"
        f["Z"] = f"=K{r}"
        for col, val in f.items():
            c = ws[f"{col}{r}"]
            c.value = val
            if col in "IJ":
                c.number_format = GBP2
            elif col == "F":
                c.number_format = PCT
            elif col in "CDEGH":
                c.number_format = "#,##0.0"
            elif col not in "AB":
                c.number_format = GBP
    widths(ws, [7, 6] + [14] * 24)
    ws.freeze_panes = "C2"
    return ws


def build_year0(wb):
    ws = wb.create_sheet("Year0")
    ws["A1"] = "Year 0 — Development & launch investment (pre-revenue)"
    ws["A1"].font = BOLD
    hdr(ws, 3, ["Item", "Basis", "Cost (GBP)"])
    items = [
        ("Lead engineer (opportunity cost)", f"={V('dev_lead')}*{V('dev_months')}"),
        ("Network/RADIUS engineer", f"={V('net_eng')}*{V('net_months')}"),
        ("Nigeria-based developer", f"={V('jr_dev')}*{V('jr_months')}"),
        ("Security review / pen test", f"={V('pentest')}"),
        ("Legal (licensing, ToS, DPA, trademark, NCC/NDPA opinion)", f"={V('legal_y0')}"),
        ("Hardware test lab", f"={V('lab')}"),
        ("Brand, landing page, docs", f"={V('brand')}"),
        ("Nigeria pilot programme", f"={V('pilot')}"),
        ("Build-period infra & tools", f"=({V('infra_base')}*0.5+{V('tools')})*{V('dev_months')}"),
        ("Build-period insurance/accounting/compliance", f"=({V('insurance')}+{V('accounting')}+{V('compliance')})*{V('dev_months')}"),
    ]
    r = 4
    for name, frm in items:
        ws.cell(row=r, column=1, value=name)
        ws.cell(row=r, column=2, value="formula from Assumptions")
        ws.cell(row=r, column=3, value=frm).number_format = GBP
        r += 1
    ws.cell(row=15, column=1, value="Subtotal").font = BOLD
    ws["C15"] = "=SUM(C4:C13)"
    ws.cell(row=16, column=1, value="Contingency")
    ws["C16"] = f"=C15*{V('contingency')}"
    ws.cell(row=17, column=1, value="TOTAL YEAR-0 INVESTMENT").font = BOLD
    ws["C17"] = "=C15+C16"
    ws.cell(row=18, column=1, value="  of which cash (excl. lead engineer opportunity cost)")
    ws["C18"] = "=C17-C4*(1+" + V('contingency') + ")"
    ws.cell(row=19, column=1, value="Starting capital")
    ws["C19"] = f"={V('start_cash')}"
    ws.cell(row=20, column=1, value="Cash at commercial launch (capital − total Year-0 incl. opportunity cost)").font = BOLD
    ws["C20"] = "=C19-C17"
    for rr in range(15, 21):
        ws[f"C{rr}"].number_format = GBP
    widths(ws, [62, 26, 16])
    return ws


def build_annual(wb):
    ws = wb.create_sheet("Annual_Summary")
    ws["A1"] = "Five-year summary (Year 1 = first 12 months after commercial launch)"
    ws["A1"].font = BOLD
    hdr(ws, 3, ["Metric", "Year 1", "Year 2", "Year 3", "Year 4", "Year 5", "5-yr total"])
    sums = [
        ("Total revenue", "N"), ("Subscription revenue", "K"), ("Gross profit", "S"),
        ("CAC spend", "T"), ("Engineering", "U"), ("Support staff", "V"), ("Other fixed", "W"),
        ("Operating profit (EBITDA proxy)", "X"), ("New customers", "C"), ("Churned customers", "D"),
    ]
    r = 4
    for name, col in sums:
        ws.cell(row=r, column=1, value=name)
        for y in range(1, 6):
            c = ws.cell(row=r, column=1 + y, value=f"=SUMIFS(Monthly!${col}$2:${col}$61,Monthly!$B$2:$B$61,{y})")
            c.number_format = "#,##0.0" if col in "CD" else GBP
        ws.cell(row=r, column=7, value=f"=SUM(B{r}:F{r})").number_format = "#,##0" if col in "CD" else GBP
        r += 1
    # r == 14
    ends = [("Paying customers (end of year)", "E", "#,##0"), ("MRR end of year", "Z", GBP),
            ("Africa customers (end)", "G", "#,##0"), ("International customers (end)", "H", "#,##0")]
    for name, col, fmt in ends:
        ws.cell(row=r, column=1, value=name)
        for y in range(1, 6):
            ws.cell(row=r, column=1 + y, value=f"=Monthly!{col}{12 * y + 1}").number_format = fmt
        r += 1
    # r == 18
    calc = [
        ("ARR end of year", lambda c: f"={c}15*12", GBP),
        ("ARPA (subscription, avg monthly)", lambda c: f"=IFERROR({c}5/SUMIFS(Monthly!$E$2:$E$61,Monthly!$B$2:$B$61,{ord(c)-65}),0)", GBP2),
        ("Gross margin %", lambda c: f"=IFERROR({c}6/{c}4,0)", PCT),
        ("Operating margin %", lambda c: f"=IFERROR({c}11/{c}4,0)", PCT),
        ("Corporation tax (simplified, on positive profit)", lambda c: f"=MAX(0,{c}11)*{V('tax')}", GBP),
        ("Net profit (after tax, before Year-0 write-off)", lambda c: f"={c}11-{c}22", GBP),
        ("Blended CAC", lambda c: f"=IFERROR({c}7/{c}12,0)", GBP2),
        ("Customer lifetime (months) = 1/churn", lambda c: f"=1/{V('churn')}", "0.0"),
        ("LTV (ARPA × GM% × lifetime)", lambda c: f"={c}19*{c}20*{c}25", GBP),
        ("LTV : CAC", lambda c: f"=IFERROR({c}26/{c}24,0)", "0.0x"),
        ("CAC payback (months)", lambda c: f"=IFERROR({c}24/({c}19*{c}20),0)", "0.0"),
        ("Infrastructure cost per customer per month", lambda c: f"=IFERROR((SUMIFS(Monthly!$P$2:$P$61,Monthly!$B$2:$B$61,{ord(c)-65})+12*{V('infra_base')})/SUMIFS(Monthly!$E$2:$E$61,Monthly!$B$2:$B$61,{ord(c)-65}),0)", GBP2),
        ("Support cost per customer per month", lambda c: f"=IFERROR((SUMIFS(Monthly!$Q$2:$Q$61,Monthly!$B$2:$B$61,{ord(c)-65})+{c}10)/SUMIFS(Monthly!$E$2:$E$61,Monthly!$B$2:$B$61,{ord(c)-65}),0)", GBP2),
        ("Contribution margin per customer per month", lambda c: f"=IFERROR(({c}6-{c}7)/SUMIFS(Monthly!$E$2:$E$61,Monthly!$B$2:$B$61,{ord(c)-65}),0)", GBP2),
        ("Cash at end of year", lambda c: f"=Monthly!Y{12 * (ord(c) - 65) + 1}", GBP),
    ]
    for name, fn, fmt in calc:
        ws.cell(row=r, column=1, value=name)
        for y in range(1, 6):
            col = L(1 + y)
            ws.cell(row=r, column=1 + y, value=fn(col)).number_format = fmt
        r += 1
    ws["G22"] = "=SUM(B22:F22)"
    ws["G23"] = "=SUM(B23:F23)"
    for c in ("G22", "G23"):
        ws[c].number_format = GBP
    # headline metrics
    r += 1
    ws.cell(row=r, column=1, value="HEADLINE RESULTS").font = BOLD
    r += 1
    head = [
        ("Year-0 investment (incl. opportunity cost)", "=Year0!C17", GBP),
        ("First month with positive operating profit (months after launch)", '=IFERROR(MATCH(1,Monthly!AB2:AB61,0),"Not within 5 years")', "0"),
        ("First month cumulative cash recovers to starting capital", '=IFERROR(MATCH(1,Monthly!AC2:AC61,0),"Not within 5 years")', "0"),
        ("Lowest cash balance (funding need if negative)", "=MIN(Year0!C20,MIN(Monthly!Y2:Y61))", GBP),
        ("Additional funding required", "=MAX(0,-B{lo})", GBP),
        ("5-year cumulative operating profit", "=G11", GBP),
        ("5-year ROI on Year-0 investment (cum. op. profit − inv.) / inv.", "=(G11-Year0!C17)/Year0!C17", PCT),
        ("Steady-state break-even customers (Year-5 economics)", "=Break_Even!C14", "#,##0"),
    ]
    start = r
    for name, frm, fmt in head:
        ws.cell(row=r, column=1, value=name)
        ws.cell(row=r, column=2, value=frm.replace("{lo}", str(start + 3))).number_format = fmt
        ws.cell(row=r, column=2).font = BOLD
        r += 1
    widths(ws, [62, 15, 15, 15, 15, 15, 16])
    ws.freeze_panes = "B4"

    # helper flags on Monthly
    m = wb["Monthly"]
    m["AB1"], m["AC1"] = "Profitable flag", "Cash recovered flag"
    for rr in range(2, 62):
        m[f"AB{rr}"] = f"=IF(X{rr}>0,1,0)"
        m[f"AC{rr}"] = f"=IF(Y{rr}>={V('start_cash')},1,0)"

    ch = LineChart()
    ch.title = "Monthly revenue vs operating profit"
    ch.y_axis.title = "GBP"
    ch.x_axis.title = "Month after launch"
    data = Reference(m, min_col=14, min_row=1, max_row=61)
    ch.add_data(data, titles_from_data=True)
    ch.add_data(Reference(m, min_col=24, min_row=1, max_row=61), titles_from_data=True)
    ch.add_data(Reference(m, min_col=25, min_row=1, max_row=61), titles_from_data=True)
    ch.height, ch.width = 9, 22
    ws.add_chart(ch, f"I3")
    return ws


def build_breakeven(wb, standalone=False):
    ws = wb.create_sheet("Break_Even")
    ws["A1"] = "Steady-state break-even (monthly economics at a given customer count)"
    ws["A1"].font = BOLD
    src = (lambda k: V(k)) if not standalone else (lambda k: f"Inputs!$C${BE_ROW[k]}")
    rows = [
        ("Blended ARPA, subscription (GBP/mo) — Year-5 mix", f"={src('africa_y5')}*{src('arpa_af_usd')}/{src('fx_usd_gbp')}+(1-{src('africa_y5')})*{src('arpa_int_gbp')}", GBP2),
        ("Other recurring revenue per customer", f"={src('other_rev')}", GBP2),
        ("Variable cost: payment fees", f"=C4*{src('pay_fee')}", GBP2),
        ("Variable cost: hosting", f"={src('host_pc')}", GBP2),
        ("Variable cost: support (non-staff)", f"={src('support_pc')}", GBP2),
        ("Variable cost: reseller commission", f"=C4*{src('channel_share')}*{src('channel_comm')}", GBP2),
        ("Variable cost: support staff (per customer)", f"={src('sup_cost')}/{src('sup_n')}", GBP2),
        ("Contribution per customer per month", "=C4+C5-SUM(C6:C10)", GBP2),
        ("Fixed monthly costs (eng. base + other fixed)", f"={src('team_dev')}+{src('infra_base')}+{src('tools')}+{src('insurance')}+{src('accounting')}+{src('compliance')}+{src('mkt_base')}+{src('sec_maint')}", GBP),
        ("Engineering step cost per customer", f"={src('dev_step_cost')}/{src('dev_step')}", GBP2),
        ("Break-even customers (excl. CAC)", "=IF(C11-C13<=0,\"never — contribution ≤ step cost\",ROUNDUP(C12/(C11-C13),0))", "#,##0"),
        ("Break-even customers (incl. replacement CAC for churn)", f"=IF(C11-C13-{src('churn')}*({src('africa_y5')}*{src('cac_af')}+(1-{src('africa_y5')})*{src('cac_int')})<=0,\"never\",ROUNDUP(C12/(C11-C13-{src('churn')}*({src('africa_y5')}*{src('cac_af')}+(1-{src('africa_y5')})*{src('cac_int')})),0))", "#,##0"),
    ]
    hdr(ws, 3, ["", "Line", "Value"])
    for i, (n, f, fmt) in enumerate(rows, 4):
        ws.cell(row=i, column=2, value=n)
        c = ws.cell(row=i, column=3, value=f)
        c.number_format = fmt
    ws["C14"].font = BOLD
    ws["C15"].font = BOLD
    ws["B14"].font = BOLD
    # profit at customer counts
    hdr(ws, 18, ["", "Paying customers", "Monthly revenue", "Contribution", "Fixed + eng. steps", "Monthly op. profit (excl. CAC)", "Annual op. profit", "Margin %", "Support FTE", "Developers"])
    counts = [50, 100, 250, 500, 1000, 2500, 5000, 10000, 25000]
    for i, n in enumerate(counts, 19):
        ws.cell(row=i, column=2, value=n).number_format = "#,##0"
        ws.cell(row=i, column=3, value=f"=B{i}*($C$4+$C$5)").number_format = GBP
        ws.cell(row=i, column=4, value=f"=B{i}*$C$11").number_format = GBP
        ws.cell(row=i, column=5, value=f"=$C$12+INT(B{i}/{src('dev_step')})*{src('dev_step_cost')}").number_format = GBP
        ws.cell(row=i, column=6, value=f"=D{i}-E{i}").number_format = GBP
        ws.cell(row=i, column=7, value=f"=F{i}*12").number_format = GBP
        ws.cell(row=i, column=8, value=f"=IFERROR(F{i}/C{i},0)").number_format = PCT
        ws.cell(row=i, column=9, value=f"=MAX(1,ROUNDUP(B{i}/{src('sup_n')},0))")
        ws.cell(row=i, column=10, value=f"=2+INT(B{i}/{src('dev_step')})")
    ws.conditional_formatting.add("F19:G27", CellIsRule(operator="lessThan", formula=["0"], font=Font(color="C00000")))
    ws["B29"] = ("Customers = billed accounts. A customer may run several sites; each site has many end users. "
                 "Example ratios (assumption): 1.6 sites per customer, 150 monthly active hotspot users per site.")
    hdr(ws, 31, ["", "Paying customers", "Managed sites (×1.6)", "Monthly active hotspot users (×150/site)"])
    for i, n in enumerate(counts, 32):
        ws.cell(row=i, column=2, value=n)
        ws.cell(row=i, column=3, value=f"=ROUND(B{i}*1.6,0)").number_format = "#,##0"
        ws.cell(row=i, column=4, value=f"=C{i}*150").number_format = "#,##0"
    # ARPA x fixed sensitivity grid
    ws["B43"] = "Break-even customers by blended ARPA (rows, GBP) and fixed monthly cost (columns, GBP)"
    ws["B43"].font = BOLD
    arpas = [4, 6, 8, 10, 12, 15, 20]
    fixeds = [6000, 9000, 12000, 15000, 20000]
    for j, fx in enumerate(fixeds):
        c = ws.cell(row=44, column=3 + j, value=fx)
        c.fill, c.font, c.number_format = INP, BLUE, GBP
    varcost = f"({src('host_pc')}+{src('support_pc')}+{src('sup_cost')}/{src('sup_n')}+{src('dev_step_cost')}/{src('dev_step')})"
    for i, a in enumerate(arpas, 45):
        c = ws.cell(row=i, column=2, value=a)
        c.fill, c.font, c.number_format = INP, BLUE, GBP
        for j in range(len(fixeds)):
            col = L(3 + j)
            ws.cell(row=i, column=3 + j,
                    value=f"=IFERROR(IF($B{i}*(1-{src('pay_fee')}-{src('channel_share')}*{src('channel_comm')})-{varcost}<=0,\"never\",ROUNDUP({col}$44/($B{i}*(1-{src('pay_fee')}-{src('channel_share')}*{src('channel_comm')})-{varcost}),0)),\"never\")").number_format = "#,##0"
    widths(ws, [3, 58, 16, 16, 16, 18, 16, 10, 11, 11])
    bc = BarChart()
    bc.title = "Annual operating profit (excl. CAC) by customer count"
    bc.add_data(Reference(ws, min_col=7, min_row=18, max_row=27), titles_from_data=True)
    bc.set_categories(Reference(ws, min_col=2, min_row=19, max_row=27))
    bc.height, bc.width = 8, 18
    ws.add_chart(bc, "L3")
    return ws


def build_sensitivity(wb):
    ws = wb.create_sheet("Sensitivity")
    ws["A1"] = "Sensitivity — steady-state monthly operating profit at N customers (excl. CAC), one variable changed at a time"
    ws["A1"].font = BOLD
    ws["B3"] = "Customer count N"
    ws["C3"] = 1000
    ws["C3"].fill, ws["C3"].font = INP, BLUE
    ws["B4"] = "Base blended ARPA (GBP)"
    ws["C4"] = "=Break_Even!C4"
    ws["B5"] = "Base monthly profit at N"
    hdr(ws, 7, ["", "Driver", "Change", "Monthly op. profit", "Δ vs base", "Annual op. profit"])

    def profit(arpa="Break_Even!$C$4", host=V('host_pc'), sup=V('support_pc'), fee=V('pay_fee'),
               supn=V('sup_n'), fixedmult="1", n="$C$3", other=V('other_rev')):
        contrib = (f"(({arpa})*(1-({fee})-{V('channel_share')}*{V('channel_comm')})+{other}-({host})-({sup})"
                   f"-{V('sup_cost')}/({supn}))")
        fixed = f"(Break_Even!$C$12*{fixedmult}+INT({n}/{V('dev_step')})*{V('dev_step_cost')})"
        return f"={n}*{contrib}-{fixed}"

    ws["C5"] = profit()
    ws["C5"].number_format = GBP
    cases = [
        ("Base case", "—", profit()),
        ("Currency depreciation: Africa ARPA −30% (GBP terms)", "−30% Africa", profit(arpa=f"Break_Even!$C$4-{V('africa_y5')}*{V('arpa_af_usd')}/{V('fx_usd_gbp')}*0.3")),
        ("Currency depreciation: Africa ARPA −50%", "−50% Africa", profit(arpa=f"Break_Even!$C$4-{V('africa_y5')}*{V('arpa_af_usd')}/{V('fx_usd_gbp')}*0.5")),
        ("Inflation: fixed costs +20%", "+20%", profit(fixedmult="1.2")),
        ("Hosting price increase ×2", "×2", profit(host=f"{V('host_pc')}*2")),
        ("Payment gateway fees +2 pts", "+2pp", profit(fee=f"{V('pay_fee')}+0.02")),
        ("Support demand +50% (fewer customers per FTE, ×1.5 variable)", "+50%", profit(sup=f"{V('support_pc')}*1.5", supn=f"{V('sup_n')}/1.5")),
        ("Subscription price reduction −20%", "−20%", profit(arpa="Break_Even!$C$4*0.8")),
        ("Subscription price reduction −40%", "−40%", profit(arpa="Break_Even!$C$4*0.6")),
        ("Lower adoption: N × 0.5", "×0.5", profit(n="$C$3*0.5")),
        ("Lower adoption: N × 0.25", "×0.25", profit(n="$C$3*0.25")),
        ("Free-edition adoption without conversion: +2,000 free sites at £0.05 hosting each", "+2,000 free", profit() + f"-2000*0.05"),
    ]
    for i, (name, chg, f) in enumerate(cases, 8):
        ws.cell(row=i, column=2, value=name)
        ws.cell(row=i, column=3, value=chg)
        ws.cell(row=i, column=4, value=f).number_format = GBP
        ws.cell(row=i, column=5, value=f"=D{i}-$D$8").number_format = GBP
        ws.cell(row=i, column=6, value=f"=D{i}*12").number_format = GBP
    ws.conditional_formatting.add("D8:F19", CellIsRule(operator="lessThan", formula=["0"], font=Font(color="C00000")))
    ws["B21"] = "Churn sensitivity (5-year model) — change Assumptions!churn and observe Annual_Summary. Lifetime/LTV at alternative churn:"
    hdr(ws, 22, ["", "Monthly churn", "Lifetime (months)", "LTV at Year-5 ARPA & GM"])
    for i, ch in enumerate([0.015, 0.02, 0.03, 0.045, 0.06, 0.08], 23):
        ws.cell(row=i, column=2, value=ch).number_format = PCT
        ws.cell(row=i, column=3, value=f"=1/B{i}").number_format = "0.0"
        ws.cell(row=i, column=4, value=f"=Annual_Summary!$F$19*Annual_Summary!$F$20*C{i}").number_format = GBP
    widths(ws, [3, 78, 14, 18, 16, 18])
    return ws


# ---------------- standalone Break-Even workbook ----------------
BE_ROW = {}
BE_KEYS = ["fx_usd_gbp", "africa_y5", "arpa_af_usd", "arpa_int_gbp", "other_rev", "pay_fee", "host_pc", "support_pc",
           "channel_share", "channel_comm", "sup_cost", "sup_n", "team_dev", "infra_base", "tools", "insurance",
           "accounting", "compliance", "mkt_base", "sec_maint", "dev_step", "dev_step_cost", "churn", "cac_af", "cac_int"]


def build_be_workbook(path):
    wb = Workbook()
    wb.remove(wb.active)
    ws = wb.create_sheet("Inputs")
    ws["A1"] = "Break-even inputs (Realistic scenario defaults; edit yellow cells)"
    ws["A1"].font = BOLD
    hdr(ws, 2, ["Key", "Input", "Value", "Unit"])
    lookup = {a[0]: a for a in A if a[0] != "hdr"}
    for i, k in enumerate(BE_KEYS, 3):
        a = lookup[k]
        ws.cell(row=i, column=1, value=k)
        ws.cell(row=i, column=2, value=a[1])
        c = ws.cell(row=i, column=3, value=a[4])
        c.fill, c.font = INP, BLUE
        if a[2].startswith("%"):
            c.number_format = PCT
        ws.cell(row=i, column=4, value=a[2])
        BE_ROW[k] = i
    widths(ws, [14, 62, 14, 10])
    build_breakeven(wb, standalone=True)
    note_sheet(wb, "README", [
        "Standalone break-even calculator for HT Hotspot Manager. Edit Inputs (yellow). Break_Even recalculates automatically.",
        "Distinguishes customers (billed accounts), managed sites and active hotspot users (rows 31+).",
        "The full 60-month model with scenarios is in Five_Year_Financial_Forecast.xlsx.",
        "All values are assumptions pending market validation — not a forecast of actual results.",
    ])
    wb.save(path)


def build_forecast(path):
    wb = Workbook()
    wb.remove(wb.active)
    build_controls(wb)
    build_assumptions(wb)
    build_year0(wb)
    build_monthly(wb)
    build_breakeven(wb)
    build_annual(wb)
    build_sensitivity(wb)
    note_sheet(wb, "README", [
        "HT Hotspot Manager — Five-Year Financial Forecast (HTREASURE LTD). Generated 2026-11-26.",
        "HOW TO USE: choose a scenario on Controls!C3. Edit yellow cells on Assumptions. Every other cell is a formula.",
        "Sheets: Controls · Assumptions (3 scenarios + ACTIVE column) · Year0 (pre-revenue investment) · Monthly (60 months) · "
        "Annual_Summary (P&L, KPIs, headline results, chart) · Break_Even (steady state, customer-count table 50–25,000, ARPA×fixed grid) · "
        "Sensitivity (currency, inflation, hosting, fees, support, price, adoption, free-tier, churn).",
        "DEFINITIONS: Customer = billed account (venue/WISP/MSP). Site = location with one or more gateways. Active hotspot user = end user authenticating in a month.",
        "EXCLUSIONS: financing costs, VAT, Nigerian/other withholding taxes, depreciation of lab hardware, founder salary beyond opportunity cost.",
        "STATUS: assumptions are hypotheses (see classification column). They must be replaced with pilot data before an investment decision.",
    ])
    wb.save(path)


if __name__ == "__main__":
    import os
    os.makedirs(OUT, exist_ok=True)
    build_forecast(os.path.join(OUT, "Five_Year_Financial_Forecast.xlsx"))
    ROW.clear()
    build_be_workbook(os.path.join(OUT, "Break_Even_Analysis.xlsx"))
    print("ok")
