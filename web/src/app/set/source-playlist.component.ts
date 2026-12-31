import { ChangeDetectionStrategy, Component, ElementRef, effect, inject, signal, viewChild } from '@angular/core';
import { limitedText } from '../api/source-busy';
import { PlayButtonComponent } from '../player/play-button.component';
import { BpmComponent } from '../bpm/bpm.component';
import { KeyComponent } from '../key/key.component';
import { LabelChipsComponent } from './label-chips.component';
import { otherEntryText, playlistRows } from './playlist-rows';
import { ChangeFailure, SetStore } from './set.store';
import { TrackOptionsComponent } from './track-options.component';

/** How long insert slots that just came or moved take no click: a second click of the gesture that brought them would insert. */
const SLOT_PAUSE_MS = 400;

/**
 * The left column: the source playlist, one row per item (its name, length and Refresh are above the columns: the page), numbered as in Spotify; a click selects the track, and an editable playlist has a remove
 * button per row. Its other entries (a local file, an episode, a track Spotify removed) sit between them at their own positions as greyed rows without buttons. At the end of a row its more-options menu (⋯), shown while the row is hovered. Hovering a row highlights all of it, play and remove buttons included. While there is a candidate and the playlist is editable, two dashed insert
 * slots sit directly above and below the selected track; new ones take no click for a moment (`slotsReady`). The rows scroll by themselves.
 * An empty playlist says so in place of the rows, as does one whose tracks Spotify keeps closed.
 */
@Component({
  selector: 'app-source-playlist',
  imports: [BpmComponent, KeyComponent, LabelChipsComponent, PlayButtonComponent, TrackOptionsComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (store.playlist(); as playlist) {
      <section class="card">
      <h2 class="visually-hidden">Source playlist</h2>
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
      @if (store.empty()) {
        <div class="nothing">
          <p class="nothing-title">This playlist is empty</p>
          @if (playlist.editable) {
            <p class="muted">Add a first track from your library. From then on you get matches by key and BPM.</p>
          }
        </div>
      } @else if (!playlist.itemsKnown) {
        <p class="nothing muted">Spotify does not show Flowkey the tracks of this playlist.</p>
      } @else {
      <ol class="track-list scroll" role="list">
        @for (row of rowsOf(playlist); track row.sourcePosition) {
          @if (row.kind === 'other') {
            @let other = text(row.entry);
            <li class="item track-row other">
              <span class="lead"></span>
              <div class="row">
                <span class="number muted">{{ row.sourcePosition + 1 }}</span>
                <span class="track"><span class="name"><span class="title" [title]="other.title">{{ other.title }}</span> <span class="artists muted">{{ other.detail }}</span></span></span>
                <span class="visually-hidden">{{ other.reason }}</span>
              </div>
              <span class="tail"></span>
            </li>
          } @else {
          @let item = row.item;
          @let slots = playlist.editable && item.position === store.selected() ? store.candidate() : null;
          @if (slots) {
            <li class="slot-row">
              <button type="button" class="slot" [disabled]="store.changing()" [attr.aria-disabled]="slotsReady() ? null : true" [title]="slots.title" [attr.aria-label]="'Insert ' + slots.title + ' above ' + item.title"
                (click)="insert('above', $event)">+ Insert here: <strong>{{ slots.title }}</strong></button>
            </li>
          }
          <li class="item track-row" [class.selected]="item.position === store.selected()">
            <app-play-button [track]="item" [playlistId]="playlist.id" />
            <button #rowButton type="button" class="row" [class.selected]="item.position === store.selected()" [attr.aria-pressed]="item.position === store.selected()"
              (click)="store.select(item.position)">
              <span class="number muted">{{ item.sourcePosition + 1 }}</span>
              <span class="track"><span class="name"><span class="title" [title]="item.title">{{ item.title }}</span> <span class="artists muted" [title]="item.artists.join(', ')">{{ item.artists.join(', ') }}</span></span> <app-label-chips [labels]="item.labels" /></span>
              <app-key [code]="item.key" />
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
              <button type="button" class="slot" [disabled]="store.changing()" [attr.aria-disabled]="slotsReady() ? null : true" [title]="slots.title" [attr.aria-label]="'Insert ' + slots.title + ' below ' + item.title"
                (click)="insert('below', $event)">+ Insert here: <strong>{{ slots.title }}</strong></button>
            </li>
          }
          }
        }
      </ol>
      }
      </section>
    }
  `,
  styles: `
    :host { display: flex; flex-direction: column; container-type: inline-size; }
    .card { flex: 1 1 auto; min-height: 0; display: flex; flex-direction: column; border-bottom-left-radius: 0; border-bottom-right-radius: 0; }
    .card > * { flex: none; }
    .card > .track-list { flex: 0 1 auto; min-height: 0; overflow-y: auto; overscroll-behavior: contain; }
    .alert { padding: var(--space-3) var(--space-4); border-bottom: 1px solid var(--border); }
    .nothing { padding: 28px 20px; max-width: 46ch; }
    .nothing-title { margin-bottom: var(--space-2); font-size: 18px; font-weight: 800; line-height: 1.2; }
    .lead { flex: none; width: var(--touch); }
    .tail { flex: none; width: var(--icon-width, var(--touch)); }
    .item:hover app-track-options, .item:has(:focus-visible) app-track-options { opacity: 1; }
    .slot-row { padding: 3px 0; }
    .slot {
      display: block; width: 100%; min-height: var(--touch-large); padding: var(--space-1) 10px; font: inherit; font-weight: 600; text-align: center; overflow-wrap: anywhere;
      border: 2px dashed var(--accent); border-radius: var(--radius-control); background: none; color: var(--accent); cursor: pointer;
    }
    .slot:hover:not(:disabled) { background: var(--surface-hover); }
    .slot:disabled { opacity: 0.6; cursor: wait; }
    .item { display: flex; align-items: center; }
    .remove { flex: none; font-size: 18px; }
    .remove::before { content: '×'; }
    .remove:hover:not(:disabled) { color: var(--danger); }
    .row {
      flex: 1; min-width: 0; min-height: var(--touch-large); display: grid; grid-template-columns: 28px minmax(0, 1fr) auto 36px; gap: 6px; align-items: center; padding: var(--space-1);
      border: 0; background: none; color: inherit; font: inherit; text-align: left; cursor: pointer;
    }
    .number { font-size: var(--text-sm); text-align: right; padding-right: var(--space-1); }
    app-key { min-width: 48px; font-size: var(--text-md); text-align: center; }
    .bpm { text-align: right; }
    .item.other:hover { background: none; }
    .item.other .row { cursor: default; }
    .item.other .title { color: var(--text-muted); font-weight: 400; }
    .track { display: flex; align-items: center; gap: var(--space-2); --chips-width: 45%; min-width: 0; }
    .name { flex: 1; min-width: 0; }
    /* A narrow column keeps its width for the title: the labels go under it, the buttons closer together. */
    @container (max-width: 480px) {
      .remove, .tail { --icon-width: 28px; }
      .row { grid-template-columns: 22px minmax(0, 1fr) auto 36px; gap: 4px; }
      .track { --chips-width: 100%; flex-direction: column; align-items: stretch; gap: 3px; }
      .name { flex: none; }
    }
  `,
})
export class SourcePlaylistComponent {
  protected readonly store = inject(SetStore);
  /** Its items and other entries in Spotify's order: what the list shows, numbered as in Spotify. */
  protected readonly rowsOf = playlistRows;
  protected readonly text = otherEntryText;
  protected readonly limited = limitedText;

  /**
   * Selecting a track or picking a candidate puts slots between the rows, right under the pointer: the second click of a
   * double-click lands on one. So new and moved slots wait SLOT_PAUSE_MS, without looking different.
   */
  protected readonly slotsReady = signal(false);

  private readonly firstRow = viewChild<ElementRef<HTMLButtonElement>>('rowButton');

  constructor() {
    effect((onCleanup) => {
      this.store.playlist();
      this.store.selected();
      this.store.candidate();
      this.slotsReady.set(false);
      const timer = setTimeout(() => this.slotsReady.set(true), SLOT_PAUSE_MS);
      onCleanup(() => clearTimeout(timer));
    });
  }

  focusFirst(): void {
    this.firstRow()?.nativeElement.focus();
  }

  /** `detail` counts the clicks of one gesture (0 from the keyboard): it still tells a double-click slower than the pause. */
  protected insert(where: 'above' | 'below', click: MouseEvent): void {
    if (this.slotsReady() && click.detail <= 1) {
      void this.store.insert(where);
    }
  }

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
