import type { CapacitorConfig } from '@capacitor/cli';

// Package id is fixed forever once the app exists on Google Play (docs/BRIEF.md).
const config: CapacitorConfig = {
  appId: 'com.porchlings.app',
  appName: 'Porchlings',
  webDir: 'dist',
  android: {
    backgroundColor: '#f6ead8',
  },
};

export default config;
