const { chromium } = require('playwright');
(async () => { const b = await chromium.launch(); const p = await b.newPage();
 for (let i = 2; i < process.argv.length; i += 2) {
   await p.goto('file://' + process.argv[i], {waitUntil: 'load'});
   await p.pdf({ path: process.argv[i+1], format: 'A4', printBackground: true, displayHeaderFooter: true,
     headerTemplate: '<span></span>',
     footerTemplate: '<div style="font-size:7pt;color:#7a8696;width:100%;padding:0 16mm;display:flex;justify-content:space-between"><span>HTREASURE LTD — HT Hotspot Manager feasibility study (26 Nov 2026)</span><span>Page <span class="pageNumber"></span> of <span class="totalPages"></span></span></div>',
     margin: { top: '16mm', bottom: '18mm', left: '0', right: '0' } });
   console.log('pdf', process.argv[i+1]); }
 await b.close(); })();
