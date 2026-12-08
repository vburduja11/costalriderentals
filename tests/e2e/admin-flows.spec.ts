import { test, expect, type Page, type Locator } from '@playwright/test';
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

/** Filament select (non-native): open it and pick the option. */
async function choose(page: Page, label: string | RegExp, option: string | RegExp) {
  await page.getByRole('combobox', { name: label }).first().click();
  await page.getByRole('option', { name: option }).filter({ visible: true }).first().click();
}
const modal = (page: Page): Locator => page.getByRole('dialog').or(page.getByRole('alertdialog')).last(); // getByRole skips hidden modals
async function toast(page: Page, text: RegExp) {
  await expect(page.locator('.fi-no-notification').filter({ hasText: text }).first()).toBeVisible({ timeout: 30_000 });
}
const workspace = async (page: Page) => { await page.goto(`/admin/reservations/${reservationId}`); await page.waitForLoadState('networkidle'); };
const action = (page: Page, label: string | RegExp) => page.locator('.fi-main :is(.fi-btn, .fi-link, .fi-ac-grouped-action):visible').filter({ hasText: label }).first();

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

/** The "Next step" panel title on the workspace. */
const nextStep = async (page: Page) => (await page.getByText('Next step', { exact: true }).first().locator('xpath=..').innerText().catch(() => '')).replace(/\s+/g, ' ');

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

/** The iPad signing screen: initial every term, sign, submit. */
async function signAgreement(page: Page) {
  // 1. Hello → 2. Rules (initial each) → 3. Agree and sign.
  await shot(page, `${DIR}/20-sign-hello.png`);
  await page.locator('[data-test=next]').click();
  const initials = page.locator('[data-test^="initial-"]');
  await expect(initials.first()).toBeVisible();
  for (let i = 0; i < await initials.count(); i++) {
    await initials.nth(i).scrollIntoViewIfNeeded();
    await initials.nth(i).click();
    await page.waitForTimeout(150);
  }
  await shot(page, `${DIR}/21-sign-rules-initialed.png`);
  await page.locator('[data-test=next]').click();
  await expect(page.locator('[data-test=sign]')).toBeVisible();
  for (const box of await page.locator('.crr-sign__acks input[type=checkbox]').all()) await box.check();
  await page.locator('[data-test=signer-name]').fill('Riley Counter');
  await drawSignature(page);
  await shot(page, `${DIR}/22-sign-ready.png`);
  await page.locator('[data-test=sign]').click();
  await expect(page.locator('[data-test=signed]')).toBeVisible({ timeout: 60_000 });
  await shot(page, `${DIR}/23-signed.png`);
}

/** Draws a signature on the visible signature pad. */
async function drawSignature(page: Page) {
  const pad = page.locator('canvas').filter({ visible: true }).first();
  await pad.scrollIntoViewIfNeeded();
  const b = (await pad.boundingBox())!;
  await page.mouse.move(b.x + 20, b.y + b.height / 2);
  await page.mouse.down();
  for (let x = 20; x < b.width - 20; x += 15) await page.mouse.move(b.x + x, b.y + b.height / 2 + Math.sin(x / 12) * 15);
  await page.mouse.up();
}

/** The inspection run: 1 photos, 2 miles & fuel, 3 quick check, 4 damage (return: compare photos), 5 sign. */
async function runInspection(page: Page, kind: 'pickup' | 'return', markDamage: boolean) {
  const at = (n: number) => expect(page.locator(`[data-test=inspection-step-${n}]`)).toBeVisible({ timeout: 30_000 });
  const next = () => page.locator('.crr-sign__foot [data-test=next]').click();

  await at(1);
  const tiles = page.locator('[data-test^="photo-"]');
  for (let i = 0; i < await tiles.count(); i++) {
    const tile = tiles.nth(i);
    if (await tile.evaluate(t => t.classList.contains('is-done'))) continue;
    await tile.locator('input[type=file]').setInputFiles('tests/e2e/fixtures/sample-license.jpg');
    await expect(tile).toHaveClass(/is-done/, { timeout: 30_000 }); // one at a time, like staff
  }
  await shot(page, `${DIR}/30-${kind}-1-photos.png`);
  await next();

  await at(2);
  await page.locator('[data-test=odometer]').fill(kind === 'return' ? '90240' : '90000'); // above the last reading
  await page.locator('[data-test=odometer]').blur();
  await page.locator(`[data-test=fuel-${kind === 'return' ? 6 : 8}]`).click();
  await shot(page, `${DIR}/31-${kind}-2-miles-fuel.png`);
  await next();

  await at(3);
  await page.locator('[data-test=all-good]').click();
  await shot(page, `${DIR}/32-${kind}-3-quick-check.png`);
  await next();

  await at(4);
  if (kind === 'return') {
    // Compare each pickup photo with the return photo.
    const footerNext = page.locator('.crr-sign__foot [data-test=next]');
    for (let i = 0; i < 16 && !await footerNext.isVisible(); i++) {
      const counter = await page.locator('.crr-sign__count').innerText();
      await page.locator('[data-test=same]').click(); // moves on to the next photo by itself
      await expect(async () => {
        expect(await footerNext.isVisible() || await page.locator('.crr-sign__count').innerText() !== counter).toBe(true);
      }).toPass({ timeout: 15_000 });
    }
    await shot(page, `${DIR}/33-${kind}-4-compared.png`);
  }
  if (markDamage && await page.locator('[data-test=add-damage]').isVisible()) {
    await page.locator('[data-test=add-damage]').click();
    const d = (await page.locator('[data-test=diagram]').boundingBox())!;
    await page.mouse.click(d.x + d.width * 0.3, d.y + d.height * 0.35);
    await page.locator('.crr-insp__types button').first().click();
    await page.locator('[data-test=damage-note]').fill('Small scratch, rear door');
    await page.locator('[data-test=damage-form] input[type=file]').setInputFiles('tests/e2e/fixtures/sample-license.jpg');
    await expect(page.getByText('✓ Photo added')).toBeVisible({ timeout: 30_000 });
    await shot(page, `${DIR}/33-${kind}-4-damage-mark.png`);
    await page.locator('[data-test=save-damage]').click();
    await expect(page.locator('.crr-insp__known--new')).toBeVisible();
  }
  await shot(page, `${DIR}/33-${kind}-4-damage.png`);
  if (kind === 'pickup') await page.locator('[data-test=no-new-damage]').click();
  else await next();

  await at(5);
  await drawSignature(page);
  await shot(page, `${DIR}/34-${kind}-5-sign.png`);
  await page.locator('.crr-sign__foot [data-test=finish]').click();
  await expect(page.locator('[data-test=inspection-finished]')).toBeVisible({ timeout: 60_000 });
  await shot(page, `${DIR}/35-${kind}-finished.png`);
}
