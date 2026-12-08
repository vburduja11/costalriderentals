import { test, expect, type Page } from '@playwright/test';
import { watch, record, shot, settle, layoutProblems, axe, deadLinks, expectNoProblems, type Problem } from './support/qa';

// Every public page, at the viewport of the project (desktop 1440, iPad 1024×768, mobile 390):
// full-page screenshot, console / network errors, dead links, layout, accessibility, and a
// click on every button, tab and accordion to find ones that do nothing.
const PAGES: [string, string][] = [
  ['home', '/'],
  ['cars', '/cars'],
  ...['convertible', 'full-size-suv', 'jeep', 'minivan', 'sedan', 'suv'].map(s => [`car-${s}`, `/cars/${s}`] as [string, string]),
  ['book-search', '/book'],
  ['about', '/about'],
  ['faq', '/faq'],
  ['contact', '/contact'],
  ['manage', '/manage'],
  ['rental-terms', '/rental-terms'],
  ['privacy-policy', '/privacy-policy'],
  ['cancellation-policy', '/cancellation-policy'],
];

const checkedLinks = new Map<string, number>();

for (const [name, path] of PAGES) {
  test(`${name} page`, async ({ page }, info) => {
    const w = watch(page);
    const res = await page.goto(path);
    expect(res?.status(), `${path} status`).toBeLessThan(400);
    await settle(page);
    await shot(page, `qa/screenshots/${info.project.name}/${name}.png`);

    const problems: Problem[] = [...w.problems(), ...await layoutProblems(page), ...await axe(page), ...await deadLinks(page, checkedLinks)];
    problems.push(...await deadControls(page, path));
    problems.push(...w.problems());
    record(info, 'website', name, problems);
    expectNoProblems(problems, name);
  });
}

test('404 page', async ({ page }, info) => {
  const w = watch(page);
  const res = await page.goto('/this-page-does-not-exist');
  expect(res?.status()).toBe(404);
  w.allow(/this-page-does-not-exist|status of 404/);
  await shot(page, `qa/screenshots/${info.project.name}/404.png`);
  // Open question (no 404 design in Figma or the spec): the framework's plain page has no way back to the site.
  if (await page.getByRole('link').count() === 0) record(info, 'website', '404', [{ kind: 'open-question', detail: 'Unbranded 404 with no links back to the site' }]);
  const problems = [...w.problems(), ...await layoutProblems(page), ...await axe(page)];
  record(info, 'website', '404', problems);
  expectNoProblems(problems, '404');
});

test('fleet filters show matching cars', async ({ page }, info) => {
  const w = watch(page);
  await page.goto('/cars');
  const filters = page.locator('[data-test^="type-"]');
  const count = await filters.count();
  for (let i = 0; i < count; i++) {
    const f = filters.nth(i);
    if (!await f.isVisible()) continue;
    const slug = (await f.getAttribute('data-test'))!.replace('type-', '');
    await f.click();
    await page.waitForTimeout(400);
    await expect.soft(page.locator(`[data-test="result-${slug}"], [data-test="select-${slug}"], a[href$="/cars/${slug}"]`).first(), `filter ${slug}`).toBeVisible();
  }
  await shot(page, `qa/screenshots/${info.project.name}/cars-filtered.png`);
  const problems = w.problems();
  record(info, 'website', 'cars-filters', problems);
  expectNoProblems(problems, 'cars filters');
});

test('mobile menu and header links', async ({ page }, info) => {
  const w = watch(page);
  await page.goto('/');
  const toggle = page.getByRole('button', { name: /menu/i }).first();
  if (await toggle.isVisible()) {
    await toggle.click();
    await page.waitForTimeout(300);
    await shot(page, `qa/screenshots/${info.project.name}/menu-open.png`);
    await expect(page.getByRole('link', { name: /cars|fleet/i }).first()).toBeVisible();
  }
  const problems = w.problems();
  record(info, 'website', 'menu', problems);
  expectNoProblems(problems, 'menu');
});

/**
 * Clicks every visible button, tab and accordion summary that is not a form submit and
 * reports the ones that change nothing (no navigation, no DOM change, no aria state change).
 */
async function deadControls(page: Page, path: string): Promise<Problem[]> {
  const out: Problem[] = [];
  const selector = 'button:not([type=submit]):not([disabled]), [role=tab], summary';
  const total = await page.locator(selector).count();
  for (let i = 0; i < Math.min(total, 25); i++) {
    const el = page.locator(selector).nth(i);
    if (!await el.isVisible().catch(() => false)) continue;
    const label = ((await el.innerText().catch(() => '')) || (await el.getAttribute('aria-label')) || '').trim().slice(0, 50);
    // Skip hidden-from-use controls and ones already in their pressed / selected state (clicking them is a no-op by design).
    if (/stripe|cookie/i.test(label) || await el.evaluate(e => !!e.closest('[inert]') || e.getAttribute('aria-pressed') === 'true' || e.getAttribute('aria-selected') === 'true')) continue;
    const before = await fingerprint(page);
    await el.click({ timeout: 3000 }).catch(() => {});
    await page.waitForTimeout(350);
    const after = await fingerprint(page);
    if (before === after) out.push({ kind: 'dead-button', detail: `"${label || '(no label)'}" on ${path}` });
    if (page.url() !== new URL(path, page.url()).href || after !== before) {
      await page.goto(path);
      await settle(page);
    }
  }
  return out;
}

const fingerprint = (page: Page) => page.evaluate(() => {
  const visible = [...document.querySelectorAll('body *')].filter(e => (e as HTMLElement).offsetParent !== null).length;
  const aria = [...document.querySelectorAll('[aria-expanded],[aria-selected],[aria-pressed],details')].map(e => (e.getAttribute('aria-expanded') ?? '') + (e.getAttribute('aria-selected') ?? '') + (e.getAttribute('aria-pressed') ?? '') + ((e as HTMLDetailsElement).open ?? '')).join('');
  return `${location.href}|${visible}|${aria}|${document.body.innerHTML.length}|${window.scrollY}`;
});

// The "Ready to Drive the Coast Your Way?" banner sits at the foot of home, cars and about.
// It is a closing call to action, not a hero: compact on every viewport.
for (const path of ['/', '/cars', '/about']) {
  test(`call-to-action banner is compact on ${path}`, async ({ page }, info) => {
    await page.goto(path);
    const banner = page.locator('section[aria-labelledby="cta-title"]');
    await banner.scrollIntoViewIfNeeded();
    const box = await banner.boundingBox();
    const max = info.project.name === 'mobile' ? 380 : 420;
    expect(box!.height, `banner height at ${info.project.name}`).toBeLessThanOrEqual(max);
    await expect(banner.getByRole('link', { name: /Browse Available Vehicles/ })).toBeVisible();
    await expect(banner.getByRole('link', { name: /Call or Text/ })).toBeVisible();
  });
}

// The navy header band on About, FAQ, Contact and the legal pages introduces the page;
// it should leave the content in view, not fill the first screen.
for (const path of ['/about', '/contact', '/faq', '/rental-terms']) {
  test(`page header band is compact on ${path}`, async ({ page }, info) => {
    await page.goto(path);
    const band = page.locator('main section').first();
    const box = await band.boundingBox();
    // FAQ keeps its search box in the band, Contact leaves room for the cards that overlap
    // its foot, and the policy pages add a row of pills (version, last updated).
    const extra = { '/faq': 80, '/contact': 64, '/rental-terms': 60 }[path] ?? 0;
    const max = (info.project.name === 'mobile' ? 300 : 340) + extra;
    expect(box!.height, `header height at ${info.project.name}`).toBeLessThanOrEqual(max);
    await expect(band.getByRole('heading', { level: 1 })).toBeVisible();
  });
}

// Home hero, desktop: the trust row ("Delivery & Pickup Options" … "24/7 Customer Support")
// sits on one line with room between the items, and the navy address strip starts below it.
test('home hero trust row has room and the address strip never covers it', async ({ page }, info) => {
  test.skip(info.project.name !== 'desktop', 'desktop widths are set in the test');
  for (const width of [1024, 1280, 1440, 1920]) {
    await page.setViewportSize({ width, height: 900 });
    await page.goto('/');
    await page.waitForTimeout(1200); // entrance animations
    const items = await page.locator('#hero ul li').evaluateAll(els => els.map(e => e.getBoundingClientRect().toJSON()));
    expect(items, `${width}: four items`).toHaveLength(4);
    const tops = items.map(r => Math.round(r.top));
    expect(Math.max(...tops) - Math.min(...tops), `${width}: one row`).toBeLessThanOrEqual(2);
    for (let i = 1; i < items.length; i++) {
      expect(items[i].left - items[i - 1].right, `${width}: gap after item ${i}`).toBeGreaterThanOrEqual(0);
    }
    const textGaps = await page.locator('#hero ul li').evaluateAll(els => els.map(e => {
      const icon = e.querySelector('svg')!.getBoundingClientRect();
      const text = e.querySelector('span')!.getBoundingClientRect();
      return { iconLeft: icon.left, textRight: text.right, lines: Math.round(text.height / parseFloat(getComputedStyle(e.querySelector('span')!).lineHeight)) };
    }));
    for (let i = 1; i < textGaps.length; i++) {
      expect(textGaps[i].iconLeft - textGaps[i - 1].textRight, `${width}: space between item ${i} and ${i + 1}`).toBeGreaterThanOrEqual(40);
    }
    expect(Math.max(...textGaps.map(t => t.lines)), `${width}: at most 2 lines`).toBeLessThanOrEqual(2);
    const rowBottom = Math.max(...items.map(r => r.bottom));
    const strip = await page.locator('#hero img[src*="navy-wave"]').evaluate(e => e.parentElement!.getBoundingClientRect().toJSON());
    expect(strip.top - rowBottom, `${width}: space above the address strip`).toBeGreaterThanOrEqual(24);
  }
});
