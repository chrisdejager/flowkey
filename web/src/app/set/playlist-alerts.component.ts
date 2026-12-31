import { ChangeDetectionStrategy, Component, inject } from '@angular/core';
import { limitedText } from '../api/source-busy';
import { ChangeFailure, SetStore } from './set.store';

/**
 * Why the source playlist could not be refreshed or changed. Above its rows (SourcePlaylistComponent); above the matches while a narrow
 * screen shows those instead (SetPageComponent).
 */
@Component({
  selector: 'app-playlist-alerts',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (store.refreshError(); as failure) {
      <p class="alert" role="alert">
        @if (failure.retryAt; as retryAt) {
          {{ limited(retryAt) }}
        } @else {
          Could not refresh the playlist.
        }
        @if (failure.requestId; as requestId) {
          Request id: {{ requestId }}
        }
      </p>
    }
    @if (store.changeError(); as failure) {
      <p class="alert" role="alert">
        {{ message(failure) }}
        @if (failure.requestId; as requestId) {
          Request id: {{ requestId }}
        }
      </p>
    }
  `,
  styles: `
    :host { display: block; }
    .alert { padding: var(--space-3) var(--space-4); border-bottom: 1px solid var(--border); }
  `,
})
export class PlaylistAlertsComponent {
  protected readonly store = inject(SetStore);
  protected readonly limited = limitedText;

  /** Spotify limiting Flowkey until a named moment says so; otherwise the text of the code. */
  protected message(failure: ChangeFailure): string {
    if (failure.retryAt !== null) {
      return limitedText(failure.retryAt);
    }
    switch (failure.code) {
      case 'change_refused':
        return 'Spotify refused the change. The playlist now shows what Spotify has.';
      case 'playlist_changed':
        return 'The playlist changed in Spotify. It now shows what Spotify has; try again.';
      case 'playlist_holds_other_entries':
        return 'This playlist holds a local file, an episode or a track Spotify removed, so Flowkey does not change it. Change it in Spotify.';
      case 'source_unavailable':
        return 'Spotify is busy. Try again in a moment.';
      default:
        return 'Could not change the playlist.';
    }
  }
}
