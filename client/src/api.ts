// Thin client for the Laravel API. The client never sends amounts, only ids/slugs.
const DEFAULT_BASE = (import.meta.env.VITE_API_URL as string | undefined) ?? 'http://localhost:8000/api/v1';
const TOKEN_KEY = 'porchlings.token';
const SERVER_KEY = 'porchlings.server';

/** Test builds can point at any server (e.g. the owner's PC on Wi-Fi); stored on the device. */
export function serverAddress(): string {
  return localStorage.getItem(SERVER_KEY) ?? DEFAULT_BASE.replace(/\/api\/v1\/?$/, '');
}

export function setServerAddress(address: string) {
  let url = address.trim().replace(/\/+$/, '');
  if (!/^https?:\/\//i.test(url)) url = 'http://' + url;
  localStorage.setItem(SERVER_KEY, url);
  localStorage.removeItem(TOKEN_KEY); // accounts belong to one server
}

const base = () => serverAddress() + '/api/v1';

export type Visit = {
  id: number;
  cat: string;
  rarity: string;
  status: 'arrived' | 'fed' | 'collected' | 'left';
  bowl: number;
  bonding_change: number | null;
  gold_left: number | null;
};

export type Gift = { cat: string; gold: number; food: string | null; food_count: number };

export type AlbumCat = {
  cat: string;
  reveal_at: number;
  rarity: string;
  seen: boolean;
  name: string | null;
  visits: number;
  bonding: number;
  status: 'visitor' | 'bonded' | 'left' | null;
  favorite: string | null;
  favorite_name: string | null;
};

export type GameState = {
  player: { id: number; google_linked: boolean };
  wallet: { gold: number };
  inventory: { item: string; count: number }[];
  yard: { id: number; item: string; x: number; y: number }[];
  cats: { cat: string; bonding: number; status: 'visitor' | 'bonded' | 'left'; name: string | null; bed: string | null; head?: string | null; neck?: string | null }[];
  sitter_tokens: number;
  /** Resident cats with a morning gift waiting. */
  gifts_waiting?: number;
  decay: { periods: number; sitter_used: number; left: string[] };
  leave_warning: { cat: string; name: string } | null;
  visit: Visit | null;
  visits: Visit[];
  expansion: {
    left: boolean; right: boolean; bowls: number; bed_spots: number; beds: number; bed_room: number;
    steps: { left: number; right: number }; max_steps: { left: number; right: number }; prices: { left: number; right: number };
  };
  /** Rewarded videos left today; null while ads are switched off on the server. */
  ads?: AdOffers | null;
  catalog: { items: { slug: string; name: string; type: string; tier: number | null; gold_price: number | null }[]; cats: { slug: string; name: string; rarity: string }[]; food_pack: number };
};

export class ApiError extends Error {
  constructor(public status: number, public code: string, message: string) {
    super(message);
  }
}

export class Api {
  private token: string | null = localStorage.getItem(TOKEN_KEY);
  /** Set once the account is being deleted: no request may create a new guest after that. */
  private closed = false;

  async ensureSession(): Promise<void> {
    if (this.token) return;
    const res = await this.request<{ token: string }>('POST', '/auth/guest', { locale: navigator.language.slice(0, 5) });
    this.token = res.token;
    localStorage.setItem(TOKEN_KEY, res.token);
  }

  /** Link this (guest) game to a Google account so it can be restored on any device. */
  linkGoogle(idToken: string) { return this.request<{ linked: boolean }>('POST', '/auth/google/link', { id_token: idToken }); }

  /** Revokes this device's token on the server (the account itself stays). */
  logout() { return this.request<{ ok: boolean }>('POST', '/auth/logout', {}); }

  /** Switch this device to the game linked to that Google account. */
  async signInGoogle(idToken: string): Promise<void> {
    const res = await this.request<{ token: string }>('POST', '/auth/google', { id_token: idToken, locale: navigator.language.slice(0, 5) });
    this.token = res.token;
    localStorage.setItem(TOKEN_KEY, res.token);
  }

  state() { return this.request<GameState>('GET', '/state'); }
  tick() { return this.request<{ visits: Visit[] }>('POST', '/yard/tick'); }
  expand(side: 'left' | 'right') { return this.request<{ gold: number }>('POST', '/yard/expand', { side }); }
  feed(visitId: number, food: string) { return this.request<{ visit: Visit }>('POST', '/yard/feed', { visit_id: visitId, food }); }
  collect(visitId: number) { return this.request<{ gold: number; collected: number; double: CoinDouble | null }>('POST', '/yard/collect', { visit_id: visitId }); }
  async deleteAccount(): Promise<void> {
    this.closed = true;
    try {
      await this.request<{ deleted: boolean }>('DELETE', '/account', { confirm: 'DELETE' });
    } catch (e) {
      // 401: the account behind this token is already gone. Anything else: keep playing.
      if (!(e instanceof ApiError && e.status === 401)) {
        this.closed = false;
        throw e;
      }
    }
    this.forgetSession();
  }
  forgetSession() {
    this.token = null;
    localStorage.removeItem(TOKEN_KEY);
  }
  updateCat(cat: string, changes: { name?: string; bed?: string | null; head?: string | null; neck?: string | null }) {
    return this.request<{ cat: string; name: string | null; bed: string | null; bonding: number }>('PATCH', `/cats/${encodeURIComponent(cat)}`, changes);
  }
  place(item: string, x: number, y: number) { return this.request<{ slot_id: number }>('POST', '/yard/place', { item, x, y }); }
  release(cat: string, forCat?: string) {
    return this.request<{ released: string; moved_in: string | null }>('POST', `/cats/${encodeURIComponent(cat)}/release`, forCat ? { for: forCat } : {});
  }
  pet(cat: string) {
    return this.request<{ cat: string; bonding: number; gained: number }>('POST', `/cats/${encodeURIComponent(cat)}/pet`, {});
  }
  claimGifts() {
    return this.request<{ gifts: Gift[]; gold: number }>('POST', '/gifts/claim', {});
  }
  blueprints() { return this.request<Blueprints>('GET', '/blueprints'); }
  chooseBlueprint(item: string) { return this.request<Blueprints>('POST', `/blueprints/${encodeURIComponent(item)}/start`, {}); }
  startMinigame() { return this.request<YarnPuzzle>('POST', '/minigames/start', {}); }
  minigameResult(session: string, positions: [number, number][]) {
    return this.request<MinigameResult>('POST', '/minigames/result', { session, positions });
  }
  album() { return this.request<{ cats: AlbumCat[]; seen: number; total: number }>('GET', '/album'); }
  adStart(placement: AdPlacement, visitId?: number) {
    return this.request<{ id: string; user_id: string; fake: boolean }>('POST', '/ads/start', visitId ? { placement, visit_id: visitId } : { placement });
  }
  adStatus(id: string) { return this.request<AdResult>('GET', `/ads/${encodeURIComponent(id)}`); }
  /** Test servers only (ADS_FAKE). */
  adComplete(id: string) { return this.request<AdResult>('POST', `/ads/${encodeURIComponent(id)}/complete`, {}); }
  buy(item: string, quantity = 1) { return this.request<{ gold: number }>('POST', '/shop/buy', { item, quantity }); }

  private async request<T>(method: string, path: string, body?: unknown, retried = false): Promise<T> {
    if (this.closed && path !== '/account') throw new ApiError(0, 'closed', 'Account deleted.');
    let res: Response;
    try {
      res = await fetch(base() + path, {
        method,
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          ...(this.token ? { Authorization: `Bearer ${this.token}` } : {}),
        },
        body: body === undefined ? undefined : JSON.stringify(body),
      });
    } catch {
      throw new ApiError(0, 'offline', 'No connection. Please try again.');
    }
    if (res.status === 401 && this.token && !retried && !this.closed) {
      // Token lost on the server (e.g. fresh database): start a new guest session.
      this.token = null;
      localStorage.removeItem(TOKEN_KEY);
      await this.ensureSession();
      return this.request<T>(method, path, body, true);
    }
    const data = await res.json().catch(() => ({}));
    if (!res.ok) throw new ApiError(res.status, data.error ?? 'http_' + res.status, data.message ?? res.statusText);
    return data as T;
  }
}

export interface Blueprint { item: string; name: string; type: string; tokens: number; needed: number }
export interface Blueprints { active: string | null; wins_today: number; daily_wins: number; items: Blueprint[] }
export interface YarnPuzzle { session: string; type: 'yarn'; practice: boolean; nodes: [number, number][]; edges: [number, number][] }
export interface MinigameResult {
  won: boolean;
  /** Played after the daily token cap: a win gives no token. */
  practice?: boolean;
  item?: string;
  tokens?: number;
  needed?: number;
  crafted?: string | null;
  blueprints: Blueprints;
}

export type AdPlacement = 'gold' | 'gift_double' | 'token' | 'visit_double';
export interface AdOffers {
  fake: boolean;
  gold: { left: number; daily: number; gold: number };
  gift_double: { left: number; daily: number; gold: number };
  token: { left: number; daily: number };
  visit_double: { left: number; daily: number };
}
/** Optional "x2" video for a coin just collected (rare cats only). */
export interface CoinDouble { visit_id: number; gold: number; left: number }
export interface AdResult {
  status: 'pending' | 'granted' | 'refused';
  placement: AdPlacement;
  reward: { gold?: number; item?: string; tokens?: number; needed?: number; crafted?: string | null } | null;
  gold: number;
  ads: AdOffers | null;
}
