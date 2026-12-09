import { test, expect } from '@playwright/test';
import { watch, record, shot, expectNoProblems, php, logSize, mailSince, runLogStart } from './support/qa';

// Forms: empty, invalid, then valid input, with the validation message each shows.
test('contact form', async ({ page }, info) => {
  const w = watch(page);
  await page.goto('/contact');
  const send = page.locator('[data-test=contact-send]');

  // Empty: the browser's required check stops the submit; bypass it to see the server messages.
  await page.locator('form').first().evaluate(f => f.setAttribute('novalidate', ''));
  await send.click();
  await expect(page.locator('.field-error').first()).toBeVisible();
  await shot(page, `qa/screenshots/${info.project.name}/form-contact-empty.png`);

  await page.locator('[data-test=contact-name]').fill('Jordan Sample');
  await page.locator('[data-test=contact-email]').fill('not-an-email');
  await page.locator('[data-test=contact-message]').fill('Hello');
  await send.click();
  await expect(page.locator('.field-error', { hasText: /email/i })).toBeVisible();
  await shot(page, `qa/screenshots/${info.project.name}/form-contact-invalid.png`);

  const from = logSize();
  await page.locator('[data-test=contact-email]').fill('jordan.sample@example.com');
  await page.locator('[data-test=contact-message]').fill('Can I add a child seat to my booking?');
  await send.click();
  await expect(page.locator('[data-test=contact-sent]')).toBeVisible();
  await shot(page, `qa/screenshots/${info.project.name}/form-contact-sent.png`);
  expect(mailSince(from), 'the message reaches the office inbox (mail log)').toContain('Can I add a child seat');

  const problems = w.problems();
  record(info, 'forms', 'contact', problems);
  expectNoProblems(problems, 'contact form');
});

test('manage my booking lookup and code', async ({ page }, info) => {
  const w = watch(page);
  const [number, email] = php("$r = App\\Models\\Reservation::whereHas('customer', fn ($q) => $q->where('email', 'qa.hotel@example.com'))->firstOrFail(); echo $r->number.' '.$r->customer->email;").split(' ');
  await page.goto('/manage');
  const sendCode = page.locator('[data-test=send-code]');

  await sendCode.click();
  await expect(page.getByText('Enter your reservation number.')).toBeVisible();
  await expect(page.getByText('Enter the email or mobile on the booking.')).toBeVisible();
  await shot(page, `qa/screenshots/${info.project.name}/form-manage-empty.png`);

  await page.locator('[data-test=number]').fill('CR-99999');
  await page.locator('[data-test=contact]').fill('nobody@example.com');
  await sendCode.click();
  await expect(page.getByText(/couldn.t find that booking/)).toBeVisible();
  await shot(page, `qa/screenshots/${info.project.name}/form-manage-not-found.png`);

  const from = logSize();
  await page.locator('[data-test=number]').fill(number.toLowerCase());
  await page.locator('[data-test=contact]').fill(email.toUpperCase());
  await sendCode.click();
  await expect(page.locator('[data-test=digit-0]')).toBeVisible();
  await expect(page.locator('[data-test=digit-0]'), 'the first digit box takes the focus').toBeFocused();
  const countdown = await page.getByText(/Resend code in/).innerText();
  await page.waitForTimeout(2200);
  expect(await page.getByText(/Resend code in/).innerText(), 'the resend countdown ticks').not.toBe(countdown);
  await page.locator('[data-test=digit-0]').fill('000000');
  await page.locator('[data-test=verify]').click();
  await expect(page.getByText(/code is not right/)).toBeVisible();
  await shot(page, `qa/screenshots/${info.project.name}/form-manage-wrong-code.png`);

  // The newest code emailed for this booking. A code sent earlier in the run is still valid,
  // and the app rightly does not send another during the resend cooldown.
  const recent = mailSince(Math.min(from, runLogStart())); // any code sent for it this run
  const codes = [...recent.matchAll(/Subject: Your code: (\d{6})[\s\S]{0,1500}?open booking \*\*(CR-\d+)\*\*/g)].filter(m => m[2] === number);
  const code = codes.at(-1)?.[1];
  expect(code, 'the code email is sent').toBeTruthy();
  await page.locator('[data-test=digit-0]').fill(code!);
  await page.locator('[data-test=verify]').click();
  await page.waitForURL(/\/manage\/[^/]+$/);
  await expect(page.locator('[data-test=manage-title]')).toBeVisible();
  await shot(page, `qa/screenshots/${info.project.name}/manage-booking.png`);

  const problems = w.problems();
  record(info, 'forms', 'manage-lookup', problems);
  expectNoProblems(problems, 'manage lookup');
});

test('booking search: invalid dates and places', async ({ page }, info) => {
  const w = watch(page);
  await page.goto('/book');
  await page.locator('#return-date').fill(await page.locator('#pickup-date').inputValue());
  await page.locator('select[aria-label="Return time"]').selectOption({ index: 0 });
  await page.locator('select[aria-label="Pickup time"]').selectOption({ index: 1 });
  await expect(page.locator('[data-test=date-problems]')).toBeVisible();
  await shot(page, `qa/screenshots/${info.project.name}/form-search-bad-dates.png`);

  await page.goto('/book');
  await page.locator('[data-test=pickup-place]').selectOption({ label: 'Any address (home, rental, office)' });
  await expect(page.locator('[data-test=place-problems]')).toContainText('ZIP');
  await page.locator('[data-test=pickup-zip]').fill('99999');
  await expect(page.locator('[data-test=place-problems]')).toContainText('don’t deliver');
  await shot(page, `qa/screenshots/${info.project.name}/form-search-bad-zip.png`);

  const problems = w.problems();
  record(info, 'forms', 'search', problems);
  expectNoProblems(problems, 'search form');
});
