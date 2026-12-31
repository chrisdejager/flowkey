import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, TestRequest, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { PlaylistPage, PlaylistSummary } from '../api/types';
import { PlaylistPages, REFILL_MS, ReadMark } from './playlist-pages';

const playlist = (n: number): PlaylistSummary => ({ id: `p-${n}`, name: `Set ${n}`, trackCount: n, editable: true });
const page = (from: number, to: number, total: number): PlaylistPage => ({
  items: Array.from({ length: to - from + 1 }, (_, i) => playlist(from + i)),
  total,
});

describe('PlaylistPages', () => {
  let pages: PlaylistPages;
  let http: HttpTestingController;

  beforeEach(() => {
    vi.useFakeTimers();
    TestBed.configureTestingModule({ providers: [PlaylistPages, provideHttpClient(), provideHttpClientTesting()] });
    pages = TestBed.inject(PlaylistPages);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => {
    http.verify();
    vi.useRealTimers();
  });

  const settle = (): Promise<unknown> => vi.advanceTimersByTimeAsync(0);
  const ask = (query: string, offset: number): TestRequest =>
    http.expectOne(`/api/playlists?q=${encodeURIComponent(query)}&offset=${offset}&limit=20`);
  const names = (): string[] => pages.items().map((item) => item.name);

  it('has nothing before the first page', () => {
    expect(pages.items()).toEqual([]);
    expect(pages.total()).toBe(0);
    expect(pages.query()).toBeNull();
    expect(pages.hasMore()).toBe(false);
    expect(pages.loadingMore()).toBe(false);
    expect(pages.failure()).toBeNull();
  });

  it('shows the first 20 of all their playlists, and More adds the next 20', async () => {
    pages.show('');
    ask('', 0).flush(page(1, 20, 45));
    await settle();

    expect(pages.query()).toBe('');
    expect(pages.items()).toHaveLength(20);
    expect(pages.total()).toBe(45);
    expect(pages.hasMore()).toBe(true);

    void pages.more();
    expect(pages.loadingMore()).toBe(true);
    ask('', 20).flush(page(21, 40, 45));
    await settle();
    expect(pages.loadingMore()).toBe(false);
    expect(pages.items()).toHaveLength(40);
    expect(names().slice(19, 21)).toEqual(['Set 20', 'Set 21']);

    void pages.more();
    ask('', 40).flush(page(41, 45, 45));
    await settle();
    expect(pages.items()).toHaveLength(45);
    expect(pages.hasMore()).toBe(false);

    void pages.more();
    http.expectNone((request) => request.url === '/api/playlists');
  });

  it('searches on the server, trimmed, and More goes on with the hits', async () => {
    pages.show('  stilte ');
    ask('stilte', 0).flush(page(1, 20, 21));
    await settle();

    expect(pages.query()).toBe('stilte');
    void pages.more();
    ask('stilte', 20).flush(page(21, 21, 21));
    await settle();
    expect(pages.items()).toHaveLength(21);
  });

  it('asks again only for another query', async () => {
    pages.show('stilte');
    ask('stilte', 0).flush(page(1, 2, 2));
    await settle();

    pages.show('stilte ');
    http.expectNone((request) => request.url === '/api/playlists');

    pages.show('');
    ask('', 0).flush(page(1, 3, 3));
    await settle();
    expect(pages.query()).toBe('');
    expect(pages.total()).toBe(3);
  });

  it('keeps the shown page until the next answer, and only the answer to the latest query counts', async () => {
    pages.show('');
    ask('', 0).flush(page(1, 20, 45));
    await settle();

    pages.show('s');
    pages.show('st');
    const older = ask('s', 0);
    const latest = ask('st', 0);
    expect(names()).toHaveLength(20);
    expect(pages.query()).toBe('');

    latest.flush(page(7, 8, 2));
    await settle();
    older.flush(page(1, 20, 30));
    await settle();

    expect(pages.query()).toBe('st');
    expect(names()).toEqual(['Set 7', 'Set 8']);
    expect(pages.total()).toBe(2);
  });

  it('drops the answer to More when the DJ searched meanwhile', async () => {
    pages.show('');
    ask('', 0).flush(page(1, 20, 45));
    await settle();

    void pages.more();
    pages.show('flow');
    expect(pages.loadingMore()).toBe(false);
    const more = ask('', 20);
    ask('flow', 0).flush(page(3, 3, 1));
    await settle();
    more.flush(page(21, 40, 45));
    await settle();

    expect(names()).toEqual(['Set 3']);
    expect(pages.loadingMore()).toBe(false);
  });

  it('asks for More once at a time, and not while a search is on its way', async () => {
    pages.show('');
    ask('', 0).flush(page(1, 20, 45));
    await settle();

    void pages.more();
    void pages.more();
    ask('', 20).flush(page(21, 40, 45));
    await settle();

    pages.show('flow');
    void pages.more();
    ask('flow', 0).flush(page(1, 20, 25));
    await settle();
    expect(pages.items()).toHaveLength(20);
  });

  it('leaves out a playlist More brings again, when the read added one in front meanwhile', async () => {
    pages.show('');
    ask('', 0).flush(page(1, 20, 45));
    await settle();

    void pages.more();
    ask('', 20).flush(page(20, 39, 46));
    await settle();

    expect(pages.items()).toHaveLength(39);
    expect(names().filter((name) => name === 'Set 20')).toHaveLength(1);
    expect(pages.total()).toBe(46);
  });

  it('keeps what it shows when a page cannot be loaded, with the request id, until the next answer', async () => {
    pages.show('');
    ask('', 0).flush(page(1, 20, 45));
    await settle();

    void pages.more();
    ask('', 20).flush({ error: 'boom', requestId: 'r-9' }, { status: 500, statusText: 'Server Error' });
    await settle();
    expect(pages.failure()).toEqual({ requestId: 'r-9' });
    expect(pages.items()).toHaveLength(20);
    expect(pages.loadingMore()).toBe(false);

    void pages.more();
    ask('', 20).flush(page(21, 40, 45));
    await settle();
    expect(pages.failure()).toBeNull();
  });

  it('knows nothing loaded when the first page fails, and drops the failure of an older query', async () => {
    pages.show('a');
    pages.show('ab');
    const older = ask('a', 0);
    ask('ab', 0).flush({ error: 'boom', requestId: 'r-1' }, { status: 500, statusText: 'Server Error' });
    await settle();
    older.flush({ error: 'boom', requestId: 'r-0' }, { status: 500, statusText: 'Server Error' });
    await settle();

    expect(pages.query()).toBeNull();
    expect(pages.failure()).toEqual({ requestId: 'r-1' });
  });

  describe('retry', () => {
    const fail = (request: TestRequest): void => request.flush({ error: 'boom', requestId: 'r-1' }, { status: 502, statusText: 'Bad Gateway' });

    it('asks again for a first page that failed, without the failure meanwhile', async () => {
      pages.show('flow');
      fail(ask('flow', 0));
      await settle();
      expect(pages.failure()).toEqual({ requestId: 'r-1' });

      void pages.retry();
      expect(pages.failure()).toBeNull();
      ask('flow', 0).flush(page(1, 2, 2));
      await settle();

      expect(pages.query()).toBe('flow');
      expect(names()).toEqual(['Set 1', 'Set 2']);
    });

    it('asks again for every page the DJ had loaded when showing them again after a read failed', async () => {
      pages.show('');
      ask('', 0).flush(page(1, 20, 45));
      await settle();
      void pages.more();
      ask('', 20).flush(page(21, 40, 45));
      await settle();
      pages.show('', { ended: 1, done: 0 });
      await vi.advanceTimersByTimeAsync(REFILL_MS);
      fail(ask('', 0));
      ask('', 20).flush(page(21, 40, 45));
      await settle();
      expect(names()).toHaveLength(40);

      void pages.retry();
      ask('', 0).flush({ items: [playlist(99), ...page(1, 19, 46).items], total: 46 });
      ask('', 20).flush(page(20, 39, 46));
      await settle();

      expect(names()).toHaveLength(40);
      expect(names()[0]).toBe('Set 99');
      expect(pages.failure()).toBeNull();
    });

    it('asks one page of a query that failed, however many the DJ had loaded of the one before', async () => {
      pages.show('flow');
      ask('flow', 0).flush(page(1, 20, 45));
      await settle();
      void pages.more();
      ask('flow', 20).flush(page(21, 40, 45));
      await settle();
      pages.show('');
      fail(ask('', 0));
      await settle();

      void pages.retry();
      ask('', 0).flush(page(1, 20, 45));
      await settle();

      expect(pages.query()).toBe('');
      expect(names()).toHaveLength(20);
    });
  });

  describe('while the read goes on (mark)', () => {
    const done = (playlists: number): ReadMark => ({ ended: 0, done: playlists });
    const ended: ReadMark = { ended: 1, done: 0 };

    async function firstPage(mark: ReadMark): Promise<void> {
      pages.show('', mark);
      ask('', 0).flush(page(1, 3, 3));
      await settle();
    }

    it('shows the first page again when the read moved, at most every 10 s', async () => {
      await firstPage(done(1));

      pages.show('', done(2));
      await vi.advanceTimersByTimeAsync(REFILL_MS - 1);
      http.expectNone((request) => request.url === '/api/playlists');
      pages.show('', done(3));
      pages.show('', done(4));
      await vi.advanceTimersByTimeAsync(1);
      ask('', 0).flush(page(1, 5, 5));
      await settle();
      expect(pages.total()).toBe(5);

      await vi.advanceTimersByTimeAsync(REFILL_MS * 2);
      http.expectNone((request) => request.url === '/api/playlists');
    });

    it('shows it again at once when the last load is 10 s ago', async () => {
      await firstPage(done(1));
      await vi.advanceTimersByTimeAsync(REFILL_MS);

      pages.show('', done(2));
      await settle();

      ask('', 0).flush(page(1, 4, 4));
    });

    it('does not when the read has not moved since the last load', async () => {
      await firstPage(done(1));

      pages.show('', done(1));
      await vi.advanceTimersByTimeAsync(REFILL_MS);

      http.expectNone((request) => request.url === '/api/playlists');
    });

    it('does not while the DJ searches; clearing the search shows the first page as it is now', async () => {
      await firstPage(done(1));
      pages.show('flow', done(1));
      ask('flow', 0).flush(page(2, 2, 1));
      await settle();

      pages.show('flow', done(2));
      await vi.advanceTimersByTimeAsync(REFILL_MS);
      http.expectNone((request) => request.url === '/api/playlists');

      pages.show('', done(2));
      ask('', 0).flush(page(1, 4, 4));
      await settle();
      await vi.advanceTimersByTimeAsync(REFILL_MS);
      http.expectNone((request) => request.url === '/api/playlists');
    });

    it('does not once the DJ loaded more than the first page', async () => {
      pages.show('', done(1));
      ask('', 0).flush(page(1, 20, 25));
      await settle();
      void pages.more();
      ask('', 20).flush(page(21, 25, 25));
      await settle();

      pages.show('', done(2));
      await vi.advanceTimersByTimeAsync(REFILL_MS);

      http.expectNone((request) => request.url === '/api/playlists');
    });

    it('once the read has ended shows every page the DJ loaded again, with what it found', async () => {
      pages.show('', done(1));
      ask('', 0).flush(page(1, 20, 45));
      await settle();
      void pages.more();
      ask('', 20).flush(page(21, 40, 45));
      await settle();

      pages.show('', ended);
      await vi.advanceTimersByTimeAsync(REFILL_MS - 1);
      http.expectNone((request) => request.url === '/api/playlists');
      await vi.advanceTimersByTimeAsync(1);
      const second = ask('', 20);
      ask('', 0).flush({ items: [playlist(99), ...page(1, 19, 46).items], total: 46 });
      second.flush(page(19, 38, 46));
      await settle();

      expect(names()).toEqual(['Set 99', ...page(1, 38, 46).items.map((item) => item.name)]);
      expect(pages.total()).toBe(46);
      void pages.more();
      ask('', 39).flush(page(39, 45, 46));
      await settle();
      expect(pages.hasMore()).toBe(false);
    });

    it('once the read has ended asks again for a first page that failed', async () => {
      pages.show('', done(1));
      ask('', 0).flush({ error: 'boom' }, { status: 500, statusText: 'Server Error' });
      await settle();

      pages.show('', ended);
      await vi.advanceTimersByTimeAsync(REFILL_MS);

      ask('', 0).flush(page(1, 3, 3));
      await settle();
      expect(pages.items()).toHaveLength(3);
    });

    it('does not show the first page of all again once the DJ searched, while it was due', async () => {
      await firstPage(done(1));
      pages.show('', done(2));
      await vi.advanceTimersByTimeAsync(REFILL_MS / 2);

      pages.show('flow', done(2));
      const flow = ask('flow', 0);
      await vi.advanceTimersByTimeAsync(REFILL_MS);
      http.expectNone((request) => request.url === '/api/playlists');
      flow.flush(page(2, 2, 1));
      await settle();

      expect(names()).toEqual(['Set 2']);
    });

    it('does not drop More on its way for a refill that was due', async () => {
      pages.show('', done(1));
      ask('', 0).flush(page(1, 20, 25));
      await settle();
      pages.show('', done(2));
      await vi.advanceTimersByTimeAsync(REFILL_MS / 2);

      void pages.more();
      const more = ask('', 20);
      await vi.advanceTimersByTimeAsync(REFILL_MS);
      http.expectNone((request) => request.url === '/api/playlists');
      more.flush(page(21, 25, 25));
      await settle();

      expect(pages.items()).toHaveLength(25);
    });

    it('waits for More on its way, which then stops the refills', async () => {
      pages.show('', done(1));
      ask('', 0).flush(page(1, 20, 25));
      await settle();
      await vi.advanceTimersByTimeAsync(REFILL_MS);

      void pages.more();
      pages.show('', done(2));
      await vi.advanceTimersByTimeAsync(REFILL_MS);
      ask('', 20).flush(page(21, 25, 25));
      await settle();
      await vi.advanceTimersByTimeAsync(REFILL_MS);

      http.expectNone((request) => request.url === '/api/playlists');
      expect(pages.items()).toHaveLength(25);
    });

    it('shows it again after a first page that was on its way while the read moved', async () => {
      pages.show('', done(1));
      const first = ask('', 0);
      pages.show('', done(2));
      first.flush(page(1, 3, 3));
      await settle();

      await vi.advanceTimersByTimeAsync(REFILL_MS);

      ask('', 0).flush(page(1, 4, 4));
    });

    it('stops when the screen goes', async () => {
      await firstPage(done(1));
      pages.show('', done(2));

      pages.ngOnDestroy();
      await vi.advanceTimersByTimeAsync(REFILL_MS);

      http.expectNone((request) => request.url === '/api/playlists');
    });

    it('drops a page that comes after the screen went', async () => {
      pages.show('', done(1));
      const first = ask('', 0);
      pages.show('', done(2));

      pages.ngOnDestroy();
      first.flush(page(1, 3, 3));
      await vi.advanceTimersByTimeAsync(REFILL_MS);

      http.expectNone((request) => request.url === '/api/playlists');
    });
  });
});
