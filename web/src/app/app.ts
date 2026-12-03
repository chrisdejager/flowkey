import { DecimalPipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, computed, inject } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { ActivatedRouteSnapshot, NavigationEnd, Router, RouterLink, RouterOutlet } from '@angular/router';
import { filter, map } from 'rxjs';
import { IndexStore } from './index/index.store';
import { PlayerBarComponent } from './player/player-bar.component';

@Component({
  imports: [DecimalPipe, RouterLink, RouterOutlet, PlayerBarComponent],
  selector: 'app-root',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <p class="test-data" role="note"><strong>Test data</strong> — this is a sample library. Real Spotify connection coming soon.</p>
    <header>
      <a class="brand" routerLink="/">Flowkey</a>
      <div class="actions">
        @if (index.error(); as failure) {
          <span class="alert" role="alert">
            Could not refresh the index.
            @if (failure.requestId; as requestId) {
              Request id: {{ requestId }}
            }
          </span>
        }
        @if (index.status(); as status) {
          <span class="muted mono sub">Index: {{ status.withKeyAndBpm | number }} of {{ status.tracks | number }} tracks with key/BPM</span>
        }
        <a class="btn" routerLink="/labels" [queryParams]="labelsFrom() === null ? null : { from: labelsFrom() }">Labels</a>
        <button type="button" class="btn" [disabled]="index.refreshing()" (click)="index.refresh()"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/></svg> Refresh</button>
      </div>
    </header>
    <main><router-outlet /></main>
    <app-player-bar [pinned]="openSet() !== null" />
  `,
  styles: `
    :host { display: flex; flex-direction: column; min-height: 100vh; }
    .test-data { padding: var(--space-2) var(--gutter); background: var(--surface-raised); border-bottom: 1px solid var(--border); color: var(--text-muted); font-size: var(--text-md); text-align: center; }
    .test-data strong { color: var(--text); font-weight: 600; }
    header { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: var(--space-4); padding: var(--space-4) var(--gutter); border-bottom: 1px solid var(--border); }
    .actions { display: flex; align-items: center; gap: var(--space-4); flex-wrap: wrap; }
    .brand { font-size: var(--text-lg); font-weight: 600; color: var(--text); text-decoration: none; }
    main { flex: 1; padding: var(--space-5) var(--gutter); }
  `,
})
export class App {
  protected readonly index = inject(IndexStore);
  private readonly router = inject(Router);
  /** What the active route says about a set screen, after every navigation. */
  private readonly screen = toSignal(
    this.router.events.pipe(
      filter((event) => event instanceof NavigationEnd),
      map(() => screenOf(this.router.routerState.snapshot.root)),
    ),
    { initialValue: { playlistId: null, from: null } },
  );
  /** The playlist whose set screen is open, null on any other screen: pins the player bar. */
  protected readonly openSet = computed(() => this.screen().playlistId);
  /** The playlist Labels leads back to: the open set screen, or the one the labels screen was opened from (?from=). */
  protected readonly labelsFrom = computed(() => this.screen().playlistId ?? this.screen().from);

  constructor() {
    void this.index.load();
  }
}

/** The :playlistId of the deepest active route (only the set screen has one) and its ?from= (only the labels screen reads it). */
function screenOf(root: ActivatedRouteSnapshot): { readonly playlistId: string | null; readonly from: string | null } {
  let route = root;
  while (route.firstChild !== null) {
    route = route.firstChild;
  }
  return { playlistId: route.paramMap.get('playlistId'), from: route.queryParamMap.get('from') };
}
