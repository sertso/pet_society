# Porchlings client (Phaser 4 + TypeScript)

```
npm install
cp .env.example .env        # VITE_API_URL, default http://localhost:8000/api/v1
npm run dev                 # http://localhost:5173
npm test                    # vitest (iso math)
node scripts/screenshots.mjs out ginger_tabby   # phone-size Playwright run of the visit flow (needs API + dev server)
```

- `src/iso.ts`: the same isometric projection as the Blender renders, so sprites land on the yard render.
- `src/resolution.ts`: the layout is 390 x 844 units, the canvas is drawn at the phone's real pixels (up to 3x); both cameras zoom by `RENDER_SCALE`. Pointer positions are canvas pixels.
- `src/catSprite.ts`: loads a cat atlas on demand, registers the shared animations, walks cats on world paths. E/N directions are S/W mirrored.
- `src/scenes/YardScene.ts`: the MVP loop: visitor walks in through the gate, waits, player picks food, cat eats, drops a coin, player taps it, cat leaves.
- Assets in `public/assets` come from `art/blender` (yard background, item sprites, cat atlases).

## Android (Capacitor)

Needs Node 24+, JDK 21 and Android Studio (Android SDK).

```
npm run android:sync          # build the web app and copy it into android/
npx cap open android          # open in Android Studio, then Run on a phone/emulator
```

- Package id is `com.porchlings.app` (fixed; never change it once the app is on Play).
- The API URL is baked in at build time from `VITE_API_URL`. From the Android emulator the
  PC's Laragon server is `http://10.0.2.2:8000/api/v1`; on a real phone use the PC's LAN IP.
  Plain `http://` needs a cleartext exception, so for phones prefer an `https://` test server.
- CI (`.github/workflows/client.yml`) builds a debug APK on every push and keeps it 14 days
  as the `porchlings-debug-apk` artifact. On main it also replaces `porchlings.apk` on the
  `android-latest` GitHub release; testers open `<API host>/download` on a phone to get it.
- The `release` job builds the signed Play bundle (`porchlings-release-aab`, kept 30 days) on
  every push to main and on manual runs. It uses the real AdMob rewarded unit and https only;
  debug APKs keep Google's demo ads. versionCode = the workflow run number.
- Upload key: GitHub Secrets `PORCHLINGS_UPLOAD_KEYSTORE_B64` (base64 of the .jks, alias `upload`),
  `PORCHLINGS_UPLOAD_STORE_PASSWORD`, `PORCHLINGS_UPLOAD_KEY_PASSWORD`. Without them the job is
  skipped. Play App Signing holds the real app signing key; a lost upload key can be reset in
  Play Console. Both SHA-1s (upload + Play app signing) must be on the Android OAuth client.
