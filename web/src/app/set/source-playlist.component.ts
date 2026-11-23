import { ChangeDetectionStrategy, Component, inject } from '@angular/core';
import { SetStore } from './set.store';

/** The left column: the source playlist, one row per item; a click selects the track. */
@Component({
  selector: 'app-source-playlist',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (store.playlist(); as playlist) {
      <h2>Source playlist <span class="count">{{ playlist.items.length }} {{ playlist.items.length === 1 ? 'track' : 'tracks' }}</span></h2>
      <ol>
        @for (item of playlist.items; track item.position) {
          <li>
            <button type="button" [class.selected]="item.position === store.selected()" [attr.aria-pressed]="item.position === store.selected()"
              (click)="store.select(item.position)">
              <span class="number">{{ item.position + 1 }}</span>
              <span class="track"><span class="title">{{ item.title }}</span> <span class="artists">{{ item.artists.join(', ') }}</span></span>
              <span class="key">{{ item.key ?? '–' }}</span>
              <span class="bpm">{{ item.bpm === null ? '–' : round(item.bpm) }}</span>
            </button>
          </li>
        }
      </ol>
    }
  `,
  styles: `
    h2 { font-size: 1rem; margin: 0 0 0.5rem; }
    .count { color: #666; font-weight: normal; font-size: 0.9em; }
    ol { list-style: none; margin: 0; padding: 0; }
    button {
      display: grid; grid-template-columns: 2rem 1fr 3rem 3rem; gap: 0.5rem; align-items: baseline; width: 100%;
      padding: 0.4rem 0.5rem; border: 0; border-bottom: 1px solid #eee; background: none; font: inherit; text-align: left; cursor: pointer;
    }
    button:hover { background: #f6f6f6; }
    button.selected { background: #e8f0fe; }
    .number, .artists { color: #666; }
    .title { font-weight: 500; display: block; }
    .artists { font-size: 0.9em; }
    .key, .bpm { text-align: right; font-variant-numeric: tabular-nums; }
  `,
})
export class SourcePlaylistComponent {
  protected readonly store = inject(SetStore);
  protected readonly round = Math.round;
}
