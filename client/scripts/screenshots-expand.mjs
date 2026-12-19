// Phone screenshots: Yard tab, then the yard grown 3 times on each side (bowls and bed spots).
// Needs: API on :8000, client on CLIENT_URL (default :5173). Usage: node scripts/screenshots-expand.mjs OUT_DIR
import { createRequire } from 'node:module';
const { chromium, devices } = createRequire(import.meta.url)('playwright');
import { execSync } from 'node:child_process';
import { mkdirSync } from 'node:fs';

const out = process.argv[2] ?? 'screenshots';
const serverDir = new URL('../../server/', import.meta.url).pathname;
const artisan = (cmd) => execSync(`php artisan ${cmd}`, { cwd: serverDir, stdio: 'inherit' });
mkdirSync(out, { recursive: true });
const browser = await chromium.launch();
const ctx = await browser.newContext({ ...devices['iPhone 13'], viewport: { width: 390, height: 844 } });
const page = await ctx.newPage();
page.on('pageerror', (e) => console.log('pageerror:', e.message));
const shot = (name) => page.screenshot({ path: `${out}/${name}.png` });

await page.goto(process.env.CLIENT_URL ?? 'http://localhost:5173/');
await page.waitForTimeout(2500);
artisan('porchlings:dev-gold 5000');
await page.reload();
await page.waitForTimeout(5000);
await page.mouse.click(320, 712);
await page.waitForTimeout(400);
await page.locator('.shop nav button', { hasText: 'Yard' }).click();
await page.waitForTimeout(300);
await shot('1-shop-yard');
for (let i = 0; i < 3; i++) {
  await page.locator('.shop-card', { hasText: 'Food bowl' }).locator('button').click();
  await page.waitForTimeout(900);
  await page.locator('.shop-card', { hasText: 'Bed spot' }).locator('button').click();
  await page.waitForTimeout(900);
}
await shot('2-shop-yard-max');
await page.locator('.shop-close').click();
await page.waitForTimeout(2500);
await shot('3-yard-grown');
for (const [name, x] of [['4-yard-left', -400], ['5-yard-right', 400]]) {
  await page.evaluate((v) => window.__porchlings.scrollTo(v), x);
  await page.waitForTimeout(400);
  await shot(name);
}
for (const [name, z] of [['6-zoom-out', 0.5], ['7-zoom-in', 3]]) {
  await page.evaluate((v) => { window.__porchlings.scrollTo(0); window.__porchlings.zoom(v); }, z);
  await page.waitForTimeout(400);
  await shot(name);
}
await browser.close();
