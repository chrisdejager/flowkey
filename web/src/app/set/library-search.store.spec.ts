import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, TestRequest, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { FoundTracks } from '../api/types';
import { LibrarySearchStore, SEARCH_PAUSE_MS } from './library-search.store';
import { found } from './set.testing';

describe('LibrarySearchStore', () => {
  let store: LibrarySearchStore;
  let http: HttpTestingController;

  beforeEach(() => {
    vi.useFakeTimers();
    TestBed.configureTestingModule({ providers: [LibrarySearchStore, provideHttpClient(), provideHttpClientTesting()] });
    store = TestBed.inject(LibrarySearchStore);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => {
    http.verify();
    vi.useRealTimers();
  });

  const settle = (): Promise<unknown> => vi.advanceTimersByTimeAsync(0);
  const pause = (ms = SEARCH_PAUSE_MS): Promise<unknown> => vi.advanceTimersByTimeAsync(ms);
  const url = (query: string): string => `/api/playlists/p-1/library-tracks?q=${query}`;
  const ask = (query: string): TestRequest => http.expectOne(url(query));
  const answer = (title: string): FoundTracks => ({ tracks: [found(title)], total: 1 });

  /** The first search is in: the DJ's newest finds. */
  async function started(): Promise<void> {
    store.search('p-1', '');
    ask('').flush(answer('Newest'));
    await settle();
  }

  it('has nothing before the first search', () => {
    expect(store.found()).toBeNull();
    expect(store.error()).toBeNull();
  });

  it('shows their newest finds at once', async () => {
    store.search('p-1', '');
    ask('').flush(answer('Newest'));
    await settle();

    expect(store.found()).toEqual(answer('Newest'));
    expect(store.error()).toBeNull();
  });

  it('waits for their last key, and asks once; what is shown stays until the answer', async () => {
    await started();

    store.search('p-1', 'n');
    await pause(SEARCH_PAUSE_MS - 1);
    store.search('p-1', 'no');
    await pause(SEARCH_PAUSE_MS - 1);
    http.expectNone(() => true);
    await pause(1);

    const request = ask('no');
    expect(store.found()).toEqual(answer('Newest'));
    request.flush(answer('Nomad'));
    await settle();
    expect(store.found()).toEqual(answer('Nomad'));
  });

  it('the same query again asks at once: the playlist changed, or the DJ tries again', async () => {
    await started();

    store.search('p-1', '');

    ask('').flush(answer('Newer'));
    await settle();
    expect(store.found()).toEqual(answer('Newer'));
  });

  it('the playlist changing while the DJ types asks for the new query at once, and only once', async () => {
    await started();

    store.search('p-1', 'no');
    store.search('p-1', 'no');

    ask('no').flush(answer('Nomad'));
    await pause();
    expect(store.found()).toEqual(answer('Nomad'));
  });

  it('an old answer never replaces a newer one, nor what the DJ typed after it', async () => {
    await started();
    store.search('p-1', 'old');
    await pause();
    const old = ask('old');

    store.search('p-1', 'new');
    old.flush(answer('Old'));
    await settle();
    expect(store.found()).toEqual(answer('Newest'));

    await pause();
    ask('new').flush(answer('New'));
    await settle();
    expect(store.found()).toEqual(answer('New'));
  });

  it('a failure keeps the request id and shows no tracks; the next answer takes it away', async () => {
    await started();

    store.search('p-1', '');
    ask('').flush({ error: 'internal', requestId: 'r-9' }, { status: 500, statusText: 'Internal Server Error' });
    await settle();
    expect(store.error()).toEqual({ requestId: 'r-9' });
    expect(store.found()).toBeNull();

    store.search('p-1', '');
    ask('').flush(answer('Newest'));
    await settle();
    expect(store.error()).toBeNull();
    expect(store.found()).toEqual(answer('Newest'));
  });

  it('an old failure says nothing about a newer search', async () => {
    await started();
    store.search('p-1', 'old');
    await pause();
    const old = ask('old');

    store.search('p-1', 'new');
    old.flush(null, { status: 500, statusText: 'Internal Server Error' });
    await settle();

    expect(store.error()).toBeNull();
    expect(store.found()).toEqual(answer('Newest'));
    await pause();
    ask('new').flush(answer('New'));
  });

  it('asks nothing any more once the tab is closed', async () => {
    await started();
    store.search('p-1', 'no');
    expect(vi.getTimerCount()).toBe(1);

    TestBed.resetTestingModule();

    expect(vi.getTimerCount()).toBe(0);
  });
});
