import { DecimalPipe, NgTemplateOutlet } from '@angular/common';
import { ChangeDetectionStrategy, Component, computed, effect, inject, signal, untracked } from '@angular/core';
import { Router, RouterLink } from '@angular/router';
import { FlowkeyApi } from '../api/flowkey-api';
import { PlaylistSummary } from '../api/types';
import { IndexStore } from '../index/index.store';
import { SessionStore } from '../session/session.store';
import { PlaylistPages } from './playlist-pages';
import { PlaylistSearchComponent } from './playlist-search.component';
import { recentPlaylistIds } from './playlist-search';

/**
 * Route /: her playlists, to open one as the source playlist (/set/:playlistId). The server pages and searches them
 * (PlaylistPages): the first 20, "More" for the next 20, also while she searches; without a query the recently
 * opened ones come first. The index holds a playlist only once it is read with its items, so while her library is
 * read (her first read too: she lands here at once) the list fills as the read goes on.
 */
@Component({
  selector: 'app-playlist-picker',
  imports: [DecimalPipe, NgTemplateOutlet, RouterLink, PlaylistSearchComponent],
  providers: [PlaylistPages],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <section class="card">
      <div class="card-head"><h1>Open a playlist</h1></div>
    @if (pages.failure(); as failure) {
      <p class="alert pad" role="alert">
        Could not load your playlists.
        @if (failure.requestId; as requestId) {
          Request id: {{ requestId }}
        }
      </p>
    }
    @if (pages.query() === null) {
      @if (pages.failure() === null) {
        <p class="pad muted">Loading your playlists…</p>
      }
    } @else if (none()) {
      @if (index.refreshing()) {
        <p class="pad muted">Your playlists show here as they are read.</p>
      } @else if (session.me()?.testData) {
        <p class="pad muted">No playlists yet. Run <code>make fixtures</code> to load the sample.</p>
      } @else {
        <p class="pad muted">Your playlists show here once your library is read.</p>
      }
    } @else {
      <div class="search"><app-playlist-search [(query)]="query" [autofocus]="true" (submitted)="openFirst()" /></div>
      @if (trimmed() === '') {
        @if (recent().length > 0) {
          <p class="hint muted">Recently opened</p>
          <ul aria-label="Recently opened">
            @for (playlist of recent(); track playlist.id) {
              <ng-container *ngTemplateOutlet="row; context: { $implicit: playlist }" />
            }
          </ul>
          <p class="hint muted">All playlists</p>
        }
        @if (index.refreshing()) {
          <p class="hint muted">The list fills as your library is read.</p>
        }
      } @else if (pages.query() === trimmed() && pages.total() === 0) {
        <p class="pad muted">No playlists match “{{ trimmed() }}”.</p>
      }
      <ul aria-label="Playlists">
        @for (playlist of pages.items(); track playlist.id) {
          <ng-container *ngTemplateOutlet="row; context: { $implicit: playlist }" />
        }
      </ul>
      @if (pages.hasMore()) {
        <div class="more">
          <button type="button" class="btn ghost" [disabled]="pages.loadingMore()" (click)="pages.more()">More</button>
          <span class="muted">{{ pages.items().length | number }} of {{ pages.total() | number }}</span>
        </div>
      }
    }
    </section>
    <ng-template #row let-playlist>
      <li>
        <a class="name" [routerLink]="['/set', playlist.id]">{{ playlist.name }}</a>
        <span class="count muted">{{ playlist.trackCount }} {{ playlist.trackCount === 1 ? 'track' : 'tracks' }}</span>
        @if (!playlist.editable) {
          <span class="read-only muted">read-only</span>
        }
      </li>
    </ng-template>
  `,
  styles: `
    :host { display: block; max-width: 40rem; margin: 0 auto; }
    .pad { padding: var(--space-4) 18px; }
    .search { padding: var(--space-3) 18px; border-bottom: 1px solid var(--border); }
    .hint { margin: 0; padding: var(--space-2) 18px; font-size: var(--text-md); }
    ul { list-style: none; margin: 0; padding: 0; }
    ul + .hint { border-top: 1px solid var(--border); }
    li { display: flex; gap: var(--space-3); align-items: center; padding: 0 18px; border-bottom: 1px solid var(--border-row); }
    li:last-child { border-bottom: 0; }
    .name { flex: 1; min-height: var(--touch-large); display: flex; align-items: center; color: var(--text); text-decoration: none; font-weight: 500; }
    .name:hover { color: var(--accent); }
    .count, .read-only { font-size: var(--text-md); }
    .more { display: flex; gap: var(--space-3); align-items: center; padding: var(--space-3) 18px; border-top: 1px solid var(--border-row); font-size: var(--text-md); }
  `,
})
export class PlaylistPickerComponent {
  protected readonly pages = inject(PlaylistPages);
  protected readonly index = inject(IndexStore);
  protected readonly session = inject(SessionStore);
  private readonly api = inject(FlowkeyApi);
  private readonly router = inject(Router);

  protected readonly query = signal('');
  protected readonly trimmed = computed(() => this.query().trim());
  /** Her library holds no playlist (yet): the first page of all of them is empty. */
  protected readonly none = computed(() => this.pages.query() === '' && this.pages.total() === 0);
  /** The recently opened playlists that still exist, most recent first. */
  protected readonly recent = signal<readonly PlaylistSummary[]>([]);
  /** Moves as the read she follows reads playlists, and when it ends: the first page loads again then. */
  private readonly readMark = computed(() => `${this.index.refreshes()}/${this.index.read()?.playlistsDone ?? 0}`);

  constructor() {
    effect(() => {
      const query = this.trimmed();
      const mark = this.readMark();
      untracked(() => this.pages.show(query, mark));
    });
    void this.loadRecent();
  }

  /** Enter in the search field opens the first hit of the query shown. */
  protected openFirst(): void {
    const first = this.pages.query() === this.trimmed() && this.trimmed() !== '' ? this.pages.items()[0] : undefined;
    if (first) {
      void this.router.navigate(['/set', first.id]);
    }
  }

  /** Read once: the set page remembers a playlist when it loads it, so this page is new by then. */
  private async loadRecent(): Promise<void> {
    const ids = recentPlaylistIds();
    if (ids.length === 0) {
      return;
    }
    try {
      this.recent.set(await this.api.playlistsById(ids));
    } catch {
      // The recent list is a convenience: without it the page shows all her playlists as ever.
    }
  }
}
