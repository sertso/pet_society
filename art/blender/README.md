# Porchlings art pipeline (Blender, code-built)

Everything is built from code, so new cats, items and animations are cheap to add.

- `porch/lib.py`: toy materials (plain, banded tabby, spotted), rounded primitives, iso camera, golden light.
- `porch/rig.py`: the one shared cat skeleton (armature). Bone names are fixed; body types (standard, chubby, fluffy) only change proportions.
- `porch/looks.py`: cat looks (body type + colors/patterns). **A new cat = one new entry.**
- `porch/anims.py`: shared animations that move bones by name. **A new animation works on every cat.**
- `render_cat.py`: renders one cat x animations x 2 directions (S, W; the game mirrors for E, N) + `meta.json` with the head anchor per frame (where hats and accessories attach).
- `pack_atlas.py`: packs frames into a WebP atlas + Phaser JSON (hash format) with fps, loop and head anchors under `meta.porchlings`.
- `porch/items.py` + `render_items.py`: yard items (beds per tier, food per tier, toys, decor, pickups) rendered as single iso sprites.
- `porch/accessories.py` + `render_accessory.py` + `compose_accessory.py`: hats rendered once per body type and direction, placed on the per-frame head anchor (reference math for the client).
- `yard_test_scene.py`: the approved yard diorama; `--game --left N --right N` (0-3 strips each side). `render_yards.sh` renders all 16 backgrounds + front overlays (convert to webp into client/public/assets/yard).

## Setup (cloud or local)
Blender as a Python module: `uv venv -p 3.11 /opt/bpyenv && uv pip install --python /opt/bpyenv bpy` (PyPI `bpy`, Blender 5.x).

```
/opt/bpyenv/bin/python render_cat.py --cat ginger_tabby --out /tmp/raw/ginger_tabby
python pack_atlas.py /tmp/raw/ginger_tabby /tmp/atlas
python -m unittest test_pack_atlas
```
Cost: ~2.5 s per 384 px frame on 4 CPUs; one cat with the first 6 animations = 144 frames.

## Notes for the game client
- Directions E and N are S and W drawn mirrored (flipX). For mirrored frames use `x' = cell - x` and `angle' = -angle` for head anchors and the origin.
- The head anchor is the head bone tip (top-back of the skull); hats are authored against it.
- Python deps outside Blender: `pip install -r requirements.txt` (Pillow).
