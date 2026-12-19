// Google sign-in on Android through Credential Manager (@capawesome/capacitor-google-sign-in).
// The plugin always gets the WEB client id; the Android client (package + SHA-1) must exist in the same
// Google Cloud project. Client ids are public, not secrets.
import { Capacitor } from '@capacitor/core';
import { GoogleSignIn } from '@capawesome/capacitor-google-sign-in';

const WEB_CLIENT_ID = (import.meta.env.VITE_GOOGLE_WEB_CLIENT_ID as string | undefined)
  ?? '553817056746-qefvbd7d6crrmeviia0qrrcrgkkgco6i.apps.googleusercontent.com';

let ready: Promise<void> | null = null;

export const googleAvailable = () => Capacitor.isNativePlatform();

/** Returns a Google ID token, or null when the player cancelled. Throws with a readable message otherwise. */
export async function googleIdToken(): Promise<string | null> {
  ready ??= GoogleSignIn.initialize({ clientId: WEB_CLIENT_ID });
  await ready;
  try {
    const res = await GoogleSignIn.signIn();
    return res.idToken ?? null;
  } catch (e) {
    const code = (e as { code?: string }).code ?? '';
    if (/cancel/i.test(code)) return null;
    if (/NO_CREDENTIAL|NoCredential/i.test(code)) throw new Error('No Google account on this phone. Add one in Android settings.');
    throw new Error(`Google sign-in failed (${code || (e as Error).message}).`);
  }
}
