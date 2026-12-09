import { test as setup, expect } from '@playwright/test';
import { execSync } from 'node:child_process';
import { mkdirSync, rmSync, writeFileSync } from 'node:fs';
import { QA_DB_ENV } from './support/env';
import { OWNER, STAFF, AUTH, logSize } from './support/qa';

// Fresh QA database (coastal_ride_test only: the QaSeeder refuses anything else), then a saved
// login for the owner and for counter staff.
setup('migrate and seed the QA database', async () => {
  // QA_KEEP_DB=1 reuses the last QA database (quicker reruns while writing a spec).
  if (process.env.QA_KEEP_DB) return;
  const env = { ...process.env, ...QA_DB_ENV };
  execSync('php artisan migrate:fresh --force --no-interaction', { env, stdio: 'pipe' });
  execSync('php artisan db:seed --class=QaSeeder --force --no-interaction', { env, stdio: 'pipe' });
  // Rate-limit counters and code cooldowns live in files, not the database: start them fresh too.
  execSync('php artisan cache:clear limiter --no-interaction', { env, stdio: 'pipe' });
  for (const dir of ['qa/screenshots', 'qa/findings']) rmSync(dir, { recursive: true, force: true });
  mkdirSync('qa/findings', { recursive: true });
  // Where this run's mail starts in the log (emails carry PDFs, so a run writes hundreds of MB).
  writeFileSync('qa/findings/.log-start', String(logSize()));
});

for (const [who, user] of [['owner', OWNER], ['staff', STAFF]] as const) {
  setup(`log in as ${who}`, async ({ page }) => {
    await page.goto('/admin/login');
    await page.getByLabel('Email address').fill(user.email);
    await page.getByRole('textbox', { name: 'Password' }).fill(user.password);
    await page.getByRole('button', { name: /sign in/i }).click();
    await expect(page).toHaveURL(/\/admin(?!\/login)/);
    await page.context().storageState({ path: AUTH[who] });
  });
}
