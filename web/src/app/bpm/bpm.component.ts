import { ChangeDetectionStrategy, Component, computed, input } from '@angular/core';
import { BpmFactor } from '../api/types';

/**
 * A BPM as every list shows it: rounded, a dash when unknown. One the DJ corrected carries a small, quiet marker, a
 * dot, that says (as its title and to a screen reader) by what and from what.
 */
@Component({
  selector: 'app-bpm',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `{{ shown() }}@if (correction(); as label) {<span class="marker" role="img" [attr.aria-label]="label" [title]="title(label)"></span>}`,
  styles: `
    :host { white-space: nowrap; }
    .marker { display: inline-block; width: 5px; height: 5px; margin-left: 3px; border-radius: 50%; background: var(--accent); vertical-align: 0.55em; }
  `,
})
export class BpmComponent {
  /** Corrected by the DJ's factor; null when unknown. */
  readonly bpm = input.required<number | null>();
  readonly factor = input.required<BpmFactor>();

  protected readonly shown = computed(() => {
    const bpm = this.bpm();
    return bpm === null ? '–' : String(Math.round(bpm));
  });

  /** "corrected ×2 from 56"; null when there is nothing to mark. */
  protected readonly correction = computed(() => {
    const bpm = this.bpm();
    const factor = this.factor();
    return bpm === null || factor === 1 ? null : `corrected ${factor === 2 ? '×2' : '½'} from ${Math.round(bpm / factor)}`;
  });

  protected title(label: string): string {
    return label.charAt(0).toUpperCase() + label.slice(1);
  }
}
