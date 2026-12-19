// Phone screenshots: Yard tab with bed spots, the Bed row in Dress up, the cat in its new bed.
// Needs: API on :8000, client on CLIENT_URL (default :5173). Usage: node scripts/screenshots-beds.mjs OUT_DIR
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
const hook = (name, ...args) => page.evaluate(([n, a]) => window.__porchlings[n](...a), [name, args]);
const shot = (name) => page.screenshot({ path: `${out}/${name}.png` });

await page.goto(process.env.CLIENT_URL ?? 'http://localhost:5173/');
await page.waitForTimeout(2500);
artisan('porchlings:dev-bond ginger_tabby');
artisan('porchlings:dev-gold 2000');
await page.reload();
await page.waitForTimeout(3500);
await page.mouse.click(320, 712);
await page.waitForTimeout(400);
await page.locator('.shop nav button', { hasText: 'Yard' }).click();
await page.locator('.shop-card', { hasText: 'Round cushion' }).locator('button').click();
await page.waitForTimeout(1200);
await shot('1-shop-yard');
await page.locator('.shop-close').click();
const g = await hook('gift');
if (g) await page.mouse.click(g.x, g.y);
await page.waitForTimeout(1500);
await shot('2-yard-one-spot');
const r = await hook('resident');
await page.mouse.click(r.x, r.y);
await page.waitForTimeout(500);
await page.locator('.cat-card button', { hasText: 'Dress up' }).click();
await page.waitForTimeout(300);
await page.locator('.dress-item[title="Round cushion"]').click();
await page.waitForTimeout(1500);
await shot('3-dress-bed');
await page.locator('.dress button', { hasText: 'Done' }).click();
await page.waitForTimeout(15000);
await shot('4-yard-cushion');
await browser.close();
