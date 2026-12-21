import { DecimalPipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, computed, effect, inject, untracked } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { ActivatedRouteSnapshot, NavigationEnd, Router, RouterLink, RouterOutlet } from '@angular/router';
import { filter, map } from 'rxjs';
import { SourceFooterComponent } from './about/source-footer.component';
import { waitingText } from './api/source-busy';
import { IndexStore } from './index/index.store';
import { PlayerBarComponent } from './player/player-bar.component';
import { SessionStore } from './session/session.store';

@Component({
  imports: [DecimalPipe, RouterLink, RouterOutlet, PlayerBarComponent, SourceFooterComponent],
  selector: 'app-root',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (!screen().bare) {
      @if (session.me()?.demo) {
        <p class="test-data" role="note"><strong>Demo</strong> — a made-up library. Everything you change goes back every night.</p>
      } @else if (session.me()?.testData) {
        <p class="test-data" role="note"><strong>Test data</strong> — this is a sample library. flowkey.chrisdejager.nl runs on your Spotify.</p>
      }
      <header>
        <a class="brand" routerLink="/">Flowkey</a>
        <div class="actions">
          @if (index.error(); as failure) {
            @if (failure.kind === 'read') {
              <span class="alert" role="alert">Reading your library did not work.</span>
            } @else {
              <span class="alert" role="alert">
                Could not refresh the index.
                @if (failure.requestId; as requestId) {
                  Request id: {{ requestId }}
                }
              </span>
            }
          }
          @if (index.status(); as status) {
            <span class="muted mono sub index">Index: {{ status.withKeyAndBpm | number }} of {{ status.tracks | number }} tracks with key/BPM</span>
          }
          <a class="btn" routerLink="/labels" [queryParams]="labelsFrom() === null ? null : { from: labelsFrom() }">Labels</a>
          @if (index.refreshing()) {
            @let total = index.read()?.playlistsTotal ?? null;
            @if (waiting(); as waiting) {
              <span class="muted sub reading" aria-live="polite">{{ waiting }}</span>
              @if (total !== null) {
                <progress [max]="total || 1" [value]="total === 0 ? 1 : index.read()?.playlistsDone" aria-label="Playlists read"></progress>
              }
            } @else if (total !== null) {
              <span class="muted sub reading" aria-live="polite">Reading {{ index.read()?.playlistsDone | number }} of {{ total | number }} playlists</span>
              <progress [max]="total || 1" [value]="total === 0 ? 1 : index.read()?.playlistsDone" aria-label="Playlists read"></progress>
            } @else if (listing(); as read) {
              <span class="muted sub reading" aria-live="polite">Listing your playlists: {{ read.playlistsListed | number }}</span>
            } @else {
              <span class="muted sub reading" aria-live="polite">Reading your library…</span>
            }
          }
          <button type="button" class="btn" [disabled]="index.refreshing()" (click)="index.refresh()"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/></svg> {{ index.error()?.kind === 'read' ? 'Try again' : 'Refresh' }}</button>
          @if (session.me(); as me) {
            <span class="muted sub account">Signed in as {{ me.name }}</span>
            <button type="button" class="btn ghost" (click)="logOut()">Log out</button>
          }
        </div>
      </header>
    }
    <main><router-outlet /></main>
    @if (!screen().bare) {
      <app-player-bar [pinned]="openSet() !== null" />
    }
    <app-source-footer />
  `,
  styles: `
    :host { display: flex; flex-direction: column; min-height: 100vh; }
    .test-data { padding: var(--space-2) var(--gutter); background: var(--surface-raised); border-bottom: 1px solid var(--border); color: var(--text-muted); font-size: var(--text-md); text-align: center; }
    .test-data strong { color: var(--text); font-weight: 600; }
    header { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: var(--space-4); padding: var(--space-4) var(--gutter); border-bottom: 1px solid var(--border); }
    .actions { display: flex; align-items: center; gap: var(--space-4); flex-wrap: wrap; }
    progress { width: 96px; height: 6px; accent-color: var(--accent); }
    .brand { font-size: var(--text-lg); font-weight: 600; color: var(--text); text-decoration: none; }
    main { flex: 1; padding: var(--space-5) var(--gutter); }
  `,
})
export class App {
  protected readonly index = inject(IndexStore);
  protected readonly session = inject(SessionStore);
  private readonly router = inject(Router);
  /** What the active route says about the screen, after every navigation; bare until the first (the guard may still ask who she is). */
  protected readonly screen = toSignal(
    this.router.events.pipe(
      filter((event) => event instanceof NavigationEnd),
      map(() => screenOf(this.router.routerState.snapshot.root)),
    ),
    { initialValue: { playlistId: null, from: null, bare: true } },
  );
  /** The read she follows while it runs (it lists her playlists until its total is known); null while queued. */
  protected readonly listing = computed(() => {
    const read = this.index.read();
    return read?.state === 'running' ? read : null;
  });
  /** While Spotify asks the read she follows to wait: until when, in place of how far it is. */
  protected readonly waiting = computed(() => waitingText(this.index.read()));
  /** The playlist whose set screen is open, null on any other screen: pins the player bar. */
  protected readonly openSet = computed(() => this.screen().playlistId);
  /** The playlist Labels leads back to: the open set screen, or the one the labels screen was opened from (?from=). */
  protected readonly labelsFrom = computed(() => this.screen().playlistId ?? this.screen().from);

  constructor() {
    // The header's index status and her latest read once she is known: before that every API call but /api/me and
    // /api/about answers 401. Her first read after her first login is followed from here, while she works.
    effect(() => {
      if (this.session.me() !== null) {
        untracked(() => void this.index.load());
      }
    });
  }

  protected async logOut(): Promise<void> {
    await this.session.logout();
    await this.router.navigateByUrl('/login');
  }
}

/**
 * The :playlistId of the deepest active route (only the set screen has one), its ?from= (only the labels screen reads
 * it), and whether it is a bare screen (login: app.routes.ts).
 */
function screenOf(root: ActivatedRouteSnapshot): { readonly playlistId: string | null; readonly from: string | null; readonly bare: boolean } {
  let route = root;
  while (route.firstChild !== null) {
    route = route.firstChild;
  }
  return { playlistId: route.paramMap.get('playlistId'), from: route.queryParamMap.get('from'), bare: route.data['bare'] === true };
}
