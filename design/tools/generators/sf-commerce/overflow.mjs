import { Browser } from 'file:///C:/Users/Dell/.claude/skills/design-taste-frontend/scripts/lib/cdp.mjs';
const pages = process.argv.slice(2);
const browser = await Browser.launch();
for (const w of [360, 768, 1200]) {
  const page = await browser.newPage({ width: w, height: 800, dsf: 1, mobile: w < 600 });
  for (const p of pages) {
    await page.goto(`http://127.0.0.1:8091/design/pages/${p}.html`, { settleMs: 400 });
    const r = await page.eval(() => {
      const de = document.documentElement; const out = [];
      document.querySelectorAll('body *').forEach((el) => { const b = el.getBoundingClientRect(); if (b.width && b.right > de.clientWidth + 1 && getComputedStyle(el).position !== 'fixed') out.push(el.tagName + '.' + (el.className || '').toString().slice(0, 30) + ' ' + Math.round(b.right)); });
      return { sw: de.scrollWidth, cw: de.clientWidth, out: out.slice(0, 4) };
    });
    if (r.sw > r.cw || r.out.length) console.log(w, p, JSON.stringify(r));
  }
  await page.close();
}
await browser.close();
console.log('checked', pages.length, 'pages');
