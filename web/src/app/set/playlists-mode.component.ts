import { ChangeDetectionStrategy, Component, inject } from '@angular/core';
import { PlayButtonComponent } from '../player/play-button.component';
import { BpmComponent } from '../bpm/bpm.component';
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
  imports: [BpmComponent, LabelChipsComponent, PlayButtonComponent, TrackOptionsComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (store.selectedItem(); as selected) {
      @if (store.playlistsError(); as failure) {
        <p class="alert card pad" role="alert">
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
          <section class="card">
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
                        <tr><th scope="col"><span class="visually-hidden">Play</span></th><th scope="col">#</th><th scope="col">Track</th><th scope="col">Key</th><th scope="col">BPM</th><th scope="col">Found</th><th scope="col">Labels</th><th scope="col" class="more"><span class="visually-hidden">More options</span></th></tr>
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
                              <td colspan="5"></td>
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
                                <span class="title">{{ item.title }}</span>
                                <span class="artists muted">{{ item.artists.join(', ') }} · selected</span>
                              } @else {
                                <button type="button" [attr.aria-pressed]="isCandidate" (click)="store.setCandidate(item)">
                                  <span class="title">{{ item.title }}</span>
                                  <span class="artists muted">
                                    {{ item.artists.join(', ') }}@if (store.isInSource(item)) { · already in source playlist }
                                  </span>
                                </button>
                              }
                            </td>
                            <td class="key">{{ item.key ?? '–' }}</td>
                            <td><app-bpm [bpm]="item.bpm" [factor]="item.bpmFactor" /></td>
                            <td>{{ item.foundYear ?? '–' }}</td>
                            <td><app-label-chips [labels]="item.labels" /></td>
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
          </section>
        }
      } @else {
        <p class="note muted">Loading the playlists…</p>
      }
    }
  `,
  styles: `
    :host { display: flex; flex-direction: column; gap: var(--space-3); }
    :host > * { flex: none; }
    section.card { flex: 0 1 auto; min-height: 0; overflow-y: auto; }
    .note { font-size: var(--text-md); margin: 0; }
    .pad { padding: var(--space-4) 18px; margin: 0; }
    .plrow { display: grid; grid-template-columns: 24px minmax(0, 1fr) auto; gap: var(--space-3); align-items: center; width: 100%; min-height: 48px; padding: 14px 18px; border: 0; border-bottom: 1px solid var(--border-row); background: none; color: inherit; font: inherit; font-size: var(--text-base); text-align: left; cursor: pointer; }
    .plrow:hover { background: var(--surface-hover); }
    .position { font-size: var(--text-md); font-variant-numeric: tabular-nums; }
    .open { background: var(--surface-inset); border-bottom: 1px solid var(--border-row); }
    table { width: 100%; min-width: 620px; border-collapse: collapse; }
    th { text-align: left; padding: 6px 8px 6px 0; color: var(--text-muted); font-weight: 500; font-size: var(--text-sm); }
    th:first-child { width: 48px; }
    td { padding: 0 8px 0 0; height: 56px; border-bottom: 1px solid var(--border-row); }
    tr:last-child td { border-bottom: 0; }
    td.play { padding-left: 12px; }
    .number { padding-left: 10px; font-size: var(--text-sm); font-variant-numeric: tabular-nums; }
    .track { padding: 0; }
    .track > .title, .track > .artists { padding-left: 0; }
    .title { display: block; font-size: var(--text-base); font-weight: 500; }
    .artists { font-size: var(--text-sm); }
    .key { font-weight: 600; }
    td.track button { display: block; width: 100%; min-height: 56px; padding: 6px 8px; border: 0; background: none; color: inherit; font: inherit; text-align: left; cursor: pointer; }
    tbody tr:hover { background: var(--surface-hover); }
    .more { width: 44px; }
    tr:hover app-track-options, tr:has(:focus-visible) app-track-options { visibility: visible; }
    tr.selected { background: var(--accent-bg); box-shadow: inset 3px 0 0 var(--accent); }
    tr.candidate { background: var(--surface-hover); box-shadow: inset 3px 0 0 var(--candidate); }
    tr.other { cursor: default; }
    tbody tr.other:hover { background: none; }
    tr.other .title { color: var(--text-muted); font-weight: 400; }
    .link { display: block; font: inherit; font-size: var(--text-md); color: var(--accent); background: transparent; border: 0; min-height: 44px; padding: 0 14px; cursor: pointer; }
  `,
})
export class PlaylistsModeComponent {
  protected readonly store = inject(SetStore);
  protected readonly window = playlistWindow;
  protected readonly rowsOf = playlistRows;
  protected readonly text = otherEntryText;
}
