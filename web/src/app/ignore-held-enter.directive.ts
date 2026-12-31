import { Directive } from '@angular/core';

/**
 * On a button that brings the focus to another button, or that turns something on and off: a browser clicks again and again while the DJ holds
 * Enter, which would undo what the first click did.
 */
@Directive({
  selector: 'button[appIgnoreHeldEnter]',
  host: { '(keydown)': 'ignoreHeld($event)' },
})
export class IgnoreHeldEnterDirective {
  protected ignoreHeld(event: KeyboardEvent): void {
    if (event.key === 'Enter' && event.repeat) {
      event.preventDefault();
    }
  }
}
