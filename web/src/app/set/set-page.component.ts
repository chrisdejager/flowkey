import { ChangeDetectionStrategy, Component, OnInit, inject, input } from '@angular/core';
import { RouterLink } from '@angular/router';
import { LabelPalette } from '../labels/label-palette';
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
    <nav class="back"><a class="btn ghost" routerLink="/">All playlists</a></nav>
        @if (store.failure(); as failure) {
      <p class="alert" role="alert">
        Could not open this playlist.
        @if (failure.requestId; as requestId) {
          Request id: {{ requestId }}
        }
      </p>
    } @else if (store.playlist(); as playlist) {
      <h1>
        {{ playlist.name }}
        @if (!playlist.editable) {
          <span class="read-only muted">read-only</span>
        }
      </h1>
      <div class="columns">
        <app-source-playlist class="left" />
        <div class="right">
          <app-selected-track />
          <nav class="modes" aria-label="Mode"><span class="on">Suggestions</span></nav>
          <app-suggestions />
        </div>
      </div>
    } @else {
      <p class="muted">Opening the playlist…</p>
    }
  `,
  styles: `
    :host { display: block; }
    .back { margin-bottom: var(--space-3); }
    h1 { font-size: 18px; font-weight: 600; margin: 0 0 var(--space-4); }
    .read-only { font-size: var(--text-md); font-weight: normal; }
    .columns { display: flex; flex-wrap: wrap; gap: var(--space-5); align-items: flex-start; }
    .left { flex: 1 1 420px; min-width: 0; }
    .right { flex: 1.5 1 560px; min-width: 0; display: flex; flex-direction: column; gap: var(--space-4); }
    .modes { display: flex; gap: var(--space-1); border-bottom: 1px solid var(--border); }
    .modes span { padding: 10px var(--space-4); font-size: var(--text-base); }
    .modes .on { font-weight: 600; border-bottom: 2px solid var(--accent); }
  `,
})
export class SetPageComponent implements OnInit {
  protected readonly store = inject(SetStore);
  private readonly palette = inject(LabelPalette);

  /** From the route (withComponentInputBinding). */
  readonly playlistId = input.required<string>();

  ngOnInit(): void {
    void this.store.open(this.playlistId());
    void this.palette.load();
  }
}
