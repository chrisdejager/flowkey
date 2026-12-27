import { DestroyRef, Injectable, inject, signal } from '@angular/core';

/**
 * Whether the app has the DJ's attention: the window has focus and the tab is visible. One signal from `blur`,
 * `focus` and `visibilitychange`. The player bar freezes on it, and asks Spotify once what plays on the change back to
 * focused; the set page refreshes the source playlist then.
 */
@Injectable({ providedIn: 'root' })
export class FocusService {
  private readonly state = signal(!document.hidden);
  readonly focused = this.state.asReadonly();

  constructor() {
    const blur = (): void => this.state.set(false);
    const focus = (): void => this.state.set(true);
    const visibility = (): void => this.state.set(!document.hidden);
    window.addEventListener('blur', blur);
    window.addEventListener('focus', focus);
    document.addEventListener('visibilitychange', visibility);
    inject(DestroyRef).onDestroy(() => {
      window.removeEventListener('blur', blur);
      window.removeEventListener('focus', focus);
      document.removeEventListener('visibilitychange', visibility);
    });
  }
}
