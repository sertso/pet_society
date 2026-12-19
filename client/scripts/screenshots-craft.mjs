// Phone screenshots: blueprint list, a tangled yarn game, the same game untangled, the token result.
// Needs: API on :8000, client on :5173. Usage: node scripts/screenshots-craft.mjs OUT_DIR
import { createRequire } from 'node:module';
const { chromium, devices } = createRequire(import.meta.url)('playwright');
import { execSync } from 'node:child_process';
import { mkdirSync } from 'node:fs';

const out = process.argv[2] ?? 'screenshots';
const serverDir = new URL('../../server/', import.meta.url).pathname;
mkdirSync(out, { recursive: true });

const browser = await chromium.launch();
const ctx = await browser.newContext({ ...devices['iPhone 13'], viewport: { width: 390, height: 844 } });
const page = await ctx.newPage();
page.on('console', (m) => m.type() === 'error' && console.log('console:', m.text()));
page.on('pageerror', (e) => console.log('pageerror:', e.message));
const shot = (name) => page.screenshot({ path: `${out}/${name}.png` });

await page.goto(process.env.CLIENT_URL ?? 'http://localhost:5173/');
await page.waitForTimeout(3500);
await page.mouse.click(195, 712);
await page.waitForTimeout(800);
await shot('1-blueprints');
await page.locator('.shop-card', { hasText: 'Cozy beanie' }).locator('button').click();
await page.waitForTimeout(800);
await page.locator('.shop-card', { hasText: 'Cozy beanie' }).locator('button', { hasText: 'Play' }).click();
await page.waitForTimeout(1000);
await shot('2-yarn-tangled');

// Solve with the server's own layout (kept server-side) by dragging each ball there.
const solution = JSON.parse(execSync(
  `php artisan tinker --execute="echo json_encode(App\\\\Models\\\\MinigameSession::latest()->first()->puzzle);"`,
  { cwd: serverDir },
).toString().trim().split('\n').pop());
const box = await page.locator('.yarn-game canvas').boundingBox();
const cur = solution.nodes.map((p) => [...p]);
for (let i = 0; i < cur.length; i++) {
  await page.mouse.move(box.x + cur[i][0] * box.width, box.y + cur[i][1] * box.height);
  await page.mouse.down();
  const [tx, ty] = solution.solution[i].map((v) => 0.08 + v * 0.84);
  await page.mouse.move(box.x + tx * box.width, box.y + ty * box.height, { steps: 4 });
  await page.mouse.up();
  cur[i] = [tx, ty];
  // A ball dropped on top of another one would be grabbed next time: track the moved ones.
}
await page.waitForTimeout(100);
await shot('3-yarn-untangled');
await page.waitForTimeout(4500);
await shot('4-token');
await browser.close();
