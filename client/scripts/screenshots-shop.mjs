// Phone screenshots: cat walking in through the gate, rarity badge, shop, toy in the yard, filled bowl.
// Needs: API on :8000, client on :5173. Usage: node scripts/screenshots-shop.mjs OUT_DIR [cat_slug]
import { createRequire } from 'node:module';
const { chromium, devices } = createRequire(import.meta.url)('playwright');
import { execSync } from 'node:child_process';
import { mkdirSync } from 'node:fs';

const out = process.argv[2] ?? 'screenshots';
const cat = process.argv[3] ?? 'siamese';
const serverDir = new URL('../../server/', import.meta.url).pathname;
const artisan = (cmd) => execSync(`php artisan ${cmd}`, { cwd: serverDir, stdio: 'inherit' });
mkdirSync(out, { recursive: true });

const browser = await chromium.launch();
const ctx = await browser.newContext({ ...devices['iPhone 13'], viewport: { width: 390, height: 844 } });
const page = await ctx.newPage();
page.on('console', (m) => m.type() === 'error' && console.log('console:', m.text()));
await page.goto('http://localhost:5173/');
await page.waitForTimeout(2500);
artisan('porchlings:dev-bond ginger_tabby');
await page.reload();
await page.waitForTimeout(3000);
await page.screenshot({ path: `${out}/a1-empty-bowl-resident.png` });

artisan(`porchlings:dev-visit ${cat}`);
await page.waitForTimeout(8000);
for (let i = 0; i < 6; i++) {
  await page.waitForTimeout(600);
  await page.screenshot({ path: `${out}/b${i}-walk-in.png`, clip: { x: 150, y: 280, width: 240, height: 200 } });
}
await page.waitForTimeout(3000);
// Shop: buy a toy (placed in the yard) and a pack of kibble.
await page.click('text=Shop', { position: { x: 5, y: 5 } }).catch(() => page.mouse.click(328, 712));
await page.waitForTimeout(500);
await page.screenshot({ path: `${out}/a2-shop.png` });
await page.locator('.shop nav button', { hasText: 'Toys' }).click();
await page.locator('.shop-card', { hasText: 'Yarn ball' }).locator('button').click();
await page.waitForTimeout(1500);
await page.screenshot({ path: `${out}/a3-shop-bought.png` });
await page.locator('.name-dialog button', { hasText: 'Close' }).click();

await page.screenshot({ path: `${out}/c1-waiting-badge.png` });
await page.mouse.click(50, 748); // kibble
await page.waitForTimeout(1200);
await page.screenshot({ path: `${out}/c2-eating-full-bowl.png` });
await page.waitForTimeout(20000);
await page.screenshot({ path: `${out}/c3-resident-later.png` });
await browser.close();
