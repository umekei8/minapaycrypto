#!/usr/bin/env node
// Export the in-app manuals (config/manuals.php) as self-contained HTML (images embedded) and A4 PDF.
// Usage: node tools/manual-shots/export.js <output dir>   → manual-{admin,merchant,agent}.html / .pdf
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');

const PLATFORM = path.resolve(__dirname, '../..');
const OUT = process.argv[2];
if (!OUT) {
  console.error('Usage: node tools/manual-shots/export.js <output dir>');
  process.exit(1);
}
fs.mkdirSync(OUT, { recursive: true });

const raw = execFileSync('php', ['artisan', 'tinker', '--execute', "echo json_encode(['m' => config('manuals'), 'support' => config('operator.support_email'), 'name' => config('app.name')]);"], { cwd: PLATFORM, encoding: 'utf8' });
const { m: manuals, support } = JSON.parse(raw.trim().split('\n').pop());

const esc = (s) => String(s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
const today = new Date().toISOString().slice(0, 10);

function html(portal, man) {
  let n = 0;
  const toc = man.secs.map(([sec, items]) => `<li><b>${esc(sec)}</b><ol>${items.map(([t]) => `<li><a href="#man-${++n}">${esc(t)}</a></li>`).join('')}</ol></li>`).join('');
  n = 0;
  const body = man.secs.map(([sec, items], si) => `<h2${si ? ' class="pb"' : ''}>${si + 1}. ${esc(sec)}</h2>` + items.map((it) => {
    const [t, , steps, key] = it;
    ++n;
    const file = path.join(PLATFORM, 'public/img/manual', portal, `${key}.webp`);
    const img = key && fs.existsSync(file) ? `<figure><img src="data:image/webp;base64,${fs.readFileSync(file).toString('base64')}" alt="${esc(t)}の画面"><figcaption>画面例（デモデータ）</figcaption></figure>` : '';
    return `<section id="man-${n}"><h3>${si + 1}.${items.indexOf(it) + 1} ${esc(t)}</h3>${img}<ol>${steps.map((s) => `<li>${esc(s)}</li>`).join('')}</ol></section>`;
  }).join('')).join('');
  return `<!DOCTYPE html><html lang="ja"><head><meta charset="utf-8"><title>${esc(man.title)}</title>
<style>
body{font-family:"Noto Sans JP","Hiragino Sans","Yu Gothic",Meiryo,"IPAPGothic","IPAGothic",sans-serif;color:#2a2e35;line-height:1.7;max-width:920px;margin:0 auto;padding:24px;font-size:14px}
h1{border-bottom:3px solid #e11714;padding-bottom:8px;font-size:26px}h2{border-left:5px solid #e11714;padding-left:10px;margin-top:32px;font-size:20px}
h3{font-size:16px;margin:24px 0 8px}figure{margin:8px 0}img{width:100%;height:auto;border:1px solid #e8e9ed;border-radius:6px}
figcaption{font-size:11px;color:#777}a{color:#c0120f}.cover{margin-bottom:24px}.meta{color:#777;font-size:12px}
.toc ol{margin:4px 0 8px}section{break-inside:avoid;page-break-inside:avoid}
@media print{body{padding:0;max-width:none}.pb{break-before:page}}
</style></head><body>
<div class="cover"><h1>${esc(man.title)}</h1><p>${esc(man.intro)}</p><p class="meta">みなペイ Crypto ／ 作成日 ${today}</p></div>
<nav class="toc"><h2>目次</h2><ol>${toc}</ol></nav>${body}
<h2 class="pb">困ったときは</h2><p>サポート窓口：${esc(support)}</p></body></html>`;
}

(async () => {
  const browser = await chromium.launch();
  for (const [portal, man] of Object.entries(manuals)) {
    const file = path.join(OUT, `manual-${portal}.html`);
    fs.writeFileSync(file, html(portal, man));
    const page = await browser.newPage();
    await page.goto('file://' + file, { waitUntil: 'load' });
    const pdf = path.join(OUT, `manual-${portal}.pdf`);
    await page.pdf({ path: pdf, format: 'A4', printBackground: true, margin: { top: '15mm', bottom: '15mm', left: '12mm', right: '12mm' },
      displayHeaderFooter: true, headerTemplate: '<span></span>',
      footerTemplate: `<div style="font-size:8px;width:100%;text-align:center;color:#888">${esc(man.title)} ― <span class="pageNumber"></span> / <span class="totalPages"></span></div>` });
    await page.close();
    console.log(file, Math.round(fs.statSync(file).size / 1024) + 'KB', pdf, Math.round(fs.statSync(pdf).size / 1024) + 'KB');
  }
  await browser.close();
})();
