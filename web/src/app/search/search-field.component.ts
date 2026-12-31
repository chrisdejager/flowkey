import { ChangeDetectionStrategy, Component, input, model, output } from '@angular/core';

/** The search field of every search (the sidebar, linking playlists to a label, the DJ's library): Enter reports, Escape and the button in it clear. */
@Component({
  selector: 'app-search-field',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <input #field type="text" role="searchbox" autocomplete="off" [placeholder]="placeholder()" [attr.aria-label]="label() ?? placeholder()"
      [value]="query()" (input)="query.set(field.value)" (keydown.enter)="submitted.emit()" (keydown.escape)="clear($event)" />
    @if (query() !== '') {
      <button type="button" aria-label="Clear search" (click)="query.set(''); field.focus()"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M5 5l14 14M19 5L5 19"/></svg></button>
    }
  `,
  styles: `
    :host { display: block; position: relative; }
    input { width: 100%; box-sizing: border-box; min-height: var(--touch-large); padding-right: var(--touch-large); }
    button { position: absolute; inset: 0 0 0 auto; width: var(--touch-large); display: grid; place-items: center; padding: 0; border: 0; border-radius: var(--radius-control); background: none; color: var(--text-muted); cursor: pointer; }
    button:hover { color: var(--text); }
  `,
})
export class SearchFieldComponent {
  readonly query = model.required<string>();
  /** What it searches, as the hint in the field and, unless `label` says more, as its name. */
  readonly placeholder = input.required<string>();
  readonly label = input<string>();
  /** Enter was pressed. */
  readonly submitted = output();

  /** Escape is used up when there was something to clear: what the field is in does not close on it too. */
  protected clear(escape: Event): void {
    if (this.query() !== '') {
      escape.preventDefault();
      this.query.set('');
    }
  }
}
