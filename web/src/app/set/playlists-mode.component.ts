import { ChangeDetectionStrategy, Component, inject, output } from '@angular/core';
import { PlayButtonComponent } from '../player/play-button.component';
import { BpmComponent } from '../bpm/bpm.component';
import { KeyComponent } from '../key/key.component';
import { LabelChipsComponent } from './label-chips.component';
import { otherEntryText, playlistRows } from './playlist-rows';
import { playlistWindow } from './playlist-window';
import { SetStore } from './set.store';
import { TrackOptionsComponent } from './track-options.component';

/**
 * Mode Playlists: every other playlist that holds the selected track, alphabetically, each with the track's position
 * and the playlist's length. A click opens one around the track: 2 tracks before and after, or all with "Show all".
 * A click on a track of an opened playlist makes it the candidate; its play button plays it, as part of that playlist,
 * and makes it the candidate too. Rows are numbered as in Spotify; other entries show between the tracks as greyed rows
 * without buttons. The playlists scroll under the line that says how many there are.
 */
@Component({
  selector: 'app-playlists-mode',
  imports: [BpmComponent, KeyComponent, LabelChipsComponent, PlayButtonComponent, TrackOptionsComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (store.selectedItem(); as selected) {
      @if (store.playlistsError(); as failure) {
        <p class="alert pad" role="alert">
          Could not load the playlists.
          @if (failure.requestId; as requestId) {
            Request id: {{ requestId }}
          }
        </p>
      } @else if (store.playlistsOfTrack(); as playlists) {
        @if (playlists.length === 0) {
          <p class="note muted">{{ selected.title }} is in no other playlist.</p>
        } @else {
          <p class="note muted">
            {{ selected.title }} is in {{ playlists.length }} other {{ playlists.length === 1 ? 'playlist' : 'playlists' }}. Open one to see the 2 tracks before and after it.
          </p>
          <div class="playlists">
            @for (playlist of playlists; track playlist.id) {
              @let isOpen = playlist.id === store.openedId();
              <button type="button" class="plrow" [attr.aria-expanded]="isOpen" (click)="store.togglePlaylist(playlist.id)">
                <span class="muted" aria-hidden="true">{{ isOpen ? '▾' : '▸' }}</span>
                <span>{{ playlist.name }}</span>
                <span class="muted position">#{{ playlist.sourcePosition + 1 }} of {{ playlist.trackCount }}</span>
              </button>
              @if (isOpen) {
                <div class="open">
                  @if (store.openedError(); as failure) {
                    <p class="alert pad" role="alert">
                      Could not open {{ playlist.name }}.
                      @if (failure.requestId; as requestId) {
                        Request id: {{ requestId }}
                      }
                    </p>
                  } @else if (store.opened(); as opened) {
                    @let at = store.openedPosition() ?? playlist.position;
                    @let rows = rowsOf(opened);
                    @let shown = window(rows, at, 2, store.showAll());
                    <div class="scroll"><table>
                      <thead>
                        <tr><th scope="col"><span class="visually-hidden">Play</span></th><th scope="col">#</th><th scope="col">Track</th><th scope="col">Key</th><th scope="col">BPM</th><th scope="col">Found</th><th scope="col" class="more"><span class="visually-hidden">More options</span></th></tr>
                      </thead>
                      <tbody>
                        @for (row of shown; track row.sourcePosition) {
                          @if (row.kind === 'other') {
                            @let other = text(row.entry);
                            <tr class="other">
                              <td class="play"></td>
                              <td class="number muted">{{ row.sourcePosition + 1 }}</td>
                              <td class="track">
                                <span class="title">{{ other.title }}</span>
                                <span class="artists muted">{{ other.detail }}</span>
                                <span class="visually-hidden">{{ other.reason }}</span>
                              </td>
                              <td colspan="4"></td>
                            </tr>
                          } @else {
                          @let item = row.item;
                          @let isSelected = item.position === at;
                          @let isCandidate = !isSelected && item.source === store.candidate()?.source && item.reference === store.candidate()?.reference;
                          <tr [class.selected]="isSelected" [class.candidate]="isCandidate">
                            <td class="play"><app-play-button [track]="item" [playlistId]="playlist.id" (played)="isSelected || store.setCandidate(item)" /></td>
                            <td class="number muted">{{ item.sourcePosition + 1 }}</td>
                            <td class="track">
                              @if (isSelected) {
                                <span class="choose">
                                  <span class="name"><span class="title">{{ item.title }}</span> <span class="artists muted">{{ item.artists.join(', ') }} · selected</span></span>
                                  <app-label-chips [labels]="item.labels" />
                                </span>
                              } @else {
                                <button type="button" class="choose" [attr.aria-pressed]="isCandidate" (click)="store.setCandidate(item); picked.emit()">
                                  <span class="name">
                                    <span class="title">{{ item.title }}</span>
                                    <span class="artists muted">
                                      {{ item.artists.join(', ') }}@if (store.isInSource(item)) { · already in source playlist }
                                    </span>
                                  </span>
                                  <app-label-chips [labels]="item.labels" />
                                </button>
                              }
                            </td>
                            <td class="key"><app-key [code]="item.key" /></td>
                            <td class="bpm"><app-bpm [bpm]="item.bpm" [factor]="item.bpmFactor" /></td>
                            <td class="found">{{ item.foundYear ?? '–' }}</td>
                            <td class="more"><app-track-options [track]="item" /></td>
                          </tr>
                          }
                        }
                      </tbody>
                    </table></div>
                    @if (!store.showAll() && shown.length < rows.length) {
                      <button type="button" class="link" (click)="store.showAllTracks()">Show all ({{ rows.length }})</button>
                    }
                  } @else {
                    <p class="muted pad">Opening {{ playlist.name }}…</p>
                  }
                </div>
              }
            }
          </div>
        }
      } @else {
        <p class="note muted">Loading the playlists…</p>
      }
    }
  `,
  styles: `
    :host { display: flex; flex-direction: column; container-type: inline-size; }
    :host > * { flex: none; }
    /* As the list of suggestions: the height that is left, and at least some four playlists. */
    .playlists { flex: 1 1 0; min-height: 180px; overflow-y: auto; padding: 6px; position: relative; }
    .note { max-width: none; padding: var(--space-3) var(--space-4); border-bottom: 1px solid var(--border); }
    .pad { padding: var(--space-3) var(--space-4); }
    .plrow { display: grid; grid-template-columns: 16px minmax(0, 1fr) auto; gap: var(--space-2); align-items: center; width: 100%; min-height: var(--touch-large); padding: 0 10px; border: 0; border-radius: var(--radius-control); background: none; color: inherit; font: inherit; text-align: left; cursor: pointer; }
    .plrow:hover { background: var(--surface-hover); }
    .plrow[aria-expanded='true'] { font-weight: 700; }
    .position { font-size: var(--text-sm); font-weight: 400; }
    .open { margin: 2px 0 var(--space-2); background: var(--surface-inset); border-radius: var(--radius-row); overflow: hidden; }
    table { width: 100%; border-collapse: collapse; }
    th { text-align: left; padding: 6px 8px 6px 0; color: var(--text-muted); font-weight: 500; font-size: var(--text-sm); }
    th:first-child { width: 48px; }
    td { padding: 0 8px 0 0; height: 50px; }
    td.play { padding-left: var(--space-1); }
    .number { font-size: var(--text-sm); }
    .title { display: block; font-weight: 600; }
    .artists { font-size: var(--text-sm); }
    app-key { font-size: var(--text-md); }
    .choose { display: flex; align-items: center; gap: var(--space-2); --chips-width: 45%; width: 100%; min-height: 50px; padding: var(--space-1) 0; border: 0; background: none; color: inherit; font: inherit; text-align: left; }
    .name { flex: 1; min-width: 0; overflow-wrap: anywhere; }
    button.choose { cursor: pointer; }
    tbody tr:hover { background: var(--surface-hover); }
    .more { width: var(--icon-width, var(--touch)); padding: 0; }
    tr:hover app-track-options, tr:has(:focus-visible) app-track-options { opacity: 1; }
    /* The track the DJ looks up is only marked; the ring is for what the DJ picks, as in every list. */
    tbody tr.selected, tbody tr.candidate { --button-bg: var(--surface-raised); background: var(--accent-bg); }
    tr.candidate { box-shadow: inset 0 0 0 2px var(--accent); }
    tr.other { cursor: default; }
    tbody tr.other:hover { background: none; }
    tr.other .title { color: var(--text-muted); font-weight: 400; }
    .link { display: block; font: inherit; font-size: var(--text-md); font-weight: 600; color: var(--accent); background: transparent; border: 0; min-height: var(--touch-large); padding: 0 14px; cursor: pointer; }
    /* A narrow column keeps its width for the title, as in the other lists. */
    @container (max-width: 480px) {
      .choose { --chips-width: 100%; flex-direction: column; align-items: stretch; justify-content: center; gap: 3px; }
      .name { flex: none; }
      .more { --icon-width: 28px; }
      /* For a finger ⋯ is as wide as it is high; the key and BPM go on the right, one under the other, for that, ⋯ shows on the candidate only, and the year is left out, as in the other lists. */
      @media (pointer: coarse) {
        thead { position: absolute; clip-path: inset(50%); }
        tr { display: grid; grid-template-columns: 48px 2.4ch minmax(0, 1fr) auto auto; column-gap: 6px; align-items: center; padding: 3px 0; border-radius: var(--radius-row); }
        td { height: auto; padding: 0; }
        td.play { grid-area: 1 / 1 / 3; }
        td.track { grid-area: 1 / 3 / 3; }
        td.number { grid-area: 1 / 2; align-self: start; padding-top: 4px; }
        td.key { grid-area: 1 / 4; align-self: end; padding-right: var(--space-2); text-align: right; }
        td.bpm { grid-area: 2 / 4; align-self: start; padding-right: var(--space-2); text-align: right; }
        td.found, tr:not(.candidate) td.more { display: none; }
        td.more { --icon-width: var(--touch); grid-area: 1 / 5 / 3; }
        .choose { min-height: 0; padding: 3px 0; }
        td[colspan] { display: none; }
      }
    }
    @media (max-width: 559.98px), (max-width: 999.98px) and (max-height: 599.98px) { .playlists { flex: none; min-height: 0; } }
  `,
})
export class PlaylistsModeComponent {
  protected readonly store = inject(SetStore);
  /** The DJ clicked a track of the opened playlist, which is the candidate now. */
  readonly picked = output();
  protected readonly window = playlistWindow;
  protected readonly rowsOf = playlistRows;
  protected readonly text = otherEntryText;
}
