import { ChangeDetectionStrategy, Component, ElementRef, computed, effect, inject, output, signal, untracked, viewChild } from '@angular/core';
import { Candidate, FoundTrack } from '../api/types';
import { SearchFieldComponent } from '../search/search-field.component';
import { LibrarySearchStore } from './library-search.store';
import { MatchRowComponent } from './match-row.component';
import { searchSummary } from './matching';
import { SetStore } from './set.store';

/**
 * Her whole library, searched by title and artist for the source playlist: her newest finds first, also before she types.
 * What a click on a track and its play button mean is for the page to say (`picked`, `played`). It searches again when the
 * source playlist is another version (an insert, a removal, a refresh, a corrected BPM; not a move), so what a track says about it
 * stays right. The tracks scroll under the field and the line that says how many there are.
 */
@Component({
  selector: 'app-library-search',
  imports: [MatchRowComponent, SearchFieldComponent],
  providers: [LibrarySearchStore],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="controls">
      <app-search-field [(query)]="query" placeholder="Search your library" />
      @if (search.error(); as failure) {
        <div class="failed">
          <p class="alert" role="alert">
            Could not search your library.
            @if (failure.requestId; as requestId) {
              Request id: {{ requestId }}
            }
          </p>
          <button type="button" class="btn again" (click)="ask()">Try again</button>
        </div>
      } @else {
        <p class="summary muted sub" role="status">
          @if (search.found(); as found) {
            {{ summary(found.tracks.length, found.total) }}
          } @else {
            Searching your library…
          }
        </p>
      }
      <!-- Always there: a screen reader reads out what comes into a status, not a status that comes. -->
      <p class="place sub" role="status">@if (needsPlace()) {Select the track in the source playlist that it goes next to.}</p>
    </div>
    @if (search.found(); as found) {
      @if (found.tracks.length > 0) {
        <ul #list class="track-list scroll" role="list" aria-label="Found tracks">
          @for (track of found.tracks; track track.recordingId) {
            @let candidate = isCandidate(track, store.candidate());
            <li class="track-row" [class.candidate]="candidate">
              <app-match-row [track]="track" [candidate]="candidate" [inSet]="track.inPlaylist" (picked)="picked.emit(track)" (played)="played.emit(track)" />
            </li>
          }
        </ul>
      }
    }
  `,
  styles: `
    :host { display: flex; flex-direction: column; container-type: inline-size; }
    :host > * { flex: none; }
    .controls { display: flex; flex-direction: column; gap: var(--space-2); padding: var(--space-3) var(--space-4) var(--space-2); border-bottom: 1px solid var(--border); }
    .place:empty { margin-top: calc(-1 * var(--space-2)); }
    .failed { display: flex; align-items: center; justify-content: space-between; gap: var(--space-2); }
    .again { flex: none; }
    /* As the list of suggestions: the height that is left, and at least some three rows. */
    .track-list { flex: 1 1 0; min-height: 180px; overflow-y: auto; }
    @media (max-width: 999.98px) { .track-list { flex: none; min-height: 0; } }
  `,
})
export class LibrarySearchComponent {
  protected readonly store = inject(SetStore);
  protected readonly search = inject(LibrarySearchStore);

  /** She clicked a found track. */
  readonly picked = output<FoundTrack>();
  /** She pressed the play button of a found track, which plays it. */
  readonly played = output<FoundTrack>();

  protected readonly query = signal('');
  private readonly trimmed = computed(() => this.query().trim());
  private readonly list = viewChild<ElementRef<HTMLElement>>('list');
  protected readonly summary = searchSummary;

  /** She picked a track and could insert it, but the insert slots only show at a selected track. */
  protected readonly needsPlace = computed(() => this.store.candidate() !== null && this.store.selected() === null && this.store.playlist()?.editable === true);

  constructor() {
    effect(() => {
      this.store.version();
      this.trimmed();
      untracked(() => this.ask());
    });
    effect(() => {
      this.trimmed();
      const list = untracked(this.list);
      if (list !== undefined) {
        list.nativeElement.scrollTop = 0;
      }
    });
  }

  protected ask(): void {
    const playlist = this.store.playlist();
    if (playlist !== null) {
      this.search.search(playlist.id, this.trimmed());
    }
  }

  protected isCandidate(track: FoundTrack, candidate: Candidate | null): boolean {
    return track.source === candidate?.source && track.reference === candidate.reference;
  }
}
