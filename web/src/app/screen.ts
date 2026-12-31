import { Injectable, signal } from '@angular/core';

/** The same width as in the styles: `@media (max-width: 999.98px)`. */
const NARROW = '(max-width: 999.98px)';

/**
 * Whether the window is narrow (a phone, a tablet upright): then the sidebar slides in over the page and the set screen shows one column at a time. The
 * styles lay the page out by their own media query; this is for what they cannot do: where the focus goes, what is inert, what to scroll to.
 */
@Injectable({ providedIn: 'root' })
export class Screen {
  private readonly query = window.matchMedia(NARROW);
  private readonly narrowState = signal(this.query.matches);
  readonly narrow = this.narrowState.asReadonly();

  constructor() {
    this.query.addEventListener('change', () => this.narrowState.set(this.query.matches));
  }
}
