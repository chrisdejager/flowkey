import { ChangeDetectionStrategy, Component, inject, input } from '@angular/core';
import { labelChipClass } from '../labels/label-colour';
import { LabelPalette } from '../labels/label-palette';

/** The labels of a track as chips; nothing at all when it has none. */
@Component({
  selector: 'app-label-chips',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (labels().length > 0) {
      <span class="chips">
        @for (label of labels(); track label) {
          <span class="chip" [class]="chipClass(label)">{{ label }}</span>
        }
      </span>
    }
  `,
  styles: `
    :host { display: contents; }
  `,
})
export class LabelChipsComponent {
  private readonly palette = inject(LabelPalette);
  readonly labels = input.required<readonly string[]>();

  protected chipClass(name: string): string {
    return labelChipClass(this.palette.indexOf(name));
  }
}
