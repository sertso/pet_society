// Phone screenshots: shop Accessories tab, dress-up dialog, a dressed cat in the card and in the yard.
// Needs: API on :8000, client on :5173. Usage: node scripts/screenshots-dress.mjs OUT_DIR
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
page.on('console', (m) => m.type() === 'error' && console.log('console:', m.text()));
page.on('pageerror', (e) => console.log('pageerror:', e.message));
const hook = (name, ...args) => page.evaluate(([n, a]) => window.__porchlings[n](...a), [name, args]);
const shot = (name) => page.screenshot({ path: `${out}/${name}.png` });

await page.goto('http://localhost:5173/');
await page.waitForTimeout(2500);
artisan('porchlings:dev-bond ginger_tabby');
artisan('porchlings:dev-gold 2000');
await page.reload();
await page.waitForTimeout(3500);

await page.mouse.click(320, 694);
await page.waitForTimeout(400);
await page.locator('.shop nav button', { hasText: 'Accessories' }).click();
await page.locator('.shop-card', { hasText: 'Cozy beanie' }).locator('button').click();
await page.waitForTimeout(1200);
await shot('1-shop-accessories');
await page.locator('.shop nav button', { hasText: 'Clothes' }).click();
await page.locator('.shop-card', { hasText: 'Bell collar' }).locator('button').click();
await page.waitForTimeout(1200);
await page.locator('.shop-card', { hasText: 'Striped scarf' }).locator('button').click();
await page.waitForTimeout(1200);
await page.locator('.shop-close').click();

const g = await hook('gift'); // open the morning gift first
if (g) await page.mouse.click(g.x, g.y);
await page.waitForTimeout(1500);
const r = await hook('resident');
await page.mouse.click(r.x, r.y);
await page.waitForTimeout(500);
await page.locator('.cat-card button', { hasText: 'Dress up' }).click();
await page.waitForTimeout(300);
await page.locator('.dress-item[title="Cozy beanie"]').click();
await page.waitForTimeout(1200);
await page.locator('.dress-item[title="Striped scarf"]').click();
await page.waitForTimeout(1200);
await shot('2-dress-dialog');
await page.locator('.dress button', { hasText: 'Done' }).click();
await page.waitForTimeout(500);
const r2 = await hook('resident');
await page.mouse.click(r2.x, r2.y);
await page.waitForTimeout(800);
await shot('3-card-dressed');
await page.locator('.cat-card button', { hasText: 'Close' }).click();
await page.waitForTimeout(20000);
await page.screenshot({ path: `${out}/4-yard-dressed.png`, clip: { x: 0, y: 150, width: 390, height: 360 } });
await page.waitForTimeout(20000);
await page.screenshot({ path: `${out}/5-yard-dressed-later.png`, clip: { x: 0, y: 150, width: 390, height: 360 } });
await browser.close();
