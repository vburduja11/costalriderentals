import { test, expect, type Page, type Browser } from '@playwright/test';
import { watch, record, shot, settle, expectNoProblems, php, fillCard, AUTH, type Problem } from './support/qa';
import { modal, toast, action, nextStep, choose, createPhoneBooking, signAgreement, runInspection } from './support/admin';

// Booking hub click-through, as owner and as counter staff (Stripe TEST mode): a phone booking, then
// from its number every related page and PDF and back again; two cards plus cash; pickup; return;
// a refund. Each step is screenshotted to qa/navigation/<role>/. Any dead link, 403/404/500 or
// missing PDF fails the run.

type Role = 'owner' | 'staff';
const RENTER: Record<Role, { name: string; email: string; phone: string; odo: { pickup: string; return: string } }> = {
  owner: { name: 'Riley Navigator', email: 'qa.nav.owner@example.com', phone: '(850) 555-0161', odo: { pickup: '120000', return: '120300' } },
  staff: { name: 'Sam Navigator', email: 'qa.nav.staff@example.com', phone: '(850) 555-0162', odo: { pickup: '150000', return: '150300' } },
};

// Earlier specs in a full run reopen system settings on the Setup page (value cleared, "Needs client
// approval"), and then the app rightly refuses new bookings. Put back the values the QA seed started with.
test.beforeAll(() => {
  php(`foreach (App\\Domain\\Settings\\PolicyCatalog::systemSettings() as $d) { if ($d->initialValue !== null) { App\\Models\\Setting::where('key', $d->key)->whereNull('value')->update(['value' => json_encode($d->initialValue), 'status' => App\\Domain\\Settings\\SettingStatus::Approved]); } } App\\Domain\\Settings\\Policy::flush();`);
});

for (const role of ['owner', 'staff'] as const) {
  test.describe(`booking hub as ${role}`, () => {
    test.describe.configure({ mode: 'serial' });
    test.use({ storageState: AUTH[role] });

    const DIR = `qa/navigation/${role}`;
    const problems: Problem[] = [];
    let id = '';
    let number = '';
    let n = 0;
    const snap = (page: Page, name: string) => shot(page, `${DIR}/${String(++n).padStart(2, '0')}-${name}.png`);
    const hub = async (page: Page) => { await page.goto(`/admin/reservations/${id}`); await settle(page); };

    test('create a phone booking and open it from its number', async ({ page }) => {
      const w = watch(page);
      id = await createPhoneBooking(page, RENTER[role], DIR, role === 'owner' ? 1 : 5);
      number = php(`echo App\\Models\\Reservation::findOrFail(${id})->number;`);
      n = 1;
      await snap(page, 'workspace-new');

      // From the number in the reservations list …
      await page.goto(`/admin/reservations?tab=all&search=${encodeURIComponent(number)}`);
      await settle(page);
      await snap(page, 'reservations-search');
      await page.locator('.fi-ta-row').filter({ hasText: number }).first().click();
      await expect(page).toHaveURL(new RegExp(`/admin/reservations/${id}$`));

      // … and from global search, typed the way it is printed.
      await page.goto('/admin');
      const search = page.locator('.fi-global-search-field input').first();
      await search.fill(`#${number}`);
      const result = page.locator('.fi-global-search-result-ctn a, .fi-global-search-result a').filter({ hasText: number }).first();
      await expect(result).toBeVisible({ timeout: 15_000 });
      await snap(page, 'global-search');
      await result.click();
      await expect(page).toHaveURL(new RegExp(`/admin/reservations/${id}$`));
      problems.push(...w.problems());
    });

    test('every link on the new booking works and leads back', async ({ page }) => {
      test.setTimeout(300_000);
      problems.push(...await crawl(page, id, number, DIR, () => ++n, 'new'));
    });

    test('take it through the counter: two cards and cash, license, signing, pickup', async ({ page }) => {
      test.setTimeout(600_000);
      const w = watch(page);
      let cards = 0;
      const seen: string[] = [];
      for (let i = 0; i < 14; i++) {
        await hub(page);
        const step = await nextStep(page);
        seen.push(step.slice(0, 50));
        if (/Assign a car/.test(step)) {
          await action(page, /Assign (or change )?(a )?car/).click();
          await choose(page, /car|vehicle/i, /CRR-\d+/);
          await modal(page).getByRole('button', { name: 'Assign', exact: true }).click();
          await toast(page, /assign|car/i);
        } else if (/driver's license/.test(step)) {
          await action(page, 'Review license').click();
          await page.waitForURL(/customers/);
          await page.locator('[data-test^="reveal-details-"]').first().click().catch(() => {});
          for (const box of await page.locator('[data-test^="check-"]:enabled').all()) await box.check();
          await page.locator('[data-test^="approve-"]').first().click();
          await toast(page, /approved/i);
        } else if (/Balance .* due/.test(step) && cards < 2) {
          // Part of the balance on a card, on the counter iPad (the renter's Manage My Booking).
          const [popup] = await Promise.all([page.waitForEvent('popup', { timeout: 5000 }).catch(() => null), action(page, 'Pay on this iPad').click()]);
          const p = popup ?? page;
          await p.waitForLoadState();
          await p.locator('[data-test=pay-part] summary').click();
          await p.locator('[data-test=part-amount]').fill('100.00');
          await p.locator('[data-test=pay-part-submit]').click();
          await expect(p.locator('[data-test=pay-now]')).toBeVisible({ timeout: 30_000 });
          await fillCard(p, cards === 0 ? '4242424242424242' : '5555555555554444');
          await shot(p, `${DIR}/${String(++n).padStart(2, '0')}-card-${cards + 1}.png`);
          const before = await p.getByText(/^Balance due: /).first().innerText();
          await p.locator('[data-test=pay-now]').click();
          // Back on Manage My Booking with $100 less to pay.
          await expect(p.getByText(/^Balance due: /).first()).not.toHaveText(before, { timeout: 60_000 });
          if (popup) await popup.close();
          cards++;
          // Wait for the webhook to land, then check the booking took it.
          await expect.poll(() => Number(php(`echo App\\Models\\Payment::where('reservation_id', ${id})->where('status', 'succeeded')->whereNull('voided_at')->count();`)), { timeout: 60_000 }).toBeGreaterThanOrEqual(cards);
        } else if (/Balance .* due/.test(step)) {
          await action(page, 'Take action').click();
          await page.locator('.fi-ac-grouped-action:visible, .fi-dropdown-list-item:visible').filter({ hasText: 'Record cash payment' }).first().click();
          await expect(modal(page).getByRole('textbox', { name: /amount received/i })).not.toHaveValue('');
          await snap(page, 'cash');
          await modal(page).getByRole('button', { name: /save cash payment/i }).click();
          await toast(page, /Cash \$[\d,.]+ recorded/);
        } else if (/sign the rental agreement/.test(step)) {
          await action(page, 'Sign on iPad').click();
          await page.waitForURL(/agreements\/\d+\/sign/);
          await signAgreement(page, DIR, RENTER[role].name);
        } else if (/Ready for pickup/.test(step)) {
          await action(page, 'Start check-out').click();
          // Either straight to the inspection, or first the card-name check (paid with two cards).
          const names = page.getByLabel(/Every card is in the renter/);
          await expect(names.or(page.locator('[data-test=inspection-step-1]')).first()).toBeVisible({ timeout: 60_000 });
          if (await names.isVisible()) {
            await names.check();
            await snap(page, 'check-card-names');
            await modal(page).getByRole('button', { name: /start check-out/i }).click();
          }
          await page.waitForURL(/inspections\/\d+\/run/, { timeout: 60_000 });
          await runInspection(page, 'pickup', false, DIR, RENTER[role].odo);
        } else {
          break;
        }
      }
      record(test.info(), 'navigation', `${role} lifecycle`, [{ kind: 'info', detail: seen.join(' → ') }]);
      const money = JSON.parse(php(`$r = App\\Models\\Reservation::findOrFail(${id}); echo json_encode(['status' => $r->status->value, 'balance' => $r->balance_cents, 'cards' => $r->payments()->whereNotNull('card_last4')->where('status', 'succeeded')->where('purpose', '!=', 'deposit_hold')->distinct()->pluck('card_last4')->all(), 'cash' => $r->payments()->where('method', 'cash')->count()]);`));
      expect(money).toMatchObject({ status: 'checked_out', balance: 0, cash: 1 });
      expect(money.cards).toEqual(expect.arrayContaining(['4242', '4444']));
      await hub(page);
      await snap(page, 'workspace-out');
      problems.push(...w.problems());
    });

    test('return the car', async ({ page }) => {
      test.setTimeout(300_000);
      const w = watch(page);
      await hub(page);
      await action(page, 'Start check-in').click();
      const confirm = modal(page);
      if (await confirm.isVisible().catch(() => false)) await confirm.getByRole('button', { name: /start check-in/i }).click();
      await page.waitForURL(/inspections\/\d+\/run/, { timeout: 60_000 });
      await runInspection(page, 'return', false, DIR, RENTER[role].odo);
      await hub(page);
      await snap(page, 'workspace-returned');
      expect(php(`echo App\\Models\\Reservation::findOrFail(${id})->status->value;`)).toBe('returned');
      problems.push(...w.problems());
    });

    test('refund part of a card payment', async ({ page, browser }) => {
      test.setTimeout(180_000);
      const w = watch(page);
      await hub(page);
      if (role === 'staff') {
        // Counter staff do not refund (spec I4: deposits and refunds are Owner/Manager): no Refund anywhere
        // on the booking for them (the Take action menu is hidden when it has nothing to offer). The owner does it.
        const menu = action(page, 'Take action');
        if (await menu.count()) await menu.click();
        await expect(page.locator('.fi-ac-grouped-action:visible, .fi-dropdown-list-item:visible').filter({ hasText: /^\s*Refund\s*$/ })).toHaveCount(0);
        await snap(page, 'no-refund-for-staff');
        await page.keyboard.press('Escape');
      }
      await refundAs(browser, id, number, DIR, () => ++n);
      expect(Number(php(`echo (int) App\\Models\\Refund::where('reservation_id', ${id})->sum('amount_cents');`))).toBe(1000);
      problems.push(...w.problems());
    });

    test('after the trip: every link, PDF and email on the booking works and leads back', async ({ page }) => {
      test.setTimeout(400_000);
      problems.push(...await crawl(page, id, number, DIR, () => ++n, 'done'));

      // The documents library finds every PDF of the booking by its number.
      await page.goto(`/admin/documents?search=${encodeURIComponent('#' + number)}`);
      await settle(page);
      await snap(page, 'documents-library');
      const kinds = await page.locator('.fi-ta-row').allInnerTexts();
      for (const k of ['Rental agreement', 'Pickup inspection report', 'Return inspection report', 'Payment receipt']) {
        expect(kinds.join('\n'), `${k} in the Documents library`).toContain(k);
      }

      // Emails sent: click one and see it.
      await hub(page);
      const firstEmail = page.locator('[data-test=emails] .fi-link').first();
      await firstEmail.click();
      await expect(modal(page).locator('iframe')).toBeVisible();
      await snap(page, 'email-preview');
      await page.keyboard.press('Escape');
    });

    test.afterAll(async ({}, info) => {
      record(info, 'navigation', role, problems);
      expectNoProblems(problems, `booking hub as ${role}`);
    });
  });
}

/** Refund $10 of the first card payment, as the owner, from Payments & deposits. */
async function refundAs(browser: Browser, id: string, number: string, dir: string, next: () => number) {
  const ctx = await browser.newContext({ storageState: AUTH.owner, viewport: { width: 1440, height: 900 } });
  const page = await ctx.newPage();
  await page.goto(`/admin/reservations/${id}`);
  await page.locator('.fi-main .fi-btn').filter({ hasText: 'Take action' }).first().click();
  await page.locator('.fi-ac-grouped-action:visible, .fi-dropdown-list-item:visible').filter({ hasText: /^\s*Refund\s*$/ }).first().click();
  await page.waitForURL(/admin\/payments/);
  await settle(page);
  await page.locator('.fi-ta-row').filter({ hasText: number }).filter({ hasText: '4242' }).getByRole('button', { name: 'Refund' }).first().click();
  await modal(page).getByRole('textbox', { name: 'Amount' }).fill('10.00');
  await modal(page).getByRole('combobox', { name: 'Why' }).selectOption({ index: 1 });
  await shot(page, `${dir}/${String(next()).padStart(2, '0')}-refund.png`);
  await modal(page).getByRole('button', { name: 'Send refund' }).click();
  await toast(page, /Refund sent · \$10\.00/);
  await ctx.close();
}

/**
 * Opens every link on the booking workspace: admin pages must load (< 400) and link back to the
 * booking, PDFs must be PDFs, photos images, Stripe links point at the test dashboard.
 */
async function crawl(page: Page, id: string, number: string, dir: string, next: () => number, tag: string): Promise<Problem[]> {
  const w = watch(page);
  const problems: Problem[] = [];
  const bookingPath = `/admin/reservations/${id}`;
  await page.goto(bookingPath);
  await settle(page);
  await shot(page, `${dir}/${String(next()).padStart(2, '0')}-workspace-${tag}.png`);
  // Breadcrumbs lead up to a whole list (default tab), not to a page about this booking: they must load,
  // but need not lead back.
  const links = await page.$$eval('.fi-main a[href]', as => as.map(a => ({ href: (a as HTMLAnchorElement).href, text: (a.textContent || '').trim().replace(/\s+/g, ' ').slice(0, 50), crumb: !!a.closest('.fi-breadcrumbs') })));
  const seen = new Set<string>();
  const origin = new URL(page.url()).origin;
  for (const { href, text, crumb } of links) {
    if (/^(tel|mailto|javascript):/.test(href) || href.endsWith('#') || seen.has(href.split('?')[0] + (href.includes('download=1') ? '?dl' : ''))) continue;
    seen.add(href.split('?')[0] + (href.includes('download=1') ? '?dl' : ''));
    if (href.startsWith('https://dashboard.stripe.com/')) {
      if (!/^https:\/\/dashboard\.stripe\.com\/test\/(payments\/pi_|refunds\/re_)/.test(href)) problems.push({ kind: 'stripe-link', detail: `${text}: ${href}` });
      continue;
    }
    if (!href.startsWith(origin)) { problems.push({ kind: 'external-link', detail: `${text}: ${href}` }); continue; }
    const path = new URL(href).pathname;
    if (/^\/admin\/(documents|document-for)\//.test(path)) {
      const res = await page.request.get(href);
      const body = await res.body();
      if (res.status() !== 200 || !String(res.headers()['content-type']).includes('application/pdf') || body.subarray(0, 5).toString() !== '%PDF-') {
        problems.push({ kind: 'document', detail: `${text}: ${res.status()} ${res.headers()['content-type']} ${path}` });
      }
      continue;
    }
    if (/^\/admin\/inspection-photos\//.test(path)) {
      const res = await page.request.get(href);
      if (res.status() !== 200 || !String(res.headers()['content-type']).startsWith('image/')) problems.push({ kind: 'photo', detail: `${res.status()} ${path}` });
      continue;
    }
    if (path === bookingPath || path === '/admin/login') continue;
    const res = await page.goto(href);
    const status = res?.status() ?? 0;
    if (status >= 400) { problems.push({ kind: `http-${status}`, detail: `${text}: ${path}` }); continue; }
    await settle(page);
    const slug = path.replace(/^\/(admin\/)?/, '').replace(/[^a-z0-9]+/gi, '-').replace(/-\d+(-|$)/g, '$1').slice(0, 40) || 'page';
    await shot(page, `${dir}/${String(next()).padStart(2, '0')}-${tag}-${slug}.png`);
    // Admin pages about this booking lead back to it.
    if (!crumb && path.startsWith('/admin/') && !/\/admin\/(reservations\/new|agreements\/\d+\/sign|inspections\/\d+\/run)/.test(path)) {
      const back = page.locator(`a[href$="${bookingPath}"], a[href*="${bookingPath}?"], a[href*="${bookingPath}#"]`).first();
      if (await back.count() === 0) { problems.push({ kind: 'no-way-back', detail: `${text}: ${path}` }); continue; }
      await back.click();
      await page.waitForURL(new RegExp(`${bookingPath}(\\?|#|$)`), { timeout: 30_000 }).catch(() => problems.push({ kind: 'way-back-broken', detail: path }));
    }
  }
  problems.push(...w.problems());
  return problems;
}
