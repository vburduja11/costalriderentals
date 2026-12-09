import { expect, type Page, type TestInfo } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { appendFileSync, mkdirSync } from 'node:fs';
import { dirname } from 'node:path';

export const OWNER = { email: 'qa.owner@example.com', password: 'qa-Password-2026!' };
export const STAFF = { email: 'qa.staff@example.com', password: 'qa-Password-2026!' };
export const AUTH = { owner: 'tests/e2e/.auth/owner.json', staff: 'tests/e2e/.auth/staff.json' };

/** Third-party noise we do not own (Stripe's iframes, its telemetry). */
const IGNORED = /stripe\.com|stripe\.network|hcaptcha|favicon\.ico|m\.stripe|r\.stripe/i;

export type Problem = { kind: string; detail: string };

/**
 * Watches a page for console errors, uncaught exceptions, failed requests and 4xx/5xx
 * responses. Call `problems()` after the interaction.
 */
export function watch(page: Page) {
  const found: Problem[] = [];
  page.on('pageerror', e => found.push({ kind: 'js-exception', detail: e.message.split('\n')[0] }));
  page.on('console', m => {
    // The email preview is a sandboxed frame on purpose (no scripts); axe-core tries to inject itself there.
    if (/Blocked script execution in 'about:srcdoc' because the document's frame is sandboxed/.test(m.text())) return;
    if (m.type() === 'error' && !IGNORED.test(m.text() + (m.location()?.url ?? ''))) found.push({ kind: 'console-error', detail: m.text().slice(0, 300) });
  });
  page.on('requestfailed', r => {
    const why = r.failure()?.errorText ?? '';
    if (!IGNORED.test(r.url()) && !/ERR_ABORTED|NS_BINDING_ABORTED/.test(why)) found.push({ kind: 'request-failed', detail: `${r.method()} ${r.url()} ${why}` });
  });
  page.on('response', r => {
    if (r.status() >= 400 && !IGNORED.test(r.url()) && !r.url().endsWith('/__expected_404')) found.push({ kind: `http-${r.status()}`, detail: `${r.request().method()} ${r.url()}` });
  });
  return {
    problems: () => found.splice(0),
    allow: (re: RegExp) => { for (let i = found.length - 1; i >= 0; i--) if (re.test(found[i].detail)) found.splice(i, 1); },
  };
}

/** Records a finding for the QA report (qa/findings/<project>.jsonl). */
export function record(info: TestInfo, area: string, page: string, problems: Problem[]) {
  const file = `qa/findings/${info.project.name}.jsonl`;
  mkdirSync(dirname(file), { recursive: true });
  for (const p of problems) appendFileSync(file, JSON.stringify({ project: info.project.name, area, page, ...p }) + '\n');
}

export async function shot(page: Page, path: string) {
  mkdirSync(dirname(path), { recursive: true });
  for (let attempt = 0; ; attempt++) {
    try {
      await page.evaluate(() => document.fonts?.ready);
      break;
    } catch (e) {
      // A redirect landed mid-shot: wait for the new page, then try again.
      if (attempt > 3 || !/context was destroyed|navigat/i.test(String(e))) throw e;
      await page.waitForLoadState('load');
    }
  }
  await page.screenshot({ path, fullPage: true, animations: 'disabled' });
}

/** Let the motion layer finish: reveal everything that animates in on scroll. */
export async function settle(page: Page) {
  await page.waitForLoadState('networkidle').catch(() => {});
  await page.evaluate(async () => {
    document.documentElement.classList.add('motion-done');
    document.querySelectorAll('[data-reveal], [data-reveal-once]').forEach(el => el.classList.add('is-in'));
    const step = Math.max(400, window.innerHeight / 2);
    for (let y = 0; y < document.body.scrollHeight; y += step) { window.scrollTo(0, y); await new Promise(r => setTimeout(r, 40)); }
    window.scrollTo(0, 0);
  });
  await page.waitForTimeout(300);
}

/** Layout checks: horizontal scroll, broken images, text clipped off its box. */
export async function layoutProblems(page: Page): Promise<Problem[]> {
  return page.evaluate(() => {
    const out: { kind: string; detail: string }[] = [];
    const doc = document.documentElement;
    if (doc.scrollWidth > doc.clientWidth + 1) {
      const wide = [...document.querySelectorAll('body *')].filter(el => {
        const r = el.getBoundingClientRect();
        return r.right > doc.clientWidth + 1 && getComputedStyle(el).position !== 'fixed' && r.width > 0;
      }).slice(0, 3).map(el => el.tagName.toLowerCase() + (el.id ? '#' + el.id : '') + (el.className && typeof el.className === 'string' ? '.' + el.className.split(' ').slice(0, 3).join('.') : ''));
      out.push({ kind: 'horizontal-scroll', detail: `page is ${doc.scrollWidth}px wide in a ${doc.clientWidth}px viewport: ${wide.join(', ')}` });
    }
    for (const img of [...document.images]) {
      if (img.complete && img.naturalWidth === 0 && img.getAttribute('src')) out.push({ kind: 'broken-image', detail: img.getAttribute('src')!.slice(0, 200) });
    }
    // Text that overflows a box that hides it, or that pokes out of a fixed-width button/badge.
    for (const el of [...document.querySelectorAll('button, a, h1, h2, h3, h4, p, span, label, td')] as HTMLElement[]) {
      const cs = getComputedStyle(el);
      if (cs.display === 'none' || cs.visibility === 'hidden' || !el.offsetParent) continue;
      if (el.clientWidth <= 1 || cs.clip.startsWith('rect') || cs.clipPath.includes('inset(50%)') || el.matches('.sr-only, .fi-sr-only') || !!el.closest('.fi-select-input, .choices, .fi-fo-select, .fi-input-wrp, .fi-badge') || cs.textOverflow === 'ellipsis' || cs.overflowX === 'auto' || cs.overflowX === 'scroll' || el.closest('[aria-hidden=true], .sr-only, .marquee')) continue;
      if (el.scrollWidth > el.clientWidth + 2 && el.clientWidth > 0 && cs.overflowX === 'hidden' && el.innerText.trim()) {
        out.push({ kind: 'clipped-text', detail: `${el.tagName.toLowerCase()} "${el.innerText.trim().slice(0, 60)}"` });
      }
    }
    return out.slice(0, 20);
  });
}

/** axe-core WCAG 2.1 A/AA scan; returns serious and critical violations as problems. */
export async function axe(page: Page, exclude: string[] = []): Promise<Problem[]> {
  let builder = new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']);
  for (const sel of ['iframe[name^="__privateStripe"]', '.__PrivateStripeElement', ...exclude]) builder = builder.exclude(sel);
  const res = await builder.analyze();
  return res.violations
    .filter(v => v.impact === 'serious' || v.impact === 'critical')
    .map(v => ({ kind: `a11y-${v.impact}`, detail: `${v.id}: ${v.help} (${v.nodes.length}×: ${v.nodes.slice(0, 2).map(n => n.target.join(' ')).join(' | ')})` }));
}

/** Every same-origin link on the page answers below 400. */
export async function deadLinks(page: Page, checked: Map<string, number>): Promise<Problem[]> {
  const origin = new URL(page.url()).origin;
  const hrefs = await page.$$eval('a[href]', as => as.map(a => (a as HTMLAnchorElement).href));
  const out: Problem[] = [];
  for (const raw of [...new Set(hrefs)]) {
    const url = raw.split('#')[0];
    if (!url.startsWith(origin) || /\/(admin|livewire)\b|logout/.test(url)) continue;
    if (!checked.has(url)) {
      const res = await page.request.get(url, { maxRedirects: 5, failOnStatusCode: false });
      checked.set(url, res.status());
    }
    const status = checked.get(url)!;
    if (status >= 400) out.push({ kind: `dead-link-${status}`, detail: url });
  }
  return out;
}

export function expectNoProblems(problems: Problem[], what: string) {
  expect.soft(problems, `${what}: ${problems.map(p => `${p.kind} ${p.detail}`).join(' ; ')}`).toEqual([]);
}

import { execFileSync } from 'node:child_process';
import { readFileSync, statSync } from 'node:fs';
import { QA_DB_ENV } from './env';

/** Runs PHP inside the app against the QA database and returns what it echoes. */
export function php(code: string): string {
  return execFileSync('php', ['artisan', 'tinker', '--execute', code], { env: { ...process.env, ...QA_DB_ENV } }).toString().trim();
}

const LOG = 'storage/logs/laravel.log';
/** Mail goes to the log in the QA run: read what was written after `from` (a byte offset). */
export const logSize = () => { try { return statSync(LOG).size; } catch { return 0; } };
/** Where this run's mail starts in the log (written by global.setup). */
export const runLogStart = () => { try { return Number(readFileSync('qa/findings/.log-start', 'utf8')) || 0; } catch { return 0; } };
export function mailSince(from: number): string {
  const all = readFileSync(LOG);
  return all.subarray(Math.min(from, all.length)).toString('utf8');
}

/** Stripe's card field, inside its iframe. */
export async function fillCard(page: Page, number: string) {
  const frame = page.frameLocator('iframe[title="Secure payment input frame"]').first();
  await frame.locator('[name="number"]').fill(number, { timeout: 45_000 });
  await frame.locator('[name="expiry"]').fill('12 / 34');
  await frame.locator('[name="cvc"]').fill('123');
  const zip = frame.locator('[name="postalCode"]');
  if (await zip.count()) await zip.fill('32548');
}

/** Stripe's test 3-D Secure challenge: press "Complete" until the challenge closes. */
export async function complete3ds(page: Page) {
  const deadline = Date.now() + 60_000;
  let clicked = false;
  while (Date.now() < deadline) {
    let open = false;
    for (const f of page.frames()) {
      const btn = f.locator('#test-source-authorize-3ds, button:has-text("Complete")').first();
      if (!await btn.isVisible().catch(() => false)) continue;
      open = true;
      // The challenge slides in; a click during the animation can miss, so wait and click again if needed.
      await page.waitForTimeout(800);
      await btn.click({ timeout: 5_000 }).catch(() => {});
      clicked = true;
    }
    if (clicked && !open) return; // it was open, it is closed now
    await page.waitForTimeout(700);
  }
  throw new Error(clicked ? 'The 3-D Secure challenge did not close' : 'No 3-D Secure challenge appeared');
}
