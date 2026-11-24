import { ChangeDetectionStrategy, Component, inject } from '@angular/core';
import { LabelChipsComponent } from './label-chips.component';
import { SetStore } from './set.store';

/**
 * The left column: the source playlist, one row per item; a click selects the track, and an editable playlist has a remove button per row. While there is a candidate and
 * the playlist is editable, two dashed insert slots sit directly above and below the selected track.
 */
@Component({
  selector: 'app-source-playlist',
  imports: [LabelChipsComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (store.playlist(); as playlist) {
      <h2>Source playlist <span class="count">{{ playlist.items.length }} {{ playlist.items.length === 1 ? 'track' : 'tracks' }}</span></h2>
      @if (store.changeError(); as failure) {
        <p role="alert">
          {{ message(failure.code) }}
          @if (failure.requestId; as requestId) {
            Request id: {{ requestId }}
          }
        </p>
      }
      <ol>
        @for (item of playlist.items; track item.position) {
          @let slots = playlist.editable && item.position === store.selected() ? store.candidate() : null;
          @if (slots) {
            <li class="slot-row">
              <button type="button" class="slot" [disabled]="store.changing()" [attr.aria-label]="'Insert ' + slots.title + ' above ' + item.title"
                (click)="store.insert('above')">+ Insert here: <strong>{{ slots.title }}</strong></button>
            </li>
          }
          <li class="item">
            <button type="button" class="row" [class.selected]="item.position === store.selected()" [attr.aria-pressed]="item.position === store.selected()"
              (click)="store.select(item.position)">
              <span class="number">{{ item.position + 1 }}</span>
              <span class="track"><span class="title">{{ item.title }}</span> <span class="artists">{{ item.artists.join(', ') }}</span> <app-label-chips [labels]="item.labels" /></span>
              <span class="key">{{ item.key ?? '–' }}</span>
              <span class="bpm">{{ item.bpm === null ? '–' : round(item.bpm) }}</span>
            </button>
            @if (playlist.editable) {
              <button type="button" class="remove" [disabled]="store.changing()" [attr.aria-label]="'Remove ' + item.title"
                (click)="store.remove(item.position)"></button>
            }
          </li>
          @if (slots) {
            <li class="slot-row">
              <button type="button" class="slot" [disabled]="store.changing()" [attr.aria-label]="'Insert ' + slots.title + ' below ' + item.title"
                (click)="store.insert('below')">+ Insert here: <strong>{{ slots.title }}</strong></button>
            </li>
          }
        }
      </ol>
    }
  `,
  styles: `
    h2 { font-size: 1rem; margin: 0 0 0.5rem; }
    .count { color: #666; font-weight: normal; font-size: 0.9em; }
    ol { list-style: none; margin: 0; padding: 0; }
    [role='alert'] { color: #a33; margin: 0 0 0.5rem; }
    .slot-row { padding: 0.3rem 0.5rem; }
    .slot {
      width: 100%; min-height: 2.5rem; padding: 0 0.75rem; border: 1.5px dashed #e0912b; border-radius: 0.5rem;
      background: #fff7ec; color: #8a5200; font: inherit; text-align: left; cursor: pointer;
    }
    .slot:disabled { opacity: 0.6; cursor: wait; }
    .item { display: flex; align-items: stretch; }
    .remove { width: 2.5rem; border: 0; border-bottom: 1px solid #eee; background: none; color: #a33; font: inherit; font-size: 1.2rem; cursor: pointer; }
    .remove::before { content: '×'; }
    .remove:hover { background: #fdecec; }
    .remove:disabled { opacity: 0.6; cursor: wait; }
    .row {
      flex: 1; display: grid; grid-template-columns: 2rem 1fr 3rem 3rem; gap: 0.5rem; align-items: baseline; width: 100%;
      padding: 0.4rem 0.5rem; border: 0; border-bottom: 1px solid #eee; background: none; font: inherit; text-align: left; cursor: pointer;
    }
    .row:hover { background: #f6f6f6; }
    .row.selected { background: #e8f0fe; }
    .number, .artists { color: #666; }
    .title { font-weight: 500; display: block; }
    .artists { font-size: 0.9em; }
    .key, .bpm { text-align: right; font-variant-numeric: tabular-nums; }
  `,
})
export class SourcePlaylistComponent {
  protected readonly store = inject(SetStore);
  protected readonly round = Math.round;

  protected message(code: string | null): string {
    switch (code) {
      case 'change_refused':
        return 'Spotify refused the change. The playlist now shows what Spotify has.';
      case 'playlist_changed':
        return 'The playlist changed in Spotify. It now shows what Spotify has; try again.';
      default:
        return 'Could not change the playlist.';
    }
  }
}
