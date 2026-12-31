import { ChangeDetectionStrategy, Component, input, model, output } from '@angular/core';

/** The search field of the sidebar and of linking playlists to a label: Enter reports, Escape and the button in it clear. */
@Component({
  selector: 'app-playlist-search',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <input #field type="text" role="searchbox" autocomplete="off" placeholder="Search playlists" [attr.aria-label]="label()"
      [value]="query()" (input)="query.set(field.value)" (keydown.enter)="submitted.emit()" (keydown.escape)="query.set('')" />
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
export class PlaylistSearchComponent {
  readonly query = model.required<string>();
  readonly label = input('Search playlists');
  /** Enter was pressed. */
  readonly submitted = output();
}
