import { ChangeDetectionStrategy, Component, OnInit, inject, signal } from '@angular/core';
import { Router, RouterLink } from '@angular/router';
import { FlowkeyApi } from '../api/flowkey-api';
import { requestIdOf } from '../api/request-id';
import { PlaylistSummary } from '../api/types';
import { PlaylistSearchComponent } from './playlist-search.component';
import { matchPlaylists, recentPlaylistIds, rememberPlaylist } from './playlist-search';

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
    } @else if (playlists(); as playlists) {
      @if (playlists.length > 0) {
        <div class="search"><app-playlist-search [(query)]="query" [autofocus]="true" (submitted)="openFirst(playlists)" /></div>
        @let hits = shown(playlists);
        @if (query().trim() === '') {
          <p class="hint muted">{{ recent(playlists).length > 0 ? 'Recently opened' : 'The first of your ' + playlists.length + ' playlists. Search to find the others.' }}</p>
        } @else if (hits.length === 0) {
          <p class="pad muted">No playlists match “{{ query().trim() }}”.</p>
        }
        <ul>
          @for (playlist of hits; track playlist.id) {
            <li>
              <a class="name" [routerLink]="['/set', playlist.id]" (click)="remember(playlist)">{{ playlist.name }}</a>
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
  private readonly api = inject(FlowkeyApi);
  private readonly router = inject(Router);

  /** Null while loading. */
  protected readonly playlists = signal<readonly PlaylistSummary[] | null>(null);
  protected readonly failure = signal<{ readonly requestId: string | null } | null>(null);

  protected readonly query = signal('');

  /** The recently opened playlists that still exist, most recent first. */
  protected recent(playlists: readonly PlaylistSummary[]): readonly PlaylistSummary[] {
    return recentPlaylistIds().flatMap((id) => playlists.find((playlist) => playlist.id === id) ?? []);
  }

  /** The hits of the query; without one the recent playlists, or the first ones. */
  protected shown(playlists: readonly PlaylistSummary[]): readonly PlaylistSummary[] {
    if (this.query().trim() !== '') {
      return matchPlaylists(playlists, this.query());
    }
    const recent = this.recent(playlists);
    return recent.length > 0 ? recent : playlists.slice(0, SHOWN_WITHOUT_QUERY);
  }

  ngOnInit(): void {
    void this.load();
  }

  protected remember(playlist: PlaylistSummary): void {
    rememberPlaylist(playlist.id);
  }

  /** Enter in the search field opens the first hit. */
  protected openFirst(playlists: readonly PlaylistSummary[]): void {
    const first = matchPlaylists(playlists, this.query())[0];
    if (first) {
      this.remember(first);
      void this.router.navigate(['/set', first.id]);
    }
  }

  private async load(): Promise<void> {
    try {
      this.playlists.set(await this.api.playlists());
    } catch (failure: unknown) {
      this.failure.set({ requestId: requestIdOf(failure) });
    }
  }
}
