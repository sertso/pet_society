// "Come back or <cat> leaves" local notification (docs/GAME_DESIGN.md, Decay).
// Native only: scheduled when the app goes to the background, cancelled when it comes back.
import { App } from '@capacitor/app';
import { Capacitor } from '@capacitor/core';
import { LocalNotifications } from '@capacitor/local-notifications';

const ID = 1001;
const AFTER_HOURS = 20; // a few hours before the 24 h decay step

type Warning = { cat: string; name: string } | null;

export class LeaveWarning {
  private current: Warning = null;
  private asked = false;

  constructor() {
    if (!Capacitor.isNativePlatform()) return;
    void App.addListener('pause', () => void this.schedule());
    void App.addListener('resume', () => void LocalNotifications.cancel({ notifications: [{ id: ID }] }));
  }

  /** Call after every /state: remembers who would leave next. */
  update(warning: Warning) {
    this.current = warning;
  }

  /** Ask for notification permission once the player has a cat to lose (Android 13+). */
  async askOnce() {
    if (!Capacitor.isNativePlatform() || this.asked) return;
    this.asked = true;
    const status = await LocalNotifications.checkPermissions();
    if (status.display === 'prompt') await LocalNotifications.requestPermissions();
  }

  private async schedule() {
    if (!this.current) return;
    const status = await LocalNotifications.checkPermissions();
    if (status.display !== 'granted') return;
    await LocalNotifications.schedule({
      notifications: [{
        id: ID,
        title: 'Porchlings',
        body: `If you don't come back within 24 hours, ${this.current.name} will leave.`,
        schedule: { at: new Date(Date.now() + AFTER_HOURS * 3600 * 1000), allowWhileIdle: true },
      }],
    });
  }
}
