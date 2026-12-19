// Yarn untangling rules, mirrored from the server (app/Support/Minigames/Yarn.php) so the game
// knows when to send a layout. The server checks it again and decides the win.
export type Pt = [number, number];
export type Edge = [number, number];

export const MIN_NODE_GAP = 0.03;
export const MIN_EDGE_GAP = 0.012;

const orient = (a: Pt, b: Pt, c: Pt) => (b[0] - a[0]) * (c[1] - a[1]) - (b[1] - a[1]) * (c[0] - a[0]);

export function segmentsCross(p: Pt, q: Pt, r: Pt, s: Pt): boolean {
  const e = 1e-12;
  return orient(p, q, r) * orient(p, q, s) < -e && orient(r, s, p) * orient(r, s, q) < -e;
}

/** Indexes of strands that cross another strand. */
export function crossingEdges(nodes: Pt[], edges: Edge[]): Set<number> {
  const out = new Set<number>();
  for (let i = 0; i < edges.length; i++) {
    for (let j = i + 1; j < edges.length; j++) {
      const [a, b] = edges[i];
      const [c, d] = edges[j];
      if (a === c || a === d || b === c || b === d) continue;
      if (segmentsCross(nodes[a], nodes[b], nodes[c], nodes[d])) {
        out.add(i);
        out.add(j);
      }
    }
  }
  return out;
}

function pointSegment(p: Pt, a: Pt, b: Pt): number {
  const dx = b[0] - a[0];
  const dy = b[1] - a[1];
  const len = dx * dx + dy * dy;
  const t = len > 0 ? Math.max(0, Math.min(1, ((p[0] - a[0]) * dx + (p[1] - a[1]) * dy) / len)) : 0;
  return Math.hypot(p[0] - a[0] - t * dx, p[1] - a[1] - t * dy);
}

export function solved(nodes: Pt[], edges: Edge[]): boolean {
  for (let i = 0; i < nodes.length; i++) {
    for (let j = i + 1; j < nodes.length; j++) {
      if (Math.hypot(nodes[i][0] - nodes[j][0], nodes[i][1] - nodes[j][1]) < MIN_NODE_GAP) return false;
    }
  }
  for (const [a, b] of edges) {
    for (let v = 0; v < nodes.length; v++) {
      if (v !== a && v !== b && pointSegment(nodes[v], nodes[a], nodes[b]) < MIN_EDGE_GAP) return false;
    }
  }
  return crossingEdges(nodes, edges).size === 0;
}
