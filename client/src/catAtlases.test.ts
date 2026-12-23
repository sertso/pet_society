import { readFileSync, readdirSync } from 'node:fs';
import { describe, expect, it } from 'vitest';

// Every animation and direction the client plays (catSprite.ts, YardScene.ts). Newer atlases hold only these.
const PLAYED: Record<string, string[]> = {
  walk: ['S', 'W'], walk_lazy: ['S', 'W'], trot: ['S', 'W'], look_around: ['S', 'W'],
  sit_idle: ['S'], eat: ['S'], coin_drop: ['S'], wash_paw: ['S'], stretch: ['S'], lie_down: ['S'], sleep: ['S'],
  purr: ['S'], happy: ['S'], unhappy: ['S'], bonded: ['S'], bat_toy: ['W'], pounce: ['W'],
};
const dir = new URL('../public/assets/cats/', import.meta.url);

describe('cat atlases', () => {
  const files = readdirSync(dir).filter((f) => f.endsWith('.json'));
  it('has all 15 cats', () => expect(files).toHaveLength(15));
  it.each(files)('%s has every frame the game plays', (file) => {
    const doc = JSON.parse(readFileSync(new URL(file, dir), 'utf8'));
    const meta = doc.meta.porchlings;
    for (const [anim, dirs] of Object.entries(PLAYED)) {
      for (const d of dirs) {
        const n = meta.anims[anim].frames;
        expect(meta.anims[anim].dirs[d].head_anchor).toHaveLength(n);
        for (let i = 0; i < n; i++) expect(doc.frames, `${anim} ${d} ${i}`).toHaveProperty(`${anim}_${d}_${String(i).padStart(2, '0')}`);
      }
    }
    expect(Math.max(doc.meta.size.w, doc.meta.size.h)).toBeLessThanOrEqual(4096);
  });
});
