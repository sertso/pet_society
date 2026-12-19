// Phone screenshots: morning gift boxes by the beds, opening them, petting (+bonding), the album.
// Needs: API on :8000, client on :5173. Usage: node scripts/screenshots-daily.mjs OUT_DIR
import { createRequire } from 'node:module';
const { chromium, devices } = createRequire(import.meta.url)('playwright');
import { execSync } from 'node:child_process';
import { mkdirSync } from 'node:fs';

const out = process.argv[2] ?? 'screenshots';
const serverDir = new URL('../../server/', import.meta.url).pathname;
const artisan = (cmd) => execSync(`php artisan ${cmd}`, { cwd: serverDir, stdio: 'inherit' });
const tinker = (php) => execSync(`php artisan tinker --execute="${php}"`, { cwd: serverDir });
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
tinker("\\$u=App\\Models\\User::latest('id')->first(); App\\Models\\PlayerCat::where('user_id',\\$u->id)->update(['bonding'=>8]); \\$u->visits()->create(['cat_id'=>App\\Models\\Cat::where('slug','siamese')->value('id'),'status'=>'left','arrived_at'=>now()]);");
await page.reload();
await page.waitForTimeout(3500);
await shot('1-gift-waiting');
const g = await hook('gift');
await page.mouse.click(g.x, g.y);
await page.waitForTimeout(900);
await shot('2-gift-opened');
await page.waitForTimeout(2500);

const r = await hook('resident');
await page.mouse.click(r.x, r.y);
await page.waitForTimeout(500);
await page.locator('.cat-card button', { hasText: 'Pet' }).click();
await page.waitForTimeout(900);
await shot('3-petting-plus-bond');
await page.waitForTimeout(2500);

await page.mouse.click(70, 694);
await page.waitForTimeout(1500);
await shot('4-album');
await browser.close();
