import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { SetPageComponent } from './set-page.component';
import { NO_RECENT, item, playlist, slotsReady, suggestion, suggestions, words } from './set.testing';

/**
 * After an insert or a removal other rows stand where the DJ clicked: the second tap of a double-tap, or the second click of a double-click,
 * must not remove, insert, select or play anything there, however fast the answer was. On every width.
 */
describe('SetPageComponent, a second tap after a change', () => {
  let fixture: ComponentFixture<SetPageComponent>;
  let http: HttpTestingController;

  beforeEach(async () => {
    TestBed.configureTestingModule({ providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting(), NO_RECENT] });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(SetPageComponent);
    fixture.componentRef.setInput('playlistId', 'p-1');
    await fixture.whenStable();
    http.expectOne('/api/labels').flush([]);
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Ochre'), item(1, 'Warm'), item(2, 'Copper')]));
    await settle();
  });

  afterEach(() => {
    http.verify();
  });

  const root = (): HTMLElement => fixture.nativeElement as HTMLElement;
  const remove = (title: string): HTMLButtonElement => root().querySelector<HTMLButtonElement>(`button[aria-label="Remove ${title}"]`)!;
  const order = (): string => Array.from(root().querySelectorAll('app-source-playlist .title'), words).join(' ');
  const row = (at: number): HTMLButtonElement => root().querySelectorAll<HTMLButtonElement>('app-source-playlist button.row')[at];

  async function settle(ms = 0): Promise<void> {
    await new Promise((resolve) => setTimeout(resolve, ms));
    await fixture.whenStable();
  }

  /** A tap or a click of the mouse; `detail` 0 is the keyboard. True when the press on it may take the focus. */
  async function tap(on: HTMLElement, detail = 1): Promise<boolean> {
    const takesFocus = detail === 0 || on.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, cancelable: true, detail }));
    on.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, detail }));
    await settle();
    return takesFocus;
  }

  async function answerRemoval(...left: string[]): Promise<void> {
    http.expectOne('/api/commands/remove-track').flush(null);
    await settle();
    http.expectOne('/api/playlists/p-1').flush(playlist(left.map((title, at) => item(at, title))));
    await settle();
  }

  it('on × removes one track, also when the answer took a while; a moment later × removes the next', async () => {
    await tap(remove('Ochre'));
    await settle(400);
    await answerRemoval('Warm', 'Copper');
    expect(order()).toBe('Warm Copper');

    await settle(300);
    expect(await tap(remove('Warm'))).toBe(false);
    expect(await tap(row(0))).toBe(false);
    http.expectNone(() => true);

    await settle(350);
    expect(await tap(remove('Warm'))).toBe(true);
    await answerRemoval('Copper');
  });

  it('the keyboard does not wait', async () => {
    await tap(remove('Ochre'), 0);
    await answerRemoval('Warm', 'Copper');

    await tap(remove('Warm'), 0);
    await answerRemoval('Copper');
  });

  it('on an insert slot inserts one track and removes none', async () => {
    await tap(row(1));
    http.expectOne('/api/playlists/p-1/items/1/suggestions').flush(suggestions([suggestion('Basalt', '8A', 110, 2025)]));
    await settle();
    await tap(root().querySelector<HTMLElement>('app-suggestions button.choose')!);
    await slotsReady(root());

    await tap(root().querySelectorAll<HTMLElement>('.slot')[1]);
    http.expectOne('/api/commands/insert-track').flush(null);
    await settle();
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Ochre'), item(1, 'Warm'), item(2, 'Basalt'), item(3, 'Copper')]));
    await settle();
    http.expectOne('/api/playlists/p-1/items/2/suggestions').flush(suggestions([]));
    await settle();

    expect(await tap(remove('Basalt'))).toBe(false);
    http.expectNone('/api/commands/remove-track');
  });

  it('nothing waits when the playlist opens, or after a refresh', async () => {
    root().querySelector<HTMLButtonElement>('[aria-label="Refresh source playlist"]')!.click();
    http.expectOne('/api/commands/refresh-source-playlist').flush(null);
    await settle();
    http.expectOne('/api/playlists/p-1').flush({ ...playlist([item(0, 'Warm'), item(1, 'Copper')]), snapshotId: 's-2' });
    await settle();

    await tap(remove('Warm'));
    await answerRemoval('Copper');
  });
});
