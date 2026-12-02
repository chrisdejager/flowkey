import { ChangeDetectionStrategy, Component, OnInit, computed, inject, signal } from '@angular/core';
import { Router, RouterLink } from '@angular/router';
import { FlowkeyApi } from '../api/flowkey-api';
import { requestIdOf } from '../api/request-id';
import { PlaylistSummary } from '../api/types';
import { PlaylistSearchComponent } from './playlist-search.component';
import { matchPlaylists, recentPlaylistIds } from './playlist-search';

/** How many playlists show without a query: the recent ones, or else the first in alphabetical order. */
const SHOWN_WITHOUT_QUERY = 10;

/** Route /: her playlists, to open one as the source playlist (/set/:playlistId). */
@Component({
  selector: 'app-playlist-picker',
  imports: [RouterLink, PlaylistSearchComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <section class="card">
      <div class="card-head"><h1>Open a playlist</h1></div>
    @if (failure(); as failure) {
      <p class="alert pad" role="alert">
        Could not load your playlists.
        @if (failure.requestId; as requestId) {
          Request id: {{ requestId }}
        }
      </p>
    } @else if (loaded()) {
      @let playlists = all();
      @if (playlists.length > 0) {
        <div class="search"><app-playlist-search [(query)]="query" [autofocus]="true" (submitted)="openFirst(playlists)" /></div>
        @let hits = shown();
        @if (query().trim() === '') {
          @if (recent().length > 0) {
            <p class="hint muted">Recently opened</p>
          } @else if (playlists.length > SHOWN_WITHOUT_QUERY) {
            <p class="hint muted">The first of your {{ playlists.length }} playlists. Search to find the others.</p>
          }
        } @else if (hits.length === 0) {
          <p class="pad muted">No playlists match “{{ query().trim() }}”.</p>
        }
        <ul>
          @for (playlist of hits; track playlist.id) {
            <li>
              <a class="name" [routerLink]="['/set', playlist.id]">{{ playlist.name }}</a>
              <span class="count muted">{{ playlist.trackCount }} {{ playlist.trackCount === 1 ? 'track' : 'tracks' }}</span>
              @if (!playlist.editable) {
                <span class="read-only muted">read-only</span>
              }
            </li>
          }
        </ul>
      } @else {
        <p class="pad muted">No playlists yet. Run <code>make fixtures</code> to load the sample.</p>
      }
    } @else {
      <p class="pad muted">Loading your playlists…</p>
    }
    </section>
  `,
  styles: `
    :host { display: block; max-width: 40rem; margin: 0 auto; }
    .pad { padding: var(--space-4) 18px; }
    .search { padding: var(--space-3) 18px; border-bottom: 1px solid var(--border); }
    .hint { margin: 0; padding: var(--space-2) 18px; font-size: var(--text-md); }
    ul { list-style: none; margin: 0; padding: 0; }
    li { display: flex; gap: var(--space-3); align-items: center; padding: 0 18px; border-bottom: 1px solid var(--border-row); }
    li:last-child { border-bottom: 0; }
    .name { flex: 1; min-height: var(--touch-large); display: flex; align-items: center; color: var(--text); text-decoration: none; font-weight: 500; }
    .name:hover { color: var(--accent); }
    .count, .read-only { font-size: var(--text-md); }
  `,
})
export class PlaylistPickerComponent implements OnInit {
  protected readonly SHOWN_WITHOUT_QUERY = SHOWN_WITHOUT_QUERY;
  private readonly api = inject(FlowkeyApi);
  private readonly router = inject(Router);

  /** Empty until loaded (the page says "Loading" meanwhile, so nothing reads it then). */
  protected readonly all = signal<readonly PlaylistSummary[]>(Array.of());
  protected readonly loaded = signal(false);
  protected readonly failure = signal<{ readonly requestId: string | null } | null>(null);

  protected readonly query = signal('');

  /** Read once: the set page remembers a playlist when it loads it, so this page is new by then. */
  private readonly recentIds = recentPlaylistIds();

  /** The recently opened playlists that still exist, most recent first. */
  protected readonly recent = computed<readonly PlaylistSummary[]>(() => {
    const playlists = this.all();
    return this.recentIds.flatMap((id) => playlists.find((playlist) => playlist.id === id) ?? []);
  });

  /** The hits of the query; without one the recent playlists, or the first ones. */
  protected readonly shown = computed<readonly PlaylistSummary[]>(() => {
    const playlists = this.all();
    if (this.query().trim() !== '') {
      return matchPlaylists(playlists, this.query());
    }
    return this.recent().length > 0 ? this.recent() : playlists.slice(0, SHOWN_WITHOUT_QUERY);
  });

  ngOnInit(): void {
    void this.load();
  }

  /** Enter in the search field opens the first hit. */
  protected openFirst(playlists: readonly PlaylistSummary[]): void {
    const first = matchPlaylists(playlists, this.query())[0];
    if (first) {
      void this.router.navigate(['/set', first.id]);
    }
  }

  private async load(): Promise<void> {
    try {
      this.all.set(await this.api.playlists());
      this.loaded.set(true);
    } catch (failure: unknown) {
      this.failure.set({ requestId: requestIdOf(failure) });
    }
  }
}
