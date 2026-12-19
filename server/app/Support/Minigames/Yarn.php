<?php

namespace App\Support\Minigames;

use App\Support\RandomSource;

/**
 * Yarn untangling (a planarity puzzle). The graph comes from N random lines: every crossing of
 * two lines is a ball of yarn and neighbouring crossings on a line are joined by a strand, so a
 * tangle-free layout always exists. Balls start on a circle in random order. The server checks
 * the final layout itself, so a win can't be faked by just claiming it.
 */
class Yarn
{
    public function __construct(private RandomSource $random) {}

    /**
     * nodes/edges go to the player; solution (the crossings' own layout, scaled into the unit
     * square) stays on the server for tests and support.
     *
     * @return array{nodes: list<array{0: float, 1: float}>, edges: list<array{0: int, 1: int}>, solution: list<array{0: float, 1: float}>}
     */
    public function generate(int $lines, float $minNodeGap = 0.03, float $minEdgeGap = 0.012): array
    {
        for ($try = 0; $try < 500; $try++) {
            $graph = $this->graph($lines);
            if ($graph === null) {
                continue;
            }
            [$edges, $solution] = $graph;
            // Keep only arrangements whose own layout is roomy, so a clean layout is easy to reach.
            if (! $this->solved($solution, $edges, 2 * $minNodeGap, 2 * $minEdgeGap)) {
                continue;
            }
            $n = $lines * ($lines - 1) / 2;
            $order = range(0, $n - 1);
            for ($i = $n - 1; $i > 0; $i--) { // Fisher-Yates with the server's random source
                $j = $this->random->int(0, $i);
                [$order[$i], $order[$j]] = [$order[$j], $order[$i]];
            }
            $nodes = [];
            foreach ($order as $slot => $node) {
                $a = 2 * M_PI * $slot / $n;
                $nodes[$node] = [round(0.5 + 0.4 * cos($a), 4), round(0.5 + 0.4 * sin($a), 4)];
            }
            ksort($nodes);
            $nodes = array_values($nodes);
            if ($this->crossings($nodes, $edges) > 0) {
                return ['nodes' => $nodes, 'edges' => $edges, 'solution' => $solution];
            }
        }
        throw new \RuntimeException('Could not build a tangled yarn puzzle.');
    }

    /** Edges and crossing points of the line-arrangement graph, or null when two lines are (nearly) parallel. */
    private function graph(int $lines): ?array
    {
        $L = [];
        for ($i = 0; $i < $lines; $i++) {
            $a = $this->random->float() * M_PI;
            $L[] = [$this->random->float(), $this->random->float(), cos($a), sin($a)];
        }
        $id = [];
        $k = 0;
        for ($i = 0; $i < $lines; $i++) {
            for ($j = $i + 1; $j < $lines; $j++) {
                $id[$i][$j] = $id[$j][$i] = $k++;
            }
        }
        $edges = [];
        $points = [];
        for ($i = 0; $i < $lines; $i++) {
            $along = [];
            for ($j = 0; $j < $lines; $j++) {
                if ($i === $j) {
                    continue;
                }
                [$px, $py, $dx, $dy] = $L[$i];
                [$qx, $qy, $ex, $ey] = $L[$j];
                $den = $dx * $ey - $dy * $ex;
                if (abs($den) < 0.05) {
                    return null;
                }
                $t = (($qx - $px) * $ey - ($qy - $py) * $ex) / $den; // position on line i
                $along[$id[$i][$j]] = $t;
                $points[$id[$i][$j]] = [$px + $t * $dx, $py + $t * $dy];
            }
            asort($along);
            $ids = array_keys($along);
            for ($m = 1; $m < count($ids); $m++) {
                $edges[] = [min($ids[$m - 1], $ids[$m]), max($ids[$m - 1], $ids[$m])];
            }
        }
        ksort($points);
        $xs = array_column($points, 0);
        $ys = array_column($points, 1);
        $scale = max(max($xs) - min($xs), max($ys) - min($ys), 1e-9);
        $solution = array_map(fn ($p) => [0.05 + 0.9 * ($p[0] - min($xs)) / $scale, 0.05 + 0.9 * ($p[1] - min($ys)) / $scale], array_values($points));

        return [$edges, $solution];
    }

    /** Is this layout untangled: no strands crossing, no balls on top of each other or on a strand? */
    public function solved(array $nodes, array $edges, float $minNodeGap, float $minEdgeGap): bool
    {
        $n = count($nodes);
        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 1; $j < $n; $j++) {
                if (hypot($nodes[$i][0] - $nodes[$j][0], $nodes[$i][1] - $nodes[$j][1]) < $minNodeGap) {
                    return false;
                }
            }
        }
        foreach ($edges as [$a, $b]) {
            for ($v = 0; $v < $n; $v++) {
                if ($v !== $a && $v !== $b && $this->pointSegment($nodes[$v], $nodes[$a], $nodes[$b]) < $minEdgeGap) {
                    return false;
                }
            }
        }

        return $this->crossings($nodes, $edges) === 0;
    }

    public function crossings(array $nodes, array $edges): int
    {
        $count = 0;
        $m = count($edges);
        for ($i = 0; $i < $m; $i++) {
            for ($j = $i + 1; $j < $m; $j++) {
                [$a, $b] = $edges[$i];
                [$c, $d] = $edges[$j];
                if ($a === $c || $a === $d || $b === $c || $b === $d) {
                    continue; // strands from the same ball
                }
                if ($this->cross($nodes[$a], $nodes[$b], $nodes[$c], $nodes[$d])) {
                    $count++;
                }
            }
        }

        return $count;
    }

    private function cross(array $p, array $q, array $r, array $s): bool
    {
        $o = fn ($a, $b, $c) => ($b[0] - $a[0]) * ($c[1] - $a[1]) - ($b[1] - $a[1]) * ($c[0] - $a[0]);

        $e = 1e-12; // collinear (touching) strands don't count here; the ball-on-strand check catches overlaps

        return $o($p, $q, $r) * $o($p, $q, $s) < -$e && $o($r, $s, $p) * $o($r, $s, $q) < -$e;
    }

    private function pointSegment(array $p, array $a, array $b): float
    {
        $dx = $b[0] - $a[0];
        $dy = $b[1] - $a[1];
        $len = $dx * $dx + $dy * $dy;
        $t = $len > 0 ? max(0, min(1, (($p[0] - $a[0]) * $dx + ($p[1] - $a[1]) * $dy) / $len)) : 0;

        return hypot($p[0] - $a[0] - $t * $dx, $p[1] - $a[1] - $t * $dy);
    }
}
