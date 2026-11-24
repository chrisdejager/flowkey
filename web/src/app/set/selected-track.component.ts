import { ChangeDetectionStrategy, Component, inject } from '@angular/core';
import { LabelChipsComponent } from './label-chips.component';
import { SetStore } from './set.store';

/** The card on top of the right column: the selected track's key and BPM and labels. */
@Component({
  selector: 'app-selected-track',
  imports: [LabelChipsComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (store.selectedItem(); as item) {
      <section aria-label="Selected track">
        <p class="where">Selected · #{{ item.position + 1 }}</p>
        <h2>{{ item.title }}</h2>
        <p class="artists">{{ item.artists.join(', ') }}</p>
        <app-label-chips [labels]="item.labels" />
        <dl>
          <dt>Key</dt>
          <dd>{{ item.key ?? '–' }}</dd>
          <dt>BPM</dt>
          <dd>{{ item.bpm === null ? '–' : round(item.bpm) }}</dd>
        </dl>
      </section>
    } @else {
      <p class="hint">Select a track in the source playlist to see its matches.</p>
    }
  `,
  styles: `
    section { border: 1px solid #ddd; border-radius: 0.5rem; padding: 0.75rem 1rem; }
    .where, .artists, .hint { color: #666; margin: 0; }
    h2 { margin: 0.25rem 0 0; font-size: 1.2rem; }
    dl { display: flex; gap: 0.5rem 1rem; margin: 0.5rem 0 0; }
    dt { color: #666; }
    dd { margin: 0; font-weight: 600; }
  `,
})
export class SelectedTrackComponent {
  protected readonly store = inject(SetStore);
  protected readonly round = Math.round;
}
