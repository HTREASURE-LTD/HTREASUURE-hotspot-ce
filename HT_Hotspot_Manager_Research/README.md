# HT Hotspot Manager — Feasibility Study (HTREASURE LTD)

**Date:** 2026-11-26 · **Status:** Complete. For HTREASURE approval. **No production development has started.**

**Decision proposed: CONDITIONAL GO.** Build a new HTREASURE platform with GRASE migration compatibility. Launch in Nigeria with MikroTik through installers. Run a stage-gated budget of about £25k for validation and PoC first. Start with `00_Executive_Summary/Executive_Feasibility_Report.pdf`.

## Contents

| Folder | Deliverables |
|---|---|
| `00_Executive_Summary` | Executive_Feasibility_Report.pdf (+ .md source) |
| `01_GRASE_Technical_Audit` | GRASE_Technical_Audit.md |
| `02_Licensing_and_IP` | Open_Source_Licensing_Assessment.md |
| `03_Africa_Market_Research` | Africa_Market_Research.pdf, Nigeria_Market_Research.pdf (+ .md) |
| `04_Global_Market_Research` | Global_Market_Research.pdf (+ .md) |
| `05_Competitor_Analysis` | Competitor_Analysis.xlsx |
| `06_Architecture` | Proposed_System_Architecture.pdf (+ .md), Database_Architecture.md, RADIUS_Integration_Architecture.md, `diagrams/` (.mmd editable Mermaid + .svg) |
| `07_Hardware_Compatibility` | Hardware_Compatibility_Matrix.xlsx |
| `08_Commercial_Strategy` | Commercialisation_Strategy.pdf (+ .md), Regional_Pricing_Model.xlsx |
| `09_Financial_Models` | Five_Year_Financial_Forecast.xlsx (scenario selector on Controls!C3), Break_Even_Analysis.xlsx, Infrastructure_Cost_Model.xlsx |
| `10_Security_and_Compliance` | Security_and_Compliance_Report.pdf (+ .md) |
| `11_MVP_Specification` | MVP_Product_Requirements.md |
| `12_Development_Roadmap` | Development_Roadmap.xlsx (phases, Gantt, MoSCoW backlog) |
| `13_Risk_Register` | Risk_Register.xlsx |
| `14_Market_Validation` | Customer_Validation_Plan.md |
| `15_Research_Evidence` | Research_Evidence_Register.xlsx (228 rows) + workstream evidence files (*.md, *.json) |
| `16_Final_Recommendation` | Final_Investment_Recommendation.pdf (+ .md), Fork_vs_Fresh_Development_Analysis.xlsx |
| `_build` | Scripts that regenerate the workbooks, diagrams and PDFs |

## Workbook conventions

- Yellow cells are editable inputs (blue text). Every other number is a formula.
- Workbooks were recalculated in LibreOffice and contain no formula errors.
- `Five_Year_Financial_Forecast.xlsx` has three scenarios (Conservative / Realistic / Optimistic), a 60-month model, annual KPIs, break-even (50–25,000 customers) and sensitivity analysis.

## Research progress tracker

| Stage | Status | Notes |
|---|---|---|
| GRASE repository audit | ✅ Complete | Static review of cloned repos. GRASE mailing list and website not reachable from the research environment. |
| Licensing audit | ✅ Complete | ⚖ items listed for counsel |
| Competitor research | ✅ Complete | 28 products. Prices from search extracts; re-verify live. |
| Nigeria / Africa / global research | ✅ Complete (desk) | Many primary sites unreachable; secondary sources flagged |
| Hardware capability research | ✅ Complete (desk) | All capabilities need lab confirmation in Phase 1 |
| Architecture | ✅ Proposed | ADRs pending approval |
| Financial modelling | ✅ Complete | Assumption-driven; replace with pilot data |
| Customer interviews | ⏳ Not started | Plan in `14_Market_Validation`; required for Gate G1 |
| Legal opinions | ⏳ Not started | UK and Nigeria |
| Trademark clearance | ⏳ Not started | |

## Evidence limitations

The research environment's network policy blocked direct access to most third-party sites (including cbn.gov.ng, ncc.gov.ng, paystack.com, mikrotik.com and grasehotspot.org). Web-derived facts were therefore taken from search-engine extracts of the cited pages, and each is classified in the evidence register. Re-verify any figure from its primary source before relying on it externally.

## What this study did NOT do

It did not:

- create or modify any GitHub repository;
- register domains;
- purchase services or hardware;
- publish announcements;
- copy GRASE code into any new codebase;
- run GRASE code.
