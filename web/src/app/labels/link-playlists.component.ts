import { ChangeDetectionStrategy, Component, computed, effect, inject, input, output, signal, untracked } from '@angular/core';
import { PlaylistSummary } from '../api/types';
import { PlaylistPages } from '../playlists/playlist-pages';
import { PlaylistSearchComponent } from '../playlists/playlist-search.component';

/**
 * Links playlists to one label: a search field (searched on the server, the first 20 hits and "More"), a checkbox per
 * hit (the ones already linked are shown as linked and cannot be chosen), "Select all" / "Deselect all" over the hits
 * shown, and one button for the chosen ones, which stay chosen across searches as chips.
 */
@Component({
  selector: 'app-link-playlists',
  imports: [PlaylistSearchComponent],
  providers: [PlaylistPages],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (chosenPlaylists().length > 0) {
      <div class="chosen">
        <span class="muted">{{ count() }} chosen</span>
        <ul class="picks" aria-label="Chosen playlists">
          @for (playlist of chosenPlaylists(); track playlist.id) {
            <li>
              {{ playlist.name }}
              <button type="button" class="x" [disabled]="busy()" [attr.aria-label]="'Remove ' + playlist.name" (click)="toggle(playlist)">×</button>
            </li>
          }
        </ul>
      </div>
    }
    <app-playlist-search [(query)]="query" [label]="'Search playlists to link to ' + labelName()" />
    @if (pages.failure(); as failure) {
      <p class="alert" role="alert">
        Could not search your playlists.
        @if (failure.requestId; as requestId) {
          Request id: {{ requestId }}
        }
      </p>
    }
    @if (trimmed() !== '') {
      @if (hits().length > 0) {
        <div class="bulk">
          <button type="button" class="btn ghost" [disabled]="busy()" (click)="selectAll()">Select all</button>
          <button type="button" class="btn ghost" [disabled]="busy()" (click)="deselectAll()">Deselect all</button>
        </div>
        <ul class="hits">
          @for (playlist of hits(); track playlist.id) {
            <li>
              <label>
                <input type="checkbox" [checked]="isLinked(playlist) || chosen().has(playlist.id)" [disabled]="isLinked(playlist) || busy()"
                  (change)="toggle(playlist)" />
                <span class="name">{{ playlist.name }}</span>
                <span class="muted">{{ isLinked(playlist) ? 'linked' : playlist.trackCount + (playlist.trackCount === 1 ? ' track' : ' tracks') }}</span>
              </label>
            </li>
          }
        </ul>
        @if (pages.hasMore()) {
          <button type="button" class="btn ghost more" [disabled]="pages.loadingMore()" (click)="pages.more()">More</button>
        }
        <button type="button" class="btn" [disabled]="busy() || count() === 0" (click)="link.emit(chosenIds())">
          Link {{ count() }} {{ count() === 1 ? 'playlist' : 'playlists' }}
        </button>
      } @else if (pages.query() === trimmed()) {
        <p class="muted">No playlists match “{{ trimmed() }}”.</p>
      }
    }
  `,
  styles: `
    :host { display: block; grid-column: 2; }
    @media (max-width: 560px) { :host { grid-column: 1; } }
    .bulk { display: flex; gap: var(--space-2); margin-top: var(--space-2); }
    ul { list-style: none; margin: 0; padding: 0; }
    .hits { margin-bottom: var(--space-3); }
    .more { display: block; margin-bottom: var(--space-3); }
    .hits li { border-bottom: 1px solid var(--border-row); font-size: var(--text-md); }
    label { display: flex; gap: var(--space-2); align-items: center; min-height: var(--touch); cursor: pointer; }
    .name { flex: 1; }
    .chosen { display: flex; flex-wrap: wrap; gap: var(--space-2); align-items: center; margin-bottom: var(--space-2); font-size: var(--text-md); }
    .picks { display: flex; flex-wrap: wrap; gap: var(--space-2); }
    .picks li { display: inline-flex; align-items: center; gap: 4px; background: var(--surface-raised); border: 1px solid #2f343c; border-radius: var(--radius-control); padding: 0 0 0 10px; min-height: var(--touch); }
    .x { font: inherit; width: var(--touch); height: var(--touch); border: 0; background: transparent; color: var(--text-muted); cursor: pointer; }
    .x:hover:not(:disabled) { color: var(--danger); }
    input[type='checkbox'] { accent-color: var(--accent); width: 18px; height: 18px; }
  `,
})
export class LinkPlaylistsComponent {
  protected readonly pages = inject(PlaylistPages);
  readonly labelName = input.required<string>();
  /** The ids of the playlists that feed this label already. */
  readonly linkedIds = input.required<ReadonlySet<string>>();
  readonly busy = input.required<boolean>();
  /** The ids she chose, to link. */
  readonly link = output<readonly string[]>();

  protected readonly query = signal('');
  protected readonly trimmed = computed(() => this.query().trim());
  /** Her picks by id, in the order she picked them. */
  private readonly picked = signal<ReadonlyMap<string, PlaylistSummary>>(new Map());

  /** The hits shown: none without a query; while the next query is on its way, those of the one before. */
  protected readonly hits = computed(() => (this.trimmed() === '' ? [] : this.pages.items()));
  /** Her picks, minus what got linked since: the chips. */
  protected readonly chosenPlaylists = computed(() => [...this.picked().values()].filter((playlist) => !this.linkedIds().has(playlist.id)));
  protected readonly chosen = computed<ReadonlySet<string>>(() => new Set(this.chosenPlaylists().map((playlist) => playlist.id)));
  /** Exactly what the chips show, in the order she picked them. */
  protected readonly chosenIds = computed(() => this.chosenPlaylists().map((playlist) => playlist.id));
  protected readonly count = computed(() => this.chosenPlaylists().length);

  constructor() {
    effect(() => {
      const query = this.trimmed();
      if (query !== '') {
        untracked(() => this.pages.show(query));
      }
    });
  }

  protected isLinked(playlist: PlaylistSummary): boolean {
    return this.linkedIds().has(playlist.id);
  }

  protected toggle(playlist: PlaylistSummary): void {
    const next = new Map(this.picked());
    if (!next.delete(playlist.id)) {
      next.set(playlist.id, playlist);
    }
    this.picked.set(next);
  }

  protected selectAll(): void {
    // The linked ones in the hits are picked too, but `chosenPlaylists` leaves them out.
    const next = new Map(this.picked());
    for (const playlist of this.hits()) {
      next.set(playlist.id, playlist);
    }
    this.picked.set(next);
  }

  protected deselectAll(): void {
    const next = new Map(this.picked());
    for (const playlist of this.hits()) {
      next.delete(playlist.id);
    }
    this.picked.set(next);
  }
}
