import { ChangeDetectionStrategy, Component, ElementRef, Injector, afterNextRender, computed, effect, inject, untracked, viewChild } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { ActivatedRouteSnapshot, NavigationEnd, Router, RouterOutlet } from '@angular/router';
import { filter, map } from 'rxjs';
import { SourceFooterComponent } from './about/source-footer.component';
import { IndexStore } from './index/index.store';
import { PlayerBarComponent } from './player/player-bar.component';
import { IgnoreHeldEnterDirective } from './ignore-held-enter.directive';
import { Screen } from './screen';
import { SessionStore } from './session/session.store';
import { MissedPlaylist, MissedPlaylistComponent } from './sidebar/missed-playlist.component';
import { SidebarState } from './sidebar/sidebar-state';
import { SidebarComponent } from './sidebar/sidebar.component';

/** How long after it opened a click beside the sidebar is no wish to close it. */
const SETTLE_MS = 350;

/**
 * The shell of every screen: the test-data banner, the sidebar beside the screen, the player bar. It is as high as the
 * window and never scrolls itself: a screen scrolls in `main`, the set screen in its own two columns. On a narrow screen
 * the sidebar is closed; the menu button on top of every screen opens it over the page, which is inert behind it. The
 * focus goes into the sidebar and back to that button; Escape and a click beside it close it too. A bare screen (login: app.routes.ts) has only itself and the footer.
 */
@Component({
  imports: [IgnoreHeldEnterDirective, RouterOutlet, MissedPlaylistComponent, PlayerBarComponent, SidebarComponent, SourceFooterComponent],
  selector: 'app-root',
  changeDetection: ChangeDetectionStrategy.OnPush,
  host: { '(click)': 'beside($event)', '(document:keydown.escape)': 'escape($event)' },
  template: `
    @let at = screen();
    @let behind = covered() ? '' : null;
    @if (at && !at.bare) {
      @if (session.me()?.demo) {
        <p class="test-data" role="note" [attr.inert]="behind"><strong>Demo</strong> — a made-up library. Everything you change goes back every night.</p>
      } @else if (session.me()?.testData) {
        <p class="test-data" role="note" [attr.inert]="behind"><strong>Test data</strong> — this is a sample library. flowkey.chrisdejager.nl runs on your Spotify.</p>
      }
    }
    <div class="body">
      @if (at && !at.bare) {
        <a class="skip btn" href="#content" [attr.inert]="behind" (click)="skip($event, content)">Skip to content</a>
      }
      @if (at && !at.bare) {
        <app-sidebar [labelsFrom]="labelsFrom()" />
      }
      <main #content id="content" tabindex="-1" [attr.inert]="behind">
        @if (at && !at.bare && window.narrow()) {
          <button #menu type="button" class="menu btn ghost icon" appIgnoreHeldEnter [attr.aria-label]="menuLabel()" [title]="menuLabel()" (click)="sidebar.open()"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>@if (index.error()) {<span class="mark"></span>}</button>
        }
        <router-outlet />
      </main>
      @if (at && !at.bare && window.narrow()) {
        <div class="beside" [class.on]="covered()" (mousedown)="$event.preventDefault()"></div>
      }
    </div>
    @if (at && !at.bare) {
      @if (missed.failure() && !sidebar.whole()) {
        <app-missed-playlist [attr.inert]="behind" (dismissed)="content.focus()" />
      }
      <app-player-bar [attr.inert]="behind" [pinned]="at.playlistId !== null" />
    } @else if (at) {
      <app-source-footer />
    }
  `,
  styles: `
    :host { display: flex; flex-direction: column; height: 100dvh; padding-top: var(--safe-top); }
    .test-data { padding: var(--space-2) var(--gutter); background: var(--surface-raised); border-bottom: 1px solid var(--border); color: var(--text-muted); font-size: var(--text-md); text-align: center; }
    .test-data strong { color: var(--text); font-weight: 600; }
    .body { position: relative; flex: 1; min-height: 0; display: flex; }
    .skip { position: absolute; top: var(--space-2); left: var(--space-3); z-index: 3; }
    .skip:not(:focus) { clip-path: inset(50%); pointer-events: none; }
    main:focus-visible { outline-offset: -2px; }
    /* No space below: a list runs on to the player bar. */
    main { position: relative; flex: 1; min-width: 0; padding: var(--space-4) var(--gutter) 0; overflow-y: auto; }
    app-source-footer { align-self: center; padding: var(--space-3) var(--gutter); }
    app-missed-playlist { padding: var(--space-1) max(var(--gutter), var(--safe-right)) var(--space-1) max(var(--gutter), var(--safe-left)); background: var(--surface-raised); border-top: 1px solid var(--border); }
    @media (max-width: 999.98px) { main { padding: var(--space-2) max(var(--gutter), var(--safe-right)) 0 max(var(--gutter), var(--safe-left)); } }
    /* In the corner of the screen it is on, which keeps --menu-room free there. */
    .menu { position: absolute; top: var(--space-2); left: max(var(--gutter), var(--safe-left)); z-index: 1; }
    .mark { position: absolute; top: 6px; right: 6px; width: 8px; height: 8px; border-radius: var(--radius-pill); background: var(--danger); }
    /* It stays a moment after it closed, out of sight: the second tap of a double-tap ends on it, not on the page. */
    .beside { position: fixed; inset: 0; z-index: 4; background: var(--dim); opacity: 0; visibility: hidden; transition: opacity 0.2s, visibility 0s 0.5s; }
    .beside.on { opacity: 1; visibility: visible; transition-delay: 0s; }
    @media (max-width: 559.98px) { .test-data { padding-block: var(--space-1); font-size: var(--text-sm); } }
  `,
})
export class App {
  protected readonly index = inject(IndexStore);
  protected readonly sidebar = inject(SidebarState);
  protected readonly missed = inject(MissedPlaylist);
  protected readonly window = inject(Screen);
  private readonly injector = inject(Injector);
  private readonly aside = viewChild(SidebarComponent);
  private readonly menu = viewChild<ElementRef<HTMLButtonElement>>('menu');
  protected readonly session = inject(SessionStore);
  private readonly router = inject(Router);
  /** What the active route says about the screen, after every navigation; null until the first (the guard may still ask who she is). */
  protected readonly screen = toSignal(
    this.router.events.pipe(
      filter((event) => event instanceof NavigationEnd),
      map(() => screenOf(this.router.routerState.snapshot.root)),
    ),
    { initialValue: null },
  );
  /** The playlist Labels leads back to: the open set screen, or the one the labels screen was opened from (?from=). */
  protected readonly labelsFrom = computed(() => this.screen()?.playlistId ?? this.screen()?.from ?? null);

  /** When it opened over the page, or closed. */
  private changedAt = 0;
  /** The sidebar is open over the page. */
  protected readonly covered = computed(() => this.sidebar.over() && this.screen()?.bare === false);
  protected readonly menuLabel = computed(() => `Open the sidebar${this.index.error() === null ? '' : ': there is a message about your library'}`);

  constructor() {
    // The focus goes in and comes back; not when the sidebar is beside the page again, on a screen that got wide.
    let covered = false;
    effect(() => {
      const now = this.covered();
      if (now !== covered && untracked(this.window.narrow)) {
        afterNextRender(() => (now ? this.aside() : this.menu()?.nativeElement)?.focus(), { injector: this.injector });
      }
      covered = now;
      this.changedAt = performance.now();
    });
    // The sidebar's index status and her latest read once she is known: before that every API call but /api/me and
    // /api/about answers 401. Her first read after her first login is followed from here, while she works.
    effect(() => {
      if (this.session.me() !== null) {
        untracked(() => void this.index.load());
      }
    });
  }

  /** A click beside the sidebar over the page closes it. Not the second tap of a double-tap on the button that opened it, while it slides in. */
  protected beside(event: Event): void {
    if ((event.target as Element).classList.contains('beside') && performance.now() - this.changedAt > SETTLE_MS) {
      this.sidebar.close();
    }
  }

  /** Escape closes the sidebar over the page, unless it was for something in it: its dialog, or a search it cleared. */
  protected escape(event: Event): void {
    if (this.covered() && !event.defaultPrevented && (event.target as Element).closest('dialog') === null) {
      this.sidebar.close();
    }
  }

  /** Past the sidebar's links with the keyboard. Not by the address: with <base href="/">, #content is another page. */
  protected skip(event: Event, content: HTMLElement): void {
    event.preventDefault();
    content.focus();
  }
}

/**
 * The :playlistId of the deepest active route (only the set screen has one, and there the player bar is always shown), its ?from= (only the labels screen reads
 * it), and whether it is a bare screen (login: app.routes.ts).
 */
function screenOf(root: ActivatedRouteSnapshot): { readonly playlistId: string | null; readonly from: string | null; readonly bare: boolean } {
  let route = root;
  while (route.firstChild !== null) {
    route = route.firstChild;
  }
  return { playlistId: route.paramMap.get('playlistId'), from: route.queryParamMap.get('from'), bare: route.data['bare'] === true };
}
