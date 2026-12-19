// Phone screenshots: the "x2" chip over a rare cat's coin right after collecting it, then the doubled gold.
// Needs: API on :8000 started with ADS_ENABLED=true ADS_FAKE=true, client on :5173.
// Usage: node scripts/screenshots-coin-double.mjs OUT_DIR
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

await page.goto('http://localhost:5173/');
await page.waitForTimeout(2500);
artisan('porchlings:dev-visit siamese');
// Feed it straight through the API (any food), then let the yard pick up the coin.
await page.evaluate(async () => {
  const token = localStorage.getItem('porchlings.token');
  const h = { Accept: 'application/json', 'Content-Type': 'application/json', Authorization: `Bearer ${token}` };
  const s = await (await fetch('http://localhost:8000/api/v1/state', { headers: h })).json();
  await fetch('http://localhost:8000/api/v1/yard/feed', { method: 'POST', headers: h, body: JSON.stringify({ visit_id: s.visits[0].id, food: 'food_common' }) });
});
await page.reload();
let c = null;
for (let i = 0; i < 30 && !c; i++) {
  await page.waitForTimeout(500);
  c = await hook('coin').catch(() => null);
}
await page.mouse.click(c.x, c.y);
await page.waitForTimeout(700);
await shot('1-coin-x2-chip');
await page.mouse.click(c.x, c.y - 52);
await page.waitForTimeout(1500);
await shot('2-coin-doubled');
await browser.close();
