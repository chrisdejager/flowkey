import { DecimalPipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, computed, inject } from '@angular/core';
import { lookupText, waitingText } from '../api/source-busy';
import { IndexStore } from '../index/index.store';

/**
 * The DJ's library in the sidebar: how many of its tracks have a key and BPM and whether more are looked up, and Refresh, a read of the whole library
 * by the worker. While a read is on its way it says how far that is, or until when Spotify asks it to wait; one that
 * failed says so, and Refresh becomes "Try again". `IndexStore` follows the read, this only shows it.
 */
@Component({
  selector: 'app-library-status',
  imports: [DecimalPipe],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (index.error(); as failure) {
      <p class="alert" role="alert">
        @if (failure.kind === 'read') {
          Reading your library did not work.
        } @else {
          Could not refresh the index.
          @if (failure.requestId; as requestId) {
            Request id: {{ requestId }}
          }
        }
      </p>
    }
    @if (index.refreshing()) {
      @let total = index.read()?.playlistsTotal ?? null;
      <p class="reading muted sub" aria-live="polite">
        @if (waiting(); as waiting) {
          {{ waiting }}
        } @else if (total !== null) {
          Reading {{ index.read()?.playlistsDone | number }} of {{ total | number }} playlists
        } @else if (listing(); as read) {
          Listing your playlists: {{ read.playlistsListed | number }}
        } @else {
          Reading your library…
        }
      </p>
      @if (total !== null) {
        <progress [max]="total || 1" [value]="total === 0 ? 1 : index.read()?.playlistsDone" aria-label="Playlists read"></progress>
      }
    }
    <div class="line">
      @if (index.status(); as status) {
        <p class="count muted sub">{{ status.withKeyAndBpm | number }} of {{ status.tracks | number }} tracks with key and BPM@if (lookup(); as lookup) { · {{ lookup }}}</p>
      }
      <button type="button" class="btn ghost" [class.icon]="!again()" [attr.aria-label]="again() ? null : 'Refresh'" [title]="again() ? '' : 'Read your library again'" [disabled]="index.refreshing()" (click)="index.refresh()"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/></svg>{{ again() ? 'Try again' : '' }}</button>
    </div>
  `,
  styles: `
    :host { display: flex; flex-direction: column; gap: var(--space-2); }
    progress { width: 100%; height: 6px; accent-color: var(--accent); }
    .line { display: flex; align-items: center; justify-content: space-between; gap: var(--space-2); }
    .btn { flex: none; margin-left: auto; }
  `,
})
export class LibraryStatusComponent {
  protected readonly index = inject(IndexStore);
  /** The last read failed: Refresh says "Try again". */
  protected readonly again = computed(() => this.index.error()?.kind === 'read');
  /** The read the DJ follows while it runs (it lists their playlists until its total is known); null while queued. */
  protected readonly listing = computed(() => {
    const read = this.index.read();
    return read?.state === 'running' ? read : null;
  });
  /** While key and BPM are looked up: that they are, or when it goes on. */
  protected readonly lookup = computed(() => {
    const status = this.index.status();
    return status === null ? null : lookupText(status.lookup);
  });
  /** While Spotify asks the read the DJ follows to wait: until when, in place of how far it is. */
  protected readonly waiting = computed(() => waitingText(this.index.read()));
}
