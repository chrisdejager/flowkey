import { ErrorHandler } from '@angular/core';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, TestRequest, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { Router, provideRouter } from '@angular/router';
import { LibraryReadStatus, Me, PlaylistPage, PlaylistSummary } from '../api/types';
import { IndexStore } from '../index/index.store';
import { SessionStore } from '../session/session.store';
import { REFILL_MS } from '../playlists/playlist-pages';
import { RecentPlaylists } from '../playlists/recent-playlists';
import { PlaylistNavComponent } from './playlist-nav.component';
import { IDLE } from '../index/index.testing';

describe('PlaylistNavComponent', () => {
  let fixture: ComponentFixture<PlaylistNavComponent>;
  let http: HttpTestingController;

  let errors: unknown[];

  beforeEach(() => {
    localStorage.clear();
    errors = [];
    TestBed.configureTestingModule({ providers: [{ provide: ErrorHandler, useValue: { handleError: (error: unknown) => errors.push(error) } }, provideRouter([{ path: 'set/:id', children: [] }]), provideHttpClient(), provideHttpClientTesting()] });
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => {
    http.verify();
    vi.useRealTimers();
  });

  async function open(): Promise<void> {
    fixture = TestBed.createComponent(PlaylistNavComponent);
    await fixture.whenStable();
  }

  /** The text around the lists, as the DJ reads it. */
  const text = (): string =>
    Array.from((fixture.nativeElement as HTMLElement).querySelectorAll('p'), (element) =>
      element.textContent.replace(/\s+/g, ' ').trim(),
    ).join(' | ');
  const items = (list = 'Playlists'): string[] =>
    Array.from((fixture.nativeElement as HTMLElement).querySelectorAll(`ul[aria-label="${list}"] li`), (li) =>
      Array.from(li.querySelectorAll('a > span'), (part) => part.textContent.replace(/\s+/g, ' ').trim()).join(' '),
    );
  const more = (): HTMLButtonElement | null =>
    Array.from((fixture.nativeElement as HTMLElement).querySelectorAll<HTMLButtonElement>('button')).find((button) => button.textContent.trim() === 'More') ?? null;
  const tryAgain = (): HTMLButtonElement | null => (fixture.nativeElement as HTMLElement).querySelector<HTMLButtonElement>('[role=alert] + button');
  const moreLine = (): string | undefined => (fixture.nativeElement as HTMLElement).querySelector('.more span')?.textContent.trim();

  /** The answer resolves the component's promise a microtask after the flush; then the view is rendered. */
  async function settle(): Promise<void> {
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();
  }

  const ask = (query = '', offset = 0): TestRequest => http.expectOne(`/api/playlists?q=${encodeURIComponent(query)}&offset=${offset}&limit=20`);
  async function answer(body: PlaylistPage, query = '', offset = 0): Promise<void> {
    ask(query, offset).flush(body);
    await settle();
  }

  const keep = (...ids: readonly string[]): void => {
    localStorage.setItem('flowkey.recent-playlists', JSON.stringify(ids));
  };
  const field = (): HTMLInputElement => (fixture.nativeElement as HTMLElement).querySelector<HTMLInputElement>('input[role=searchbox]')!;
  async function type(query: string): Promise<void> {
    field().value = query;
    field().dispatchEvent(new Event('input'));
    await fixture.whenStable();
  }
  const key = async (name: string): Promise<void> => {
    field().dispatchEvent(new KeyboardEvent('keydown', { key: name }));
    await fixture.whenStable();
  };
  const library: readonly PlaylistSummary[] = [
    { id: 'p-1', name: 'Afterglow favourites', trackCount: 4, editable: false },
    { id: 'p-2', name: 'Flowing 2023', trackCount: 1, editable: true },
    { id: 'p-3', name: 'Flowing 2026', trackCount: 0, editable: true },
    { id: 'p-4', name: 'Stilte 2026', trackCount: 9, editable: true },
  ];
  const all = (playlists: readonly PlaylistSummary[] = library): PlaylistPage => ({ items: playlists, total: playlists.length });
  const sets = (from: number, to: number): PlaylistSummary[] =>
    Array.from({ length: to - from + 1 }, (_, i) => ({ id: `s-${from + i}`, name: `Set ${from + i}`, trackCount: 1, editable: true }));

  it('says it is loading until the first page arrives', async () => {
    await open();

    expect(text()).toBe('Loading your playlists…');
    ask();
  });

  it('shows the first page with each playlist’s track count, marking the read-only ones, and no More when that is all', async () => {
    await open();
    await answer(all(library.slice(0, 3)));

    expect(items()).toEqual(['Afterglow favourites read-only 4 tracks', 'Flowing 2023 1 track', 'Flowing 2026 0 tracks']);
    expect(text()).toBe('');
    expect(more()).toBeNull();
    const links = Array.from((fixture.nativeElement as HTMLElement).querySelectorAll('li a'), (a) => a.getAttribute('href'));
    expect(links).toEqual(['/set/p-1', '/set/p-2', '/set/p-3']);
  });

  it('shows the first 20, and More adds the next 20', async () => {
    await open();
    await answer({ items: sets(1, 20), total: 1503 });

    expect(items()).toHaveLength(20);
    expect(moreLine()).toBe('20 of 1,503');

    more()!.click();
    await fixture.whenStable();
    expect(more()?.disabled).toBe(true);
    await answer({ items: sets(21, 40), total: 1503 }, '', 20);

    expect(items()).toHaveLength(40);
    expect(items()[20]).toBe('Set 21 1 track');
    expect(more()?.disabled).toBe(false);
    expect(moreLine()).toBe('40 of 1,503');
  });

  it('is a landmark of its own with a labelled search field, which does not take the focus from the screen', async () => {
    await open();
    await answer(all());

    expect((fixture.nativeElement as HTMLElement).querySelector('nav')?.getAttribute('aria-label')).toBe('Playlists');
    expect(document.activeElement).toBe(document.body);
    expect(field().getAttribute('aria-label')).toBe('Search playlists');
    expect(field().placeholder).toBe('Search playlists');
  });

  it('shows the recently opened playlists first, most recent first, then all of them', async () => {
    keep('019ab0c0-1111-7000-8000-000000000002', '019ab0c0-1111-7000-8000-000000000004');
    await open();
    http
      .expectOne('/api/playlists?ids=019ab0c0-1111-7000-8000-000000000002,019ab0c0-1111-7000-8000-000000000004')
      .flush({ items: [library[1], library[3]], total: 2 });
    await answer(all());

    expect(items('Recent')).toEqual(['Flowing 2023 1 track', 'Stilte 2026 9 tracks']);
    expect(items()).toHaveLength(4);
    expect(text()).toBe('Recent | All playlists');

    await type('stilte');
    expect(items('Recent')).toEqual([]);
    ask('stilte');
  });

  it('shows all of them as ever when the recent ones cannot be loaded', async () => {
    keep('019ab0c0-1111-7000-8000-000000000004');
    await open();
    http.expectOne((request) => request.params.has('ids')).flush({ error: 'boom', requestId: 'r-1' }, { status: 500, statusText: 'Server Error' });
    await answer(all());

    expect(text()).toBe('');
    expect(items()).toHaveLength(4);
    expect(errors).toEqual([]);
  });

  it('shows the four the DJ opened last under Recent, and all of them under All playlists', async () => {
    keep('s-1', 's-2', 's-3', 's-4', 's-5');
    await open();
    http.expectOne('/api/playlists?ids=s-1,s-2,s-3,s-4,s-5').flush({ items: sets(1, 5), total: 5 });
    await answer(all(sets(1, 5)));

    expect(items('Recent')).toEqual(['Set 1 1 track', 'Set 2 1 track', 'Set 3 1 track', 'Set 4 1 track']);
    expect(items()).toHaveLength(5);
  });

  it('after a failed load still has Recent and the search field, and Try again loads their playlists', async () => {
    keep('p-2');
    await open();
    http.expectOne('/api/playlists?ids=p-2').flush({ items: [library[1]], total: 1 });
    ask().flush({ error: 'boom', requestId: 'r-1' }, { status: 502, statusText: 'Bad Gateway' });
    await settle();
    expect(items('Recent')).toEqual(['Flowing 2023 1 track']);
    expect(field()).not.toBeNull();
    expect(text()).toBe('Could not load your playlists. Request id: r-1 | Recent');

    tryAgain()!.click();
    await fixture.whenStable();
    expect(tryAgain()).toBeNull();
    expect(text()).toBe('Recent | All playlists | Loading your playlists…');
    await answer(all());

    expect(items()).toHaveLength(4);
    expect(text()).toBe('Recent | All playlists');
  });

  it('after a failed load the DJ can search', async () => {
    await open();
    ask().flush({ error: 'boom' }, { status: 502, statusText: 'Bad Gateway' });
    await settle();

    await type('stilte');
    await answer(all([library[3]]), 'stilte');

    expect(items()).toEqual(['Stilte 2026 9 tracks']);
    expect(text()).toBe('');
  });

  it('searches on the server while the DJ types, trimmed, and More goes on with the hits', async () => {
    await open();
    await answer(all());

    await type('  2026 ');
    await answer({ items: sets(1, 20), total: 26 }, '2026');
    expect(items()).toHaveLength(20);
    expect(text()).toBe('');

    more()!.click();
    await answer({ items: sets(21, 26), total: 26 }, '2026', 20);
    expect(items()).toHaveLength(26);
    expect(more()).toBeNull();
  });

  it('treats a query of spaces as none', async () => {
    await open();
    await answer(all());

    await type('   ');

    expect(items()).toHaveLength(4);
    expect(text()).toBe('');
  });

  it('says when no playlist matches', async () => {
    await open();
    await answer(all());

    await type(' zzz  ');
    expect(text()).toBe('');
    await answer({ items: [], total: 0 }, 'zzz');

    expect(items()).toEqual([]);
    expect(text()).toBe('No playlists match “zzz”.');
  });

  it('Enter opens the first hit of the query', async () => {
    await open();
    await answer(all());
    const navigate = vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);

    await type('flowing');
    await key('Enter');
    expect(navigate).not.toHaveBeenCalled();
    await answer(all(library.slice(1, 3)), 'flowing');
    await key('Enter');

    expect(navigate).toHaveBeenCalledExactlyOnceWith(['/set', 'p-2']);
  });

  it('Enter opens nothing without a query or without a hit', async () => {
    await open();
    await answer(all());
    const navigate = vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);

    await key('Enter');
    await type('   ');
    await key('Enter');
    await type('zzz');
    await answer({ items: [], total: 0 }, 'zzz');
    await key('Enter');

    expect(navigate).not.toHaveBeenCalled();
    expect(errors).toEqual([]);
  });

  it('Escape clears the query and brings the first page back', async () => {
    await open();
    await answer(all());
    await type('flowing');
    await answer(all(library.slice(1, 3)), 'flowing');

    await key('Escape');
    await answer(all());

    expect(field().value).toBe('');
    expect(items()).toHaveLength(4);
  });

  it('marks the open playlist once, for their eyes and for a screen reader: under Recent when it shows there, else in the other list', async () => {
    keep('p-2', 'p-4');
    await open();
    http.expectOne('/api/playlists?ids=p-2,p-4').flush({ items: [library[1], library[3]], total: 2 });
    await answer(all());
    const current = (): (string | null)[] =>
      Array.from((fixture.nativeElement as HTMLElement).querySelectorAll('a[aria-current], a.on'), (link) => `${link.closest('ul')!.getAttribute('aria-label')} ${link.getAttribute('href')} ${link.getAttribute('aria-current')} ${link.classList.contains('on')}`);
    expect(current()).toEqual([]);

    await TestBed.inject(Router).navigateByUrl('/set/p-2?select=fake:x');
    await settle();
    expect(current()).toEqual(['Recent /set/p-2 page true']);

    // While the DJ searches, Recent does not show.
    await type('flowing');
    await answer(all(library.slice(1, 3)), 'flowing');
    expect(current()).toEqual(['Playlists /set/p-2 page true']);
    await key('Escape');
    await answer(all());
    expect(current()).toEqual(['Recent /set/p-2 page true']);

    await TestBed.inject(Router).navigateByUrl('/set/p-3');
    await settle();
    expect(current()).toEqual(['Playlists /set/p-3 page true']);
  });

  it('puts a playlist the DJ opens under Recent at once', async () => {
    await open();
    await answer(all());
    expect(items('Recent')).toEqual([]);

    TestBed.inject(RecentPlaylists).remember('p-4');
    http.expectOne('/api/playlists?ids=p-4').flush({ items: [library[3]], total: 1 });
    await settle();

    expect(items('Recent')).toEqual(['Stilte 2026 9 tracks']);
  });

  async function logIn(me: Me): Promise<void> {
    const loading = TestBed.inject(SessionStore).load();
    http.expectOne('/api/me').flush(me);
    await loading;
  }

  it('says how to load the sample when the test data holds no playlists', async () => {
    await logIn({ name: 'Test DJ', testData: true, demo: false });
    await open();
    await answer({ items: [], total: 0 });

    expect(items()).toEqual([]);
    expect(field()).toBeNull();
    expect(text()).toBe('No playlists yet. Run make fixtures to load the sample.');
  });

  it('says their playlists show once their library is read when the DJ has none', async () => {
    await logIn({ name: 'Ilse', testData: false, demo: false });
    await open();
    await answer({ items: [], total: 0 });

    expect(field()).toBeNull();
    expect(text()).toBe('Your playlists show here once your library is read.');
  });

  it('shows the request id of a failed load from the error body', async () => {
    await open();
    ask().flush({ error: 'internal_error', requestId: 'abc-123' }, { status: 500, statusText: 'Server Error' });
    await settle();

    const alert = (fixture.nativeElement as HTMLElement).querySelector('[role=alert]');
    expect(alert?.textContent.replace(/\s+/g, ' ').trim()).toBe('Could not load your playlists. Request id: abc-123');
    expect(text()).toBe('Could not load your playlists. Request id: abc-123');
  });

  it('falls back to the request id header when the body has none', async () => {
    await open();
    ask().flush('Bad Gateway', { status: 502, statusText: 'Bad Gateway', headers: { 'X-Request-Id': 'nginx-1' } });
    await settle();

    expect(text()).toBe('Could not load your playlists. Request id: nginx-1');
  });

  it('says only that it failed when there is no request id at all', async () => {
    await open();
    ask().flush({ requestId: 42 }, { status: 502, statusText: 'Bad Gateway' });
    await settle();

    expect(text()).toBe('Could not load your playlists.');
  });

  it('keeps the list when More fails, with the failure above it', async () => {
    await open();
    await answer({ items: sets(1, 20), total: 30 });

    more()!.click();
    ask('', 20).flush({ error: 'boom', requestId: 'r-5' }, { status: 500, statusText: 'Server Error' });
    await settle();

    expect(text()).toBe('Could not load your playlists. Request id: r-5');
    expect(items()).toHaveLength(20);
  });

  describe('while their library is read', () => {
    const reading = (playlistsDone: number): LibraryReadStatus => ({
      state: 'running', playlistsDone, playlistsTotal: 47, playlistsListed: 47, likedSongs: false, finishedAt: null, error: null, resumesAt: null, waitReason: null,
    });

    /** Renders under fake timers, where whenStable waits for timers that never run. */
    async function render(): Promise<void> {
      await vi.advanceTimersByTimeAsync(0);
      fixture.detectChanges();
      await vi.advanceTimersByTimeAsync(0);
    }
    async function typeNow(query: string): Promise<void> {
      field().value = query;
      field().dispatchEvent(new Event('input'));
      await render();
    }

    /** App follows the DJ's first read (IndexStore.load): the list sees how far it is. */
    async function followTheRead(playlistsDone: number): Promise<void> {
      void TestBed.inject(IndexStore).load();
      http.expectOne('/api/index').flush({ tracks: 0, withKeyAndBpm: 0, lookup: IDLE });
      await vi.advanceTimersByTimeAsync(0);
      http.expectOne('/api/sync').flush(reading(playlistsDone));
      await render();
    }
    async function readOn(playlistsDone: number): Promise<void> {
      await vi.advanceTimersByTimeAsync(2000);
      http.expectOne('/api/sync').flush(reading(playlistsDone));
      await render();
    }
    async function flushPage(page: PlaylistPage, query = '', offset = 0): Promise<void> {
      ask(query, offset).flush(page);
      await render();
    }

    it('says their playlists show as they are read, then shows the read ones and fills, at most every 10 s', async () => {
      vi.useFakeTimers();
      fixture = TestBed.createComponent(PlaylistNavComponent);
      await render();
      await flushPage({ items: [], total: 0 });
      await followTheRead(0);
      expect(text()).toBe('Your playlists show here as they are read.');

      await readOn(2);
      await vi.advanceTimersByTimeAsync(REFILL_MS - 2000 - 1);
      http.expectNone((request) => request.url === '/api/playlists');
      await vi.advanceTimersByTimeAsync(1);
      await flushPage(all(library.slice(0, 2)));
      expect(items()).toEqual(['Afterglow favourites read-only 4 tracks', 'Flowing 2023 1 track']);
      expect(text()).toBe('The list fills as your library is read.');

      await readOn(4);
      await vi.advanceTimersByTimeAsync(REFILL_MS);
      await flushPage(all(library.slice(0, 3)));
      expect(items()).toHaveLength(3);
      TestBed.inject(RecentPlaylists).remember('p-1');
      http.expectOne('/api/playlists?ids=p-1').flush({ error: 'boom' }, { status: 500, statusText: 'Server Error' });

      // The read ends: what it found shows, under Recent too.
      await vi.advanceTimersByTimeAsync(2000);
      http.expectOne('/api/sync').flush({ ...reading(47), state: 'done', likedSongs: true, finishedAt: '2026-12-19T12:00:00Z' });
      await render();
      http.expectOne('/api/index').flush({ tracks: 5, withKeyAndBpm: 0, lookup: IDLE });
      await render();
      http.expectOne('/api/playlists?ids=p-1').flush({ items: [library[0]], total: 1 });
      await vi.advanceTimersByTimeAsync(REFILL_MS);
      await flushPage(all());
      expect(items()).toHaveLength(4);
      expect(items('Recent')).toEqual(['Afterglow favourites read-only 4 tracks']);
      expect(text()).toBe('Recent | All playlists');
    });

    it('does not fill while the DJ searches or once the DJ loaded more', async () => {
      vi.useFakeTimers();
      fixture = TestBed.createComponent(PlaylistNavComponent);
      await render();
      await flushPage({ items: sets(1, 20), total: 22 });
      await followTheRead(22);

      await typeNow('set 2');
      await flushPage({ items: sets(2, 2), total: 1 }, 'set 2');
      await readOn(23);
      await vi.advanceTimersByTimeAsync(REFILL_MS);
      http.expectNone((request) => request.url === '/api/playlists');

      await typeNow('');
      await flushPage({ items: sets(1, 20), total: 23 });
      more()!.click();
      await render();
      await flushPage({ items: sets(21, 23), total: 23 }, '', 20);
      await readOn(24);
      await vi.advanceTimersByTimeAsync(REFILL_MS);
      http.expectNone((request) => request.url === '/api/playlists');
      expect(items()).toHaveLength(23);
      http.expectOne('/api/sync');
    });
  });
});
