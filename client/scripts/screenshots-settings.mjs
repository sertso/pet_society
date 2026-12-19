// Phone screenshots of Settings and account deletion. Needs API on :8000 and client on :5173.
// Usage: node scripts/screenshots-settings.mjs OUT_DIR
import { createRequire } from 'node:module';
const { chromium, devices } = createRequire(import.meta.url)('playwright');
import { mkdirSync } from 'node:fs';

const out = process.argv[2] ?? 'screenshots';
mkdirSync(out, { recursive: true });
const browser = await chromium.launch();
const ctx = await browser.newContext({ ...devices['iPhone 13'], viewport: { width: 390, height: 844 } });
const page = await ctx.newPage();
page.on('console', (m) => m.type() === 'error' && console.log('console:', m.text()));
await page.goto('http://localhost:5173/');
await page.waitForTimeout(2500);
const before = await page.evaluate(() => localStorage.getItem('porchlings.token'));
await page.mouse.click(356, 34); // gear
await page.waitForTimeout(400);
await page.screenshot({ path: `${out}/10-settings.png` });
await page.click('.name-dialog .danger');
await page.waitForTimeout(200);
await page.screenshot({ path: `${out}/11-delete-confirm.png` });
await page.click('.name-dialog .danger');
await page.waitForTimeout(3500); // reload as a new guest
const after = await page.evaluate(() => localStorage.getItem('porchlings.token'));
console.log(before && after && before !== after ? 'new guest after delete: ok' : 'token did not change');
await page.screenshot({ path: `${out}/12-after-delete.png` });
await browser.close();
