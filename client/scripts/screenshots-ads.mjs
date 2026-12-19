// Phone screenshots: opt-in rewarded videos (shop gold, double morning gift, blueprint token).
// Needs: API on :8000 started with ADS_ENABLED=true ADS_FAKE=true, client on :5173 (web: no real video plays).
// Usage: node scripts/screenshots-ads.mjs OUT_DIR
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
await page.reload();
await page.waitForTimeout(3500);

// 1-2: gift opened, then the opt-in offer to double it, then the result.
const g = await hook('gift');
await page.mouse.click(g.x, g.y);
await page.waitForTimeout(1600);
await shot('1-gift-double-offer');
await page.locator('.name-dialog button[type=submit]').click();
await page.waitForTimeout(1500);
await shot('2-gift-doubled');

// 3-4: shop header button for gold.
await page.mouse.click(320, 712);
await page.waitForTimeout(800);
await shot('3-shop-watch-gold');
await page.locator('.ad-watch').click();
await page.waitForTimeout(1500);
await shot('4-shop-gold-granted');
await page.locator('.shop-close').click();

// 5: blueprint token button.
await page.mouse.click(195, 712);
await page.waitForTimeout(1200);
await page.locator('.shop-card button', { hasText: 'Choose' }).first().click();
await page.waitForTimeout(1000);
await page.locator('.ad-watch').click();
await page.waitForTimeout(1500);
await shot('5-craft-token');
await browser.close();
