import { ChangeDetectionStrategy, Component, inject } from '@angular/core';
import { KeyComponent } from '../key/key.component';
import { BpmMenuComponent } from './bpm-menu.component';
import { LabelChipsComponent } from './label-chips.component';
import { SetStore } from './set.store';

/** On top of the right column: the selected track, its place in the playlist, its artists and labels, its key and its BPM, which the DJ can correct there too. */
@Component({
  selector: 'app-selected-track',
  imports: [BpmMenuComponent, KeyComponent, LabelChipsComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (store.selectedItem(); as item) {
      <section aria-label="Selected track">
        <div class="info">
          <h2>{{ item.title }}</h2>
          <p class="where muted sub">#{{ item.sourcePosition + 1 }} · {{ item.artists.join(', ') }}</p>
          <app-label-chips [labels]="item.labels" />
        </div>
        <dl>
          <div><dt class="visually-hidden">Key</dt><dd><app-key [code]="item.key" /></dd></div>
          <div class="bpm"><dt>BPM</dt><dd><app-bpm-menu [track]="item" /></dd></div>
        </dl>
      </section>
    } @else {
      <p class="hint muted">Select a track in the source playlist to see its matches.</p>
    }
  `,
  styles: `
    :host { display: block; }
    section { padding: 14px var(--space-4) 0; display: flex; justify-content: space-between; align-items: flex-start; gap: var(--space-3); }
    .info { min-width: 0; display: flex; flex-direction: column; align-items: flex-start; gap: var(--space-1); }
    .hint { padding: 14px var(--space-4) 0; }
    h2 { line-height: 1.2; overflow-wrap: anywhere; }
    dl { flex: none; margin: 0; display: flex; align-items: center; gap: var(--space-3); }
    dd { margin: 0; }
    /* Read as "BPM 112", shown as "112 BPM". */
    .bpm { --bpm-height: 28px; display: flex; flex-direction: row-reverse; align-items: center; }
  `,
})
export class SelectedTrackComponent {
  protected readonly store = inject(SetStore);
}
