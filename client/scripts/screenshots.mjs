// Phone-size screenshots of the yard flow (CLAUDE.md: Playwright for UI changes).
// Needs: API on :8000 (php artisan serve), client on :5173 (npm run dev).
// Usage: node scripts/screenshots.mjs OUT_DIR [cat_slug]
import { createRequire } from 'node:module';
const { chromium, devices } = createRequire(import.meta.url)('playwright');
import { execSync } from 'node:child_process';
import { mkdirSync } from 'node:fs';

const out = process.argv[2] ?? 'screenshots';
const cat = process.argv[3] ?? 'ginger_tabby';
const serverDir = new URL('../../server/', import.meta.url).pathname;
mkdirSync(out, { recursive: true });

// Same projection as src/iso.ts (BG_SCALE 0.42, centre 195,360, 1200 px / 9.5 units, target z 0.6).
const k = (1200 / 9.5) * 0.42;
const toScreen = (x, y) => {
  const right = (x + y) * Math.SQRT1_2;
  const up = (-x + y) * Math.SQRT1_2 * 0.5 - 0.6 * (Math.sqrt(3) / 2);
  return { x: 195 + right * k, y: 360 - up * k };
};

const browser = await chromium.launch();
const ctx = await browser.newContext({ ...devices['iPhone 13'], viewport: { width: 390, height: 844 } });
const page = await ctx.newPage();
page.on('console', (m) => m.type() === 'error' && console.log('console:', m.text()));
await page.goto('http://localhost:5173/');
await page.waitForTimeout(2500);
await page.screenshot({ path: `${out}/1-empty-yard.png` });

execSync(`php artisan porchlings:dev-visit ${cat}`, { cwd: serverDir, stdio: 'inherit' });
await page.waitForTimeout(8500 + 4500); // next tick + walk in
await page.screenshot({ path: `${out}/2-cat-arrives.png` });
await page.waitForTimeout(4000);
await page.screenshot({ path: `${out}/3-cat-waiting.png` });

await page.mouse.click(50, 748); // kibble
await page.waitForTimeout(1200);
await page.screenshot({ path: `${out}/4-eating.png` });
await page.waitForTimeout(4500);
await page.screenshot({ path: `${out}/5-coin.png` });

const coin = toScreen(-0.3 + 0.45, -0.32 - 0.35);
await page.mouse.click(coin.x, coin.y - 6);
await page.waitForTimeout(1500);
await page.screenshot({ path: `${out}/6-collected.png` });
await browser.close();
