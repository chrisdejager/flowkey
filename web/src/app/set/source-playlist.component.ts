import { ChangeDetectionStrategy, Component, inject } from '@angular/core';
import { limitedText } from '../api/source-busy';
import { PlayButtonComponent } from '../player/play-button.component';
import { BpmComponent } from '../bpm/bpm.component';
import { LabelChipsComponent } from './label-chips.component';
import { otherEntryText, playlistRows } from './playlist-rows';
import { ChangeFailure, SetStore } from './set.store';
import { TrackOptionsComponent } from './track-options.component';

/**
 * The left column: the source playlist under column headers (#, Track, Key, BPM), one row per item, numbered as in Spotify; a click selects the track, and an editable playlist has a remove
 * button per row. Its other entries (a local file, an episode, a track Spotify removed) sit between them at their own positions as greyed rows without buttons. At the end of a row its more-options menu (⋯), shown while the row is hovered. Hovering a row highlights all of it, play and remove buttons included. While there is a candidate and the playlist is editable, two dashed insert
 * slots sit directly above and below the selected track. The rows scroll under the card's head and the column headers.
 */
@Component({
  selector: 'app-source-playlist',
  imports: [BpmComponent, LabelChipsComponent, PlayButtonComponent, TrackOptionsComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (store.playlist(); as playlist) {
      <section class="card">
      @let all = rowsOf(playlist);
      <div class="card-head"><h2>Source playlist <span class="muted sub">{{ all.length }} {{ all.length === 1 ? 'track' : 'tracks' }}</span></h2>
        <button type="button" class="btn icon" aria-label="Refresh source playlist" [disabled]="store.refreshing()" (click)="store.refresh()"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/></svg></button></div>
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
      <div class="scroll">
      <div class="head" aria-hidden="true">
        <span class="lead"></span>
        <div class="cols"><span>#</span><span>Track</span><span class="key">Key</span><span class="bpm">BPM</span></div>
        @if (playlist.editable) {
          <span class="tail"></span>
        }
        <span class="tail"></span>
      </div>
      <ol>
        @for (row of all; track row.sourcePosition) {
          @if (row.kind === 'other') {
            @let other = text(row.entry);
            <li class="item other">
              <span class="lead"></span>
              <div class="row">
                <span class="number muted">{{ row.sourcePosition + 1 }}</span>
                <span class="track"><span class="name"><span class="title">{{ other.title }}</span> <span class="artists muted">{{ other.detail }}</span></span></span>
                <span class="visually-hidden">{{ other.reason }}</span>
              </div>
              <span class="tail"></span>
            </li>
          } @else {
          @let item = row.item;
          @let slots = playlist.editable && item.position === store.selected() ? store.candidate() : null;
          @if (slots) {
            <li class="slot-row">
              <button type="button" class="slot" [disabled]="store.changing()" [attr.aria-label]="'Insert ' + slots.title + ' above ' + item.title"
                (click)="store.insert('above')">+ Insert here: <strong>{{ slots.title }}</strong></button>
            </li>
          }
          <li class="item" [class.selected]="item.position === store.selected()">
            <app-play-button [track]="item" [playlistId]="playlist.id" />
            <button type="button" class="row" [class.selected]="item.position === store.selected()" [attr.aria-pressed]="item.position === store.selected()"
              (click)="store.select(item.position)">
              <span class="number muted">{{ item.sourcePosition + 1 }}</span>
              <span class="track"><span class="name"><span class="title">{{ item.title }}</span> <span class="artists muted">{{ item.artists.join(', ') }}</span></span> <app-label-chips [labels]="item.labels" /></span>
              <span class="key">{{ item.key ?? '–' }}</span>
              <span class="bpm"><app-bpm [bpm]="item.bpm" [factor]="item.bpmFactor" /></span>
            </button>
            @if (playlist.editable) {
              <button type="button" class="remove btn ghost icon" [disabled]="store.changing()" [attr.aria-label]="'Remove ' + item.title"
                (click)="store.remove(item.position)"></button>
            }
            <app-track-options class="tail" [track]="item" />
          </li>
          @if (slots) {
            <li class="slot-row">
              <button type="button" class="slot" [disabled]="store.changing()" [attr.aria-label]="'Insert ' + slots.title + ' below ' + item.title"
                (click)="store.insert('below')">+ Insert here: <strong>{{ slots.title }}</strong></button>
            </li>
          }
          }
        }
      </ol></div>
      </section>
    }
  `,
  styles: `
    :host { display: flex; flex-direction: column; container-type: inline-size; }
    .card { min-height: 0; display: flex; flex-direction: column; }
    .card > * { flex: none; }
    .card > .scroll { flex: 0 1 auto; min-height: 0; overflow-y: auto; }
    .alert { padding: var(--space-3) 18px; border-bottom: 1px solid var(--border-row); }
    ol { list-style: none; margin: 0; padding: 0; min-width: 340px; }
    .head { position: sticky; top: 0; z-index: 1; background: var(--surface); display: flex; min-width: 340px; padding: 0 6px 0 10px; border-bottom: 1px solid var(--border); color: var(--text-muted); font-weight: 500; font-size: var(--text-sm); }
    .lead, .tail { flex: none; width: var(--touch); }
    .item:hover app-track-options, .item:has(:focus-visible) app-track-options { visibility: visible; }
    .cols { flex: 1; min-width: 0; padding: 8px 8px 8px 10px; }
    .slot-row { padding: 6px 14px; border-bottom: 1px solid var(--border-row); }
    .slot {
      width: 100%; min-height: var(--touch-large); display: flex; align-items: center; gap: var(--space-2); padding: 0 14px; font: inherit; font-size: var(--text-md); font-weight: 500;
      border: 1.5px dashed var(--candidate); border-radius: var(--radius-control); background: var(--candidate-bg); color: var(--candidate-text); cursor: pointer; text-align: left;
    }
    .slot:disabled { opacity: 0.6; cursor: wait; }
    .item { display: flex; align-items: center; border-bottom: 1px solid var(--border-row); padding: 0 6px 0 10px; }
    .remove { flex: none; font-size: 18px; }
    .remove::before { content: '×'; }
    .remove:hover:not(:disabled) { color: var(--danger); }
    .cols, .row { display: grid; grid-template-columns: 28px minmax(0, 1fr) 40px 40px; gap: 10px; align-items: center; }
    .row {
      flex: 1; min-width: 0; min-height: 52px; padding: 8px 8px 8px 10px;
      border: 0; background: none; color: inherit; font: inherit; text-align: left; cursor: pointer;
    }
    .item:hover { background: var(--surface-hover); }
    .item.selected { background: var(--accent-bg); box-shadow: inset 3px 0 0 var(--accent); }
    .item.other:hover { background: none; }
    .item.other .row { cursor: default; }
    .item.other .title { color: var(--text-muted); font-weight: 400; }
    .track { display: flex; align-items: center; justify-content: space-between; gap: 12px; min-width: 0; }
    .name { min-width: 0; }
    .title { font-size: var(--text-base); font-weight: 500; display: block; }
    .artists { font-size: var(--text-sm); display: block; }
    .key, .bpm { text-align: right; }
    /* A narrow column keeps its width for the title: the labels go under it, the numbers closer together. */
    @container (max-width: 480px) {
      .cols, .row { grid-template-columns: 28px minmax(0, 1fr) 30px 32px; gap: 6px; padding-left: 6px; padding-right: 4px; }
      .track { flex-direction: column; align-items: flex-start; gap: 2px; }
    }
  `,
})
export class SourcePlaylistComponent {
  protected readonly store = inject(SetStore);
  /** Its items and other entries in Spotify's order: what the list shows, numbered as in Spotify. */
  protected readonly rowsOf = playlistRows;
  protected readonly text = otherEntryText;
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
