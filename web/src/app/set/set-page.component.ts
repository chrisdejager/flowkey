import { ChangeDetectionStrategy, Component, OnInit, inject, input } from '@angular/core';
import { RouterLink } from '@angular/router';
import { LabelPalette } from '../labels/label-palette';
import { SelectedTrackComponent } from './selected-track.component';
import { SetStore } from './set.store';
import { SourcePlaylistComponent } from './source-playlist.component';
import { PlaylistsModeComponent } from './playlists-mode.component';
import { SuggestionsComponent } from './suggestions.component';

/** Route /set/:playlistId: the source playlist on the left, the selected track and the mode (Suggestions or Playlists) on the right. */
@Component({
  selector: 'app-set-page',
  imports: [RouterLink, SourcePlaylistComponent, SelectedTrackComponent, SuggestionsComponent, PlaylistsModeComponent],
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
        @if (playlist.holdsOtherEntries) {
          <span class="read-only muted">read-only: it holds a local file, an episode or a track Spotify removed</span>
        } @else if (!playlist.editable) {
          <span class="read-only muted">read-only</span>
        }
      </h1>
      @if (store.correctionError(); as failure) {
        <p class="alert correction" role="alert">
          Could not correct the BPM.
          @if (failure.requestId; as requestId) {
            Request id: {{ requestId }}
          }
        </p>
      }
      <div class="columns">
        <app-source-playlist class="left" />
        <div class="right">
          <app-selected-track />
          <nav class="modes" aria-label="Mode">
            <button type="button" [class.on]="store.mode() === 'suggestions'" [attr.aria-current]="store.mode() === 'suggestions' ? 'page' : null"
              (click)="store.setMode('suggestions')">Suggestions</button>
            <button type="button" [class.on]="store.mode() === 'playlists'" [attr.aria-current]="store.mode() === 'playlists' ? 'page' : null"
              (click)="store.setMode('playlists')">Playlists</button>
          </nav>
          @if (store.mode() === 'suggestions') {
            <app-suggestions />
          } @else {
            <app-playlists-mode />
          }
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
    .correction { margin: 0 0 var(--space-4); }
    .columns { display: flex; flex-wrap: wrap; gap: var(--space-5); align-items: flex-start; }
    .left { flex: 1 1 420px; min-width: 0; }
    .right { flex: 1.5 1 560px; min-width: 0; display: flex; flex-direction: column; gap: var(--space-4); }
    .modes { display: flex; gap: var(--space-1); border-bottom: 1px solid var(--border); }
    .modes button { padding: 10px var(--space-4); font: inherit; font-size: var(--text-base); color: var(--text-muted); background: none; border: 0; border-bottom: 2px solid transparent; cursor: pointer; }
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
