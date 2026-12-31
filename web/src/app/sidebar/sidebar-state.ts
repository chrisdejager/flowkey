import { Injectable, computed, inject, linkedSignal, signal } from '@angular/core';
import { Screen } from '../screen';

const COLLAPSED_KEY = 'flowkey.sidebar-collapsed';

/**
 * How the sidebar shows. On a wide screen it is beside the page, whole or collapsed to its icons, which this browser
 * remembers. On a narrow one it is closed until the DJ opens it over the page, whole; it closes again when the screen gets wide.
 */
@Injectable({ providedIn: 'root' })
export class SidebarState {
  private readonly screen = inject(Screen);
  private readonly collapsedState = signal(storedCollapsed());
  private readonly openState = linkedSignal({ source: this.screen.narrow, computation: () => false });

  /** Only its icons show, beside the page. */
  readonly collapsed = computed(() => !this.screen.narrow() && this.collapsedState());
  /** It is open over the page, which waits behind it. */
  readonly over = computed(() => this.screen.narrow() && this.openState());
  /** All of it shows, so a message in it is seen. */
  readonly whole = computed(() => (this.screen.narrow() ? this.openState() : !this.collapsedState()));

  open(): void {
    this.openState.set(true);
  }

  close(): void {
    this.openState.set(false);
  }

  /** Its own button: collapses or expands it beside the page, closes it over the page. */
  toggle(): void {
    if (this.screen.narrow()) {
      this.close();
      return;
    }
    this.collapsedState.update((collapsed) => !collapsed);
    try {
      localStorage.setItem(COLLAPSED_KEY, String(this.collapsedState()));
    } catch {
      // Storage full or blocked: it stays as the DJ put it until the DJ leaves.
    }
  }
}

function storedCollapsed(): boolean {
  try {
    return localStorage.getItem(COLLAPSED_KEY) === 'true';
  } catch {
    return false;
  }
}
