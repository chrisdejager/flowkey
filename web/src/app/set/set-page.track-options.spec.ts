import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { SetPageComponent } from './set-page.component';
import { NO_RECENT, item, playlist, suggestion, suggestions } from './set.testing';

/**
 * The more-options menu (⋯) of a track row on the set page, with the BPM correction in it, and the marker of a
 * corrected BPM, in every list.
 */
describe('SetPageComponent, track options', () => {
  let fixture: ComponentFixture<SetPageComponent>;
  let http: HttpTestingController;

  const ochre = item(0, 'Ochre Morning', '4A', 91.88);
  const lantern = item(1, 'Lantern Steps', null, null);
  const copper = item(5, 'Copper Wire', '8A', 56.06);
  const doubledCopper = item(5, 'Copper Wire', '8A', 112.12, [], 2);

  beforeEach(async () => {
    TestBed.configureTestingModule({ providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting(), NO_RECENT] });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(SetPageComponent);
    fixture.componentRef.setInput('playlistId', 'p-1');
    await fixture.whenStable();
    http.expectOne('/api/labels').flush([]);
  });

  afterEach(() => {
    http.verify();
  });

  const root = (): HTMLElement => fixture.nativeElement as HTMLElement;
  const words = (element: Element | null | undefined): string => (element?.textContent ?? '').replace(/\s+/g, ' ').trim();
  const sourceRows = (): HTMLLIElement[] => Array.from(root().querySelectorAll<HTMLLIElement>('app-source-playlist li.item'));
  const more = (row: Element | undefined): HTMLButtonElement | null => row?.querySelector<HTMLButtonElement>('app-track-options button[aria-haspopup=menu]') ?? null;
  const menu = (): HTMLElement | null => root().querySelector<HTMLElement>('[role=menu]');
  const items = (): HTMLButtonElement[] => Array.from(root().querySelectorAll<HTMLButtonElement>('[role=menu] [role=menuitem]'));
  const item$ = (label: string): HTMLButtonElement | undefined => items().find((button) => words(button) === label);
  const marker = (row: Element | undefined): string | null => row?.querySelector('app-bpm .marker')?.getAttribute('aria-label') ?? null;

  async function settle(): Promise<void> {
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();
  }

  async function open(editable = true): Promise<void> {
    http.expectOne({ method: 'GET', url: '/api/playlists/p-1' }).flush(playlist([ochre, lantern, copper], editable));
    await settle();
  }

  async function openMenu(row: Element | undefined): Promise<void> {
    more(row)?.click();
    await fixture.whenStable();
  }

  async function choose(row: Element | undefined, label: string): Promise<void> {
    await openMenu(row);
    item$(label)?.click();
    await fixture.whenStable();
  }

  async function selectCopper(): Promise<void> {
    sourceRows()[2]?.querySelector<HTMLButtonElement>('button.row')?.click();
    await fixture.whenStable();
    http
      .expectOne('/api/playlists/p-1/items/5/suggestions')
      .flush(suggestions([suggestion('Iron Lattice', '9A', 58.51, 2025), suggestion('Basalt Choir', '8A', 112.02, 2025, 2024, [], 0.5)]));
    await settle();
  }

  /** Answers the correction with 204 and checks what was sent. */
  async function corrected(recordingId: string, factor: number): Promise<void> {
    const sent = http.expectOne({ method: 'POST', url: '/api/commands/correct-bpm' });
    expect(sent.request.body).toEqual({ recordingId, factor });
    sent.flush(null, { status: 204, statusText: 'No Content' });
    await settle();
  }

  /** Presses a key in the open menu; true when the menu took it (its default prevented). */
  function key(name: string): boolean {
    const event = new KeyboardEvent('keydown', { key: name, bubbles: true, cancelable: true });
    menu()?.dispatchEvent(event);
    return event.defaultPrevented;
  }

  it('gives every source row with a BPM a closed ⋯ menu at its end, and a row without a BPM none', async () => {
    await open();

    expect(sourceRows().map((row) => more(row) !== null)).toEqual([true, false, true]);
    const button = more(sourceRows()[0]);
    expect(button?.getAttribute('aria-label')).toBe('More options for Ochre Morning');
    expect(button?.title).toBe('More options');
    expect(button?.getAttribute('aria-expanded')).toBe('false');
    expect(sourceRows()[0]?.lastElementChild?.tagName).toBe('APP-TRACK-OPTIONS'); // after the remove button
    expect(menu()).toBeNull();
  });

  it('keeps ⋯ out of sight until the row is hovered, so the list stays clean', async () => {
    await open();

    const hosts = Array.from(root().querySelectorAll('app-track-options'));
    expect(hosts.length).toBeGreaterThan(0);
    expect(hosts.map((host) => getComputedStyle(host).visibility)).toEqual(hosts.map(() => 'hidden'));
  });

  it('opens a menu with the BPM items, the first one focused, and keeps ⋯ in sight while it is open', async () => {
    await open();

    await openMenu(sourceRows()[2]);

    expect(menu()?.getAttribute('aria-label')).toBe('Options for Copper Wire');
    expect(items().map(words)).toEqual(['BPM ×2', 'BPM ½']);
    expect(document.activeElement).toBe(items()[0]);
    expect(more(sourceRows()[2])?.getAttribute('aria-expanded')).toBe('true');
    expect(getComputedStyle(menu()!.closest('app-track-options')!).visibility).toBe('visible');
  });

  it('closes on a second click on ⋯, the focus on ⋯', async () => {
    await open();
    await openMenu(sourceRows()[2]);

    await openMenu(sourceRows()[2]);

    expect(menu()).toBeNull();
    expect(more(sourceRows()[2])?.getAttribute('aria-expanded')).toBe('false');
    expect(document.activeElement).toBe(more(sourceRows()[2]));
  });

  it('closes on Escape and gives the focus back to ⋯', async () => {
    await open();
    await openMenu(sourceRows()[2]);

    expect(key('Escape')).toBe(true);
    await fixture.whenStable();

    expect(menu()).toBeNull();
    expect(document.activeElement).toBe(more(sourceRows()[2]));
  });

  it('closes on a click outside it, and on Tab, scrolling or resizing, without taking the focus', async () => {
    await open();
    for (const leave of [
      () => root().querySelector('h1')?.click(),
      () => key('Tab'),
      () => document.dispatchEvent(new Event('scroll')),
      () => window.dispatchEvent(new Event('resize')),
    ]) {
      await openMenu(sourceRows()[2]);
      expect(menu()).not.toBeNull();
      leave();
      await fixture.whenStable();
      expect(menu()).toBeNull();
      expect(document.activeElement).not.toBe(more(sourceRows()[2]));
    }
  });

  it('stays open on a click inside it, and a scroll after it closed changes nothing', async () => {
    await open();
    await openMenu(sourceRows()[2]);

    menu()?.click();
    await fixture.whenStable();
    expect(menu()).not.toBeNull();

    key('Escape');
    await fixture.whenStable();
    document.dispatchEvent(new Event('scroll'));
    await fixture.whenStable();
    expect(document.activeElement).toBe(more(sourceRows()[2]));
  });

  it('leaves no scroll listener behind once closed', async () => {
    await open();
    const listen = vi.spyOn(window, 'addEventListener');
    await openMenu(sourceRows()[2]);
    const scroll = listen.mock.calls.find(([type]) => type === 'scroll');
    listen.mockRestore();
    const signal = (scroll?.[2] as AddEventListenerOptions | undefined)?.signal;
    expect(signal?.aborted).toBe(false);

    key('Escape');

    expect(signal?.aborted).toBe(true);
  });

  it('opening one menu closes the other', async () => {
    await open();
    await openMenu(sourceRows()[0]);

    await openMenu(sourceRows()[2]);

    expect(root().querySelectorAll('[role=menu]').length).toBe(1);
    expect(menu()?.getAttribute('aria-label')).toBe('Options for Copper Wire');
  });

  it('moves to the other item with either arrow key, and takes no other key', async () => {
    await open();
    await openMenu(sourceRows()[2]);

    expect(key('ArrowDown')).toBe(true);
    expect(document.activeElement).toBe(items()[1]);
    expect(key('ArrowDown')).toBe(true);
    expect(document.activeElement).toBe(items()[0]);
    expect(key('ArrowUp')).toBe(true);
    expect(document.activeElement).toBe(items()[1]);
    expect(key('a')).toBe(false);
    expect(document.activeElement).toBe(items()[1]);
    expect(menu()).not.toBeNull();
  });

  it('keeps the focus on the one item of a corrected track', async () => {
    http.expectOne({ method: 'GET', url: '/api/playlists/p-1' }).flush(playlist([ochre, lantern, doubledCopper]));
    await settle();
    await openMenu(sourceRows()[2]);

    expect(key('ArrowUp')).toBe(true);
    expect(document.activeElement).toBe(items()[0]);
  });

  it('opens below ⋯ with room under it, else above it, its right edge in line with ⋯', async () => {
    await open();
    const button = more(sourceRows()[2])!;
    const at = (top: number): void => {
      button.getBoundingClientRect = () => ({ top, bottom: top + 36, left: 900, right: 936, width: 36, height: 36, x: 900, y: top, toJSON: () => null });
    };

    at(100);
    await openMenu(sourceRows()[2]);
    expect([menu()?.style.top, menu()?.style.bottom, menu()?.style.right]).toEqual(['140px', '', `${window.innerWidth - 936}px`]);
    await openMenu(sourceRows()[2]);

    at(window.innerHeight - 176); // exactly the room it needs
    await openMenu(sourceRows()[2]);
    expect(menu()?.style.top).toBe(`${window.innerHeight - 136}px`);
    await openMenu(sourceRows()[2]);

    at(window.innerHeight - 175);
    await openMenu(sourceRows()[2]);
    expect([menu()?.style.top, menu()?.style.bottom]).toEqual(['', '179px']);
  });

  it('offers the menu in a read-only playlist too: a correction is hers, not the playlist’s', async () => {
    await open(false);

    expect(sourceRows().map((row) => more(row) !== null)).toEqual([true, false, true]);
  });

  it('doubles a BPM from the menu: the menu closes, the row shows the corrected BPM with its marker, and the menu offers the way back', async () => {
    await open();
    expect(marker(sourceRows()[2])).toBeNull();

    await choose(sourceRows()[2], 'BPM ×2');
    expect(menu()).toBeNull();
    expect(document.activeElement).toBe(more(sourceRows()[2]));
    await corrected('rec-Copper Wire', 2);
    http.expectOne({ method: 'GET', url: '/api/playlists/p-1' }).flush(playlist([ochre, lantern, doubledCopper]));
    await settle();

    expect(words(sourceRows()[2]?.querySelector('.bpm'))).toBe('112');
    expect(marker(sourceRows()[2])).toBe('corrected ×2 from 56');
    await openMenu(sourceRows()[2]);
    expect(items().map(words)).toEqual(['Reset BPM (56)']);
  });

  it('halves a BPM and takes a correction away again', async () => {
    http.expectOne({ method: 'GET', url: '/api/playlists/p-1' }).flush(playlist([ochre, lantern, doubledCopper]));
    await settle();

    await choose(sourceRows()[0], 'BPM ½');
    await corrected('rec-Ochre Morning', 0.5);
    http.expectOne('/api/playlists/p-1').flush(playlist([ochre, lantern, doubledCopper]));
    await settle();

    await choose(sourceRows()[2], 'Reset BPM (56)');
    await corrected('rec-Copper Wire', 1);
    http.expectOne('/api/playlists/p-1').flush(playlist([ochre, lantern, copper]));
    await settle();

    expect(marker(sourceRows()[2])).toBeNull();
    await openMenu(sourceRows()[2]);
    expect(items().map(words)).toEqual(['BPM ×2', 'BPM ½']);
  });

  it('greys the items out while a correction is on its way', async () => {
    await open();

    await choose(sourceRows()[2], 'BPM ×2');
    await openMenu(sourceRows()[0]);

    expect(items().map((button) => button.disabled)).toEqual([true, true]);
    await corrected('rec-Copper Wire', 2);
    http.expectOne('/api/playlists/p-1').flush(playlist([ochre, lantern, doubledCopper]));
    await settle();
    expect(items().map((button) => button.disabled)).toEqual([false, false]);
  });

  it('says so with the request id when the correction fails', async () => {
    await open();

    await choose(sourceRows()[2], 'BPM ×2');
    http.expectOne('/api/commands/correct-bpm').flush({ error: 'internal_error', requestId: 'req-7' }, { status: 500, statusText: 'Server Error' });
    await settle();

    expect(words(root().querySelector('.correction[role=alert]'))).toBe('Could not correct the BPM. Request id: req-7');
    expect(marker(sourceRows()[2])).toBeNull();
  });

  it('marks a corrected BPM among the suggestions and offers the menu there, and the matches follow a correction', async () => {
    await open();
    await selectCopper();
    const matches = (): HTMLTableRowElement[] => Array.from(root().querySelectorAll<HTMLTableRowElement>('app-suggestions tbody tr'));

    expect(matches().map(marker)).toEqual([null, 'corrected ½ from 224']);
    expect(Array.from(root().querySelectorAll('app-suggestions th'), words)).toEqual(['Play', 'Track', 'Key', 'BPM', 'Found', 'Released', 'More options']);
    await openMenu(matches()[1]);
    expect(items().map(words)).toEqual(['Reset BPM (224)']);
    await openMenu(matches()[1]);

    await choose(matches()[0], 'BPM ×2');
    await corrected('rec-Iron Lattice', 2);
    http.expectOne('/api/playlists/p-1').flush(playlist([ochre, lantern, copper]));
    http
      .expectOne('/api/playlists/p-1/items/5/suggestions')
      .flush(suggestions([suggestion('Iron Lattice', '9A', 117.02, 2025, 2024, [], 2)]));
    await settle();

    expect(matches().map(marker)).toEqual(['corrected ×2 from 59']);
  });

  it('marks the corrected BPM of the selected track in its card, without a menu there', async () => {
    http.expectOne({ method: 'GET', url: '/api/playlists/p-1' }).flush(playlist([ochre, lantern, doubledCopper]));
    await settle();
    await selectCopper();

    expect(marker(root().querySelector('app-selected-track') ?? undefined)).toBe('corrected ×2 from 56');
    expect(root().querySelector('app-selected-track app-track-options')).toBeNull();
  });

  it('offers the menu in an opened playlist of mode Playlists, and reads it again after a correction', async () => {
    await open();
    await selectCopper();
    Array.from(root().querySelectorAll<HTMLButtonElement>('nav.modes button')).find((tab) => words(tab) === 'Playlists')?.click();
    await fixture.whenStable();
    http.expectOne('/api/playlists/p-1/items/5/playlists').flush([{ id: 'p-3', name: 'Flowing 2026', position: 0, trackCount: 2 }]);
    await settle();
    root().querySelector<HTMLButtonElement>('app-playlists-mode .plrow')?.click();
    await fixture.whenStable();
    http.expectOne('/api/playlists/p-3').flush({ ...playlist([item(0, 'Copper Wire', '8A', 56.06), item(1, 'Tide Pool', '8A', 57)]), id: 'p-3' });
    await settle();
    const rows = (): HTMLTableRowElement[] => Array.from(root().querySelectorAll<HTMLTableRowElement>('app-playlists-mode tbody tr'));

    expect(rows().map((row) => more(row) !== null)).toEqual([true, true]);
    expect(Array.from(root().querySelectorAll('app-playlists-mode th'), words)).toEqual(['Play', '#', 'Track', 'Key', 'BPM', 'Found', 'Labels', 'More options']);

    await choose(rows()[1], 'BPM ×2');
    await corrected('rec-Tide Pool', 2);
    http.expectOne('/api/playlists/p-1').flush(playlist([ochre, lantern, copper]));
    http.expectOne('/api/playlists/p-3').flush({ ...playlist([item(0, 'Copper Wire', '8A', 56.06), item(1, 'Tide Pool', '8A', 114, [], 2)]), id: 'p-3' });
    await settle();

    expect(rows().map(marker)).toEqual([null, 'corrected ×2 from 57']);
  });
});
