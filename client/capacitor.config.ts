import type { CapacitorConfig } from '@capacitor/cli';

// Package id is fixed forever once the app exists on Google Play (docs/BRIEF.md).
const config: CapacitorConfig = {
  appId: 'com.porchlings.app',
  appName: 'Porchlings',
  webDir: 'dist',
  android: {
    backgroundColor: '#f6ead8',
    // Test builds talk to a plain-http server on the local Wi-Fi. Release builds set
    // PORCHLINGS_RELEASE=1 and use https only.
    allowMixedContent: process.env.PORCHLINGS_RELEASE !== '1',
  },
};

export default config;
