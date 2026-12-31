import { CdkDrag, CdkDropList } from '@angular/cdk/drag-drop';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ErrorHandler } from '@angular/core';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { By } from '@angular/platform-browser';
import { provideRouter } from '@angular/router';
import { PlaylistDetail } from '../api/types';
import { SetPageComponent } from './set-page.component';
import { NO_RECENT, item, playlist, suggestion, suggestions, words } from './set.testing';

/**
 * Moving a track with its handle (US13). jsdom has no layout, so a drag is only what the CDK reports of it (its events);
 * real drags are in web/e2e/new-playlist.spec.ts.
 */
describe('SetPageComponent, moving a track', () => {
  let fixture: ComponentFixture<SetPageComponent>;
  let http: HttpTestingController;
  const scrolled = vi.fn();

  beforeEach(async () => {
    Element.prototype.scrollIntoView = scrolled; // not in jsdom
    TestBed.configureTestingModule({ providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting(), NO_RECENT] });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(SetPageComponent);
    fixture.componentRef.setInput('playlistId', 'p-1');
    await fixture.whenStable();
    http.expectOne('/api/labels').flush([]);
  });

  afterEach(() => {
    http.verify();
    scrolled.mockReset();
  });

  const root = (): HTMLElement => fixture.nativeElement as HTMLElement;
  const order = (): string => Array.from(root().querySelectorAll('app-source-playlist .title'), words).join(' ');
  const numbers = (): string => Array.from(root().querySelectorAll('app-source-playlist .number'), words).join(' ');
  const handles = (): HTMLButtonElement[] => Array.from(root().querySelectorAll<HTMLButtonElement>('app-source-playlist button.handle'));
  const handle = (title: string): HTMLButtonElement => handles().find((button) => button.getAttribute('aria-label') === `Move ${title}`)!;
  const said = (): string => words(root().querySelector('app-source-playlist section > [role=status]'));
  const alert = (): string => words(root().querySelector('app-source-playlist [role=alert]'));

  async function settle(): Promise<void> {
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();
  }

  const set = (titles: string, snapshotId = 's1'): PlaylistDetail => ({
    ...playlist(titles.split(' ').map((title, position) => item(position, title))),
    snapshotId,
  });

  async function open(detail = set('Ochre Warm Copper Iron')): Promise<void> {
    http.expectOne({ method: 'GET', url: '/api/playlists/p-1' }).flush(detail);
    await settle();
  }

  async function press(key: string, on: Element | null = document.activeElement): Promise<KeyboardEvent> {
    const event = new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true });
    on?.dispatchEvent(event);
    await settle();
    return event;
  }

  /** What the CDK reports when the DJ drops a row. */
  async function drop(previousIndex: number, currentIndex: number, type = 'mouseup'): Promise<void> {
    fixture.debugElement.queryAll(By.directive(CdkDrag))[previousIndex]?.triggerEventHandler('cdkDragStarted', {});
    fixture.debugElement.query(By.directive(CdkDropList)).triggerEventHandler('cdkDropListDropped', { previousIndex, currentIndex, event: new Event(type) });
    await settle();
  }

  async function answer(after: string): Promise<void> {
    http.expectOne('/api/commands/move-track').flush(null, { status: 204, statusText: 'No Content' });
    await settle();
    http.expectOne('/api/playlists/p-1').flush(set(after, 's2'));
    await settle();
  }

  it('every row of a playlist the DJ may change starts with a handle that says how it works', async () => {
    await open();

    expect(handles().map((button) => button.getAttribute('aria-label'))).toEqual(['Move Ochre', 'Move Warm', 'Move Copper', 'Move Iron']);
    expect(root().querySelector(`#${handles()[0]?.getAttribute('aria-describedby')}`)?.textContent).toBe('Drag, or press arrow up or down and then Enter.');
  });

  it.each([
    { name: 'a read-only playlist', detail: playlist([item(0, 'Ochre')], false) },
    { name: 'one with a local file', detail: playlist([item(0, 'Ochre')], false, true, [{ sourcePosition: 1, kind: 'local_file', name: 'Intro', by: null } as const]) },
  ])('$name has no handles, and nothing in it can be dragged', async ({ detail }) => {
    await open(detail);

    expect(handles()).toEqual([]);
    expect(fixture.debugElement.queryAll(By.directive(CdkDrag)).map((row) => row.injector.get(CdkDrag).disabled)).toEqual([true]);
  });

  it('while the DJ drags at an edge the list scrolls, until the DJ leaves the edge or lets go', async () => {
    await open();
    const list = root().querySelector('ol')!;
    vi.spyOn(list, 'getBoundingClientRect').mockReturnValue(new DOMRect(0, 100, 300, 400));
    const row = fixture.debugElement.query(By.directive(CdkDrag));
    const dragTo = async (y: number): Promise<number> => {
      const before = list.scrollTop;
      row.triggerEventHandler('cdkDragMoved', { pointerPosition: { x: 20, y } });
      await new Promise((resolve) => setTimeout(resolve, 100));
      return list.scrollTop - before;
    };

    expect(await dragTo(300)).toBe(0);
    expect(await dragTo(490)).toBeGreaterThan(20);
    expect(await dragTo(300)).toBe(0);
    expect(await dragTo(110)).toBeLessThan(0);
    row.triggerEventHandler('cdkDragReleased', {});
    const stopped = list.scrollTop;
    await new Promise((resolve) => setTimeout(resolve, 100));
    expect(list.scrollTop).toBe(stopped);
  });

  it('a dropped track is at its new place at once, with its focus; the handles wait until Spotify has it', async () => {
    await open();
    handle('Iron').focus();
    const row = handle('Iron').closest('li');

    await drop(3, 1);

    expect(order()).toBe('Ochre Iron Warm Copper');
    expect(numbers()).toBe('1 2 3 4');
    expect(handles().map((button) => button.getAttribute('aria-disabled'))).toEqual(['true', 'true', 'true', 'true']);
    expect(handle('Iron').closest('li')).toBe(row); // the row went there, no other row was filled with its track
    expect(document.activeElement).toBe(handle('Iron'));
    await press('ArrowDown');
    expect(order()).toBe('Ochre Iron Warm Copper');
    await answer('Ochre Iron Warm Copper');

    expect(handles().map((button) => button.getAttribute('aria-disabled'))).toEqual([null, null, null, null]);
    expect(document.activeElement).toBe(handle('Iron'));
    expect(said()).toBe('Iron moved to place 2.');
  });

  it('dropped where it came from, or after a cancelled touch, nothing is sent and nothing said', async () => {
    await open();

    await drop(3, 3);
    await drop(3, 0, 'touchcancel');

    expect(order()).toBe('Ochre Warm Copper Iron');
    expect(said()).toBe('');
  });

  it.each([
    { name: 'the window got another width (the DJ turned the screen)', during: () => (window.innerWidth = 844) },
    { name: 'the playlist went out of sight', during: () => root().querySelector<HTMLElement>('section.left')!.style.setProperty('visibility', 'hidden') },
  ])('dropped after $name, it goes back: the place under their finger is another one now', async ({ during }) => {
    await open();
    fixture.debugElement.queryAll(By.directive(CdkDrag))[3].triggerEventHandler('cdkDragStarted', {});
    const width = window.innerWidth;
    during();

    fixture.debugElement.query(By.directive(CdkDropList)).triggerEventHandler('cdkDropListDropped', { previousIndex: 3, currentIndex: 0, event: new Event('touchend') });
    await settle();
    window.innerWidth = width;

    expect(order()).toBe('Ochre Warm Copper Iron');
    expect(said()).toBe('');
    root().querySelector<HTMLButtonElement>('[aria-label="Refresh source playlist"]')!.click(); // no drag holds it back any more
    http.expectOne('/api/commands/refresh-source-playlist').flush(null);
    await settle();
    http.expectOne('/api/playlists/p-1').flush(set('Ochre Warm Copper Iron'));
    await settle();
  });

  it('a refused move shows the order of Spotify and the message; the focus stays on the handle', async () => {
    await open();
    handle('Iron').focus();

    await drop(3, 0);
    http.expectOne('/api/commands/move-track').flush({ error: 'playlist_changed', requestId: 'r-1' }, { status: 409, statusText: 'Conflict' });
    await settle();
    http.expectOne('/api/playlists/p-1').flush(set('Ochre Copper Iron', 's2'));
    await settle();

    expect(order()).toBe('Ochre Copper Iron');
    expect(alert()).toBe('The playlist changed in Spotify. It now shows what Spotify has; try again. Request id: r-1');
    expect(said()).toBe('');
    expect(document.activeElement).toBe(handle('Iron'));
  });

  it('a refused move is not said to be made, also when the DJ selects a track before its message is there', async () => {
    await open();
    root().querySelectorAll<HTMLButtonElement>('button.row')[0]?.click();
    await fixture.whenStable();
    http.expectOne('/api/playlists/p-1/items/0/suggestions').flush(suggestions([]));
    await settle();

    await drop(3, 0);
    http.expectOne('/api/commands/move-track').flush({ error: 'playlist_changed', requestId: 'r-1' }, { status: 409, statusText: 'Conflict' });
    await settle();
    http.expectOne('/api/playlists/p-1').flush(set('Copper Ochre Warm Iron', 's2'));
    await settle();
    const stale = http.expectOne('/api/playlists/p-1/items/1/suggestions'); // the selected track is there now
    root().querySelectorAll<HTMLButtonElement>('button.row')[2]?.click();
    await settle();
    http.expectOne('/api/playlists/p-1/items/2/suggestions').flush(suggestions([]));
    stale.flush(suggestions([]));
    await settle();

    expect(alert()).toBe('');
    expect(said()).toBe('');
  });

  it.each([
    { name: 'a preview', off: () => press('ArrowUp') },
    { name: 'a move', off: () => drop(3, 0) },
  ])('the DJ can leave the playlist during $name', async ({ off }) => {
    const failed = vi.spyOn(TestBed.inject(ErrorHandler), 'handleError');
    await open();
    handle('Iron').focus();
    await off();
    const command = http.match('/api/commands/move-track')[0];

    handle('Iron').blur();
    fixture.destroy();
    command?.flush(null, { status: 204, statusText: 'No Content' });
    await new Promise((resolve) => setTimeout(resolve));
    http.match('/api/playlists/p-1').forEach((read) => read.flush(set('Iron Ochre Warm Copper', 's2')));
    await new Promise((resolve) => setTimeout(resolve, 10));

    expect(failed).not.toHaveBeenCalled(); // and Vitest fails the run on an error nothing catches (NG0911 came so)
  });

  it('leaves the focus where the DJ put it meanwhile', async () => {
    await open();
    await drop(3, 0);
    const elsewhere = root().querySelector<HTMLButtonElement>('button[aria-label="Refresh source playlist"]')!;
    elsewhere.focus();

    await answer('Iron Ochre Warm Copper');

    expect(document.activeElement).toBe(elsewhere);
  });

  it('the arrow keys show it elsewhere without sending anything; Enter moves it', async () => {
    await open();
    handle('Iron').focus();

    const up = await press('ArrowUp');
    expect(up.defaultPrevented).toBe(true); // the list does not scroll
    expect(order()).toBe('Ochre Warm Iron Copper');
    expect(said()).toBe('Iron: place 3 of 4. Enter moves it there, Escape puts it back.');
    await press('ArrowUp');
    await press('ArrowUp');
    await press('ArrowUp'); // there is no place above the first
    expect(order()).toBe('Iron Ochre Warm Copper');
    expect(document.activeElement).toBe(handle('Iron'));
    expect(scrolled).toHaveBeenLastCalledWith({ block: 'nearest' });
    await press('ArrowDown');
    expect(order()).toBe('Ochre Iron Warm Copper');

    await press('Enter');
    expect(http.expectOne('/api/commands/move-track').request.body).toEqual({ playlistId: 'p-1', snapshotId: 's1', from: 3, to: 1, source: 'fake', reference: 'ref-Iron' });
  });

  it('two keys before the screen follows are two places', async () => {
    await open();
    handle('Iron').focus();

    void press('ArrowUp');
    void press('ArrowUp');
    await settle();

    expect(order()).toBe('Ochre Iron Warm Copper');
  });

  it('there is no place below the last, and Enter or Escape on a track that is at its place does nothing', async () => {
    await open();
    handle('Iron').focus();

    await press('ArrowDown');
    const enter = await press('Enter');
    const escape = await press('Escape');

    expect([enter.defaultPrevented, escape.defaultPrevented]).toEqual([false, false]);
    expect(order()).toBe('Ochre Warm Copper Iron');
    expect(said()).toBe('');
  });

  it('Escape puts it back, with the focus still on it', async () => {
    await open();
    handle('Iron').focus();
    await press('ArrowUp');
    await press('ArrowUp');

    await press('Escape');

    expect(order()).toBe('Ochre Warm Copper Iron');
    expect(said()).toBe('Iron is back at place 4.');
    expect(document.activeElement).toBe(handle('Iron'));
  });

  it.each(['Iron', 'Copper'])('leaving the handle for a button in the row of %s puts it back, and the focus stays where the DJ went', async (title) => {
    await open();
    handle('Iron').focus();
    await press('ArrowUp');

    const play = root().querySelector<HTMLButtonElement>(`button[aria-label="Play ${title}"]`)!;
    play.focus();
    await settle();

    expect(order()).toBe('Ochre Warm Copper Iron');
    expect(said()).toBe('Iron is back at place 4.');
    expect(document.activeElement).toBe(play); // also when the page takes its row out and puts it back
  });

  it('a finger on another handle puts it back; on its own it is dragged on from there', async () => {
    await open();
    handle('Iron').focus();
    await press('ArrowUp');
    handle('Iron').dispatchEvent(new Event('pointerdown'));
    await settle();
    expect(order()).toBe('Ochre Warm Iron Copper');
    handle('Ochre').dispatchEvent(new Event('pointerdown'));
    await settle();
    expect(order()).toBe('Ochre Warm Copper Iron');

    await press('ArrowUp', handle('Iron'));
    await drop(2, 0);
    expect(http.expectOne('/api/commands/move-track').request.body).toMatchObject({ from: 3, to: 0, reference: 'ref-Iron' });
    expect(order()).toBe('Iron Ochre Warm Copper');
  });

  it('the insert slots go along with the selected track, in its own row: a place counts tracks only', async () => {
    await open();
    root().querySelectorAll<HTMLButtonElement>('button.row')[1]?.click();
    await fixture.whenStable();
    http.expectOne('/api/playlists/p-1/items/1/suggestions').flush(suggestions([suggestion('Basalt', '8A', 110.55, 2025)]));
    await settle();
    root().querySelector<HTMLButtonElement>('app-suggestions button.choose')?.click();
    await settle();
    const rows = (): string[] => Array.from(root().querySelectorAll('app-source-playlist .track-list > li'), (row) => Array.from(row.querySelectorAll('.slot, .title'), words).join(' | '));
    expect(rows()).toEqual(['Ochre', '+ Insert here: Basalt | Warm | + Insert here: Basalt', 'Copper', 'Iron']);

    await drop(1, 3);

    expect(rows()).toEqual(['Ochre', 'Copper', 'Iron', '+ Insert here: Basalt | Warm | + Insert here: Basalt']);
    expect(words(root().querySelector('app-selected-track'))).toContain('Warm #4');
    expect(Array.from(root().querySelectorAll<HTMLButtonElement>('.slot'), (slot) => slot.disabled)).toEqual([true, true]);
    await answer('Ochre Copper Iron Warm');
    expect(root().querySelectorAll('app-suggestions li')).toHaveLength(1);
  });

  it('in Search nothing is searched again after a move', async () => {
    await open();
    Array.from(root().querySelectorAll<HTMLButtonElement>('.modes button')).at(-1)?.click();
    await fixture.whenStable();
    http.expectOne((request) => request.url === '/api/playlists/p-1/library-tracks').flush({ tracks: [], total: 0 });
    await settle();

    await drop(3, 0);
    await answer('Iron Ochre Warm Copper');

    http.expectNone((request) => request.url === '/api/playlists/p-1/library-tracks');
  });
});
