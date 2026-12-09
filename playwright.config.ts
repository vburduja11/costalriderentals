import { defineConfig, devices } from '@playwright/test';
import { execSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { QA_DB_ENV } from './tests/e2e/support/env';

/**
 * QA suite: `npx playwright test`.
 *
 * Starts `php artisan serve` on 127.0.0.1:8001 against the separate MySQL database
 * coastal_ride_test (migrated fresh and filled by Database\Seeders\QaSeeder in the setup
 * project), with mail to the log, MFA off for the QA logins and jobs run inline. If the
 * Stripe CLI is installed, `stripe listen` forwards TEST-mode webhooks to the server.
 * Screenshots, PDFs and emails land in qa/; qa/index.html is the gallery.
 */
const PORT = 8001;
const BASE_URL = `http://127.0.0.1:${PORT}`;

const dotenv = Object.fromEntries(
  readFileSync('.env', 'utf8').split('\n')
    .map(l => l.match(/^([A-Z0-9_]+)=(.*)$/))
    .filter(Boolean)
    .map(m => [m![1], m![2].replace(/^"(.*)"$/, '$1')]),
);
const stripeSecret = dotenv.STRIPE_SECRET || '';
if (stripeSecret && !stripeSecret.startsWith('sk_test_')) {
  throw new Error('The QA suite only runs with Stripe TEST keys (sk_test_…).');
}

// The webhook signing secret `stripe listen` will use, so the server can verify forwarded events.
let webhookSecret = '';
try {
  if (stripeSecret) {
    webhookSecret = execSync(`stripe listen --print-secret --api-key ${stripeSecret}`, { stdio: ['ignore', 'pipe', 'ignore'], timeout: 30000 })
      .toString().trim();
  }
} catch { /* no Stripe CLI: payments still work, webhook-only checks are skipped */ }

const QA_ENV = {
  ...QA_DB_ENV,
  APP_URL: BASE_URL,
  ...(webhookSecret ? { STRIPE_WEBHOOK_SECRET: webhookSecret } : {}),
};

const desktop = { viewport: { width: 1440, height: 900 } };
const ipad = { ...devices['iPad (gen 7) landscape'], viewport: { width: 1024, height: 768 }, defaultBrowserType: 'chromium' as const };
const mobile = { ...devices['iPhone 13'], viewport: { width: 390, height: 844 }, defaultBrowserType: 'chromium' as const };

export default defineConfig({
  testDir: 'tests/e2e',
  testMatch: /.*\.(spec|setup)\.ts$/,
  outputDir: 'test-results',
  fullyParallel: false,
  workers: 1,
  timeout: 120_000,
  expect: { timeout: 15_000 },
  reporter: [['list'], ['json', { outputFile: 'qa/results.json' }], ['html', { outputFolder: 'playwright-report', open: 'never' }]],
  use: {
    baseURL: BASE_URL,
    trace: 'retain-on-failure',
    actionTimeout: 20_000,
    screenshot: 'only-on-failure',
    timezoneId: 'America/Chicago',
    locale: 'en-US',
  },
  projects: [
    { name: 'setup', testMatch: /global\.setup\.ts/ },
    { name: 'desktop', use: desktop, dependencies: ['setup'], testMatch: /(site|forms|booking)\.spec\.ts/ },
    { name: 'ipad', use: ipad, dependencies: ['setup'], testMatch: /site\.spec\.ts/ },
    { name: 'mobile', use: mobile, dependencies: ['setup'], testMatch: /(site|booking)\.spec\.ts/ },
    { name: 'admin-desktop', use: desktop, dependencies: ['setup'], testMatch: /admin(-flows)?\.spec\.ts/ },
    { name: 'navigation', use: desktop, dependencies: ['setup'], testMatch: /navigation\.spec\.ts/ },
    { name: 'admin-ipad', use: ipad, dependencies: ['setup'], testMatch: /admin\.spec\.ts/ },
    { name: 'documents', use: desktop, dependencies: ['setup'], testMatch: /documents\.spec\.ts/ },
  ],
  webServer: [
    {
      command: `php artisan serve --host=127.0.0.1 --port=${PORT} --no-reload`,
      url: `${BASE_URL}/up`,
      env: { ...QA_ENV, PHP_CLI_SERVER_WORKERS: '6' },
      reuseExistingServer: false,
      timeout: 60_000,
      stdout: 'ignore',
    },
    ...(webhookSecret ? [{
      command: `stripe listen --api-key ${stripeSecret} --events payment_intent.succeeded,payment_intent.payment_failed,payment_intent.canceled,payment_intent.processing,payment_intent.requires_action,payment_intent.amount_capturable_updated,charge.refunded,refund.updated,refund.failed --forward-to ${BASE_URL}/stripe/webhook`,
      wait: { stderr: /Ready!/ },
      reuseExistingServer: false,
      timeout: 60_000,
    }] : []),
  ],
});
