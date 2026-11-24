import { ChangeDetectionStrategy, Component, input } from '@angular/core';

/** The labels of a track as chips; nothing at all when it has none. */
@Component({
  selector: 'app-label-chips',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (labels().length > 0) {
      <span class="chips">
        @for (label of labels(); track label) {
          <span class="chip">{{ label }}</span>
        }
      </span>
    }
  `,
  styles: `
    .chip { display: inline-block; margin: 0 0.25rem 0 0; padding: 0 0.5rem; border-radius: 999px; background: #e3f0fb; color: #1d4e75; font-size: 0.8em; }
  `,
})
export class LabelChipsComponent {
  readonly labels = input.required<readonly string[]>();
}
