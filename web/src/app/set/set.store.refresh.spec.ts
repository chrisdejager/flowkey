import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { OtherEntry } from '../api/types';
import { IndexStore } from '../index/index.store';
import { FocusService } from '../player/focus.service';
import { RecentPlaylists } from '../playlists/recent-playlists';
import { SetStore } from './set.store';
import { NO_RECENT, NOTHING_PLAYS, item, playlist, suggestion, suggestions } from './set.testing';
import { IDLE } from '../index/index.testing';

const NO_CONTENT = { status: 204, statusText: 'No Content' };

/** US9: the source playlist follows Spotify on focus and on the list's button, and the sidebar's index refresh reloads what is on screen. */
describe('SetStore, refresh', () => {
  let store: SetStore;
  let http: HttpTestingController;

  beforeEach(async () => {
    TestBed.configureTestingModule({ providers: [SetStore, provideHttpClient(), provideHttpClientTesting(), NO_RECENT] });
    store = TestBed.inject(SetStore);
    http = TestBed.inject(HttpTestingController);
    await opened(['Warm Field', 'Copper Wire', 'Kinetic Bloom']);
  });

  afterEach(() => http.verify());

  async function settled(): Promise<void> {
    await new Promise((resolve) => setTimeout(resolve));
  }

  /** The set with these titles; the snapshot id says which version of it Spotify has. */
  function set(titles: readonly string[], snapshotId: string) {
    return { ...playlist(titles.map((title, position) => item(position, title))), snapshotId };
  }

  async function opened(titles: readonly string[]): Promise<void> {
    const opening = store.open('p-1');
    http.expectOne({ method: 'GET', url: '/api/playlists/p-1' }).flush(set(titles, 's1'));
    await opening;
  }

  async function selected(position: number): Promise<void> {
    const selecting = store.select(position);
    http.expectOne(`/api/playlists/p-1/items/${position}/suggestions`).flush(suggestions([suggestion('Iron Lattice', '9A', 117, 2025)]));
    await selecting;
  }

  /** The refresh request is answered, then the playlist is read; `titles` null: the snapshot has not changed. */
  async function refreshed(titles: readonly string[] | null, snapshotId = 's2'): Promise<void> {
    const refreshing = store.refresh();
    http.expectOne({ method: 'POST', url: '/api/commands/refresh-source-playlist' }).flush(null, NO_CONTENT);
    await settled();
    http.expectOne({ method: 'GET', url: '/api/playlists/p-1' }).flush(titles === null ? set(['Warm Field', 'Copper Wire', 'Kinetic Bloom'], 's1') : set(titles, snapshotId));
    await refreshing;
  }

  it('sends the open playlist to be refreshed', async () => {
    const refreshing = store.refresh();

    expect(store.refreshing()).toBe(true);
    const request = http.expectOne({ method: 'POST', url: '/api/commands/refresh-source-playlist' });
    expect(request.request.body).toEqual({ playlistId: 'p-1' });
    request.flush(null, NO_CONTENT);
    await settled();
    http.expectOne('/api/playlists/p-1').flush(set(['Warm Field', 'Copper Wire', 'Kinetic Bloom'], 's1'));
    await refreshing;

    expect(store.refreshing()).toBe(false);
  });

  it('shows what Spotify has when the snapshot changed, and reads the recent playlists again for its track count', async () => {
    const recentRead = vi.spyOn(TestBed.inject(RecentPlaylists), 'load');
    await refreshed(null);
    expect(recentRead).not.toHaveBeenCalled();

    await refreshed(['Warm Field', 'Kinetic Bloom'], 's2');

    expect(recentRead).toHaveBeenCalledOnce();

    expect(store.playlist()?.snapshotId).toBe('s2');
    expect(store.playlist()?.items.map((i) => i.title)).toEqual(['Warm Field', 'Kinetic Bloom']);
    expect(store.selected()).toBeNull();
    expect(store.refreshError()).toBeNull();
  });

  it('shows what Spotify has when the tracks changed under the same snapshot (Spotify caches it for a minute)', async () => {
    await refreshed(['Kinetic Bloom', 'Warm Field', 'Copper Wire'], 's1');

    expect(store.playlist()?.items.map((i) => i.title)).toEqual(['Kinetic Bloom', 'Warm Field', 'Copper Wire']);
  });

  it('shows what Spotify has when a track was replaced, added or removed under the same snapshot', async () => {
    await refreshed(['Warm Field', 'Copper Wire', 'Iron Lattice'], 's1');
    expect(store.playlist()?.items.map((i) => i.title)).toEqual(['Warm Field', 'Copper Wire', 'Iron Lattice']);

    await refreshed(['Warm Field', 'Copper Wire', 'Iron Lattice', 'Kinetic Bloom'], 's1');
    expect(store.playlist()?.items.map((i) => i.title)).toEqual(['Warm Field', 'Copper Wire', 'Iron Lattice', 'Kinetic Bloom']);

    await refreshed(['Warm Field', 'Copper Wire', 'Iron Lattice'], 's1');
    expect(store.playlist()?.items.map((i) => i.title)).toEqual(['Warm Field', 'Copper Wire', 'Iron Lattice']);
  });

  it('takes over a new snapshot of the same tracks, so the next change is made for it', async () => {
    await refreshed(['Warm Field', 'Copper Wire', 'Kinetic Bloom'], 's2');

    expect(store.playlist()?.snapshotId).toBe('s2');
  });

  it('shows the same tracks from another source as changed', async () => {
    const refreshing = store.refresh();
    http.expectOne({ method: 'POST', url: '/api/commands/refresh-source-playlist' }).flush(null, NO_CONTENT);
    await settled();
    const same = set(['Warm Field', 'Copper Wire', 'Kinetic Bloom'], 's1');
    http.expectOne({ method: 'GET', url: '/api/playlists/p-1' }).flush({ ...same, items: same.items.map((i) => ({ ...i, source: 'spotify' })) });
    await refreshing;

    expect(store.playlist()?.items.map((i) => i.source)).toEqual(['spotify', 'spotify', 'spotify']);
  });

  it('shows a playlist that can no longer be changed, and why', async () => {
    const refreshing = store.refresh();
    http.expectOne({ method: 'POST', url: '/api/commands/refresh-source-playlist' }).flush(null, NO_CONTENT);
    await settled();
    http.expectOne({ method: 'GET', url: '/api/playlists/p-1' }).flush({ ...set(['Warm Field', 'Copper Wire', 'Kinetic Bloom'], 's1'), editable: false });
    await refreshing;
    expect(store.playlist()?.editable).toBe(false);

    const again = store.refresh();
    http.expectOne({ method: 'POST', url: '/api/commands/refresh-source-playlist' }).flush(null, NO_CONTENT);
    await settled();
    http
      .expectOne({ method: 'GET', url: '/api/playlists/p-1' })
      .flush({ ...set(['Warm Field', 'Copper Wire', 'Kinetic Bloom'], 's1'), editable: false, holdsOtherEntries: true });
    await again;
    expect(store.playlist()?.holdsOtherEntries).toBe(true);
  });

  it('shows a followed playlist as closed or open when Spotify changed that, under the same snapshot', async () => {
    for (const itemsKnown of [false, true]) {
      const refreshing = store.refresh();
      http.expectOne({ method: 'POST', url: '/api/commands/refresh-source-playlist' }).flush(null, NO_CONTENT);
      await settled();
      http.expectOne({ method: 'GET', url: '/api/playlists/p-1' }).flush({ ...set([], 's1'), editable: false, itemsKnown });
      await refreshing;
      expect(store.playlist()?.itemsKnown).toBe(itemsKnown);
    }
  });

  it('shows the other entries as they are now, under the same snapshot and tracks', async () => {
    const intro: OtherEntry = { sourcePosition: 0, kind: 'local_file', name: 'Intro', by: null };
    const tracks = set(['Warm Field', 'Copper Wire', 'Kinetic Bloom'], 's1');
    for (const otherEntries of [[intro], [{ ...intro, sourcePosition: 3 }], [{ ...intro, name: 'Opening' }]]) {
      const refreshing = store.refresh();
      http.expectOne({ method: 'POST', url: '/api/commands/refresh-source-playlist' }).flush(null, NO_CONTENT);
      await settled();
      http.expectOne({ method: 'GET', url: '/api/playlists/p-1' }).flush({ ...tracks, editable: false, holdsOtherEntries: true, otherEntries });
      await refreshing;
      expect(store.playlist()?.otherEntries).toEqual(otherEntries);
    }
  });

  it('changes nothing on screen when the snapshot is the same: the selection and its suggestions stay', async () => {
    await selected(1);
    const shown = store.playlist();

    await refreshed(null);

    expect(store.playlist()).toBe(shown);
    expect(store.selected()).toBe(1);
    expect(store.suggestions()?.suggestions.map((s) => s.title)).toEqual(['Iron Lattice']);
  });

  it('keeps the selected track selected at its new position, with new suggestions, and drops the candidate', async () => {
    await selected(2);
    store.setCandidate(suggestion('Iron Lattice', '9A', 117, 2025));

    const refreshing = store.refresh();
    http.expectOne('/api/commands/refresh-source-playlist').flush(null, NO_CONTENT);
    await settled();
    http.expectOne('/api/playlists/p-1').flush(set(['Copper Wire', 'Kinetic Bloom'], 's2'));
    await settled();
    http.expectOne('/api/playlists/p-1/items/1/suggestions').flush(suggestions([suggestion('Track D', '9A', 117, 2025)]));
    await refreshing;

    expect(store.selected()).toBe(1);
    expect(store.selectedItem()?.title).toBe('Kinetic Bloom');
    expect(store.suggestions()?.suggestions.map((s) => s.title)).toEqual(['Track D']);
    expect(store.candidate()).toBeNull();
  });

  it('keeps the nearest one when the selected track is in the set twice', async () => {
    await selected(2);

    const refreshing = store.refresh();
    http.expectOne('/api/commands/refresh-source-playlist').flush(null, NO_CONTENT);
    await settled();
    http.expectOne('/api/playlists/p-1').flush(set(['Kinetic Bloom', 'Warm Field', 'Kinetic Bloom', 'Copper Wire', 'Kinetic Bloom'], 's2'));
    await settled();
    http.expectOne('/api/playlists/p-1/items/2/suggestions').flush(suggestions([]));
    await refreshing;

    expect(store.selected()).toBe(2);
  });

  it('does not mistake the same reference in another source for the selected track', async () => {
    await selected(2);

    const refreshing = store.refresh();
    http.expectOne('/api/commands/refresh-source-playlist').flush(null, NO_CONTENT);
    await settled();
    const other = { ...item(1, 'Kinetic Bloom'), source: 'other' };
    http.expectOne('/api/playlists/p-1').flush({ ...set(['Warm Field', 'x', 'Copper Wire', 'Kinetic Bloom'], 's2'), items: [item(0, 'Warm Field'), other, item(2, 'Copper Wire'), item(3, 'Kinetic Bloom')] });
    await settled();
    http.expectOne('/api/playlists/p-1/items/3/suggestions').flush(suggestions([]));
    await refreshing;

    expect(store.selected()).toBe(3);
  });

  it('clears the selection and the candidate when the selected track is gone', async () => {
    await selected(1);
    store.setCandidate(suggestion('Iron Lattice', '9A', 117, 2025));

    await refreshed(['Warm Field', 'Kinetic Bloom']);

    expect(store.selected()).toBeNull();
    expect(store.selectedItem()).toBeNull();
    expect(store.suggestions()).toBeNull();
    expect(store.candidate()).toBeNull();
  });

  it('does nothing before a playlist is open', async () => {
    TestBed.resetTestingModule();
    TestBed.configureTestingModule({ providers: [SetStore, provideHttpClient(), provideHttpClientTesting(), NO_RECENT] });
    http = TestBed.inject(HttpTestingController);

    const empty = TestBed.inject(SetStore);
    await empty.refresh();

    http.expectNone('/api/commands/refresh-source-playlist');
    expect(empty.refreshError()).toBeNull();
    expect(empty.refreshing()).toBe(false);
  });

  it('waits for a change on its way and for a refresh on its way', async () => {
    void store.refresh();
    void store.refresh();
    http.expectOne('/api/commands/refresh-source-playlist').flush(null, NO_CONTENT);
    await settled();
    http.expectOne('/api/playlists/p-1').flush(set(['Warm Field', 'Copper Wire', 'Kinetic Bloom'], 's1'));
    await settled();

    await selected(0);
    store.setCandidate(suggestion('Iron Lattice', '9A', 117, 2025));
    void store.insert('below');
    const insert = http.expectOne('/api/commands/insert-track');
    void store.refresh();
    http.expectNone('/api/commands/refresh-source-playlist');
    insert.flush({ error: 'change_refused', requestId: 'r-1' }, { status: 409, statusText: 'Conflict' });
    await settled();
    http.expectOne('/api/playlists/p-1').flush(set(['Warm Field', 'Copper Wire', 'Kinetic Bloom'], 's1'));
    await settled();
  });

  it('an insert that commits while a refresh reads the playlist keeps the inserted track selected', async () => {
    await selected(1);
    store.setCandidate(suggestion('Iron Lattice', '9A', 117, 2025));
    const afterInsert = set(['Warm Field', 'Copper Wire', 'Iron Lattice', 'Kinetic Bloom'], 's2');

    const refreshing = store.refresh();
    http.expectOne('/api/commands/refresh-source-playlist').flush(null, NO_CONTENT);
    await settled();
    const inserting = store.insert('below');
    http.expectOne('/api/commands/insert-track').flush(null, NO_CONTENT);
    await settled();
    const [refreshRead, insertRead] = http.match({ method: 'GET', url: '/api/playlists/p-1' });
    insertRead.flush(afterInsert);
    await settled();
    http.expectOne('/api/playlists/p-1/items/2/suggestions').flush(suggestions([]));
    await inserting;
    refreshRead.flush(afterInsert);
    await refreshing;

    expect(store.selected()).toBe(2);
    expect(store.selectedItem()?.title).toBe('Iron Lattice');
    http.expectNone((request) => request.url.includes('/items/'));
  });

  it('a refresh read that lands while an insert is on its way is dropped too', async () => {
    await selected(1);
    store.setCandidate(suggestion('Iron Lattice', '9A', 117, 2025));
    const shown = store.playlist();

    const refreshing = store.refresh();
    http.expectOne('/api/commands/refresh-source-playlist').flush(null, NO_CONTENT);
    await settled();
    void store.insert('below');
    http.expectOne({ method: 'GET', url: '/api/playlists/p-1' }).flush(set(['Warm Field', 'Iron Lattice', 'Copper Wire'], 's2'));
    await refreshing;

    expect(store.playlist()).toBe(shown);
    http.expectOne('/api/commands/insert-track').flush({ error: 'change_refused', requestId: 'r-1' }, { status: 409, statusText: 'Conflict' });
    await settled();
    http.expectOne('/api/playlists/p-1').flush(set(['Warm Field', 'Copper Wire', 'Kinetic Bloom'], 's1'));
    await settled();
  });

  it('keeps the moment Spotify limits Flowkey until when the refresh is refused for it', async () => {
    const refreshing = store.refresh();
    http.expectOne('/api/commands/refresh-source-playlist').flush({ error: 'source_unavailable', requestId: 'r-4', retryAt: '2026-12-19T13:30:00+00:00' }, { status: 503, statusText: 'Service Unavailable' });
    await refreshing;

    expect(store.refreshError()).toEqual({ requestId: 'r-4', retryAt: new Date('2026-12-19T13:30:00Z') });
  });

  it('shows a failed refresh with its request id, keeps the playlist, and clears it at the next refresh', async () => {
    const shown = store.playlist();
    const refreshing = store.refresh();
    http.expectOne('/api/commands/refresh-source-playlist').flush({ error: 'boom', requestId: 'r-9' }, { status: 500, statusText: 'Server Error' });
    await refreshing;

    expect(store.refreshError()).toEqual({ requestId: 'r-9', retryAt: null });
    expect(store.refreshing()).toBe(false);
    expect(store.playlist()).toBe(shown);

    void store.refresh();
    expect(store.refreshError()).toBeNull();
    http.expectOne('/api/commands/refresh-source-playlist');
  });

  describe('on focus', () => {
    it('sends refresh-source-playlist when focus returns, and nothing at the start or on blur', async () => {
      TestBed.inject(FocusService);
      TestBed.tick();
      http.expectNone('/api/commands/refresh-source-playlist');
      window.dispatchEvent(new Event('blur'));
      TestBed.tick();
      http.expectNone('/api/commands/refresh-source-playlist');

      window.dispatchEvent(new Event('focus'));
      TestBed.tick();

      http.expectOne('/api/player?reason=focus').flush(NOTHING_PLAYS);
      http.expectOne({ method: 'POST', url: '/api/commands/refresh-source-playlist' }).flush(null, NO_CONTENT);
      await settled();
      http.expectOne('/api/playlists/p-1').flush(set(['Warm Field', 'Copper Wire', 'Kinetic Bloom'], 's1'));
      await settled();
    });

    it('shows a change made in Spotify behind the app\'s back once the DJ returns', async () => {
      TestBed.tick();
      window.dispatchEvent(new Event('blur'));
      TestBed.tick();
      window.dispatchEvent(new Event('focus'));
      TestBed.tick();

      http.expectOne('/api/player?reason=focus').flush(NOTHING_PLAYS);
      http.expectOne('/api/commands/refresh-source-playlist').flush(null, NO_CONTENT);
      await settled();
      http.expectOne('/api/playlists/p-1').flush(set(['Warm Field', 'Copper Wire'], 's2'));
      await settled();

      expect(store.playlist()?.items.map((i) => i.title)).toEqual(['Warm Field', 'Copper Wire']);
    });

    it('sends the request again for every return', async () => {
      TestBed.tick();
      await returned();
      await returned();
    });

    async function returned(): Promise<void> {
      window.dispatchEvent(new Event('blur'));
      TestBed.tick();
      window.dispatchEvent(new Event('focus'));
      TestBed.tick();
      http.expectOne('/api/player?reason=focus').flush(NOTHING_PLAYS);
      http.expectOne('/api/commands/refresh-source-playlist').flush(null, NO_CONTENT);
      await settled();
      http.expectOne('/api/playlists/p-1').flush(set(['Warm Field', 'Copper Wire', 'Kinetic Bloom'], 's1'));
      await settled();
    }
  });

  describe('after the sidebar refreshed the index', () => {
    it('reads the playlist again even with the same snapshot (labels may have changed) and the selected track\'s results', async () => {
      const recentRead = vi.spyOn(TestBed.inject(RecentPlaylists), 'load');
      await selected(1);
      const index = TestBed.inject(IndexStore);

      const refreshing = index.refresh();
      http.expectOne('/api/commands/refresh-index').flush(null, NO_CONTENT);
      await settled();
      http.expectOne('/api/sync').flush({ state: 'done', finishedAt: '2026-12-15T10:00:00Z', error: null });
      await settled();
      http.expectOne('/api/index').flush({ tracks: 3, withKeyAndBpm: 3, lookup: IDLE });
      await settled();
      TestBed.tick();
      const flowing = { ...set(['Warm Field', 'Copper Wire', 'Kinetic Bloom'], 's1') };
      flowing.items = flowing.items.map((i) => (i.title === 'Copper Wire' ? { ...i, labels: ['Flowing'] } : i));
      http.expectOne('/api/playlists/p-1').flush(flowing);
      await settled();
      http.expectOne('/api/playlists/p-1/items/1/suggestions').flush(suggestions([suggestion('Iron Lattice', '9A', 117, 2025)]));
      await refreshing;
      await settled();

      expect(store.selectedItem()?.labels).toEqual(['Flowing']);
      expect(recentRead).not.toHaveBeenCalled(); // the sidebar reads them after a library read
    });

    it('drops the opened playlist\'s answer when the DJ closed it meanwhile', async () => {
      await selected(1);
      const opening = store.togglePlaylist('p-2');
      http.expectOne('/api/playlists/p-2').flush({ ...set(['Warm Field', 'Copper Wire'], 'o1'), id: 'p-2' });
      await opening;

      const refreshing = TestBed.inject(IndexStore).refresh();
      http.expectOne('/api/commands/refresh-index').flush(null, NO_CONTENT);
      await settled();
      http.expectOne('/api/sync').flush({ state: 'done', finishedAt: '2026-12-15T10:00:00Z', error: null });
      await settled();
      http.expectOne('/api/index').flush({ tracks: 3, withKeyAndBpm: 3, lookup: IDLE });
      await settled();
      TestBed.tick();
      http.expectOne('/api/playlists/p-1').flush(set(['Warm Field', 'Copper Wire', 'Kinetic Bloom'], 's1'));
      await settled();
      http.expectOne('/api/playlists/p-1/items/1/suggestions').flush(suggestions([]));
      await settled();
      const late = http.expectOne('/api/playlists/p-2');
      await store.togglePlaylist('p-2');
      late.flush({ ...set(['Warm Field'], 'o2'), id: 'p-2' });
      await refreshing;

      expect(store.openedId()).toBeNull();
      expect(store.opened()).toBeNull();
    });

    it('reads the opened playlist again too', async () => {
      await selected(1);
      const opening = store.togglePlaylist('p-2');
      http.expectOne('/api/playlists/p-2').flush({ ...set(['Warm Field', 'Copper Wire'], 'o1'), id: 'p-2' });
      await opening;
      const index = TestBed.inject(IndexStore);

      const refreshing = index.refresh();
      http.expectOne('/api/commands/refresh-index').flush(null, NO_CONTENT);
      await settled();
      http.expectOne('/api/sync').flush({ state: 'done', finishedAt: '2026-12-15T10:00:00Z', error: null });
      await settled();
      http.expectOne('/api/index').flush({ tracks: 3, withKeyAndBpm: 3, lookup: IDLE });
      await settled();
      TestBed.tick();
      http.expectOne('/api/playlists/p-1').flush(set(['Warm Field', 'Copper Wire', 'Kinetic Bloom'], 's1'));
      await settled();
      http.expectOne('/api/playlists/p-1/items/1/suggestions').flush(suggestions([]));
      await settled();
      http.expectOne('/api/playlists/p-2').flush({ ...set(['Warm Field', 'Copper Wire', 'Last'], 'o2'), id: 'p-2' });
      await refreshing;
      await settled();

      expect(store.opened()?.snapshotId).toBe('o2');
    });

    it('loads the suggestions once the read brings key and BPM to their tracks', async () => {
      const index = TestBed.inject(IndexStore);
      const loading = index.load();
      http.expectOne('/api/index').flush({ tracks: 3, withKeyAndBpm: 0, lookup: IDLE });
      await settled();
      http.expectOne('/api/sync').flush({ state: 'done', finishedAt: '2026-12-15T10:00:00Z', error: null });
      await loading;
      await store.select(1);
      expect(store.suggestions()).toBeNull();

      const refreshing = index.refresh();
      http.expectOne('/api/commands/refresh-index').flush(null, NO_CONTENT);
      await settled();
      http.expectOne('/api/sync').flush({ state: 'done', finishedAt: '2026-12-15T11:00:00Z', error: null });
      await settled();
      http.expectOne('/api/index').flush({ tracks: 3, withKeyAndBpm: 3, lookup: IDLE });
      await settled();
      TestBed.tick();
      http.expectOne('/api/playlists/p-1').flush(set(['Warm Field', 'Copper Wire', 'Kinetic Bloom'], 's1'));
      await settled();
      http.expectOne('/api/playlists/p-1/items/1/suggestions').flush(suggestions([suggestion('Iron Lattice', '9A', 117, 2025)]));
      await refreshing;
      await settled();

      expect(store.suggestions()?.suggestions.map((s) => s.title)).toEqual(['Iron Lattice']);
    });

    it('does nothing at the start', () => {
      TestBed.tick();
      http.expectNone('/api/playlists/p-1');
    });
  });
});
