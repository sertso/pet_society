// Yarn untangling mini-game: drag the yarn balls until no strands cross. Full-screen overlay
// drawn on a canvas. The server made the puzzle and checks the final layout.
import type { MinigameResult, YarnPuzzle } from './api';
import * as sfx from './sfx';
import { crossingEdges, solved, type Pt } from './yarn';

const BALL_COLORS = ['#e8956b', '#f1c04a', '#8fbf7a', '#7fb3d5', '#c79ad8', '#e57f9c'];

export function playYarn(
  puzzle: YarnPuzzle,
  title: string,
  submit: (positions: Pt[]) => Promise<MinigameResult>,
  onDone: (result: MinigameResult | null) => void,
): void {
  const wrap = document.createElement('div');
  wrap.className = 'yarn-game';
  const head = document.createElement('header');
  const name = document.createElement('p');
  name.textContent = `Untangle the yarn · ${title}`;
  const x = document.createElement('button');
  x.type = 'button';
  x.className = 'shop-close';
  x.textContent = '✕';
  head.append(name, x);
  const hint = document.createElement('small');
  hint.textContent = puzzle.practice
    ? 'Just for fun: today\'s tokens are collected. Drag the balls so that no strands cross.'
    : 'Drag the balls so that no strands cross.';
  const canvas = document.createElement('canvas');
  const foot = document.createElement('footer');
  wrap.append(head, hint, canvas, foot);
  document.body.append(wrap);

  const nodes: Pt[] = puzzle.nodes.map(([a, b]) => [a, b]);
  const edges = puzzle.edges;
  const dpr = window.devicePixelRatio || 1;
  let size = 0;
  let dragging = -1;
  let finished = false;
  let closed = false;
  const started = performance.now();

  const resize = () => {
    size = Math.min(window.innerWidth - 24, window.innerHeight - 190, 560);
    canvas.style.width = canvas.style.height = `${size}px`;
    canvas.width = canvas.height = Math.round(size * dpr);
    draw();
  };
  const R = () => Math.max(13, size * 0.042);

  function draw() {
    const g = canvas.getContext('2d')!;
    g.setTransform(dpr, 0, 0, dpr, 0, 0);
    g.clearRect(0, 0, size, size);
    const bad = crossingEdges(nodes, edges);
    const done = bad.size === 0 && solved(nodes, edges);
    edges.forEach(([a, b], i) => {
      const [ax, ay] = nodes[a];
      const [bx, by] = nodes[b];
      g.lineCap = 'round';
      g.lineWidth = 5;
      g.strokeStyle = done ? '#8fbf7a' : bad.has(i) ? '#e0705a' : '#c9a57d';
      g.beginPath();
      g.moveTo(ax * size, ay * size);
      g.lineTo(bx * size, by * size);
      g.stroke();
      g.lineWidth = 1.5; // a thin lighter thread on top reads as yarn
      g.strokeStyle = 'rgba(255,255,255,0.45)';
      g.setLineDash([4, 5]);
      g.stroke();
      g.setLineDash([]);
    });
    nodes.forEach(([nx, ny], i) => {
      const r = R() * (i === dragging ? 1.15 : 1);
      const cx = nx * size;
      const cy = ny * size;
      g.fillStyle = 'rgba(90,58,40,0.18)';
      g.beginPath();
      g.ellipse(cx, cy + r * 0.8, r, r * 0.35, 0, 0, Math.PI * 2);
      g.fill();
      g.fillStyle = BALL_COLORS[i % BALL_COLORS.length];
      g.beginPath();
      g.arc(cx, cy, r, 0, Math.PI * 2);
      g.fill();
      g.save();
      g.clip();
      g.strokeStyle = 'rgba(255,255,255,0.5)';
      g.lineWidth = 1.6;
      for (let k = -2; k <= 2; k++) {
        g.beginPath();
        g.ellipse(cx + k * r * 0.35, cy, r * 0.35, r * 1.1, 0.5, 0, Math.PI * 2);
        g.stroke();
      }
      g.restore();
      g.strokeStyle = 'rgba(90,58,40,0.35)';
      g.lineWidth = 1.5;
      g.beginPath();
      g.arc(cx, cy, r, 0, Math.PI * 2);
      g.stroke();
    });
    foot.textContent = done ? 'Untangled! ✨' : `${bad.size ? `${bad.size} strands still cross` : 'Almost: give the balls a little room'}`;
    return done;
  }

  const at = (e: PointerEvent): Pt => {
    const r = canvas.getBoundingClientRect();
    return [(e.clientX - r.left) / size, (e.clientY - r.top) / size];
  };
  canvas.addEventListener('pointerdown', (e) => {
    if (finished) return;
    const [px, py] = at(e);
    let best = -1;
    let bestD = (R() * 1.6) / size;
    nodes.forEach(([nx, ny], i) => {
      const d = Math.hypot(nx - px, ny - py);
      if (d < bestD) {
        bestD = d;
        best = i;
      }
    });
    if (best < 0) return;
    dragging = best;
    canvas.setPointerCapture(e.pointerId);
    sfx.tap();
    draw();
  });
  canvas.addEventListener('pointermove', (e) => {
    if (dragging < 0) return;
    const [px, py] = at(e);
    nodes[dragging] = [Math.min(0.97, Math.max(0.03, px)), Math.min(0.97, Math.max(0.03, py))];
    draw();
  });
  const drop = () => {
    if (dragging < 0) return;
    dragging = -1;
    if (draw() && !finished && solved(rounded(), edges)) void finish();
  };
  canvas.addEventListener('pointerup', drop);
  canvas.addEventListener('pointercancel', drop);

  const rounded = (): Pt[] => nodes.map(([a, b]) => [Math.round(a * 1e4) / 1e4, Math.round(b * 1e4) / 1e4]);

  async function finish() {
    finished = true;
    sfx.chime();
    // The server ignores wins faster than a few seconds; wait out the rest so a quick solve still counts.
    const wait = 3200 - (performance.now() - started);
    if (wait > 0) await new Promise((r) => setTimeout(r, wait));
    foot.textContent = 'Untangled! ✨ Saving…';
    try {
      const res = await submit(rounded());
      if (closed) return;
      foot.textContent = !res.won ? 'Not quite: try again!' : res.practice ? 'Untangled! ✨' : 'Untangled! ✨ +1 token';
      await new Promise((r) => setTimeout(r, 1200)); // let the player enjoy the tidy yarn
      close(res);
    } catch (err) {
      if (closed) return;
      // The game can't be sent again after an error (it may be over on the server): show why and let the player leave.
      foot.textContent = `${err instanceof Error ? err.message : 'Could not save.'} Tap ✕ and start a new game.`;
    }
  }

  const close = (res: MinigameResult | null) => {
    if (closed) return;
    closed = true;
    window.removeEventListener('resize', resize);
    wrap.remove();
    onDone(res);
  };
  x.addEventListener('click', () => {
    sfx.tap();
    close(null);
  });
  window.addEventListener('resize', resize);
  resize();
}
