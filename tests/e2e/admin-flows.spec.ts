import { test, expect, type Page } from '@playwright/test';
import { choose, modal, toast, action, nextStep, signAgreement as sign, runInspection as inspect } from './support/admin';
import { watch, record, shot, expectNoProblems, php, logSize, mailSince, fillCard, AUTH, OWNER, type Problem } from './support/qa';

// The counter flows, really carried out in the browser (Stripe TEST mode): a phone booking from
// "New booking" through pay link, signing on the iPad, pickup blocked until paid (cash + Pay on
// this iPad), the pickup inspection with a damage mark, the deposit hold, the return, keeping part
// of the deposit, and a refund. Plus the owner-only override on a booking that still owes money.
test.describe.configure({ mode: 'serial' });
test.use({ storageState: AUTH.owner });

const DIR = 'qa/screenshots/admin-flows';
let problems: Problem[] = [];
let reservationId = '';
let number = '';

const workspace = async (page: Page) => { await page.goto(`/admin/reservations/${reservationId}`); await page.waitForLoadState('networkidle'); };

test('new phone booking, then send the pay link', async ({ page }) => {
  const w = watch(page);
  const from = logSize();
  await page.goto('/admin/reservations/new');
  await page.getByRole('button', { name: /book it/i }).click();
  await expect(page.locator('.fi-fo-field-wrp-error-message, [data-validation-error]').first()).toBeVisible();
  await shot(page, `${DIR}/01-new-booking-errors.png`);

  // The first car type with one free for these dates (the QA data books some out).
  for (const car of ['Toyota Camry', 'Toyota Sienna', 'Ford Mustang', 'Jeep Wrangler', 'Chevrolet Tahoe', 'Nissan Rogue']) {
    await choose(page, 'Car type', car);
    await page.waitForTimeout(800);
    if (!await page.getByText('None free').isVisible()) break;
  }
  // Pickup and return keep their defaults (tomorrow → three days later, 10:00).
  await choose(page, 'Pickup place', /Our office/);
  const box = (name: string) => page.getByRole('textbox', { name, exact: true }).first();
  await box('Full name (as on the license)').fill('Riley Counter');
  await box('Email').fill('qa.phone@example.com');
  await box('Mobile').fill('(850) 555-0199');
  await box('Date of birth').fill('1987-05-06');
  await box('Home address').fill('77 Sample Ave');
  await box('City').fill('Fort Walton Beach');
  await box('State').fill('FL');
  await box('ZIP').fill('32548');
  await page.getByRole('button', { name: 'License issuing state' }).first().click();
  await page.getByRole('option', { name: 'Florida' }).filter({ visible: true }).first().click();
  await box('License expires').fill('2030-01-01');
  await box('Insurance provider').fill('Sample Mutual');
  await box('Policy number').fill('QA-778899');
  await box('Policy expires').fill('2030-01-01');
  await shot(page, `${DIR}/02-new-booking-filled.png`);
  await page.getByRole('button', { name: /book it/i }).click();
  await page.waitForURL(/\/admin\/reservations\/\d+$/, { timeout: 60_000 });
  reservationId = page.url().match(/(\d+)$/)![1];
  number = php(`echo App\\Models\\Reservation::findOrFail(${reservationId})->number;`);
  await shot(page, `${DIR}/03-phone-booking-workspace.png`);

  // The confirmation email went out with the pay link (toggle on by default).
  expect(mailSince(from), 'confirmation with pay link').toContain(`X-CRR-Booking: ${number}`);
  problems.push(...w.problems());
});


test('take the booking through the counter: car, license, cash, iPad payment, signing, pickup inspection', async ({ page }) => {
  test.setTimeout(600_000);
  const w = watch(page);
  const seen: string[] = [];
  for (let i = 0; i < 12; i++) {
    await workspace(page);
    const step = await nextStep(page);
    seen.push(step.slice(0, 60));
    await shot(page, `${DIR}/10-step-${String(i).padStart(2, '0')}.png`);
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
      await shot(page, `${DIR}/11-license-review.png`);
      await page.locator('[data-test^="approve-"]').first().click();
      await toast(page, /approved/i);
    } else if (/Balance .* due/.test(step) && !seen.some(s => /cash recorded/.test(s))) {
      // Owner-only override is offered; counter staff never see it (checked in the next test).
      await expect(action(page, 'Start pickup anyway')).toBeVisible();
      await action(page, 'Send pay link').click();
      await modal(page).getByRole('button', { name: /send link/i }).click();
      await toast(page, /sent|link/i);
      await action(page, 'Record cash payment').click();
      await modal(page).getByRole('textbox', { name: /amount received/i }).fill('50.00');
      await shot(page, `${DIR}/12-record-cash.png`);
      await modal(page).getByRole('button', { name: /save cash payment/i }).click();
      await toast(page, /Cash \$50\.00 recorded/);
      seen.push('cash recorded');
    } else if (/Balance .* due/.test(step)) {
      // The rest on the counter iPad, by card.
      const [pay] = await Promise.all([page.waitForEvent('popup', { timeout: 5000 }).catch(() => null), action(page, 'Pay on this iPad').click()]);
      const p = pay ?? page;
      await p.waitForLoadState();
      // It opens the renter's Manage My Booking (signed link) in a new tab.
      await p.locator('[data-test=pay-balance]').click();
      await expect(p.locator('[data-test=pay-now]')).toBeVisible({ timeout: 30_000 });
      await shot(p, `${DIR}/13-pay-on-ipad.png`);
      await fillCard(p, '4242424242424242');
      await p.locator('[data-test=pay-now]').click();
      await expect(p.locator('[data-test=pay-balance]')).toHaveCount(0, { timeout: 60_000 });
      if (pay) await pay.close();
    } else if (/sign the rental agreement/.test(step)) {
      await action(page, 'Sign on iPad').click();
      await page.waitForURL(/agreements\/\d+\/sign/);
      await signAgreement(page);
    } else if (/Ready for pickup/.test(step)) {
      await action(page, 'Start check-out').click();
      const cards = modal(page);
      if (await cards.isVisible().catch(() => false)) {
        await cards.getByRole('checkbox').check().catch(() => {});
        await cards.getByRole('button', { name: /start check-out/i }).click();
      }
      await page.waitForURL(/inspections\/\d+\/run/, { timeout: 60_000 });
      await runInspection(page, 'pickup', true);
    } else {
      break;
    }
  }
  record(test.info(), 'admin-flows', 'lifecycle', [{ kind: 'info', detail: seen.join(' → ') }]);
  expect(seen.join(' | ')).toMatch(/Out with the renter|Overdue/);
  problems.push(...w.problems());
});

test('return the car, keep part of the deposit, refund part of the rental', async ({ page }) => {
  test.setTimeout(300_000);
  const w = watch(page);
  await workspace(page);
  await action(page, 'Start check-in').click();
  const confirm = modal(page);
  if (await confirm.isVisible().catch(() => false)) await confirm.getByRole('button', { name: /start check-in/i }).click();
  await page.waitForURL(/inspections\/\d+\/run/, { timeout: 60_000 });
  await runInspection(page, 'return', true);

  // Charge the new damage on the return inspection, so the bill shows what is owed.
  const returnId = php(`echo App\\Models\\Inspection::where('reservation_id', ${reservationId})->where('type', 'return')->value('id');`);
  await page.goto(`/admin/inspections/${returnId}`);
  await page.evaluate(async () => { for (let y = 0; y < document.body.scrollHeight; y += 400) { window.scrollTo(0, y); await new Promise(r => setTimeout(r, 120)); } });
  await page.waitForLoadState('networkidle');
  const blank = await page.$$eval('main img', is => is.filter(i => !i.complete || i.naturalWidth === 0).map(i => i.alt || i.src.slice(-40)));
  expect.soft(blank, 'every pickup and return photo shows').toEqual([]);
  await shot(page, `${DIR}/36-return-inspection-view.png`);
  // The return charges (refuel) go on the bill.
  await action(page, 'Add these charges').click();
  await modal(page).getByRole('button', { name: 'Confirm' }).click();
  await toast(page, /\$30\.00 added to the bill/);

  await workspace(page);
  expect(await nextStep(page)).toMatch(/Decide on the deposit|Collect return charges/);
  await shot(page, `${DIR}/40-returned-workspace.png`);
  await action(page, 'Open Payments & deposits').click();
  await page.waitForURL(/admin\/payments/);
  await page.waitForLoadState('networkidle');
  await shot(page, `${DIR}/41-payments.png`);

  // Keep the $30 refuel charge from the $300 hold (real Stripe capture); the rest is released.
  await page.locator('.fi-ta-row').filter({ hasText: /deposit/i }).getByRole('button', { name: /Review|Keep or release/ }).first().click();
  await modal(page).getByLabel('Keep part or all for what is owed').check();
  await expect(modal(page).getByRole('textbox', { name: 'Keep' })).toBeVisible(); // the radio re-renders the form
  await page.waitForLoadState('networkidle');
  await modal(page).getByRole('textbox', { name: 'Keep' }).fill('30.00');
  await modal(page).getByRole('textbox', { name: 'Note' }).fill('Fuel 3/8 tank short');
  await shot(page, `${DIR}/42-deposit-keep.png`);
  await page.waitForLoadState('networkidle');
  await modal(page).getByRole('button', { name: 'Save decision' }).click();
  await toast(page, /Kept \$30\.00/);

  // Refund $20 of the card payment (real Stripe refund).
  await page.locator('.fi-ta-row').filter({ hasText: /\$434\.29/ }).getByRole('button', { name: 'Refund' }).first().click();
  await modal(page).getByRole('textbox', { name: 'Amount' }).fill('20.00');
  await modal(page).getByRole('combobox', { name: 'Why' }).selectOption({ index: 1 });
  await shot(page, `${DIR}/43-refund.png`);
  await modal(page).getByRole('button', { name: 'Send refund' }).click();
  await toast(page, /Refund sent · \$20\.00/);
  await shot(page, `${DIR}/44-after-refund.png`);

  const end = JSON.parse(php(`$r = App\\Models\\Reservation::findOrFail(${reservationId}); $d = $r->deposits()->latest('id')->first(); echo json_encode(['status' => $r->status->value, 'deposit' => $d?->status->value, 'kept' => $d?->captured_cents, 'refunded' => (int) $r->refunds()->sum('amount_cents')]);`));
  expect(end).toMatchObject({ status: 'returned', deposit: 'partially_captured', kept: 3000, refunded: 2000 });
  problems.push(...w.problems());
});

test('pickup with money owed: owner override, never offered to staff', async ({ browser }) => {
  // A confirmed booking with a car, an approved driver and money still owed (earlier tests may pay some off).
  const harper = php("echo App\\Models\\Reservation::where('status', 'confirmed')->where('balance_cents', '>', 0)->orderBy('id')->get()->first(fn ($r) => str_starts_with(App\\Domain\\Reservations\\ReservationProgress::for($r)->nextStep()['title'], 'Balance'))?->id;");
  expect(harper, 'a booking whose next step is the balance').not.toBe('');
  const staff = await browser.newPage({ storageState: AUTH.staff });
  await staff.goto(`/admin/reservations/${harper}`);
  await expect(staff.getByText(/Balance .* due/).first()).toBeVisible();
  await expect(staff.locator('.fi-main :is(.fi-btn, .fi-ac-grouped-action):visible').filter({ hasText: 'Start pickup anyway' })).toHaveCount(0);
  await shot(staff, `${DIR}/50-staff-blocked.png`);
  await staff.close();

  const owner = await browser.newPage({ storageState: AUTH.owner });
  await owner.goto(`/admin/reservations/${harper}`);
  await action(owner, 'Start pickup anyway').click();
  await modal(owner).getByRole('button', { name: 'Start pickup anyway' }).click();
  const reason = modal(owner).getByRole('textbox', { name: 'Reason' });
  expect(await reason.evaluate((t: HTMLTextAreaElement) => t.validity.valueMissing)).toBe(true); // a reason is required
  await modal(owner).getByRole('textbox', { name: 'Reason' }).fill('Renter paying the balance by phone this afternoon');
  await shot(owner, `${DIR}/51-owner-override.png`);
  await modal(owner).getByRole('button', { name: 'Start pickup anyway' }).click();
  await expect(modal(owner)).toBeHidden({ timeout: 30_000 });
  await owner.waitForLoadState('networkidle');
  await shot(owner, `${DIR}/52-after-override.png`);
  const saved = php(`$r = App\\Models\\Reservation::findOrFail(${harper}); echo $r->pickup_override_at ? 'yes '.$r->pickup_override_owed_cents : 'no';`);
  expect(saved).toMatch(/^yes \d+/);
  await owner.close();
});

test('deposit hold on another card: a declined card, then a good one', async ({ browser }) => {
  test.setTimeout(240_000);
  const avery = php("echo App\\Models\\Reservation::whereHas('customer', fn ($q) => $q->where('email', 'qa.airport@example.com'))->value('id');");
  const page = await browser.newPage({ storageState: AUTH.staff }); // counter staff can do this
  const w = watch(page);
  await page.goto(`/admin/reservations/${avery}`);
  await page.locator('.fi-header').getByRole('button', { name: 'Edit' }).click(); // the action lives in the Edit menu
  await action(page, 'Use another card for the deposit').click();
  const popup = page.waitForEvent('popup');
  await modal(page).getByRole('button', { name: 'Open the card form' }).click();
  const p = await popup;
  await p.waitForLoadState('load');
  await expect(p.getByText('Security deposit hold').first()).toBeVisible({ timeout: 30_000 });
  await shot(p, `${DIR}/60-deposit-card-form.png`);

  await fillCard(p, '4000000000000002');
  await p.locator('[data-test=pay-now]').click();
  await expect(p.getByText(/declined/i).first()).toBeVisible({ timeout: 60_000 });
  await shot(p, `${DIR}/61-deposit-card-declined.png`);

  await fillCard(p, '4242424242424242');
  await p.locator('[data-test=pay-now]').click();
  await expect.poll(() => php(`$r = App\\Models\\Reservation::findOrFail(${avery}); $d = $r->deposits()->latest('id')->first(); echo $d?->status->value.' '.$d?->payment?->stripe_payment_intent_id;`), { timeout: 90_000 })
    .toMatch(/^held pi_/);
  await p.waitForURL(u => !u.search.includes('payment_intent') && !u.pathname.includes('/paid'), { waitUntil: 'load', timeout: 60_000 });
  await shot(p, `${DIR}/62-deposit-card-held.png`);
  console.log('deposit card popup ended at', new URL(p.url()).pathname);
  await page.reload();
  await shot(page, `${DIR}/63-deposit-card-workspace.png`);
  await p.close();
  w.allow(/402|card_declined|declined/i);
  problems.push(...w.problems());
  await page.close();
});

test('settings: business details reject bad input, save good input, send a test email', async ({ page }) => {
  const w = watch(page);
  await page.goto('/admin/settings/business-details');
  const zip = page.getByRole('textbox', { name: /ZIP code/i });
  const legal = page.getByRole('textbox', { name: /Legal business name/i });
  const [oldZip, oldLegal] = [await zip.inputValue(), await legal.inputValue()];

  await legal.fill('');
  await zip.fill('ABCDE');
  await page.getByRole('button', { name: 'Save details' }).click();
  await expect(page.locator('.fi-fo-field-wrp-error-message, [data-validation-error]').first()).toBeVisible();
  await shot(page, `${DIR}/70-settings-invalid.png`);
  expect(php("echo app(App\\Domain\\Settings\\Policy::class)->value('business.postal_code');")).toBe(oldZip); // nothing saved

  await legal.fill('Sample Coast Rentals LLC');
  await zip.fill('32548');
  await page.getByRole('button', { name: 'Save details' }).click();
  await toast(page, 'Business details saved.');
  expect(php("echo app(App\\Domain\\Settings\\Policy::class)->value('business.legal_name');")).toBe('Sample Coast Rentals LLC');
  await shot(page, `${DIR}/71-settings-saved.png`);

  const before = logSize();
  await page.getByRole('button', { name: 'Send a test email' }).click();
  await modal(page).getByRole('button').filter({ hasNotText: /cancel/i }).last().click();
  await toast(page, /Test email sent to/);
  expect(mailSince(before)).toContain(OWNER.email);

  // Put the real values back for the PDFs that follow.
  await legal.fill(oldLegal);
  await zip.fill(oldZip);
  await page.getByRole('button', { name: 'Save details' }).click();
  await toast(page, 'Business details saved.');
  problems.push(...w.problems());
});

test.afterAll(async ({}, info) => {
  record(info, 'admin-flows', 'flows', problems);
  expectNoProblems(problems, 'admin flows');
});

const signAgreement = (page: Page) => sign(page, DIR);
const runInspection = (page: Page, kind: 'pickup' | 'return', markDamage: boolean) => inspect(page, kind, markDamage, DIR);
