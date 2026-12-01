import { ChangeDetectionStrategy, Component, computed, input, output, signal } from '@angular/core';
import { PlaylistSummary } from '../api/types';
import { PlaylistSearchComponent } from '../playlists/playlist-search.component';
import { matchPlaylists } from '../playlists/playlist-search';

/**
 * Links playlists to one label: a search field, a checkbox per hit (the ones already linked are shown as linked and
 * cannot be chosen), "Select all" / "Deselect all" over the hits, and one button for the chosen ones.
 */
@Component({
  selector: 'app-link-playlists',
  imports: [PlaylistSearchComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <app-playlist-search [(query)]="query" [label]="'Search playlists to link to ' + labelName()" />
    @if (query().trim() !== '') {
      @if (hits().length > 0) {
        <div class="bulk">
          <button type="button" class="btn ghost" (click)="selectAll()">Select all</button>
          <button type="button" class="btn ghost" (click)="deselectAll()">Deselect all</button>
        </div>
        <ul>
          @for (playlist of hits(); track playlist.id) {
            <li>
              <label>
                <input type="checkbox" [checked]="isLinked(playlist) || chosen().has(playlist.id)" [disabled]="isLinked(playlist) || busy()"
                  (change)="toggle(playlist.id)" />
                <span class="name">{{ playlist.name }}</span>
              </label>
              <span class="muted">{{ isLinked(playlist) ? 'linked' : playlist.trackCount + (playlist.trackCount === 1 ? ' track' : ' tracks') }}</span>
            </li>
          }
        </ul>
        <button type="button" class="btn" [disabled]="busy() || count() === 0" (click)="link.emit(chosenIds())">
          Link {{ count() }} {{ count() === 1 ? 'playlist' : 'playlists' }}
        </button>
      } @else {
        <p class="muted">No playlists match “{{ query().trim() }}”.</p>
      }
    }
  `,
  styles: `
    :host { display: block; grid-column: 2; }
    @media (max-width: 560px) { :host { grid-column: 1; } }
    .bulk { display: flex; gap: var(--space-2); margin-top: var(--space-2); }
    ul { list-style: none; margin: 0 0 var(--space-3); padding: 0; }
    li { display: flex; gap: var(--space-3); align-items: center; justify-content: space-between; border-bottom: 1px solid var(--border-row); font-size: var(--text-md); }
    label { flex: 1; display: flex; gap: var(--space-2); align-items: center; min-height: var(--touch); cursor: pointer; }
    input[type='checkbox'] { accent-color: var(--accent); width: 18px; height: 18px; }
  `,
})
export class LinkPlaylistsComponent {
  readonly labelName = input.required<string>();
  /** All her playlists. */
  readonly playlists = input.required<readonly PlaylistSummary[]>();
  /** The ids of the playlists that feed this label already. */
  readonly linkedIds = input.required<ReadonlySet<string>>();
  readonly busy = input.required<boolean>();
  /** The ids she chose, to link. */
  readonly link = output<readonly string[]>();

  protected readonly query = signal('');
  private readonly picked = signal<ReadonlySet<string>>(new Set());

  protected readonly hits = computed(() => matchPlaylists(this.playlists(), this.query()));
  /** Her choice, minus what got linked since. */
  protected readonly chosen = computed<ReadonlySet<string>>(() => new Set([...this.picked()].filter((id) => !this.linkedIds().has(id))));
  protected readonly chosenIds = computed(() => [...this.chosen()]);
  protected readonly count = computed(() => this.chosen().size);

  protected isLinked(playlist: PlaylistSummary): boolean {
    return this.linkedIds().has(playlist.id);
  }

  protected toggle(id: string): void {
    const next = new Set(this.picked());
    if (!next.delete(id)) {
      next.add(id);
    }
    this.picked.set(next);
  }

  protected selectAll(): void {
    // The linked ones in the hits are picked too, but `chosen` leaves them out.
    this.picked.set(new Set([...this.picked(), ...this.hits().map((playlist) => playlist.id)]));
  }

  protected deselectAll(): void {
    const hits = new Set(this.hits().map((playlist) => playlist.id));
    this.picked.set(new Set([...this.picked()].filter((id) => !hits.has(id))));
  }
}
