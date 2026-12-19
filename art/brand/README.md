# Porchlings brand (logo + app icon)

Chosen app icon: **G** (Ginger head with a tilt, warm sunset background), 2026-12-19.

1. Render (Blender as a Python module, see `art/blender/README.md` for setup; on Windows use your Blender venv's python):
   - head icon: `python art/blender/render_logo.py --pose face --headonly 1 --cute 1 --rot 45 --tilt 80 --scale 1.0 --res 1400 --samples 64 --eyes 1.2 --tiltz 12 --out art/brand/ginger-face-tilt.png`
   - sitting cat for the wordmark: `python art/blender/render_logo.py --rot 30 --res 1600 --samples 64 --out cat.png`
2. Android icons + Play Store icon: `python art/brand/android_icons.py art/brand/ginger-face-tilt.png client/android/app/src/main/res art/brand/play-store-icon-512.png`
3. Logo options board (wordmark, stacked): `python art/brand/make_logo.py cat.png Fredoka.ttf out/ [face.png face-tilt.png]` (Fredoka from Google Fonts, OFL).
