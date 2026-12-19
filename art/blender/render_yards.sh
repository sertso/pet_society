#!/bin/bash
# Renders every yard variant (left 0-3 x right 0-3), background + front overlay; skips done ones.
cd "$(dirname "$0")"
for l in 0 1 2 3; do for r in 0 1 2 3; do
  for kind in yard front; do
    out=${OUT:-/tmp/yard}/${kind}_L${l}R${r}.png
    [ -f "$out" ] && continue
    extra=""; [ $kind = front ] && extra="--front"
    /opt/bpyenv/bin/python yard_test_scene.py -- --game --empty $extra --left $l --right $r --samples 24 --out $out >/dev/null 2>&1
    echo done $out
  done
done; done
echo ALL
