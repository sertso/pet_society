// Phone screenshots of a bonded cat living in the yard and the naming dialog.
// Needs: API on :8000, client on :5173. Usage: node scripts/screenshots-residents.mjs OUT_DIR [cat_slug]
import { createRequire } from 'node:module';
const { chromium, devices } = createRequire(import.meta.url)('playwright');
import { execSync } from 'node:child_process';
import { mkdirSync } from 'node:fs';

const out = process.argv[2] ?? 'screenshots';
const cat = process.argv[3] ?? 'ginger_tabby';
const serverDir = new URL('../../server/', import.meta.url).pathname;
mkdirSync(out, { recursive: true });

const browser = await chromium.launch();
const ctx = await browser.newContext({ ...devices['iPhone 13'], viewport: { width: 390, height: 844 } });
const page = await ctx.newPage();
page.on('console', (m) => m.type() === 'error' && console.log('console:', m.text()));
await page.goto('http://localhost:5173/');
await page.waitForTimeout(2500); // guest account created
execSync(`php artisan porchlings:dev-bond ${cat}`, { cwd: serverDir, stdio: 'inherit' });
await page.reload();
await page.waitForTimeout(3000);
await page.screenshot({ path: `${out}/7-resident.png` });

const box = await page.evaluate(() => {
  const game = window.__porchlings;
  return game ? game.residentLabel() : null;
});
if (box) {
  await page.mouse.click(box.x, box.y);
  await page.waitForTimeout(400);
  await page.fill('.name-dialog input', 'Sir Pumpkin');
  await page.screenshot({ path: `${out}/8-name-dialog.png` });
  await page.click('.name-dialog button[type=submit]');
  await page.waitForTimeout(1500);
  await page.screenshot({ path: `${out}/9-named.png` });
} else {
  console.log('no resident label found');
}
await browser.close();
