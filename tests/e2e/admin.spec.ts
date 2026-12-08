import { test, expect, type Page } from '@playwright/test';
import { watch, record, shot, axe, layoutProblems, expectNoProblems, php, AUTH, type Problem } from './support/qa';

// Filament admin as the owner and as counter staff (desktop and iPad projects):
// every sidebar page, the tables (search, sort, filters, pagination), every record page and
// every action on it (opened, screenshotted and closed), the key money and counter flows,
// and the owner-only pages answering 403 to staff.

type Ids = Record<string, number | string>;
let ids: Ids;
test.beforeAll(() => {
  ids = JSON.parse(php(`
    $r = fn ($s) => App\\Models\\Reservation::where('status', $s)->value('id');
    echo json_encode([
      'confirmed' => App\\Models\\Reservation::where('status', 'confirmed')->whereHas('customer', fn ($q) => $q->where('email', 'jordan.reyes@example.com'))->value('id'),
      'unpaid' => App\\Models\\Reservation::where('status', 'confirmed')->whereHas('customer', fn ($q) => $q->where('email', 'qa.hotel@example.com'))->value('id'),
      'pending' => $r('pending_payment'), 'checked_out' => $r('checked_out'), 'returned' => $r('returned'), 'closed' => $r('closed'),
      'cancelled' => $r('cancelled'), 'no_show' => $r('no_show'),
      'customer' => App\\Models\\Customer::value('id'), 'vehicle' => App\\Models\\Vehicle::value('id'), 'class' => App\\Models\\VehicleClass::value('id'),
      'addon' => App\\Models\\Addon::value('id'),
      'agreement_signed' => App\\Models\\Agreement::where('status', 'signed')->value('id'),
      'agreement_ready' => App\\Models\\Agreement::where('status', 'ready_to_sign')->value('id'),
      'inspection_todo' => App\\Models\\Inspection::where('status', 'to_do')->value('id'),
      'inspection_done' => App\\Models\\Inspection::where('status', 'completed')->value('id'),
      'staff_user' => App\\Models\\User::where('email', 'qa.staff@example.com')->value('id'),
    ]);`));
});

const LIST_PAGES = [
  ['dashboard', '/admin'], ['counter', '/admin/counter'], ['reservations', '/admin/reservations'], ['calendar', '/admin/reservations/calendar'],
  ['new-booking', '/admin/reservations/new'], ['customers', '/admin/customers'], ['agreements', '/admin/agreements'],
  ['inspections', '/admin/inspections'], ['payments', '/admin/payments'], ['fleet', '/admin/fleet'], ['fleet-types', '/admin/fleet/types'],
  ['extras', '/admin/extras'], ['reports', '/admin/reports'], ['settings', '/admin/settings'], ['settings-business', '/admin/settings/business-details'],
  ['settings-hours', '/admin/settings/hours'], ['settings-delivery', '/admin/settings/delivery'], ['settings-taxes', '/admin/settings/taxes'],
  ['settings-setup', '/admin/settings/setup'], ['settings-staff', '/admin/settings/staff'], ['settings-staff-invite', '/admin/settings/staff/invite'],
  ['stripe-events', '/admin/settings/stripe-events'], ['fleet-create', '/admin/fleet/create'], ['fleet-types-create', '/admin/fleet/types/create'],
  ['extras-create', '/admin/extras/create'], ['profile', '/admin/profile'],
] as const;

const recordPages = (): [string, string][] => [
  ...['confirmed', 'unpaid', 'pending', 'checked_out', 'returned', 'closed', 'cancelled', 'no_show'].map(s => [`reservation-${s}`, `/admin/reservations/${ids[s]}`] as [string, string]),
  ['customer', `/admin/customers/${ids.customer}`], ['vehicle', `/admin/fleet/${ids.vehicle}`], ['vehicle-edit', `/admin/fleet/${ids.vehicle}/edit`],
  ['vehicle-type-edit', `/admin/fleet/types/${ids.class}/edit`], ['extra-edit', `/admin/extras/${ids.addon}/edit`],
  ['agreement-signed', `/admin/agreements/${ids.agreement_signed}`], ['agreement-contract', `/admin/agreements/${ids.agreement_signed}/contract`],
  ['agreement-every-field', `/admin/agreements/${ids.agreement_signed}/every-field`], ['agreement-sign', `/admin/agreements/${ids.agreement_ready}/sign`],
  ['inspection-done', `/admin/inspections/${ids.inspection_done}`], ['inspection-run', `/admin/inspections/${ids.inspection_todo}/run`],
];

// Pages counter staff must not open (owner / manager permissions).
const OWNER_ONLY = ['/admin/reports', '/admin/settings', '/admin/settings/business-details', '/admin/settings/hours', '/admin/settings/setup',
  '/admin/settings/staff', '/admin/settings/staff/invite', '/admin/settings/stripe-events', '/admin/fleet/create', '/admin/fleet/types/create', '/admin/extras/create'];

for (const who of ['owner', 'staff'] as const) {
  test.describe(`as ${who}`, () => {
    test.use({ storageState: AUTH[who] });

    test('every sidebar page', async ({ page }, info) => {
      test.setTimeout(600_000);
      const dir = `qa/screenshots/${info.project.name}/${who}`;
      const all: Problem[] = [];
      for (const [name, path] of LIST_PAGES) {
        if (who === 'staff' && OWNER_ONLY.includes(path)) continue;
        const w = watch(page);
        const res = await page.goto(path);
        expect.soft(res?.status(), `${who} ${path}`).toBeLessThan(400);
        await page.waitForLoadState('networkidle').catch(() => {});
        await shot(page, `${dir}/${name}.png`);
        const problems = [...w.problems(), ...await layoutProblems(page), ...await tableChecks(page, `${dir}/${name}`), ...w.problems()];
        record(info, `admin-${who}`, name, problems);
        // Accessibility: issues in our own admin markup (crr-*) fail the test; Filament's own are recorded for the report.
        const a11y = await axe(page);
        record(info, `admin-${who}-a11y`, name, a11y);
        all.push(...[...problems, ...a11y.filter(p => p.detail.includes('crr-'))].map(p => ({ ...p, detail: `${name}: ${p.detail}` })));
      }
      expectNoProblems(all, `${who} sidebar pages`);
    });

    test('every record page and every action on it', async ({ page }, info) => {
      test.setTimeout(900_000);
      const dir = `qa/screenshots/${info.project.name}/${who}`;
      const all: Problem[] = [];
      for (const [name, path] of recordPages()) {
        if (who === 'staff' && /-edit$/.test(name)) continue;
        const w = watch(page);
        const res = await page.goto(path);
        expect.soft(res?.status(), `${who} ${path}`).toBeLessThan(400);
        await page.waitForLoadState('networkidle').catch(() => {});
        await shot(page, `${dir}/${name}.png`);
        const problems = [...w.problems(), ...await layoutProblems(page), ...await openEveryAction(page, path, `${dir}/${name}`), ...w.problems()];
        record(info, `admin-${who}`, name, problems);
        all.push(...problems.map(p => ({ ...p, detail: `${name}: ${p.detail}` })));
      }
      expectNoProblems(all, `${who} record pages`);
    });
  });
}

test.describe('staff permissions', () => {
  test.use({ storageState: AUTH.staff });
  test('owner-only pages answer 403 to counter staff', async ({ page }, info) => {
    const open: string[] = [];
    for (const path of [...OWNER_ONLY, `/admin/fleet/${ids.vehicle}/edit`, `/admin/fleet/types/${ids.class}/edit`, `/admin/extras/${ids.addon}/edit`]) {
      const res = await page.goto(path);
      if (res?.status() !== 403) open.push(`${path} → ${res?.status()}`);
    }
    // Owner-only items are not offered in the sidebar either.
    await page.goto('/admin');
    const nav = await page.locator('.fi-sidebar').innerText();
    for (const label of ['Reports', 'Staff', 'Stripe events']) if (nav.includes(label)) open.push(`sidebar shows ${label}`);
    record(info, 'admin-permissions', 'staff', open.map(o => ({ kind: 'staff-can-open', detail: o })));
    expect(open).toEqual([]);
  });
});

/** Search, sort, filter and paginate the table on a list page, if it has one. */
async function tableChecks(page: Page, prefix: string): Promise<Problem[]> {
  const out: Problem[] = [];
  const table = page.locator('.fi-ta').first();
  if (!await table.count()) return out;
  const search = page.locator('.fi-ta-search-field input').first();
  if (await search.isVisible().catch(() => false)) {
    await search.fill('zzz-no-such-row');
    await page.waitForTimeout(900);
    if (!await page.locator('.fi-ta-empty-state').isVisible().catch(() => false)) out.push({ kind: 'table-search', detail: 'searching for nonsense did not show the empty state' });
    await search.fill('');
    await page.waitForTimeout(700);
  }
  const sortable = page.locator('.fi-ta-header-cell-sort-btn').first();
  if (await sortable.isVisible().catch(() => false)) {
    await sortable.click();
    await page.waitForTimeout(700);
    await sortable.click();
    await page.waitForTimeout(700);
  }
  const filters = page.locator('.fi-ta-filters-trigger-action-ctn button, button[title="Filter"]').first();
  if (await filters.isVisible().catch(() => false)) {
    await filters.click();
    await page.waitForTimeout(500);
    await shot(page, `${prefix}-filters.png`);
    await page.keyboard.press('Escape');
  }
  const next = page.locator('.fi-pagination-next-btn').first();
  if (await next.isVisible().catch(() => false) && await next.isEnabled()) {
    await next.click();
    await page.waitForTimeout(700);
  }
  return out;
}

/**
 * Opens every header and section action on a record page: a modal is screenshotted and closed
 * without submitting; a link is followed and checked for errors, then we come back.
 */
async function openEveryAction(page: Page, path: string, prefix: string): Promise<Problem[]> {
  const out: Problem[] = [];
  const selector = '.fi-main :is(.fi-btn, .fi-link):not([href^="tel:"]):not([href^="mailto:"]):not([href^="sms:"])';
  const labels = (await page.locator(selector).allInnerTexts()).map(t => t.trim()).filter(Boolean);
  const seen = new Set<string>();
  for (const label of labels) {
    // Opening is safe; saving, submitting or destroying is not (the flows spec covers those).
    if (seen.has(label) || /^(delete|log ?out|sign out|call)$/i.test(label) || /^(save|create|submit|approve|confirm|send)\b/i.test(label)) continue;
    seen.add(label);
    const btn = page.locator(selector).filter({ hasText: label }).first();
    if (!await btn.isVisible().catch(() => false) || !await btn.isEnabled().catch(() => false)) continue;
    if (await btn.getAttribute('type') === 'submit') continue;
    const before = page.url();
    const [popup] = await Promise.all([page.waitForEvent('popup', { timeout: 1500 }).catch(() => null), btn.click({ timeout: 5000 }).catch(() => {})]);
    await page.waitForTimeout(900);
    const slug = label.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 40);
    if (popup) {
      await popup.waitForLoadState().catch(() => {});
      const status = await popup.evaluate(() => document.title).catch(() => '');
      if (/error|not found|server/i.test(status)) out.push({ kind: 'action-popup-error', detail: `${label}: ${status}` });
      await popup.close();
    } else if (page.url() !== before) {
      await shot(page, `${prefix}--${slug}.png`);
      await page.goto(path);
      await page.waitForLoadState('networkidle').catch(() => {});
    } else {
      const modal = page.locator('.fi-modal-window:visible').last();
      if (await modal.isVisible().catch(() => false)) {
        await shot(page, `${prefix}--${slug}.png`);
        await page.keyboard.press('Escape');
        await page.waitForTimeout(400);
        if (await modal.isVisible().catch(() => false)) await page.goto(path);
      }
    }
  }
  return out;
}
