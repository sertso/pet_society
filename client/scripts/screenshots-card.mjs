// Phone screenshots: cat on its own bed (no name tags), cat card, petting hearts, beds in the shop, no-room dialog.
// Needs: API on :8000, client on :5173. Usage: node scripts/screenshots-card.mjs OUT_DIR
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
await page.waitForTimeout(9000); // let the resident wander and go to bed
await shot('1-yard-no-tags');

const r = await hook('resident');
await page.mouse.click(r.x, r.y);
await page.waitForTimeout(700);
await shot('2-cat-card');
await page.locator('.cat-card button', { hasText: 'Pet' }).click();
await page.waitForTimeout(800);
await shot('3-petting');
await page.waitForTimeout(2500);

artisan('porchlings:dev-gold 500');
await page.reload();
await page.waitForTimeout(3000);
await page.mouse.click(320, 712);
await page.waitForTimeout(400);
await page.locator('.shop nav button', { hasText: 'Yard' }).click();
await page.waitForTimeout(300);
await shot('4-shop-beds');
await page.locator('.shop-close').click();

// A visitor at 9.5 bonding is fed to 10 while the only bed is taken.
execSync(`php artisan tinker --execute="\\$u=App\\Models\\User::latest('id')->first(); App\\Models\\PlayerCat::updateOrCreate(['user_id'=>\\$u->id,'cat_id'=>App\\Models\\Cat::where('slug','midnight')->value('id')],['bonding'=>9.5,'status'=>'visitor','visits_count'=>9]);"`, { cwd: serverDir });
artisan('porchlings:dev-visit midnight --bowl=0');
await page.waitForTimeout(20000);
await shot('5-visitor-ring');
await page.mouse.click(50, 752);
await page.waitForTimeout(10000);
await shot('6-no-room');
await browser.close();
