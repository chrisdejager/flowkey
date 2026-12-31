import { ChangeDetectionStrategy, Component, computed, input } from '@angular/core';
import { keyColour } from './key-colour';

/**
 * A key as every screen shows it: its Camelot code, always written out, on the colour it has on the wheel (keyColour).
 * An unknown key is a dash without a colour. As large as the text around it, so it fits a row and a line of text.
 */
@Component({
  selector: 'app-key',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `@if (colour(); as colour) {<span class="pill" [style.--key]="colour">{{ code() }}</span>} @else {{{ code() ?? '–' }}}`,
  styles: `
    :host { white-space: nowrap; }
    .pill { display: inline-block; min-width: 3.2em; padding: 0.2em 0.5em; border-radius: var(--radius-pill); background: var(--key); color: var(--on-key); font-weight: 800; line-height: 1.4; text-align: center; }
  `,
})
export class KeyComponent {
  /** The Camelot code; null when unknown. */
  readonly code = input.required<string | null>();

  protected readonly colour = computed(() => keyColour(this.code()));
}
