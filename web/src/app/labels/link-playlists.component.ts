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
    @if (chosenPlaylists().length > 0) {
      <div class="chosen">
        <span class="muted">{{ count() }} chosen</span>
        <ul class="picks" aria-label="Chosen playlists">
          @for (playlist of chosenPlaylists(); track playlist.id) {
            <li>
              {{ playlist.name }}
              <button type="button" class="x" [disabled]="busy()" [attr.aria-label]="'Remove ' + playlist.name" (click)="toggle(playlist.id)">×</button>
            </li>
          }
        </ul>
      </div>
    }
    <app-playlist-search [(query)]="query" [label]="'Search playlists to link to ' + labelName()" />
    @if (query().trim() !== '') {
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
                  (change)="toggle(playlist.id)" />
                <span class="name">{{ playlist.name }}</span>
                <span class="muted">{{ isLinked(playlist) ? 'linked' : playlist.trackCount + (playlist.trackCount === 1 ? ' track' : ' tracks') }}</span>
              </label>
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
    ul { list-style: none; margin: 0; padding: 0; }
    .hits { margin-bottom: var(--space-3); }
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
  protected readonly chosenPlaylists = computed(() => this.playlists().filter((playlist) => this.chosen().has(playlist.id)));
  /** Exactly what the chips show, in her playlist order. */
  protected readonly chosenIds = computed(() => this.chosenPlaylists().map((playlist) => playlist.id));
  protected readonly count = computed(() => this.chosenPlaylists().length);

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
