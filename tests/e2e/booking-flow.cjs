// End-to-end check of the whole booking flow in a real browser, against a running local app
// with demo data and Stripe TEST keys: home → search → extras → drivers → review → payment
// (Stripe 4242 test card) → confirmation. Saves a full-page screenshot of every view and checks
// what each page must show. Run: npm run e2e  (E2E_BASE_URL defaults to http://localhost:8000)
const { chromium } = require('playwright');
const base = process.env.E2E_BASE_URL || 'http://localhost:8000';
const out = __dirname + '/screenshots';
require('fs').mkdirSync(out, { recursive: true });
const checks = [];
const ok = (name, cond) => { checks.push([name, !!cond]); console.log((cond ? 'PASS ' : 'FAIL ') + name); };

async function run(label, viewport, cls) {
  const browser = await chromium.launch();
  const page = await browser.newPage({ viewport });
  const errors = [];
  page.on('pageerror', e => errors.push(e.message));
  page.on('console', m => { if (m.type() === 'error' && !/stripe|favicon|r\.stripe|m\.stripe/i.test(m.text())) errors.push(m.text()); });
  const shot = async n => page.screenshot({ path: `${out}/${label}-${n}.png`, fullPage: true });
  const see = async (t, n) => ok(`${label}: ${n || t}`, await page.getByText(t, { exact: false }).first().waitFor({ state: 'visible', timeout: 10000 }).then(() => true).catch(() => false));

  await page.goto(base + '/');
  await see('Find Your Perfect Coastal Ride');
  ok(`${label}: logo image loads`, await page.locator('img[alt="Coastal Ride Rentals"]').first().evaluate(i => i.complete && i.naturalWidth > 0));
  await shot('1-home');

  await page.locator(label === 'desktop' ? '[data-test=search-desktop]' : '[data-test=search-phone]').click();
  await page.waitForURL(/\/book/);
  await see('Find your ride for the coast');
  await shot('2-step1');

  await page.locator(`[data-test=select-${cls}]`).click();
  await page.waitForURL(/extras/);
  await see('Enhance your trip');
  await page.locator('[data-test=add-booster-seat]').click();
  await see('Added × 1');
  await shot('3-step2-extras');

  await page.locator('[data-test=continue]').click();
  await page.waitForURL(/drivers/);
  const fields = { 'renter-full_name': 'Jordan Sample', 'renter-dob': '1990-04-02', 'renter-email': 'jordan@example.com',
    'renter-phone': '(850) 555-0100', 'renter-address_line1': '123 Example Street', 'renter-city': 'Fort Walton Beach',
    'renter-region': 'Florida', 'renter-zip': '32548', 'renter-license_expires': '2030-01-01',
    'renter-insurance_company': 'Sample Mutual', 'renter-insurance_policy': 'SM-123456-00', 'renter-insurance_expires': '2030-01-01' };
  for (const [k, v] of Object.entries(fields)) await page.locator(`[data-test=${k}]`).fill(v);
  await page.locator('[data-test=renter-license_region]').selectOption('Florida');
  await page.locator('#upload-renter-front').setInputFiles(__dirname + '/fixtures/sample-license.jpg');
  await page.getByText('Front of license uploaded').waitFor({ timeout: 20000 });
  ok(`${label}: license photo uploads`, true);
  await page.locator('[data-test=consent]').check();
  await page.locator('[data-test=age-confirmed]').check();
  await shot('4-step3-drivers');
  await page.locator('[data-test=continue]').click();
  await page.waitForURL(/review/);
  await see('Review your trip');
  await see('Rental requirements');
  await shot('5-step4-review');

  await page.locator('[data-test=acknowledge]').check();
  await page.locator('[data-test=continue]').click();
  await page.waitForURL(/payment/);
  await see('Secure payment');
  await see('How would you like to pay?');
  await see('Security deposit');
  const frame = page.frameLocator('iframe[title="Secure payment input frame"]');
  await frame.locator('[name="number"]').fill('4242424242424242', { timeout: 30000 });
  await frame.locator('[name="expiry"]').fill('12 / 34');
  await frame.locator('[name="cvc"]').fill('123');
  const zip = frame.locator('[name="postalCode"]');
  if (await zip.count()) await zip.fill('32548');
  await page.locator('[data-test=authorize]').check();
  await page.locator('[data-test=save-card]').check();
  await page.waitForTimeout(500);
  await shot('6-step5-payment');

  await page.locator('[data-test=pay]').click();
  await page.waitForURL(/confirmation/, { timeout: 60000 });
  await page.waitForSelector('[data-test=booked]', { timeout: 30000 });
  await see('See you on the coast, Jordan!');
  await see('Paid in full');
  await see('Visa •••• 4242');
  ok(`${label}: reservation number shown`, /CR-\d+/.test(await page.locator('[data-test=reservation-number]').innerText()));
  await shot('7-confirmation');

  ok(`${label}: no JavaScript errors`, errors.length === 0);
  if (errors.length) console.log(errors.join('\n'));
  await browser.close();
}

(async () => {
  try {
    if (!process.env.E2E_ONLY || process.env.E2E_ONLY === 'desktop') await run('desktop', { width: 1440, height: 900 }, process.env.E2E_DESKTOP_CLASS || 'suv');
    if (!process.env.E2E_ONLY || process.env.E2E_ONLY === 'mobile') await run('mobile', { width: 390, height: 844 }, process.env.E2E_MOBILE_CLASS || 'full-size-suv');
  } catch (e) { console.log('ERROR ' + e.message.split('\n').slice(0, 4).join(' | ')); ok('flow finished', false); }
  const failed = checks.filter(c => !c[1]).length;
  console.log(`\n${checks.length - failed}/${checks.length} checks passed`);
  process.exit(failed ? 1 : 0);
})();
