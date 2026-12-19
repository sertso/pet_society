// Opt-in rewarded videos (the game's only income). The server decides everything: it hands out a view id,
// AdMob sends it back in the signed SSV callback, and only then the server grants the reward.
// Shown only when the server says ads are on (state.ads !== null); off until the owner approves.
import { Capacitor } from '@capacitor/core';
import type { AdPlacement, AdResult, Api } from './api';

// Test builds always play Google's demo videos: tapping real ads on our own phones gets the AdMob account
// banned. Only a release build sets VITE_ADMOB_REWARDED_UNIT to the real unit
// (ca-app-pub-6387020780570316/8794154151, see client/.env.example).
const DEMO_UNIT = 'ca-app-pub-3940256099942544/5224354917';
const UNIT = (import.meta.env.VITE_ADMOB_REWARDED_UNIT as string | undefined) || DEMO_UNIT;

const TEST_BUILD = !import.meta.env.VITE_ADMOB_REWARDED_UNIT;

type AdMobModule = typeof import('@capacitor-community/admob');
let sdk: Promise<AdMobModule | null> | null = null;
/** Why the ad SDK is not available, shown to the player instead of failing silently. */
let sdkError = '';
/** False when consent could not be checked: then ads are requested non-personalized (npa). */
let personalized = false;

/** Consent (UMP) first, then the SDK. Null on the web or when consent does not allow ads. */
function admob(): Promise<AdMobModule | null> {
  if (!Capacitor.isNativePlatform()) return Promise.resolve(null);
  sdk ??= (async () => {
    const mod = await import('@capacitor-community/admob');
    const { AdMob, AdmobConsentStatus, MaxAdContentRating } = mod;
    let info: Awaited<ReturnType<typeof AdMob.requestConsentInfo>> | null = null;
    try {
      info = await AdMob.requestConsentInfo();
      if (info.isConsentFormAvailable && info.status === AdmobConsentStatus.REQUIRED) info = await AdMob.showConsentForm();
      personalized = true;
    } catch {
      // Consent info could not be read (e.g. no consent message published in AdMob yet). Ads still play,
      // but only non-personalized ones, which need no consent.
      personalized = false;
    }
    if (info && !info.canRequestAds) {
      sdk = null; // ask again on the next tap
      sdkError = 'ad consent not given';
      return null;
    }
    sdkError = '';
    // Content rating is about PEGI 3: ads must fit it (Play ads policy), so General only.
    await AdMob.initialize({ maxAdContentRating: MaxAdContentRating.General });
    return mod;
  })().catch((e: unknown) => {
    sdk = null; // try again next time
    sdkError = (e as { message?: string })?.message || String(e);
    return null;
  });
  return sdk;
}

/** Where consent law asks for it, Settings shows a button that reopens the ad privacy choices. */
export async function adPrivacyRequired(): Promise<boolean> {
  if (!Capacitor.isNativePlatform()) return false;
  const { AdMob } = await import('@capacitor-community/admob');
  const info = await AdMob.requestConsentInfo().catch(() => null);
  return String(info?.privacyOptionsRequirementStatus) === 'REQUIRED';
}

export async function showAdPrivacyOptions(): Promise<void> {
  const { AdMob } = await import('@capacitor-community/admob');
  await AdMob.showPrivacyOptionsForm();
  sdk = null; // the choice may have changed
}

/** Test builds show the SDK's reason so a phone test can tell us what failed; release builds stay generic. */
const why = (detail: string) => (TEST_BUILD && detail.trim() ? ` (${detail.trim()})` : '');

const sleep = (ms: number) => new Promise((r) => setTimeout(r, ms));

/**
 * Plays one rewarded video for a placement and waits for the server's verdict.
 * Resolves with the result, or with a short message for the player.
 */
let playing = false;

export async function watchAd(api: Api, placement: AdPlacement, visitId?: number): Promise<AdResult | string> {
  if (playing) return 'A video is already playing.';
  playing = true;
  try {
    return await play(api, placement, visitId);
  } finally {
    playing = false;
  }
}

async function play(api: Api, placement: AdPlacement, visitId?: number): Promise<AdResult | string> {
  const native = Capacitor.isNativePlatform();
  // On the phone a reward always needs a video that was really shown; only the web dev build skips it.
  const ads = native ? await admob() : null;
  if (native && !ads) return `The video could not start${why(sdkError)}. Please try again later.`;
  const view = await api.adStart(placement, visitId);
  if (ads) {
    try {
      // isTesting: test builds ask Google for test videos only, whatever the ad unit.
      await ads.AdMob.prepareRewardVideoAd({ adId: UNIT, isTesting: TEST_BUILD, npa: !personalized, ssv: { userId: view.user_id, customData: view.id } });
      await ads.AdMob.showRewardVideoAd();
    } catch (e) {
      const err = e as { code?: string; message?: string };
      if (err.code === 'REWARDED_AD_CANCELLED') return 'The video was closed early, so there is no reward this time.';
      console.error('rewarded ad failed', err);
      return `No video is available right now${why(`${err.code ?? ''} ${err.message ?? ''}`)}. Please try again later.`;
    }
  } else if (!view.fake) {
    return 'Videos play in the phone app.';
  }
  // Test servers (ADS_FAKE) grant directly, because Google's test videos never call the server back.
  if (view.fake) return api.adComplete(view.id);
  for (let i = 0; i < 12; i++) {
    await sleep(i < 4 ? 1000 : 2500);
    const res = await api.adStatus(view.id).catch(() => null);
    if (res && res.status !== 'pending') return res;
  }
  return 'Thanks for watching! Your reward is on its way; it will show up in a moment.';
}

/** Short line for the player once a view is settled. */
export function rewardText(res: AdResult): string {
  if (res.status !== 'granted' || !res.reward) return 'That video did not count. Please try another one.';
  if (res.reward.crafted) return 'Your new token finished it! 🎉 It is in your things now.';
  if (res.reward.tokens !== undefined) return `+1 token: ${res.reward.tokens} of ${res.reward.needed}.`;
  return `+${res.reward.gold} gold!`;
}

/** A small opt-in question ("watch a video for …?"). Resolves true only when the player says yes. */
export function offerAd(title: string, text: string, okLabel: string): Promise<boolean> {
  if (document.querySelector('.name-dialog')) return Promise.resolve(false);
  return new Promise((resolve) => {
    const wrap = document.createElement('div');
    wrap.className = 'name-dialog';
    const box = document.createElement('form');
    const t = document.createElement('p');
    t.textContent = title;
    const note = document.createElement('small');
    note.textContent = text;
    const row = document.createElement('div');
    const no = document.createElement('button');
    no.type = 'button';
    no.textContent = 'No thanks';
    const yes = document.createElement('button');
    yes.type = 'submit';
    yes.textContent = okLabel;
    row.append(no, yes);
    box.append(t, note, row);
    wrap.append(box);
    document.body.append(wrap);
    const done = (v: boolean) => {
      wrap.remove();
      resolve(v);
    };
    no.addEventListener('click', () => done(false));
    wrap.addEventListener('click', (e) => e.target === wrap && done(false));
    box.addEventListener('submit', (e) => {
      e.preventDefault();
      done(true);
    });
  });
}
