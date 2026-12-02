import { AfterViewInit, ChangeDetectionStrategy, Component, ElementRef, input, model, output, viewChild } from '@angular/core';

/** The search field of "Open a playlist" and of linking playlists to a label: Enter reports, Escape clears. */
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
export class PlaylistSearchComponent implements AfterViewInit {
  readonly query = model.required<string>();
  readonly label = input('Search playlists');
  readonly autofocus = input(false);
  /** Enter was pressed. */
  readonly submitted = output();
  private readonly field = viewChild.required<ElementRef<HTMLInputElement>>('field');

  ngAfterViewInit(): void {
    if (this.autofocus()) {
      this.field().nativeElement.focus();
    }
  }
}
