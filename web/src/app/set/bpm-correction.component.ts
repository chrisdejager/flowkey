import { ChangeDetectionStrategy, Component, computed, inject, input } from '@angular/core';
import { BpmFactor, CorrectableTrack } from '../api/types';
import { SetStore } from './set.store';

/**
 * The BPM correction of a track row, next to its BPM: ×2 and ½, or ↺ back to the provider's BPM once she corrected it;
 * nothing for a track without a BPM. Out of sight (but keeping its place) until the row it is in is hovered, or holds
 * the keyboard focus: the row's component reveals it (Chris: keep the interface clean).
 */
@Component({
  selector: 'app-bpm-correction',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @let item = track();
    @if (item.bpm !== null) {
      @if (item.bpmFactor === 1) {
        <button type="button" title="Double the BPM" [attr.aria-label]="'Double the BPM of ' + item.title" [disabled]="store.correcting()" (click)="correct(2)">×2</button>
        <button type="button" title="Halve the BPM" [attr.aria-label]="'Halve the BPM of ' + item.title" [disabled]="store.correcting()" (click)="correct(0.5)">½</button>
      } @else {
        <button type="button" [title]="'Back to the original BPM (' + original() + ')'" [attr.aria-label]="'Back to the original BPM of ' + item.title + ', ' + original()"
          [disabled]="store.correcting()" (click)="correct(1)">↺</button>
      }
    }
  `,
  styles: `
    :host { display: inline-flex; gap: var(--space-1); visibility: hidden; }
    button {
      min-width: 30px; min-height: var(--touch); padding: 0 6px; font: inherit; font-size: var(--text-sm); color: var(--text-muted);
      background: var(--surface-raised); border: 1px solid var(--border-control); border-radius: var(--radius-control); cursor: pointer;
    }
    button:hover:not(:disabled) { color: var(--text); background: var(--surface-hover); }
    button:disabled { cursor: wait; opacity: 0.6; }
  `,
})
export class BpmCorrectionComponent {
  protected readonly store = inject(SetStore);
  readonly track = input.required<CorrectableTrack>();

  /** The provider's BPM, rounded as the lists show a BPM. */
  protected readonly original = computed(() => {
    const track = this.track();
    return Math.round((track.bpm ?? 0) / track.bpmFactor);
  });

  protected correct(factor: BpmFactor): void {
    void this.store.correctBpm(this.track().recordingId, factor);
  }
}
