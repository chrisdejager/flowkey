import { ChangeDetectionStrategy, Component, computed, effect, inject, untracked } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { ActivatedRouteSnapshot, NavigationEnd, Router, RouterOutlet } from '@angular/router';
import { filter, map } from 'rxjs';
import { SourceFooterComponent } from './about/source-footer.component';
import { IndexStore } from './index/index.store';
import { PlayerBarComponent } from './player/player-bar.component';
import { SessionStore } from './session/session.store';
import { SidebarComponent } from './sidebar/sidebar.component';

/**
 * The shell of every screen: the test-data banner, the sidebar beside the screen, the player bar. It is as high as the
 * window and never scrolls itself: a screen scrolls in `main`, the set screen in its own two columns. On a narrow screen
 * it all stacks and the page scrolls. A bare screen (login: app.routes.ts) has only itself and the footer.
 */
@Component({
  imports: [RouterOutlet, PlayerBarComponent, SidebarComponent, SourceFooterComponent],
  selector: 'app-root',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @let at = screen();
    @if (at && !at.bare) {
      @if (session.me()?.demo) {
        <p class="test-data" role="note"><strong>Demo</strong> — a made-up library. Everything you change goes back every night.</p>
      } @else if (session.me()?.testData) {
        <p class="test-data" role="note"><strong>Test data</strong> — this is a sample library. flowkey.chrisdejager.nl runs on your Spotify.</p>
      }
    }
    <div class="body">
      @if (at && !at.bare) {
        <a class="skip btn" href="#content" (click)="skip($event, content)">Skip to content</a>
      }
      @if (at && !at.bare) {
        <app-sidebar [labelsFrom]="labelsFrom()" />
      }
      <main #content id="content" tabindex="-1"><router-outlet /></main>
    </div>
    @if (at && !at.bare) {
      <app-player-bar [pinned]="at.playlistId !== null" />
    } @else if (at) {
      <app-source-footer />
    }
  `,
  styles: `
    :host { display: flex; flex-direction: column; height: 100dvh; }
    .test-data { padding: var(--space-2) var(--gutter); background: var(--surface-raised); border-bottom: 1px solid var(--border); color: var(--text-muted); font-size: var(--text-md); text-align: center; }
    .test-data strong { color: var(--text); font-weight: 600; }
    .body { position: relative; flex: 1; min-height: 0; display: flex; }
    app-sidebar { flex: none; width: 250px; }
    .skip { position: absolute; top: var(--space-2); left: var(--space-3); z-index: 3; }
    .skip:not(:focus) { clip-path: inset(50%); pointer-events: none; }
    main:focus-visible { outline-offset: -2px; }
    main { position: relative; flex: 1; min-width: 0; padding: var(--space-4) var(--gutter); overflow-y: auto; }
    app-source-footer { align-self: center; padding: var(--space-3) var(--gutter); }
    @media (max-width: 1200px) { main { padding-inline: var(--space-4); } }
    @media (max-width: 999.98px) {
      :host { height: auto; min-height: 100dvh; }
      .body { flex-direction: column; }
      app-sidebar { width: auto; }
      main { overflow-y: visible; }
    }
  `,
})
export class App {
  private readonly index = inject(IndexStore);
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

  constructor() {
    // The sidebar's index status and her latest read once she is known: before that every API call but /api/me and
    // /api/about answers 401. Her first read after her first login is followed from here, while she works.
    effect(() => {
      if (this.session.me() !== null) {
        untracked(() => void this.index.load());
      }
    });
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
