// Phone screenshots: name+bond tags, cat card, bigger yard (2 bowls, more room), a visitor moving in.
// Needs: API on :8000, client on :5173. Usage: node scripts/screenshots-expand.mjs OUT_DIR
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
await page.waitForTimeout(3000);

// Cat card instead of straight to renaming.
const label = await hook('residentLabel');
await page.mouse.click(label.x, label.y);
await page.waitForTimeout(400);
await shot('1-cat-card');
await page.locator('.name-dialog button', { hasText: 'Close' }).click();

// Shop: both expansions + a toy.
await page.mouse.click(320, 712);
await page.waitForTimeout(400);
await page.locator('.shop nav button', { hasText: 'Yard' }).click();
await page.locator('.shop-card', { hasText: 'Left side' }).locator('button').click();
await page.waitForTimeout(1200);
await page.locator('.shop-card', { hasText: 'Right side' }).locator('button').click();
await page.waitForTimeout(1200);
await shot('2a-shop-yard-tab');
await page.waitForTimeout(1200);
await page.locator('.shop nav button', { hasText: 'Toys' }).click();
await page.locator('.shop-card', { hasText: 'Yarn ball' }).locator('button').click();
await page.waitForTimeout(1200);
await shot('2b-shop-toys');
await page.locator('.shop-close').click();
await page.waitForTimeout(500);
await shot('3-big-yard');

// A cat at 9.5 bonding visits bowl 2, another visits bowl 1.
execSync(`php artisan tinker --execute="\\$u=App\\Models\\User::latest('id')->first(); App\\Models\\PlayerCat::updateOrCreate(['user_id'=>\\$u->id,'cat_id'=>App\\Models\\Cat::where('slug','midnight')->value('id')],['bonding'=>9.5,'status'=>'visitor','visits_count'=>9]);"`, { cwd: serverDir });
artisan('porchlings:dev-visit siamese --bowl=0'); // replaces the natural first visitor
artisan('porchlings:dev-visit midnight --bowl=1');
await page.waitForTimeout(20000);
await shot('4-two-visitors');
await page.mouse.click(50, 752); // feed the first hungry cat (Mochi, bowl 1)
await page.waitForTimeout(9000);
await page.mouse.click(50, 752); // then Midnight at the second bowl
await page.waitForTimeout(9000);
await shot('5-both-fed');
for (let i = 0; i < 2; i++) {
  const c = await hook('coin');
  if (c) await page.mouse.click(c.x, c.y);
  await page.waitForTimeout(1500);
}
await page.waitForTimeout(6000);
await shot('6-midnight-moved-in');
await hook('scrollTo', 400);
await page.waitForTimeout(300);
await shot('7-scrolled-right');
await browser.close();
