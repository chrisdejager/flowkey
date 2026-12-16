import { ChangeDetectionStrategy, Component, inject } from '@angular/core';
import { BpmComponent } from '../bpm/bpm.component';
import { LabelChipsComponent } from './label-chips.component';
import { SetStore } from './set.store';

/** The card on top of the right column: the selected track's key and BPM and labels. */
@Component({
  selector: 'app-selected-track',
  imports: [BpmComponent, LabelChipsComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (store.selectedItem(); as item) {
      <section class="card" aria-label="Selected track">
        <div class="info">
        <p class="where muted sub">Selected · #{{ item.sourcePosition + 1 }}</p>
        <h2>{{ item.title }}</h2>
        <p class="artists muted">{{ item.artists.join(', ') }}</p>
        <app-label-chips [labels]="item.labels" />
        </div>
        <dl>
          <dt>Key</dt>
          <dd>{{ item.key ?? '–' }}</dd>
          <dt>BPM</dt>
          <dd><app-bpm [bpm]="item.bpm" [factor]="item.bpmFactor" /></dd>
        </dl>
      </section>
    } @else {
      <p class="hint muted card">Select a track in the source playlist to see its matches.</p>
    }
  `,
  styles: `
    :host { display: block; }
    section { padding: 18px; display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: var(--space-4); }
    .info { min-width: 0; }
    .hint { padding: 18px; }
    h2 { margin: 4px 0 0; font-size: 22px; font-weight: 600; }
    dt { color: var(--text-muted); font-size: var(--text-sm); }
    dd { margin: 0; font-size: var(--text-lg); font-weight: 600; }
    dl { margin: 0; display: grid; grid-template-columns: auto auto; grid-template-rows: auto auto; grid-auto-flow: column; column-gap: var(--space-5); }
  `,
})
export class SelectedTrackComponent {
  protected readonly store = inject(SetStore);
}
