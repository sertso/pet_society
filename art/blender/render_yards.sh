#!/bin/sh
# All 16 yard expansion variants (left 0-3 = extra bowls, right 0-3 = extra bed spots), two layers each, into the client.
# Usage: ./render_yards.sh [work dir]   About an hour on 4 CPU cores. Run again to continue: layers
# finished with the present scene code are skipped (the work folder is named after its checksum).
cd "$(dirname "$0")" || exit 1
PY=${PY:-/opt/bpyenv/bin/python}
WORK=${1:-/tmp/yard}/$(cat porch/yard.py porch/lib.py render_yard.py | cksum | cut -d" " -f1)
export PY WORK
mkdir -p "$WORK"
for l in 0 1 2 3; do for r in 0 1 2 3; do echo "yard $l $r"; echo "front $l $r"; done; done |
xargs -P 2 -L 1 sh -c '
  name=${0}_L${1}R${2}; png=$WORK/$name.png
  [ -f "$png" ] && exit 0
  flag=; [ "$0" = front ] && flag=--front
  $PY render_yard.py --left "$1" --right "$2" $flag --out "$WORK/part_$name.png" >"$WORK/$name.log" 2>&1 && mv "$WORK/part_$name.png" "$png" && echo "$name"
' || exit 1
$PY - "$WORK" ../../client/public/assets/yard <<'PYEOF'
import glob, os, sys
from PIL import Image
for p in sorted(glob.glob(os.path.join(sys.argv[1], '*_L?R?.png'))):
    if os.path.basename(p).startswith('part_'):
        continue
    Image.open(p).save(os.path.join(sys.argv[2], os.path.basename(p)[:-4] + '.webp'), quality=88, method=6)
PYEOF
