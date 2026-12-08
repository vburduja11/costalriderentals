import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { readFileSync, mkdirSync, existsSync } from 'node:fs';
import { resolve } from 'node:path';
import { QA_DB_ENV } from './support/env';
import { record, php, type Problem } from './support/qa';

// Every PDF and every email, made from the seeded QA bookings by support/export-documents.php.
// PDFs: US Letter, nothing off the page, no template placeholders, the right totals, logo and
// signatures; each page rendered to PNG with pdf.js. Emails: screenshots at 600 and 375 px,
// links to the right booking, images load, nothing unfilled, a plain-text part.
test.describe.configure({ mode: 'serial' });

type Pdf = { file: string; type: string; reservation: string; public_id: string };
type Mail = { name: string; subject: string; html: string; text: string | null; reservation: string | null; public_id: string | null };
let pdfs: Pdf[] = [];
let mails: Mail[] = [];

test.beforeAll(() => {
  execFileSync('php', ['-d', 'memory_limit=1G', 'tests/e2e/support/export-documents.php'], { env: { ...process.env, ...QA_DB_ENV }, stdio: 'pipe' });
  pdfs = JSON.parse(readFileSync('qa/pdfs/index.json', 'utf8'));
  mails = JSON.parse(readFileSync('qa/emails/index.json', 'utf8')).emails;
  mkdirSync('qa/pdfs/png', { recursive: true });
  mkdirSync('qa/emails/png', { recursive: true });
});

const PDFJS = resolve('node_modules/pdfjs-dist/build');

test('every PDF: US Letter, nothing cut off, no placeholders, renders', async ({ page }, info) => {
  test.setTimeout(900_000);
  const totals = JSON.parse(php(`echo json_encode(App\\Models\\Reservation::pluck('total_cents', 'number'));`)) as Record<string, number>;
  // pdf.js runs in the page; its files are served from node_modules.
  await page.route('**/pdfjs/**', r => r.fulfill({ path: `${PDFJS}/${r.request().url().split('/pdfjs/')[1]}`, contentType: 'text/javascript' }));
  await page.route('**/qa-pdf/**', r => r.fulfill({ path: resolve('qa/pdfs', decodeURIComponent(r.request().url().split('/qa-pdf/')[1])), contentType: 'application/pdf' }));
  await page.goto('/robots.txt');
  await page.setContent('<html><body style="margin:0;background:#ccc"><canvas id="c"></canvas></body></html>');
  await page.addScriptTag({ type: 'module', content: `
    import * as pdfjs from '/pdfjs/pdf.mjs';
    pdfjs.GlobalWorkerOptions.workerSrc = '/pdfjs/pdf.worker.mjs';
    window.inspectPdf = async (url) => {
      // One document open at a time, or the tab runs out of memory over ~35 PDFs.
      if (window.openTask) await window.openTask.destroy();
      window.openTask = pdfjs.getDocument({ url });
      const doc = window.openDoc = await window.openTask.promise;
      const pages = [];
      for (let n = 1; n <= doc.numPages; n++) {
        const p = await doc.getPage(n);
        const vp = p.getViewport({ scale: 1 });
        const text = await p.getTextContent();
        const ops = await p.getOperatorList();
        const images = ops.fnArray.filter(f => f === pdfjs.OPS.paintImageXObject || f === pdfjs.OPS.paintInlineImageXObject).length;
        const outside = text.items.filter(t => t.str.trim() && (t.transform[4] < 0 || t.transform[4] + t.width > vp.width + 1 || t.transform[5] < 0 || t.transform[5] > vp.height)).map(t => t.str).slice(0, 5);
        pages.push({ width: vp.width, height: vp.height, text: text.items.map(t => t.str).join(' '), images, outside });
      }
      return { count: doc.numPages, pages };
    };
    window.renderPage = async (url, n) => {
      const p = await window.openDoc.getPage(n);
      const vp = p.getViewport({ scale: 1.5 });
      const c = document.getElementById('c');
      c.width = vp.width; c.height = vp.height;
      await p.render({ canvasContext: c.getContext('2d'), viewport: vp, canvas: c }).promise;
      p.cleanup();
      return true;
    };`,
  });
  await page.waitForFunction(() => 'inspectPdf' in window);

  const all: Problem[] = [];
  for (const pdf of pdfs) {
    const url = `/qa-pdf/${encodeURIComponent(pdf.file)}`;
    const r = await page.evaluate(u => (window as any).inspectPdf(u), url);
    const problems: Problem[] = [];
    const text = r.pages.map((p: any) => p.text).join(' ');
    r.pages.forEach((p: any, i: number) => {
      if (Math.round(p.width) !== 612 || Math.round(p.height) !== 792) problems.push({ kind: 'pdf-not-letter', detail: `page ${i + 1} is ${p.width}×${p.height}` });
      if (p.outside.length) problems.push({ kind: 'pdf-cut-off', detail: `page ${i + 1}: ${p.outside.join(' | ')}` });
      if (!p.text.trim()) problems.push({ kind: 'pdf-blank-page', detail: `page ${i + 1}` });
    });
    if (/\{\{|\}\}|\{!!|@endif|@foreach|\$\w+\[/.test(text)) problems.push({ kind: 'pdf-placeholder', detail: text.match(/.{0,30}(\{\{|\}\}|\{!!|@endif|@foreach|\$\w+\[).{0,30}/)![0] });
    if (/\bnull\b|undefined|Array\b|NaN/.test(text)) problems.push({ kind: 'pdf-unfilled', detail: text.match(/.{0,30}(\bnull\b|undefined|Array\b|NaN).{0,30}/)![0] });
    if (r.pages[0].images === 0) problems.push({ kind: 'pdf-no-logo', detail: 'no image on page 1' });
    if (pdf.type === 'agreement' && pdf.file.includes('signed') && r.pages[r.count - 1].images + r.pages[Math.max(0, r.count - 2)].images < 2) problems.push({ kind: 'pdf-no-signature', detail: 'signed agreement without signature images on the sign-off page' });
    if (pdf.type === 'agreement' && !pdf.file.includes('signed') && r.count < 4) problems.push({ kind: 'pdf-pages', detail: `agreement has ${r.count} pages` });
    if (pdf.type === 'confirmation') {
      const total = `$${(totals[pdf.reservation] / 100).toLocaleString('en-US', { minimumFractionDigits: 2 })}`;
      if (!text.includes(total)) problems.push({ kind: 'pdf-total', detail: `${pdf.reservation} total ${total} not shown` });
    }
    for (let n = 1; n <= r.count; n++) {
      await page.evaluate(([u, k]) => (window as any).renderPage(u, k), [url, n] as [string, number]);
      await page.locator('#c').screenshot({ path: `qa/pdfs/png/${pdf.file.replace(/\.pdf$/, '')}-p${n}.png` });
    }
    record(info, 'pdf', pdf.file, problems);
    all.push(...problems.map(p => ({ ...p, detail: `${pdf.file}: ${p.detail}` })));
  }
  expect.soft(all.map(p => `${p.kind} ${p.detail}`)).toEqual([]);
});

for (const width of [600, 375]) {
  test(`every email at ${width}px`, async ({ page, request }, info) => {
    test.setTimeout(600_000);
    await page.setViewportSize({ width, height: 900 });
    const all: Problem[] = [];
    const statuses = new Map<string, number>();
    for (const m of mails) {
      const problems: Problem[] = [];
      const failed: string[] = [];
      page.removeAllListeners('requestfailed');
      page.on('requestfailed', r => failed.push(r.url()));
      await page.goto('file://' + resolve('qa/emails', m.html));
      await page.waitForLoadState('networkidle').catch(() => {});
      await page.screenshot({ path: `qa/emails/png/${m.name}-${width}.png`, fullPage: true });
      const broken = await page.$$eval('img', is => is.filter(i => !i.complete || i.naturalWidth === 0).map(i => i.getAttribute('src')));
      for (const b of broken) problems.push({ kind: 'email-broken-image', detail: String(b).slice(0, 120) });
      if (await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1)) problems.push({ kind: 'email-horizontal-scroll', detail: `${width}px` });
      const html = readFileSync(resolve('qa/emails', m.html), 'utf8');
      const body = await page.evaluate(() => document.body.innerText);
      if (/\{\{|\}\}|\{!!|@if|@endif|\[\w+\]|\bnull\b|undefined/.test(body)) problems.push({ kind: 'email-unfilled', detail: body.match(/.{0,30}(\{\{|\}\}|\{!!|@if|@endif|\[\w+\]|\bnull\b|undefined).{0,30}/)![0] });
      if (!m.text || !existsSync(resolve('qa/emails', m.text)) || readFileSync(resolve('qa/emails', m.text), 'utf8').trim().length < 20) problems.push({ kind: 'email-no-text-part', detail: 'no plain-text version' });
      if (width === 600) {
        const hrefs = [...html.matchAll(/href="([^"]+)"/g)].map(x => x[1].replace(/&amp;/g, '&')).filter(h => h.startsWith('http'));
        for (const h of hrefs.filter(u => u.startsWith('http://127.0.0.1:8001'))) {
          if (!statuses.has(h)) statuses.set(h, (await request.get(h, { maxRedirects: 0, failOnStatusCode: false })).status());
          if (statuses.get(h)! >= 400) problems.push({ kind: `email-dead-link-${statuses.get(h)}`, detail: h.slice(0, 160) });
        }
        // Emails whose job is to open this booking (Figma: "Manage booking", pay, sign) must link to it.
        // Cancelled and refund emails link to the site ("Book another trip"), as designed.
        const opensBooking = /booking-confirmed|pay-link|payment-link|ready-to-sign|pickup-reminder|manage/i.test(m.name);
        if (m.public_id && opensBooking && !hrefs.some(h => h.includes(m.public_id!) || h.includes(m.reservation!) || /\/agreements\/\w+\/sign/.test(h))) {
          problems.push({ kind: 'email-wrong-booking-link', detail: `no link points to ${m.reservation}` });
        }
        if (hrefs.some(h => /localhost|example\.test|\/\/admin/.test(h))) problems.push({ kind: 'email-bad-host', detail: hrefs.find(h => /localhost|example\.test/.test(h))! });
      }
      record(info, `email-${width}`, m.name, problems);
      all.push(...problems.map(p => ({ ...p, detail: `${m.name}: ${p.detail}` })));
    }
    expect.soft(all.map(p => `${p.kind} ${p.detail}`)).toEqual([]);
  });
}
