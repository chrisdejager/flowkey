import { ChangeDetectionStrategy, Component, inject, input } from '@angular/core';
import { labelChipClass } from '../labels/label-colour';
import { LabelPalette } from '../labels/label-palette';

/**
 * The labels of a track as chips; nothing at all when it has none. Beside a title they take at most the share
 * `--chips-width` of the row (all of it by default), and a chip that is wider ends in "…", its whole name in its title.
 */
@Component({
  selector: 'app-label-chips',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (labels().length > 0) {
      <span class="chips">
        @for (label of labels(); track label) {
          <span class="chip" [class]="chipClass(label)" [title]="label">{{ label }}</span>
        }
      </span>
    }
  `,
  styles: `
    :host { display: contents; }
    .chips { flex: none; max-width: var(--chips-width, 100%); display: flex; flex-wrap: wrap; gap: 3px; }
    .chip { display: block; max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  `,
})
export class LabelChipsComponent {
  private readonly palette = inject(LabelPalette);
  readonly labels = input.required<readonly string[]>();

  protected chipClass(name: string): string {
    return labelChipClass(this.palette.indexOf(name));
  }
}
