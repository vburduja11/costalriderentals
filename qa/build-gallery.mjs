// Builds qa/index.html: every screenshot, PDF page, email and Figma reference in one page.
// Run after `npx playwright test`:  node qa/build-gallery.mjs
import { readdirSync, statSync, writeFileSync, existsSync } from 'node:fs';
import { join, relative } from 'node:path';

const root = new URL('.', import.meta.url).pathname;

function pngs(dir) {
  if (!existsSync(dir)) return [];
  return readdirSync(dir).flatMap(f => {
    const p = join(dir, f);
    if (statSync(p).isDirectory()) return pngs(p);
    return f.endsWith('.png') ? [p] : [];
  }).sort();
}

const esc = s => s.replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

const sections = [
  ['Website: desktop 1440', 'screenshots/desktop'],
  ['Website: iPad 1024×768', 'screenshots/ipad'],
  ['Website: mobile 390', 'screenshots/mobile'],
  ['Booking journey', 'screenshots/booking'],
  ['Forms', 'screenshots/forms'],
  ['Admin: desktop', 'screenshots/admin-desktop'],
  ['Admin: iPad', 'screenshots/admin-ipad'],
  ['Admin flows (phone booking → return → deposit → refund)', 'screenshots/admin-flows'],
  ['Booking hub click-through: owner', 'navigation/owner'],
  ['Booking hub click-through: counter staff', 'navigation/staff'],
  ['PDF pages', 'pdfs/png'],
  ['Emails (600 px and 375 px)', 'emails/png'],
  ['Figma references', 'figma'],
];

let nav = '', body = '', total = 0;
for (const [title, dir] of sections) {
  const files = pngs(join(root, dir));
  if (!files.length) continue;
  total += files.length;
  const id = dir.replace(/\W+/g, '-');
  nav += `<a href="#${id}">${esc(title)} <small>${files.length}</small></a>`;
  body += `<section id="${id}"><h2>${esc(title)} <small>${files.length}</small></h2><div class="grid">`;
  for (const f of files) {
    const rel = relative(root, f);
    body += `<figure><a href="${esc(rel)}" target="_blank"><img loading="lazy" src="${esc(rel)}" alt="${esc(rel)}"></a><figcaption>${esc(relative(join(root, dir), f))}</figcaption></figure>`;
  }
  body += '</div></section>';
}

writeFileSync(join(root, 'index.html'), `<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Coastal Ride Rentals · QA gallery</title>
<style>
  body { margin: 0; font: 14px/1.5 system-ui, sans-serif; color: #0b1f3a; background: #f1f5f8; }
  header { position: sticky; top: 0; z-index: 1; background: #0b1f3a; color: #fff; padding: 12px 24px; }
  header h1 { margin: 0 0 6px; font-size: 18px; }
  nav { display: flex; flex-wrap: wrap; gap: 6px 16px; }
  nav a { color: #9fe3ec; text-decoration: none; }
  main { padding: 8px 24px 48px; }
  h2 { margin: 32px 0 12px; font-size: 18px; }
  small { color: #64748b; font-weight: normal; }
  .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 16px; }
  figure { margin: 0; background: #fff; border-radius: 10px; overflow: hidden; box-shadow: 0 1px 3px #0002; }
  figure img { display: block; width: 100%; height: 220px; object-fit: cover; object-position: top; }
  figcaption { padding: 6px 10px; font-size: 12px; word-break: break-all; }
</style></head><body>
<header><h1>Coastal Ride Rentals · QA gallery <small>${total} images · see QA-REPORT.md</small></h1><nav>${nav}</nav></header>
<main>${body || '<p>No images yet. Run <code>npx playwright test</code>, then <code>node qa/build-gallery.mjs</code>.</p>'}</main>
</body></html>
`);
console.log(`qa/index.html: ${total} images`);
