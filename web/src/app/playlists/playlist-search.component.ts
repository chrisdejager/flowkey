import { ChangeDetectionStrategy, Component, input, model, output } from '@angular/core';

/** The search field of the sidebar and of linking playlists to a label: Enter reports, Escape clears. */
@Component({
  selector: 'app-playlist-search',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <input #field type="text" role="searchbox" autocomplete="off" placeholder="Search playlists" [attr.aria-label]="label()"
      [value]="query()" (input)="query.set(field.value)" (keydown.enter)="submitted.emit()" (keydown.escape)="query.set('')" />
  `,
  styles: `
    :host { display: block; }
    input { width: 100%; box-sizing: border-box; min-height: var(--touch-large); }
  `,
})
export class PlaylistSearchComponent {
  readonly query = model.required<string>();
  readonly label = input('Search playlists');
  /** Enter was pressed. */
  readonly submitted = output();
}
