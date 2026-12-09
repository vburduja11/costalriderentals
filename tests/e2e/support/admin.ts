import { expect, type Page, type Locator } from '@playwright/test';
import { shot } from './qa';

// Admin flow helpers shared by admin-flows.spec.ts and navigation.spec.ts.

/** Filament select (non-native): open it and pick the option. */
export async function choose(page: Page, label: string | RegExp, option: string | RegExp) {
  await page.getByRole('combobox', { name: label }).first().click();
  await page.getByRole('option', { name: option }).filter({ visible: true }).first().click();
}
export const modal = (page: Page): Locator => page.getByRole('dialog').or(page.getByRole('alertdialog')).last(); // getByRole skips hidden modals
export async function toast(page: Page, text: RegExp) {
  await expect(page.locator('.fi-no-notification').filter({ hasText: text }).first()).toBeVisible({ timeout: 30_000 });
}
/** A visible button or link in the page body (header actions, next-step buttons, grouped actions). */
export const action = (page: Page, label: string | RegExp) => page.locator('.fi-main :is(.fi-btn, .fi-link, .fi-ac-grouped-action):visible').filter({ hasText: label }).first();
/** The "Next step" panel title on the workspace. */
export const nextStep = async (page: Page) => (await page.getByText('Next step', { exact: true }).first().locator('xpath=..').innerText().catch(() => '')).replace(/\s+/g, ' ');

/** The iPad signing screen: initial every term, sign, submit. */
export async function signAgreement(page: Page, dir: string, signer = 'Riley Counter') {
  // 1. Hello → 2. Rules (initial each) → 3. Agree and sign.
  await shot(page, `${dir}/20-sign-hello.png`);
  await page.locator('[data-test=next]').click();
  const initials = page.locator('[data-test^="initial-"]');
  await expect(initials.first()).toBeVisible();
  for (let i = 0; i < await initials.count(); i++) {
    await initials.nth(i).scrollIntoViewIfNeeded();
    await initials.nth(i).click();
    await page.waitForTimeout(150);
  }
  await shot(page, `${dir}/21-sign-rules-initialed.png`);
  await page.locator('[data-test=next]').click();
  await expect(page.locator('[data-test=sign]')).toBeVisible();
  for (const box of await page.locator('.crr-sign__acks input[type=checkbox]').all()) await box.check();
  await page.locator('[data-test=signer-name]').fill(signer);
  await drawSignature(page);
  await shot(page, `${dir}/22-sign-ready.png`);
  await page.locator('[data-test=sign]').click();
  await expect(page.locator('[data-test=signed]')).toBeVisible({ timeout: 60_000 });
  await shot(page, `${dir}/23-signed.png`);
}

/** Draws a signature on the visible signature pad. */
export async function drawSignature(page: Page) {
  const pad = page.locator('canvas').filter({ visible: true }).first();
  await pad.scrollIntoViewIfNeeded();
  const b = (await pad.boundingBox())!;
  await page.mouse.move(b.x + 20, b.y + b.height / 2);
  await page.mouse.down();
  for (let x = 20; x < b.width - 20; x += 15) await page.mouse.move(b.x + x, b.y + b.height / 2 + Math.sin(x / 12) * 15);
  await page.mouse.up();
}

/** The inspection run: 1 photos, 2 miles & fuel, 3 quick check, 4 damage (return: compare photos), 5 sign. */
export async function runInspection(page: Page, kind: 'pickup' | 'return', markDamage: boolean, dir: string, odometer?: { pickup: string; return: string }) {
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
  await shot(page, `${dir}/30-${kind}-1-photos.png`);
  await next();

  await at(2);
  await page.locator('[data-test=odometer]').fill(kind === 'return' ? (odometer?.return ?? '90240') : (odometer?.pickup ?? '90000')); // above the last reading
  await page.locator('[data-test=odometer]').blur();
  await page.locator(`[data-test=fuel-${kind === 'return' ? 6 : 8}]`).click();
  await shot(page, `${dir}/31-${kind}-2-miles-fuel.png`);
  await next();

  await at(3);
  await page.locator('[data-test=all-good]').click();
  await shot(page, `${dir}/32-${kind}-3-quick-check.png`);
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
    await shot(page, `${dir}/33-${kind}-4-compared.png`);
  }
  if (markDamage && await page.locator('[data-test=add-damage]').isVisible()) {
    await page.locator('[data-test=add-damage]').click();
    const d = (await page.locator('[data-test=diagram]').boundingBox())!;
    await page.mouse.click(d.x + d.width * 0.3, d.y + d.height * 0.35);
    await page.locator('.crr-insp__types button').first().click();
    await page.locator('[data-test=damage-note]').fill('Small scratch, rear door');
    await page.locator('[data-test=damage-form] input[type=file]').setInputFiles('tests/e2e/fixtures/sample-license.jpg');
    await expect(page.getByText('✓ Photo added')).toBeVisible({ timeout: 30_000 });
    await shot(page, `${dir}/33-${kind}-4-damage-mark.png`);
    await page.locator('[data-test=save-damage]').click();
    await expect(page.locator('.crr-insp__known--new')).toBeVisible();
  }
  await shot(page, `${dir}/33-${kind}-4-damage.png`);
  if (kind === 'pickup') await page.locator('[data-test=no-new-damage]').click();
  else await next();

  await at(5);
  await drawSignature(page);
  await shot(page, `${dir}/34-${kind}-5-sign.png`);
  await page.locator('.crr-sign__foot [data-test=finish]').click();
  await expect(page.locator('[data-test=inspection-finished]')).toBeVisible({ timeout: 60_000 });
  await shot(page, `${dir}/35-${kind}-finished.png`);
}

/** "New booking" by phone: the first car type with a car free on the default dates. Returns the booking id. */
export async function createPhoneBooking(page: Page, renter: { name: string; email: string; phone: string }, dir: string, pickupInDays = 1): Promise<string> {
  await page.goto('/admin/reservations/new');
  const day = (n: number) => { const d = new Date(); d.setDate(d.getDate() + n); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}T10:00`; };
  // The first dates (from pickupInDays on, a week at a time) with a car type free: earlier specs book cars out.
  let free = false;
  for (let offset = pickupInDays; offset < pickupInDays + 35 && !free; offset += 7) {
    if (offset !== 1) { // the fields default to tomorrow → three days later, 10:00
      for (const [field, n] of [['pickup_at', offset], ['return_at', offset + 3]] as const) {
        const input = page.locator(`input[id$="${field}"]`).first();
        await input.fill(day(n));
        await input.blur();
      }
      await page.waitForLoadState('networkidle');
    }
    for (const car of ['Toyota Camry', 'Toyota Sienna', 'Ford Mustang', 'Jeep Wrangler', 'Chevrolet Tahoe', 'Nissan Rogue']) {
      await choose(page, 'Car type', car);
      await page.waitForTimeout(800);
      if (!await page.getByText('None free').isVisible()) { free = true; break; }
    }
  }
  await choose(page, 'Pickup place', /Our office/);
  const box = (name: string) => page.getByRole('textbox', { name, exact: true }).first();
  await box('Full name (as on the license)').fill(renter.name);
  await box('Email').fill(renter.email);
  await box('Mobile').fill(renter.phone);
  await box('Date of birth').fill('1985-03-14');
  await box('Home address').fill('12 Sample Lane');
  await box('City').fill('Fort Walton Beach');
  await box('State').fill('FL');
  await box('ZIP').fill('32548');
  await page.getByRole('button', { name: 'License issuing state' }).first().click();
  await page.getByRole('option', { name: 'Florida' }).filter({ visible: true }).first().click();
  await box('License expires').fill('2030-01-01');
  await box('Insurance provider').fill('Sample Mutual');
  await box('Policy number').fill('QA-NAV-001');
  await box('Policy expires').fill('2030-01-01');
  await shot(page, `${dir}/01-new-phone-booking.png`);
  await page.getByRole('button', { name: /book it/i }).click();
  // Saved (the workspace opens) or refused (a red notice, which fades after a few seconds).
  const refused = page.locator('.fi-no-notification.fi-color-danger, .fi-no-notification:has(.fi-color-danger)').first();
  await Promise.race([
    page.waitForURL(/\/admin\/reservations\/\d+$/, { timeout: 60_000 }),
    refused.waitFor({ timeout: 60_000 }).then(async () => { throw new Error(`New booking was refused: ${await refused.innerText()}`); }),
  ]);

  return page.url().match(/(\d+)$/)![1];
}
