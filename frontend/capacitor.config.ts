import type { CapacitorConfig } from '@capacitor/cli';

const config: CapacitorConfig = {
  appId: 'id.salampos.app',
  appName: 'SalamPOS',
  webDir: 'dist',
  server: {
    androidScheme: 'https',
    allowNavigation: ['salampos.sudahonline.my.id', '*.salampos.id'],
  },
  plugins: {
    SplashScreen: {
      launchShowDuration: 1500,
      launchAutoHide: true,
      backgroundColor: '#115E59',
      androidSplashResourceName: 'splash',
      showSpinner: false,
    },
    StatusBar: {
      style: 'DARK',
      backgroundColor: '#115E59',
      overlaysWebView: false,
    },
  },
};

export default config;
