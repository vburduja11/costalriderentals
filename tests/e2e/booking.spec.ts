import { test, expect, type Page } from '@playwright/test';
import { watch, record, shot, settle, axe, layoutProblems, expectNoProblems, fillCard, complete3ds, php, logSize, mailSince, type Problem } from './support/qa';

// The whole booking journey in a real browser with Stripe TEST cards:
// search → car → extras → drivers + license photo → review → payment → confirmation → email → Manage.
const CARD_OK = '4242424242424242';
const CARD_DECLINE = '4000000000000002';
const CARD_3DS = '4000002500003155';
const CARD_MC = '5555555555554444';

test.describe.configure({ mode: 'serial' });

async function journey(page: Page, project: string, opts: { delivery: boolean }) {
  const dir = `qa/screenshots/${project}`;
  const problems: Problem[] = [];
  const step = async (name: string) => {
    await settle(page);
    await shot(page, `${dir}/booking-${name}.png`);
    problems.push(...await layoutProblems(page), ...(await axe(page)).map(p => ({ ...p, detail: `${name}: ${p.detail}` })));
  };

  await page.goto('/');
  await page.locator(project === 'desktop' ? '[data-test=search-desktop]' : '[data-test=search-phone]').click();
  await page.waitForURL(/\/book/);

  // Each project and journey books its own week, so a full run never runs out of cars.
  const start = { desktop: 30, ipad: 45, mobile: 60 }[project as 'desktop'] ?? 75;
  const day = (n: number) => { const d = new Date(); d.setDate(d.getDate() + n); return d.toISOString().slice(0, 10); };
  const from = start + (opts.delivery ? 0 : 7);
  if (!await page.locator('#pickup-date').isVisible()) await page.locator('[data-test=edit-trip]').click(); // phones fold the trip away
  await page.locator('#pickup-date').fill(day(from));
  await page.locator('#return-date').fill(day(from + 3));
  await expect(page.locator('[data-test^="select-"]:visible').first()).toBeVisible();

  if (opts.delivery) {
    // Delivered to the airport, collected from a hotel: a different pickup and return place.
    await page.locator('[data-test=pickup-place]').selectOption({ label: 'Destin–Fort Walton Beach Airport (VPS)' });
    await page.locator('select[wire\\:model\\.live="returnPlaceId"]').selectOption({ label: 'Hotel or resort' });
    await page.locator('#return-address').fill('1 Sample Resort Dr, Destin');
    await page.locator('#return-address').blur();
    await page.locator('[data-test=return-zip]').fill('32541');
    await expect(page.locator('[data-test=place-problems]')).toHaveCount(0);
  }
  await step(opts.delivery ? '1-search-delivery' : '1-search');

  // The first car that is free for these dates (other QA bookings take some).
  await page.locator('[data-test^="select-"]:visible').first().click();
  await page.waitForURL(/extras/);
  await expect(page.getByText('Enhance your trip')).toBeVisible();
  await page.locator('[data-test=add-booster-seat]').click();
  await expect(page.locator('[data-test=qty-booster-seat]')).toHaveText('1');
  await step('2-extras');

  await page.locator('[data-test=continue]').click();
  await page.waitForURL(/drivers/);
  // Empty submit first: every required field says what it needs.
  await page.locator('[data-test=continue]').click();
  await expect(page.locator('[data-test=form-errors]')).toBeVisible();
  await shot(page, `${dir}/booking-3-drivers-errors.png`);
  const fields: Record<string, string> = {
    'renter-full_name': 'Jordan Sample', 'renter-dob': '1990-04-02', 'renter-email': `jordan.${project}@example.com`,
    'renter-phone': '(850) 555-0100', 'renter-address_line1': '123 Example Street', 'renter-city': 'Fort Walton Beach',
    'renter-region': 'Florida', 'renter-zip': '32548', 'renter-license_expires': '2030-01-01',
    'renter-insurance_company': 'Sample Mutual', 'renter-insurance_policy': 'SM-123456-00', 'renter-insurance_expires': '2030-01-01',
  };
  for (const [k, v] of Object.entries(fields)) await page.locator(`[data-test=${k}]`).fill(v);
  await page.locator('[data-test=renter-license_region]').selectOption('Florida');
  await page.locator('#upload-renter-front').setInputFiles('tests/e2e/fixtures/sample-license.jpg');
  await expect(page.getByText('Front of license uploaded')).toBeVisible({ timeout: 30_000 });
  await page.locator('[data-test=consent]').check();
  await page.locator('[data-test=age-confirmed]').check();
  await step('3-drivers');

  await page.locator('[data-test=continue]').click();
  await page.waitForURL(/review/);
  await expect(page.getByText('Review your trip')).toBeVisible();
  if (opts.delivery) await expect(page.getByText(/Delivery|delivery/).first()).toBeVisible();
  await step('4-review');
  await page.locator('[data-test=acknowledge]').check();
  await page.locator('[data-test=continue]').click();
  await page.waitForURL(/payment/);
  await expect(page.getByText('Secure payment', { exact: true }).first()).toBeVisible();
  return { problems, step, dir };
}

async function pay(page: Page, card: string) {
  await fillCard(page, card);
  await page.locator('[data-test=authorize]').check();
  await page.locator('[data-test=save-card]').check();
  await page.locator('[data-test=pay]').click();
}

test('book with delivery: declined card, then 3-D Secure, then confirmation email and Manage', async ({ page }, info) => {
  test.skip(info.project.name !== 'desktop', 'the full delivery journey runs on desktop; mobile books from the office');
  const w = watch(page);
  const from = logSize();
  const { problems, step, dir } = await journey(page, info.project.name, { delivery: true });

  await pay(page, CARD_DECLINE);
  await expect(page.locator('[data-test=card-error]')).toContainText(/declined/i, { timeout: 45_000 });
  await shot(page, `${dir}/booking-5-payment-declined.png`);

  await fillCard(page, CARD_3DS);
  await page.locator('[data-test=pay]').click();
  await complete3ds(page);
  await page.waitForURL(/confirmation/, { timeout: 90_000 });
  await expect(page.locator('[data-test=booked]')).toBeVisible({ timeout: 45_000 });
  const number = (await page.locator('[data-test=reservation-number]').innerText()).match(/CR-\d+/)![0];
  await step('6-confirmation');

  // The booking is stored with both places and the delivery fee line.
  const saved = JSON.parse(php(`$r = App\\Models\\Reservation::with(['pickupPlace','returnPlace','lines'])->where('number', '${number}')->firstOrFail(); echo json_encode(['status' => $r->status->value, 'pickup' => $r->pickupPlace?->type?->value, 'return' => $r->returnPlace?->type?->value, 'balance' => $r->balance_cents, 'kinds' => $r->lines->pluck('kind')->map->value->values()]);`));
  expect(saved).toMatchObject({ status: 'confirmed', pickup: 'airport', return: 'hotel', balance: 0 });
  expect(saved.kinds).toEqual(expect.arrayContaining(['rental', 'addon']));
  expect.soft(saved.kinds.some((k: string) => k === 'delivery' || k === 'collection'), 'delivery / collection fee line').toBe(true);

  // Confirmation email (mail goes to the log in the QA run).
  const mail = mailSince(from);
  expect(mail, 'confirmation email for this booking').toContain(`X-CRR-Booking: ${number}`);
  expect(mail).toContain('X-CRR-Email: BookingConfirmed');

  // Manage My Booking from the confirmation page.
  const manage = page.locator('[data-test=manage-link]');
  if (await manage.count()) {
    await manage.first().click();
    await expect(page.locator('[data-test=manage-title], [data-test=send-code]').first()).toBeVisible();
    await shot(page, `${dir}/booking-7-manage.png`);
  }

  problems.push(...w.problems());
  record(info, 'booking', 'delivery-journey', problems);
  expectNoProblems(problems, 'delivery journey');
});

test('book at the office with the 4242 card', async ({ page }, info) => {
  const w = watch(page);
  const { problems, step } = await journey(page, info.project.name, { delivery: false });
  await step('5-payment');
  await pay(page, CARD_OK);
  await page.waitForURL(/confirmation/, { timeout: 90_000 });
  await expect(page.locator('[data-test=booked]')).toBeVisible({ timeout: 45_000 });
  await expect(page.getByText('Paid in full')).toBeVisible();
  await expect(page.getByText(/Visa •••• 4242/)).toBeVisible();
  await step('6-confirmation-office');
  problems.push(...w.problems());
  record(info, 'booking', 'office-journey', problems);
  expectNoProblems(problems, 'office journey');
});

test('Manage My Booking: pay part of the balance with one card and the rest with another', async ({ page }, info) => {
  test.skip(info.project.name !== 'desktop', 'once is enough');
  const w = watch(page);
  const dir = `qa/screenshots/${info.project.name}`;
  const [number, email, balance] = php("$r = App\\Models\\Reservation::whereHas('customer', fn ($q) => $q->where('email', 'qa.hotel@example.com'))->firstOrFail(); echo $r->number.' '.$r->customer->email.' '.$r->balance_cents;").split(' ');
  expect(Number(balance)).toBeGreaterThan(5000);

  const from = logSize();
  await page.goto('/manage');
  await page.locator('[data-test=number]').fill(number);
  await page.locator('[data-test=contact]').fill(email);
  await page.locator('[data-test=send-code]').click();
  await expect(page.locator('[data-test=digit-0]')).toBeVisible();
  await page.locator('[data-test=digit-0]').fill(mailSince(from).match(/Your[ _]code:[ _](\d{6})/)![1]);
  await page.locator('[data-test=verify]').click();
  await page.waitForURL(/\/manage\/[^/]+$/);
  await shot(page, `${dir}/manage-1-balance-due.png`);

  // Invalid part amounts.
  await page.locator('[data-test=pay-part] summary').click();
  await page.locator('[data-test=part-amount]').fill('abc');
  await page.locator('[data-test=pay-part-submit]').click();
  await expect(page.getByText('Enter an amount like 150 or 150.50.')).toBeVisible();
  await page.locator('[data-test=part-amount]').fill(String(Number(balance) / 100 + 50));
  await page.locator('[data-test=pay-part-submit]').click();
  await expect(page.getByText(/Enter between \$1\.00 and/)).toBeVisible();
  await shot(page, `${dir}/manage-2-part-invalid.png`);

  // First card: $20.00.
  await page.locator('[data-test=part-amount]').fill('20');
  await page.locator('[data-test=pay-part-submit]').click();
  await expect(page.locator('[data-test=pay-now]')).toBeVisible();
  await fillCard(page, CARD_OK);
  await page.locator('[data-test=pay-now]').click();
  await expect(page.locator('[data-test=pay-balance]')).toContainText(`$${((Number(balance) - 2000) / 100).toFixed(2)}`, { timeout: 60_000 });
  await shot(page, `${dir}/manage-3-part-paid.png`);

  // Second card: the rest.
  await page.locator('[data-test=pay-balance]').click();
  await expect(page.locator('[data-test=pay-now]')).toBeVisible();
  await fillCard(page, CARD_MC);
  await page.locator('[data-test=pay-now]').click();
  await expect(page.locator('[data-test=pay-balance]')).toHaveCount(0, { timeout: 60_000 });
  await shot(page, `${dir}/manage-4-paid-in-full.png`);

  const paid = JSON.parse(php(`$r = App\\Models\\Reservation::where('number', '${number}')->firstOrFail(); echo json_encode(['balance' => $r->balance_cents, 'cards' => $r->payments()->where('status', 'succeeded')->pluck('card_last4')->values()]);`));
  expect(paid.balance).toBe(0);
  expect(paid.cards).toEqual(expect.arrayContaining(['4242', '4444']));

  const problems = w.problems();
  record(info, 'booking', 'manage-split-payment', problems);
  expectNoProblems(problems, 'manage split payment');
});
