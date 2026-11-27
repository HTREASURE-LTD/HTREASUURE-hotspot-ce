# Build scripts

Regenerate the deliverables (Python 3 + openpyxl, pandoc, Node + Playwright/Chromium, LibreOffice for recalculation checks):

```bash
cd HT_Hotspot_Manager_Research
python3 _build/gen_fin.py 09_Financial_Models 1.306 1394.01 "NFEM 23-Nov-2026"   # USD/GBP, NGN/USD, FX note
python3 _build/gen_other.py . 15_Research_Evidence                               # all other workbooks
python3 _build/gen_svg.py 06_Architecture/diagrams                               # SVG diagrams
bash _build/build_pdfs.sh                                                        # Markdown -> PDF
```

Note: regenerating a workbook overwrites manual edits to it. Edit the generator, or edit the workbook and stop regenerating it.
