import { DecimalPipe, NgTemplateOutlet } from '@angular/common';
import { ChangeDetectionStrategy, Component, computed, effect, inject, output, signal, untracked } from '@angular/core';
import { Router, RouterLink, RouterLinkActive } from '@angular/router';
import { IndexStore } from '../index/index.store';
import { PlaylistPages, ReadMark } from '../playlists/playlist-pages';
import { SearchFieldComponent } from '../search/search-field.component';
import { RecentPlaylists } from '../playlists/recent-playlists';
import { SessionStore } from '../session/session.store';

/** How many of the playlists the DJ opened last show on top. */
const RECENT_SHOWN = 4;

/**
 * The DJ's playlists in the sidebar, each a link that opens it as the source playlist (/set/:playlistId), the open one
 * marked once: under "Recent" when it shows there. The server pages and searches them (PlaylistPages): the first 20, "More" for the next 20, also while the DJ
 * searches; without a query the ones the DJ opened last come first. The index holds a playlist only once it is read
 * with its items, so while the DJ's library is read (their first read too: the DJ lands here at once) the list fills as
 * the read goes on. The search field stays put, the lists scroll under it.
 */
@Component({
  selector: 'app-playlist-nav',
  imports: [DecimalPipe, NgTemplateOutlet, RouterLink, RouterLinkActive, SearchFieldComponent],
  providers: [PlaylistPages],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <nav aria-label="Playlists">
      @if (pages.failure(); as failure) {
        <div class="pad">
          <p class="alert" role="alert">
            Could not load your playlists.
            @if (failure.requestId; as requestId) {
              Request id: {{ requestId }}
            }
          </p>
          <button type="button" class="btn" (click)="pages.retry()">Try again</button>
        </div>
      }
      @if (none()) {
        @if (index.refreshing()) {
          <p class="pad muted">Your playlists show here as they are read.</p>
        } @else if (session.me()?.testData) {
          <p class="pad muted">No playlists yet. Run <code>make fixtures</code> to load the sample.</p>
        } @else {
          <p class="pad muted">Your playlists show here once your library is read.</p>
        }
        <ng-container *ngTemplateOutlet="end" />
      } @else {
        <app-search-field [(query)]="query" placeholder="Search playlists" (submitted)="openFirst()" />
        <div class="lists">
          @let loading = pages.query() === null && pages.failure() === null;
          @if (trimmed() === '') {
            @if (recent().length > 0) {
              <p class="hint muted">Recent</p>
              <ul aria-label="Recent">
                @for (playlist of recent(); track playlist.id) {
                  <ng-container *ngTemplateOutlet="row; context: { $implicit: playlist, marked: true }" />
                }
              </ul>
              @if (loading || pages.query() !== null) {
                <p class="hint muted">All playlists</p>
              }
            }
            @if (index.refreshing()) {
              <p class="hint muted">The list fills as your library is read.</p>
            }
          } @else if (pages.query() === trimmed() && pages.total() === 0) {
            <p class="pad muted">No playlists match “{{ trimmed() }}”.</p>
          }
          @if (loading) {
            <p class="pad muted">Loading your playlists…</p>
          }
          <ul aria-label="Playlists">
            @for (playlist of pages.items(); track playlist.id) {
              <ng-container *ngTemplateOutlet="row; context: { $implicit: playlist, marked: !shownAbove(playlist.id) }" />
            }
          </ul>
          @if (pages.hasMore()) {
            <div class="more">
              <button type="button" class="btn ghost" [disabled]="pages.loadingMore()" (click)="pages.more()">More</button>
              <span class="muted sub">{{ pages.items().length | number }} of {{ pages.total() | number }}</span>
            </div>
          }
          <ng-container *ngTemplateOutlet="end" />
        </div>
      }
    </nav>
    <!-- What the sidebar puts at the end of the list. -->
    <ng-template #end><div class="end"><ng-content /></div></ng-template>
    <ng-template #row let-playlist let-marked="marked">
      <li>
        <a [routerLink]="['/set', playlist.id]" [title]="playlist.name" routerLinkActive #link="routerLinkActive" (click)="opened.emit()"
          [class.on]="marked && link.isActive" [attr.aria-current]="marked && link.isActive ? 'page' : null">
          <span class="name">{{ playlist.name }}</span>
          @if (!playlist.editable) {
            <span class="read-only muted sub">read-only</span>
          }
          <span class="count muted sub">{{ playlist.trackCount | number }}<span class="visually-hidden"> {{ playlist.trackCount === 1 ? 'track' : 'tracks' }}</span></span>
        </a>
      </li>
    </ng-template>
  `,
  styles: `
    :host { display: block; }
    nav { height: 100%; display: flex; flex-direction: column; gap: var(--space-2); }
    .lists { position: relative; flex: 1; min-height: 0; overflow-y: auto; overscroll-behavior: contain; }
    .pad { flex: none; padding: var(--space-2) 10px; }
    .alert + .btn { margin-top: var(--space-2); }
    .hint { padding: var(--space-3) 10px var(--space-1); font-size: var(--text-sm); }
    ul { list-style: none; margin: 0; padding: 0; }
    li a { display: flex; align-items: center; gap: var(--space-2); min-height: var(--touch); padding: 0 10px; border-radius: var(--radius-control); color: var(--text); text-decoration: none; }
    li a:hover { background: var(--surface-hover); }
    li a.on { background: var(--accent-bg); font-weight: 700; }
    li a:focus-visible { outline-offset: -2px; }
    .name { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .count, .read-only { flex: none; font-weight: 400; }
    .more { display: flex; align-items: center; gap: var(--space-2); }
    .more .btn { padding: 0 10px; }
    .end { margin-top: var(--space-4); padding: var(--space-2) 10px 0; border-top: 1px solid var(--border); }
  `,
})
export class PlaylistNavComponent {
  /** The DJ opened a playlist, also the one that is open already. */
  readonly opened = output();

  protected readonly pages = inject(PlaylistPages);
  private readonly recentPlaylists = inject(RecentPlaylists);
  /** More are remembered: one that is gone makes room for the next. */
  protected readonly recent = computed(() => this.recentPlaylists.playlists().slice(0, RECENT_SHOWN));
  protected readonly index = inject(IndexStore);
  protected readonly session = inject(SessionStore);
  private readonly router = inject(Router);

  protected readonly query = signal('');
  protected readonly trimmed = computed(() => this.query().trim());
  /** The DJ's library holds no playlist (yet): the first page of all of them is empty. */
  protected readonly none = computed(() => this.pages.query() === '' && this.pages.total() === 0);
  /** Moves as the read the DJ follows reads playlists, and when it ends: the list loads again then. */
  private readonly readMark = computed<ReadMark>(() => ({ ended: this.index.refreshes(), done: this.index.read()?.playlistsDone ?? 0 }));

  constructor() {
    effect(() => {
      const query = this.trimmed();
      const mark = this.readMark();
      untracked(() => this.pages.show(query, mark));
    });
    effect(() => {
      // RecentPlaylists reads them itself at first; a read that ended may have changed them.
      if (this.index.refreshes() > 0) {
        untracked(() => void this.recentPlaylists.load());
      }
    });
  }

  /** The DJ made a playlist: the list shown is read again, so it is there too (last in their library until a read gives it its place). */
  playlistCreated(): void {
    void this.pages.retry();
  }

  /** A recent playlist is in both lists; the open one is marked in the one on top. */
  protected shownAbove(id: string): boolean {
    return this.trimmed() === '' && this.recent().some((playlist) => playlist.id === id);
  }

  /** Enter in the search field opens the first hit of the query shown. */
  protected openFirst(): void {
    const first = this.pages.query() === this.trimmed() && this.trimmed() !== '' ? this.pages.items()[0] : undefined;
    if (first) {
      void this.router.navigate(['/set', first.id]);
      this.opened.emit();
    }
  }
}
