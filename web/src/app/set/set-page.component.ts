import { ChangeDetectionStrategy, Component, OnInit, inject, input } from '@angular/core';
import { RouterLink } from '@angular/router';
import { SelectedTrackComponent } from './selected-track.component';
import { SetStore } from './set.store';
import { SourcePlaylistComponent } from './source-playlist.component';
import { SuggestionsComponent } from './suggestions.component';

/** Route /set/:playlistId: the source playlist on the left, the selected track and mode Suggestions on the right. */
@Component({
  selector: 'app-set-page',
  imports: [RouterLink, SourcePlaylistComponent, SelectedTrackComponent, SuggestionsComponent],
  providers: [SetStore],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <nav><a routerLink="/">All playlists</a></nav>
    @if (store.failure(); as failure) {
      <p role="alert">
        Could not open this playlist.
        @if (failure.requestId; as requestId) {
          Request id: {{ requestId }}
        }
      </p>
    } @else if (store.playlist(); as playlist) {
      <h1>
        {{ playlist.name }}
        @if (!playlist.editable) {
          <span class="read-only">read-only</span>
        }
      </h1>
      <div class="columns">
        <app-source-playlist />
        <div class="right">
          <app-selected-track />
          <h2 class="mode">Suggestions</h2>
          <app-suggestions />
        </div>
      </div>
    } @else {
      <p>Opening the playlist…</p>
    }
  `,
  styles: `
    :host { display: block; }
    nav { margin: 0.5rem 0; }
    h1 { font-size: 1.4rem; margin: 0.5rem 0 1rem; }
    .read-only { color: #666; font-size: 0.6em; font-weight: normal; }
    .columns { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.3fr); gap: 2rem; align-items: start; }
    .mode { font-size: 1rem; margin: 1rem 0 0.25rem; border-bottom: 2px solid #333; display: inline-block; }
  `,
})
export class SetPageComponent implements OnInit {
  protected readonly store = inject(SetStore);

  /** From the route (withComponentInputBinding). */
  readonly playlistId = input.required<string>();

  ngOnInit(): void {
    void this.store.open(this.playlistId());
  }
}
