import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, TestRequest, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { PlaylistSummary } from '../api/types';
import { RecentPlaylists } from './recent-playlists';

const KEY = 'flowkey.recent-playlists';

describe('RecentPlaylists', () => {
  let http: HttpTestingController;

  beforeEach(() => {
    localStorage.clear();
    TestBed.configureTestingModule({ providers: [provideHttpClient(), provideHttpClientTesting()] });
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => {
    vi.restoreAllMocks();
    http.verify();
  });

  const settle = (): Promise<unknown> => new Promise((resolve) => setTimeout(resolve));
  const ask = (...ids: readonly string[]): TestRequest => http.expectOne(`/api/playlists?ids=${ids.join(',')}`);
  const playlist = (id: string, trackCount = 1): PlaylistSummary => ({ id, name: `Set ${id}`, trackCount, editable: true });
  const page = (...items: readonly PlaylistSummary[]) => ({ items, total: items.length });

  it('starts empty, and knows so without asking, also when they are read again', () => {
    const recent = TestBed.inject(RecentPlaylists);
    void recent.load();

    expect(recent.ids()).toEqual([]);
    expect(recent.playlists()).toEqual([]);
    expect(recent.known()).toBe(true);
  });

  it('starts with what this browser kept, and knows the playlists once they are read', async () => {
    localStorage.setItem(KEY, '["b", "a"]');
    const recent = TestBed.inject(RecentPlaylists);
    expect(recent.ids()).toEqual(['b', 'a']);
    expect(recent.known()).toBe(false);

    ask('b', 'a').flush(page(playlist('b'), playlist('a')));
    await settle();

    expect(recent.playlists().map((one) => one.id)).toEqual(['b', 'a']);
    expect(recent.known()).toBe(true);
  });

  it('puts the playlist the DJ opens first, keeps it, and reads all of them again, so the track counts are right', async () => {
    localStorage.setItem(KEY, '["b", "a"]');
    const recent = TestBed.inject(RecentPlaylists);
    ask('b', 'a').flush(page(playlist('b'), playlist('a')));
    await settle();

    recent.remember('a');

    expect(recent.ids()).toEqual(['a', 'b']);
    expect(JSON.parse(localStorage.getItem(KEY)!)).toEqual(['a', 'b']);
    ask('a', 'b').flush(page(playlist('a', 7), playlist('b')));
    await settle();
    expect(recent.playlists()).toEqual([playlist('a', 7), playlist('b')]);
  });

  it('remembers ten, once each, most recent first', () => {
    const recent = TestBed.inject(RecentPlaylists);
    for (const id of ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j', 'k', 'f']) {
      recent.remember(id);
    }

    expect(recent.ids()).toEqual(['f', 'k', 'j', 'i', 'h', 'g', 'e', 'd', 'c', 'b']);
    expect(JSON.parse(localStorage.getItem(KEY)!)).toEqual(recent.ids());
    expect(http.match(() => true)).toHaveLength(12);
  });

  it('keeps what the DJ opened in another tab meanwhile', () => {
    const recent = TestBed.inject(RecentPlaylists);
    localStorage.setItem(KEY, '["other-tab"]');

    recent.remember('a');

    expect(recent.ids()).toEqual(['a', 'other-tab']);
    ask('a', 'other-tab');
  });

  it.each(['{not json', '{"a":1}'])('treats stored rubbish as nothing: %s', (rubbish) => {
    localStorage.setItem(KEY, rubbish);

    expect(TestBed.inject(RecentPlaylists).ids()).toEqual([]);
  });

  it('leaves out what is no id', () => {
    localStorage.setItem(KEY, '["a", 3, "b"]');

    expect(TestBed.inject(RecentPlaylists).ids()).toEqual(['a', 'b']);
    ask('a', 'b');
  });

  it('works without storage: it remembers until the page goes', () => {
    const blocked = (): never => {
      throw new Error('blocked');
    };
    vi.spyOn(Storage.prototype, 'getItem').mockImplementation(blocked);
    vi.spyOn(Storage.prototype, 'setItem').mockImplementation(blocked);
    const recent = TestBed.inject(RecentPlaylists);

    recent.remember('a');
    recent.remember('b');

    expect(recent.ids()).toEqual(['b', 'a']);
    ask('a');
    ask('b', 'a');
  });

  it('only the answer to the latest question counts', async () => {
    const recent = TestBed.inject(RecentPlaylists);
    recent.remember('a');
    recent.remember('b');
    const older = ask('a');

    ask('b', 'a').flush(page(playlist('b'), playlist('a', 2)));
    await settle();
    older.flush(page(playlist('a')));
    await settle();

    expect(recent.playlists()).toEqual([playlist('b'), playlist('a', 2)]);
  });

  it('keeps what it shows when they cannot be read, and knows there is nothing more to wait for', async () => {
    localStorage.setItem(KEY, '["a"]');
    const recent = TestBed.inject(RecentPlaylists);
    ask('a').flush({ error: 'boom' }, { status: 500, statusText: 'Server Error' });
    await settle();
    expect(recent.known()).toBe(true);
    expect(recent.playlists()).toEqual([]);

    void recent.load();
    ask('a').flush(page(playlist('a')));
    await settle();
    void recent.load();
    ask('a').flush({ error: 'boom' }, { status: 500, statusText: 'Server Error' });
    await settle();

    expect(recent.playlists()).toEqual([playlist('a')]);
  });
});
