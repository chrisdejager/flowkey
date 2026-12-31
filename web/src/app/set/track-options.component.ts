import { ChangeDetectionStrategy, Component, ElementRef, Injector, afterNextRender, computed, inject, input, signal, viewChild } from '@angular/core';
import { BpmFactor, CorrectableTrack } from '../api/types';
import { SetStore } from './set.store';

/** Room the menu needs below the ⋯ button; with less, it opens above it. */
const MENU_ROOM = 140;
/** Between the ⋯ button and the menu. */
const MENU_GAP = 4;

/** Where the open menu sits in the viewport: under or above the ⋯ button, its right edge in line with it. */
interface MenuPlace {
  readonly top: number | null;
  readonly bottom: number | null;
  readonly right: number;
}

/**
 * The more-options menu at the end of a track row (Chris, 2026-12-10: the BPM correction among the extra options). A ⋯
 * button opens a small menu: "BPM ×2" and "BPM ½", or "Reset BPM (56)" once she corrected it. A track without a BPM has
 * no items, so no ⋯ at all. Out of sight (keeping its place, and its turn for the Tab key) until the row is hovered or has keyboard focus, and while
 * the menu is open; always in sight on a touch screen; the row's component reveals it. The menu is fixed to the viewport, so no scrolling card clips it.
 * Escape, a click outside, Tab, scrolling or resizing closes it; Escape, a choice and ⋯ again give the focus back to ⋯.
 */
@Component({
  selector: 'app-track-options',
  changeDetection: ChangeDetectionStrategy.OnPush,
  host: { '[class.open]': 'place() !== null', '(document:click)': 'outside($event)', '(window:resize)': 'close(false)' },
  template: `
    @let item = track();
    @if (item.bpm !== null) {
      <button #toggle type="button" class="btn ghost icon" title="More options" aria-haspopup="menu" [attr.aria-expanded]="place() !== null"
        [attr.aria-label]="'More options for ' + item.title" (click)="toggleMenu()">⋯</button>
      @if (place(); as at) {
        <div #menu class="menu" role="menu" tabindex="-1" [attr.aria-label]="'Options for ' + item.title" [style.top.px]="at.top" [style.bottom.px]="at.bottom"
          [style.right.px]="at.right" (keydown)="key($event)">
          @if (item.bpmFactor === 1) {
            <button type="button" role="menuitem" [disabled]="store.correctionWaits()" (click)="correct(2)">BPM ×2</button>
            <button type="button" role="menuitem" [disabled]="store.correctionWaits()" (click)="correct(0.5)">BPM ½</button>
          } @else {
            <button type="button" role="menuitem" [disabled]="store.correctionWaits()" (click)="correct(1)">Reset BPM ({{ original() }})</button>
          }
        </div>
      }
    }
  `,
  styles: `
    /* Out of sight, not out of reach: Tab still comes here, and the row shows it then. Without a mouse it always shows. */
    :host { display: inline-flex; opacity: 0; }
    :host(.open) { opacity: 1; }
    @media (hover: none) { :host { opacity: 1; } }
    .btn.icon { font-size: 18px; line-height: 1; }
    .menu {
      position: fixed; z-index: 20; display: flex; flex-direction: column; min-width: 168px; padding: var(--space-1);
      background: var(--surface-raised); border: 1px solid var(--border-control); border-radius: var(--radius-control); box-shadow: var(--shadow);
    }
    [role='menuitem'] {
      min-height: var(--touch); padding: 0 var(--space-3); font: inherit; font-size: var(--text-md); text-align: left; color: var(--text);
      background: none; border: 0; border-radius: var(--radius-control); cursor: pointer;
    }
    [role='menuitem']:hover:not(:disabled), [role='menuitem']:focus-visible { background: var(--accent-bg); outline-offset: -2px; }
    [role='menuitem']:disabled { opacity: 0.6; cursor: wait; }
  `,
})
export class TrackOptionsComponent {
  protected readonly store = inject(SetStore);
  private readonly host = inject<ElementRef<HTMLElement>>(ElementRef);
  private readonly injector = inject(Injector);
  readonly track = input.required<CorrectableTrack>();

  private readonly toggle = viewChild<ElementRef<HTMLButtonElement>>('toggle');
  private readonly menu = viewChild<ElementRef<HTMLElement>>('menu');
  /** Null while the menu is closed. */
  protected readonly place = signal<MenuPlace | null>(null);
  /** Ends the scroll listener of the open menu. */
  private listening = new AbortController();

  /** The provider's BPM, rounded as the lists show a BPM. */
  protected readonly original = computed(() => {
    const track = this.track();
    return Math.round((track.bpm ?? 0) / track.bpmFactor);
  });

  protected toggleMenu(): void {
    if (this.place() !== null) {
      this.close(true);
      return;
    }
    const rect = this.toggle()!.nativeElement.getBoundingClientRect();
    const right = window.innerWidth - rect.right;
    this.place.set(
      window.innerHeight - rect.bottom >= MENU_ROOM
        ? { top: rect.bottom + MENU_GAP, bottom: null, right }
        : { top: null, bottom: window.innerHeight - rect.top + MENU_GAP, right },
    );
    this.listening = new AbortController();
    window.addEventListener('scroll', () => this.close(false), { capture: true, signal: this.listening.signal });
    afterNextRender(() => this.items()[0].focus(), { injector: this.injector });
  }

  /** Closes the menu (a closed one stays closed); with `refocus` the focus goes back to ⋯ (Escape, a choice, ⋯ again). */
  close(refocus: boolean): void {
    this.place.set(null);
    this.listening.abort();
    if (refocus) {
      this.toggle()!.nativeElement.focus();
    }
  }

  protected outside(event: Event): void {
    if (!this.host.nativeElement.contains(event.target as Node)) {
      this.close(false);
    }
  }

  /** Escape closes, Tab leaves (and closes). The menu holds two items at most, so either arrow moves to the other one. */
  protected key(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
      event.preventDefault();
      this.close(true);
    } else if (event.key === 'Tab') {
      this.close(false);
    } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
      event.preventDefault();
      const items = this.items();
      items[(items.indexOf(document.activeElement as HTMLButtonElement) + 1) % items.length].focus();
    }
  }

  protected correct(factor: BpmFactor): void {
    this.close(true);
    void this.store.correctBpm(this.track().recordingId, factor);
  }

  private items(): HTMLButtonElement[] {
    return Array.from(this.menu()!.nativeElement.querySelectorAll<HTMLButtonElement>('[role=menuitem]'));
  }
}
