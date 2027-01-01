import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, TestRequest, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { PlaylistDetail } from '../api/types';
import { IndexStore } from '../index/index.store';
import { SetStore } from './set.store';
import { NO_RECENT, item, playlist, suggestion, suggestions } from './set.testing';
import { IDLE } from '../index/index.testing';

const NO_CONTENT = { status: 204, statusText: 'No Content' };
const REFUSED = { status: 409, statusText: 'Conflict' };

/** Moving a track of the source playlist (US13). A, B, C, D are at 0 to 3. */
describe('SetStore, moving a track', () => {
  let store: SetStore;
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [SetStore, provideHttpClient(), provideHttpClientTesting(), NO_RECENT] });
    store = TestBed.inject(SetStore);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => {
    http.verify();
  });

  async function settled(): Promise<void> {
    await new Promise((resolve) => setTimeout(resolve));
  }

  /** The playlist as the API has it: one letter per track. */
  function set(order: string, snapshotId = 's1'): PlaylistDetail {
    return { ...playlist([...order].map((title, position) => item(position, title))), snapshotId };
  }

  const order = (): string | undefined => store.playlist()?.items.map(({ title }) => title).join('');
  const matches = (): string[] | undefined => store.suggestions()?.suggestions.map(({ title }) => title);
  const matched = (title: string): ReturnType<typeof suggestions> => suggestions([suggestion(title, '9A', 117.02, 2025)]);
  const readPlaylist = (): TestRequest => http.expectOne({ method: 'GET', url: '/api/playlists/p-1' });
  const sentMove = (): TestRequest => http.expectOne({ method: 'POST', url: '/api/commands/move-track' });
  const matchesAt = (position: number): TestRequest => http.expectOne(`/api/playlists/p-1/items/${position}/suggestions`);

  async function opened(tracks = 'ABCD'): Promise<void> {
    const opening = store.open('p-1');
    readPlaylist().flush(set(tracks));
    await opening;
  }

  async function selected(position: number): Promise<void> {
    const selecting = store.select(position);
    matchesAt(position).flush(matched('Match'));
    await selecting;
  }

  /** Spotify moves it: the command answers, and the playlist is read again. */
  async function answered(after: string, snapshotId = 's2'): Promise<void> {
    sentMove().flush(null, NO_CONTENT);
    await settled();
    readPlaylist().flush(set(after, snapshotId));
    await settled();
  }

  it('shows the new order at once and locks the changes until Spotify has it', async () => {
    await opened();

    const moving = store.move({ from: 3, to: 1 });

    expect(order()).toBe('ADBC');
    expect(store.playlist()?.items.map(({ position, sourcePosition }) => [position, sourcePosition])).toEqual([[0, 0], [1, 1], [2, 2], [3, 3]]);
    expect(store.changing()).toBe(true);
    const command = sentMove();
    expect(command.request.body).toEqual({ playlistId: 'p-1', snapshotId: 's1', from: 3, to: 1, source: 'fake', reference: 'ref-D' });
    command.flush(null, NO_CONTENT);
    await settled();
    expect(order()).toBe('ADBC');
    expect(store.changing()).toBe(true); // the next change needs the new snapshot
    readPlaylist().flush(set('ADBC', 's2'));
    expect(await moving).toBe(true);

    expect(order()).toBe('ADBC');
    expect(store.playlist()?.snapshotId).toBe('s2');
    expect(store.changing()).toBe(false);
    expect(store.moving()).toBeNull();
    expect(store.selected()).toBeNull(); // the DJ selected nothing, and still has not
  });

  it.each([
    { name: 'the selected track itself', select: 1, move: { from: 1, to: 3 }, now: 3 },
    { name: 'a track over it, down', select: 1, move: { from: 0, to: 1 }, now: 0 },
    { name: 'a track over it, up', select: 1, move: { from: 3, to: 0 }, now: 2 },
    { name: 'a track below it', select: 1, move: { from: 3, to: 2 }, now: 1 },
  ])('moving $name keeps it selected, with its matches and the candidate, and loads nothing again', async ({ select, move, now }) => {
    await opened();
    await selected(select);
    store.setCandidate(suggestion('Match', '9A', 117.02, 2025));

    const moving = store.move(move);
    expect(store.selected()).toBe(now);
    expect(store.selectedItem()?.title).toBe('B');
    expect(store.selectedItem()?.sourcePosition).toBe(now);
    const after = order() ?? '';
    await answered(after);
    await moving;

    expect(store.selected()).toBe(now);
    expect(store.selectedItem()?.title).toBe('B');
    expect(matches()).toEqual(['Match']);
    expect(store.candidate()?.title).toBe('Match');

    // What is asked for it from now on is asked at its new place.
    const sorting = store.setSort('release');
    http.expectOne(`/api/playlists/p-1/items/${now}/suggestions?sort=release`).flush(matched('Other'));
    await sorting;
    const switching = store.setMode('playlists');
    http.expectOne(`/api/playlists/p-1/items/${now}/playlists`).flush([]);
    await switching;
  });

  it('keeps the playlists of the selected track and the one the DJ opened', async () => {
    await opened();
    await store.setMode('playlists');
    const selecting = store.select(0);
    http.expectOne('/api/playlists/p-1/items/0/playlists').flush([{ id: 'p-3', name: 'Flowing 2026', position: 0, trackCount: 1 }]);
    await selecting;
    const opening = store.togglePlaylist('p-3');
    http.expectOne('/api/playlists/p-3').flush({ ...set('A'), id: 'p-3' });
    await opening;

    const moving = store.move({ from: 0, to: 2 });
    await answered('BCAD');
    await moving;

    expect(store.openedId()).toBe('p-3');
    expect(store.playlistsOfTrack()).toHaveLength(1);
  });

  it('is no other version of what the playlist holds, so a search of their library does not run again', async () => {
    await opened();
    const version = store.version();

    const moving = store.move({ from: 0, to: 2 });
    await answered('BCAD');
    await moving;
    expect(store.version()).toBe(version);

    const again = store.move({ from: 0, to: 2 });
    await answered('CABDE');
    await again;
    expect(store.version()).toBeGreaterThan(version);
  });

  it('a row keeps its key through a move, also of a track that is in the playlist twice', async () => {
    await opened('ABAC');
    const [first, b, second, c] = store.rowKeys();
    const inNewOrder = (): boolean => [second, first, b, c].every((key, position) => store.rowKeys()[position] === key);

    const moving = store.move({ from: 2, to: 0 });
    expect(inNewOrder()).toBe(true);
    const command = sentMove();
    expect(command.request.body).toMatchObject({ from: 2, to: 0, reference: 'ref-A' });
    command.flush(null, NO_CONTENT);
    await settled();
    expect(inNewOrder()).toBe(true);
    readPlaylist().flush(set('AABC', 's2'));
    await moving;
    expect(inNewOrder()).toBe(true);
  });

  it('dropped where it came from, or before there is a playlist, it sends nothing', async () => {
    expect(await store.move({ from: 0, to: 1 })).toBe(false);
    await opened();

    await store.move({ from: 2, to: 2 });
    await store.move({ from: 4, to: 0 });

    expect(store.changing()).toBe(false);
    expect(store.moving()).toBeNull();
    expect(order()).toBe('ABCD');
  });

  it('one change at a time: a second move, a removal and an insert wait for the first', async () => {
    await opened();
    await selected(0);
    store.setCandidate(suggestion('Match', '9A', 117.02, 2025));

    const moving = store.move({ from: 3, to: 0 });
    await store.move({ from: 0, to: 2 });
    store.previewMove({ from: 1, to: 2 });
    store.cancelMove();
    await store.remove(1);
    await store.insert('below');

    expect(order()).toBe('DABC');
    await answered('DABC');
    await moving;
  });

  describe('when it is refused', () => {
    it('shows the order of Spotify again, with the reason; the selection, its matches and the candidate stay', async () => {
      await opened();
      await selected(3);
      store.setCandidate(suggestion('Match', '9A', 117.02, 2025));

      const moving = store.move({ from: 3, to: 0 });
      expect(store.selected()).toBe(0);
      sentMove().flush({ error: 'change_refused', requestId: 'r-1' }, REFUSED);
      await settled();
      expect(order()).toBe('ABCD');
      expect(store.changeError()).toEqual({ code: 'change_refused', requestId: 'r-1', retryAt: null });
      readPlaylist().flush(set('ABCD'));
      await moving;

      expect(store.selected()).toBe(3);
      expect(matches()).toEqual(['Match']);
      expect(store.candidate()?.title).toBe('Match');
      expect(store.changing()).toBe(false);
    });

    it('as the playlist changed in Spotify, the selected track stays selected at its place there, and its matches are read again', async () => {
      await opened();
      await selected(3);
      store.setCandidate(suggestion('Match', '9A', 117.02, 2025));

      const moving = store.move({ from: 3, to: 0 });
      sentMove().flush({ error: 'playlist_changed', requestId: 'r-1' }, REFUSED);
      await settled();
      readPlaylist().flush(set('XABCD', 's2'));
      await settled();
      expect(order()).toBe('XABCD');
      expect(store.selected()).toBe(4);
      expect(matches()).toEqual(['Match']); // until the new ones are there
      matchesAt(4).flush(matched('New match'));
      await moving;

      expect(store.selectedItem()?.title).toBe('D');
      expect(matches()).toEqual(['New match']);
      expect(store.candidate()?.title).toBe('Match');
      expect(store.changeError()?.code).toBe('playlist_changed');
    });

    it('and the selected track is gone from Spotify, nothing is selected and the candidate goes', async () => {
      await opened();
      await selected(3);
      store.setCandidate(suggestion('Match', '9A', 117.02, 2025));

      const moving = store.move({ from: 0, to: 1 });
      sentMove().flush({ error: 'playlist_changed', requestId: 'r-1' }, REFUSED);
      await settled();
      readPlaylist().flush(set('ABC', 's2'));
      await moving;

      expect(store.selected()).toBeNull();
      expect(store.suggestions()).toBeNull();
      expect(store.candidate()).toBeNull();
    });
  });

  it('when the playlist cannot be read after the move, the new order and the selection stay for the next try', async () => {
    await opened();
    await selected(0);

    const moving = store.move({ from: 0, to: 3 });
    sentMove().flush(null, NO_CONTENT);
    await settled();
    readPlaylist().flush({ error: 'boom', requestId: 'r-2' }, { status: 502, statusText: 'Bad Gateway' });
    await moving;

    expect(store.failure()).toEqual({ requestId: 'r-2' });
    expect(order()).toBe('BCDA');
    expect(store.selectedItem()?.title).toBe('A');
  });

  describe('with the arrow keys', () => {
    it('previews on screen only, and sends one command at the end', async () => {
      await opened();
      await selected(1);

      store.previewMove({ from: 3, to: 2 });
      expect(order()).toBe('ABDC');
      store.previewMove({ from: 3, to: 1 });
      expect(order()).toBe('ADBC');
      expect(store.moving()).toEqual({ from: 3, to: 1 });
      expect(store.selected()).toBe(2);
      expect(store.changing()).toBe(false);

      const moving = store.move({ from: 3, to: 1 });
      await answered('ADBC');
      await moving;
      expect(store.selected()).toBe(2);
    });

    it('cancelled, everything is where it was and nothing was sent', async () => {
      await opened();
      await selected(1);

      store.previewMove({ from: 3, to: 0 });
      store.cancelMove();

      expect(order()).toBe('ABCD');
      expect(store.selected()).toBe(1);
      expect(store.moving()).toBeNull();
    });

    it('shows nothing before there is a playlist', () => {
      store.previewMove({ from: 3, to: 0 });

      expect(store.playlist()).toBeNull();
      expect(store.moving()).toBeNull();
      expect(store.rowKeys()).toEqual([]);
    });

    it('selects nothing by itself', async () => {
      await opened();

      store.previewMove({ from: 3, to: 0 });

      expect(store.selected()).toBeNull();
      expect(store.selectedItem()).toBeNull();
    });

    it('back at its own place, Enter sends nothing and ends the preview', async () => {
      await opened();
      store.previewMove({ from: 3, to: 3 });

      await store.move({ from: 3, to: 3 });

      expect(store.moving()).toBeNull();
    });

    it('another sort is asked for at once: the API has the track where it was', async () => {
      await opened();
      await selected(3);
      store.previewMove({ from: 3, to: 0 });

      const sorting = store.setSort('release');
      http.expectOne('/api/playlists/p-1/items/3/suggestions?sort=release').flush(matched('Newest'));
      await sorting;

      expect(matches()).toEqual(['Newest']);
    });

    it('a track the DJ selects meanwhile is the one the DJ sees there, and the preview ends', async () => {
      await opened();
      store.previewMove({ from: 3, to: 0 });

      const selecting = store.select(1); // A, one place down in the preview
      matchesAt(0).flush(matched('Match'));
      await selecting;

      expect(store.selectedItem()?.title).toBe('A');
      expect(order()).toBe('ABCD');
    });

    it('a track the DJ removes meanwhile is the one the DJ sees there', async () => {
      await opened();
      store.previewMove({ from: 3, to: 0 });

      const removing = store.remove(0);
      const command = http.expectOne('/api/commands/remove-track');
      expect(command.request.body).toMatchObject({ position: 3, reference: 'ref-D' });
      expect(order()).toBe('ABCD');
      command.flush(null, NO_CONTENT);
      await settled();
      readPlaylist().flush(set('ABC', 's2'));
      await removing;
    });

    it('an insert goes next to the selected track where Spotify has it', async () => {
      await opened();
      await selected(1);
      store.setCandidate(suggestion('Match', '9A', 117.02, 2025));
      store.previewMove({ from: 1, to: 3 });

      const inserting = store.insert('above');
      const command = http.expectOne('/api/commands/insert-track');
      expect(command.request.body).toMatchObject({ position: 1 });
      expect(order()).toBe('ABCD');
      command.flush({ error: 'change_refused', requestId: 'r-1' }, REFUSED);
      await settled();
      readPlaylist().flush(set('ABCD'));
      await inserting;
    });
  });

  describe('while Spotify moves it', () => {
    it('another track the DJ selects is the one the DJ sees there; its matches are asked for once its place is certain', async () => {
      await opened();
      await selected(0);

      const moving = store.move({ from: 3, to: 0 });
      await store.select(2); // B in the new order
      expect(store.selected()).toBe(2);
      expect(store.selectedItem()?.title).toBe('B');
      expect(store.suggestions()).toBeNull();
      await answered('DABC'); // no matches were asked for before this
      matchesAt(2).flush(matched('For B'));
      await moving;

      expect(store.selected()).toBe(2);
      expect(matches()).toEqual(['For B']);
    });

    it('so it is when the move is refused, at its old place', async () => {
      await opened();

      const moving = store.move({ from: 3, to: 0 });
      await store.select(2);
      sentMove().flush({ error: 'change_refused', requestId: 'r-1' }, REFUSED);
      await settled();
      readPlaylist().flush(set('ABCD'));
      await settled();
      matchesAt(1).flush(matched('For B'));
      await moving;

      expect(store.selectedItem()?.title).toBe('B');
      expect(matches()).toEqual(['For B']);
    });

    it('matches still on their way when it moved are asked for again at the new place, and the answer for the old one is dropped', async () => {
      await opened();
      const selecting = store.select(3);
      const old = matchesAt(3);

      const moving = store.move({ from: 3, to: 0 });
      await answered('DABC');
      old.flush(matched('Of another track'));
      await selecting;
      expect(store.suggestions()).toBeNull();
      matchesAt(0).flush(matched('For D'));
      await moving;

      expect(matches()).toEqual(['For D']);
    });

    it('another sort is asked for after it, and the list stays until then', async () => {
      await opened();
      await selected(3);

      const moving = store.move({ from: 3, to: 0 });
      await store.setSort('release');
      expect(matches()).toEqual(['Match']);
      await answered('DABC');
      http.expectOne('/api/playlists/p-1/items/0/suggestions?sort=release').flush(matched('Newest'));
      await moving;

      expect(matches()).toEqual(['Newest']);
    });

    it('the playlists of the track are asked for after it, when the DJ goes to that mode', async () => {
      await opened();
      await selected(3);

      const moving = store.move({ from: 3, to: 0 });
      await store.setMode('playlists');
      await answered('DABC');
      http.expectOne('/api/playlists/p-1/items/0/playlists').flush([{ id: 'p-3', name: 'Flowing 2026', position: 0, trackCount: 1 }]);
      await moving;

      expect(store.playlistsOfTrack()).toHaveLength(1);
    });
  });

  it('while an insert is on its way, matches are asked for at once: the selected track is where it was', async () => {
    await opened();
    await selected(1);
    store.setCandidate(suggestion('Match', '9A', 117.02, 2025));

    const inserting = store.insert('below');
    const sorting = store.setSort('release');
    http.expectOne('/api/playlists/p-1/items/1/suggestions?sort=release').flush(matched('Newest'));
    await sorting;
    expect(matches()).toEqual(['Newest']);
    http.expectOne('/api/commands/insert-track').flush({ error: 'change_refused', requestId: 'r-1' }, REFUSED);
    await settled();
    readPlaylist().flush(set('ABCD'));
    await inserting;
  });

  describe('and the results of the mode the DJ is not in', () => {
    const PLAYLISTS = [{ id: 'p-3', name: 'Flowing 2026', position: 0, trackCount: 1 }];

    it('stay when they are there', async () => {
      await opened();
      await store.setMode('playlists');
      const selecting = store.select(3);
      http.expectOne('/api/playlists/p-1/items/3/playlists').flush(PLAYLISTS);
      await selecting;
      const switching = store.setMode('suggestions');
      matchesAt(3).flush(matched('Match'));
      await switching;

      const moving = store.move({ from: 3, to: 0 });
      await answered('DABC');
      await moving;
      await store.setMode('playlists');

      expect(store.playlistsOfTrack()).toHaveLength(1);
      await store.setMode('suggestions');
      expect(matches()).toEqual(['Match']);
    });

    it('are asked for at the new place when they were still on their way', async () => {
      await opened();
      void store.select(3);
      const oldMatches = matchesAt(3);
      void store.setMode('playlists');
      const oldPlaylists = http.expectOne('/api/playlists/p-1/items/3/playlists');
      await store.setMode('search');

      const moving = store.move({ from: 3, to: 0 });
      await answered('DABC');
      await moving;
      oldMatches.flush(matched('Of another track'));
      oldPlaylists.flush([]);
      await settled();

      const toMatches = store.setMode('suggestions');
      matchesAt(0).flush(matched('For D'));
      await toMatches;
      const toPlaylists = store.setMode('playlists');
      http.expectOne('/api/playlists/p-1/items/0/playlists').flush(PLAYLISTS);
      await toPlaylists;
      expect(matches()).toEqual(['For D']);
      expect(store.playlistsOfTrack()).toHaveLength(1);
    });

    it('ones that could not be loaded are not tried again by a move', async () => {
      const failed = { status: 500, statusText: 'Server Error' };
      await opened();
      const selecting = store.select(3);
      matchesAt(3).flush({ error: 'boom', requestId: 'r-1' }, failed);
      await selecting;

      const moving = store.move({ from: 3, to: 0 });
      await answered('DABC');
      await moving;
      expect(store.suggestionsError()).toEqual({ requestId: 'r-1' });

      const switching = store.setMode('playlists');
      http.expectOne('/api/playlists/p-1/items/0/playlists').flush({ error: 'boom', requestId: 'r-2' }, failed);
      await switching;
      const back = store.move({ from: 0, to: 3 });
      await answered('ABCD', 's3');
      await back;
      expect(store.playlistsError()).toEqual({ requestId: 'r-2' });
    });
  });

  describe('what the playlist holds is another version', () => {
    const insertRefused = async (): Promise<TestRequest> => {
      const inserting = http.expectOne('/api/commands/insert-track');
      inserting.flush({ error: 'change_refused', requestId: 'r-1' }, REFUSED);
      await settled();
      return readPlaylist();
    };

    it('after a refused insert, though not when the playlist cannot be read', async () => {
      await opened();
      await selected(1);
      store.setCandidate(suggestion('Match', '9A', 117.02, 2025));
      const version = store.version();

      const unread = store.insert('below');
      (await insertRefused()).flush({ error: 'boom', requestId: 'r-2' }, { status: 502, statusText: 'Bad Gateway' });
      await unread;
      expect(store.version()).toBe(version);

      const read = store.insert('below');
      (await insertRefused()).flush(set('ABCD'));
      await read;
      expect(store.version()).toBe(version + 1);
      expect(matches()).toEqual(['Match']);
    });

    it('a candidate the DJ picked in Search with nothing selected stays, whatever a refused move brings', async () => {
      await opened();
      await store.setMode('search');
      store.setCandidate(suggestion('Match', '9A', 117.02, 2025));

      const moving = store.move({ from: 3, to: 0 });
      sentMove().flush({ error: 'playlist_changed', requestId: 'r-1' }, REFUSED);
      await settled();
      readPlaylist().flush(set('XABCD', 's2'));
      await moving;

      expect(store.candidate()?.title).toBe('Match');
    });
  });

  describe('and a read of the playlist', () => {
    const REFRESH = { method: 'POST', url: '/api/commands/refresh-source-playlist' };

    /** The sidebar's library read ends. */
    async function libraryRead(): Promise<void> {
      const refreshing = TestBed.inject(IndexStore).refresh();
      http.expectOne('/api/commands/refresh-index').flush(null, NO_CONTENT);
      await settled();
      http.expectOne('/api/sync').flush({ state: 'done', finishedAt: '2026-12-15T10:00:00Z', error: null });
      await settled();
      http.expectOne('/api/index').flush({ tracks: 3, withKeyAndBpm: 3, lookup: IDLE });
      await refreshing;
      TestBed.tick();
      await settled();
    }

    it.each([
      { name: 'the DJ drags', hold: () => store.startDrag() },
      { name: 'the DJ previews with the arrow keys', hold: () => store.previewMove({ from: 3, to: 0 }) },
    ])('one asked for while $name waits until the DJ lets go, and runs once', async ({ hold }) => {
      await opened();
      hold();
      const shown = order();

      await store.refresh();
      await store.refresh();
      await libraryRead();
      expect(order()).toBe(shown);
      store.cancelMove();
      http.expectOne(REFRESH).flush(null, NO_CONTENT);
      await settled();
      readPlaylist().flush(set('ABC', 's2'));
      await settled();
      readPlaylist().flush(set('ABC', 's2')); // for the labels of the library read
      await settled();

      expect(order()).toBe('ABC');
      expect(store.refreshing()).toBe(false);
      store.startDrag();
      store.cancelMove(); // nothing is held any more
    });

    it('one asked for while the DJ drags runs too when the DJ drops the track where it came from', async () => {
      await opened();
      store.startDrag();
      await store.refresh();

      await store.move({ from: 2, to: 2 });
      http.expectOne(REFRESH).flush(null, NO_CONTENT);
      await settled();
      readPlaylist().flush(set('ABC', 's2'));
      await settled();

      expect(order()).toBe('ABC');
    });

    it('a refresh that brings another list leaves the candidate of Search when nothing is selected', async () => {
      await opened();
      await store.setMode('search');
      store.setCandidate(suggestion('Match', '9A', 117.02, 2025));
      const version = store.version();

      const refreshing = store.refresh();
      http.expectOne(REFRESH).flush(null, NO_CONTENT);
      await settled();
      readPlaylist().flush(set('XABCD', 's2'));
      await refreshing;

      expect(order()).toBe('XABCD');
      expect(store.version()).toBe(version + 1);
      expect(store.candidate()?.title).toBe('Match');
    });

    it('a refresh that brings another list does not read the playlist the DJ opened again', async () => {
      await opened();
      await store.setMode('playlists');
      const selecting = store.select(0);
      http.expectOne('/api/playlists/p-1/items/0/playlists').flush([{ id: 'p-3', name: 'Flowing 2026', position: 0, trackCount: 1 }]);
      await selecting;
      const opening = store.togglePlaylist('p-3');
      http.expectOne('/api/playlists/p-3').flush({ ...set('A'), id: 'p-3' });
      await opening;

      const refreshing = store.refresh();
      http.expectOne(REFRESH).flush(null, NO_CONTENT);
      await settled();
      readPlaylist().flush(set('XABCD', 's2'));
      await settled();
      http.expectOne('/api/playlists/p-1/items/1/playlists').flush([{ id: 'p-3', name: 'Flowing 2026', position: 0, trackCount: 1 }]);
      await refreshing;

      expect(store.openedId()).toBe('p-3');
    });

    it('after a move only the library read still runs: the move compared the playlist with Spotify itself', async () => {
      await opened();
      await selected(3);
      store.startDrag();
      await store.refresh();
      await libraryRead();

      const moving = store.move({ from: 3, to: 0 });
      await store.refresh();
      await answered('DABC');
      await moving;
      readPlaylist().flush(set('DABC', 's2'));
      await settled();
      matchesAt(0).flush(matched('With its new labels'));
      await settled();

      expect(matches()).toEqual(['With its new labels']);
    });

    it('one that brings another list while the DJ drags waits, and runs again when the DJ lets go', async () => {
      await opened();
      const refreshing = store.refresh();
      http.expectOne(REFRESH).flush(null, NO_CONTENT);
      await settled();
      store.startDrag();
      readPlaylist().flush(set('XABCD', 's2'));
      await refreshing;
      expect(order()).toBe('ABCD');

      store.cancelMove();
      http.expectOne(REFRESH).flush(null, NO_CONTENT);
      await settled();
      readPlaylist().flush(set('XABCD', 's2'));
      await settled();
      expect(order()).toBe('XABCD');
    });

    it('a library read that ends while the DJ drags waits too: its matches change', async () => {
      await opened();
      await selected(0);
      await libraryRead();
      store.startDrag();
      readPlaylist().flush(set('ABCD'));
      await settled();

      store.cancelMove();
      readPlaylist().flush(set('ABCD'));
      await settled();
      matchesAt(0).flush(matched('New'));
      await settled();
      expect(matches()).toEqual(['New']);
    });

    it('a move waits for a refresh on its way, and goes on with its snapshot: Spotify can name another one for the same tracks', async () => {
      await opened();
      await selected(3);
      const refreshing = store.refresh();
      const refresh = http.expectOne(REFRESH);

      const moving = store.move({ from: 3, to: 0 });
      expect(order()).toBe('DABC');
      await settled();
      http.expectNone('/api/commands/move-track');
      refresh.flush(null, NO_CONTENT);
      await settled();
      readPlaylist().flush(set('ABCD', 's1-cached'));
      await refreshing;
      await settled();
      expect(order()).toBe('DABC');
      const command = sentMove();
      expect(command.request.body).toMatchObject({ snapshotId: 's1-cached' });
      command.flush(null, NO_CONTENT);
      await settled();
      readPlaylist().flush(set('DABC', 's2'));
      await moving;

      expect(matches()).toEqual(['Match']);
    });

    /** What a read can find while a track is off its place, under the snapshot id on screen: Spotify hands out a cached one for up to a minute. */
    const OTHER_LISTS = [
      { name: 'another track in it', other: set('XABCD') },
      { name: 'a local file in it', other: { ...set('ABCD'), editable: false, holdsOtherEntries: true, otherEntries: [{ sourcePosition: 4, kind: 'local_file', name: 'Intro', by: null } as const] } },
      { name: 'one the DJ may not change any more', other: { ...set('ABCD'), editable: false } },
    ];

    /** The change is refused here, without asking the API, and the list is read. */
    async function refusedAsChanged(changing: Promise<unknown>, fresh: PlaylistDetail): Promise<void> {
      await settled();
      readPlaylist().flush(fresh);
      await changing;
      expect(store.changeError()).toEqual({ code: 'playlist_changed', requestId: null, retryAt: null });
      expect(store.playlist()).toEqual(fresh);
      expect(store.changing()).toBe(false);
    }

    /** The DJ refreshes, and Spotify's answer comes while `off` has a track off its place. */
    async function refreshFinds(other: PlaylistDetail, off: () => void): Promise<void> {
      const refreshing = store.refresh();
      http.expectOne(REFRESH).flush(null, NO_CONTENT);
      await settled();
      off();
      readPlaylist().flush(other);
      await refreshing;
    }

    it.each(OTHER_LISTS)('a move is not sent once a refresh found $name during the drag', async ({ other }) => {
      await opened();
      await refreshFinds(other, () => store.startDrag());
      expect(order()).toBe('ABCD');
      expect(store.playlist()?.editable).toBe(true); // the handle under the DJ's finger stays

      const moving = store.move({ from: 3, to: 0 });
      await refusedAsChanged(moving, other);

      expect(await moving).toBe(false);
    });

    it('nor during a preview', async () => {
      await opened();
      await refreshFinds(set('XABCD'), () => store.previewMove({ from: 3, to: 0 }));

      await refusedAsChanged(store.move({ from: 3, to: 0 }), set('XABCD'));
    });

    it('nor after the drop, while the move waits for it', async () => {
      await opened();
      const refreshing = store.refresh();
      http.expectOne(REFRESH).flush(null, NO_CONTENT);
      await settled();

      const moving = store.move({ from: 3, to: 0 });
      readPlaylist().flush(set('XABCD'));
      await refreshing;

      await refusedAsChanged(moving, set('XABCD'));
    });

    it('nor when a library read found it', async () => {
      await opened();
      await libraryRead();
      store.startDrag();
      readPlaylist().flush(set('XABCD'));
      await settled();

      await refusedAsChanged(store.move({ from: 3, to: 0 }), set('XABCD'));
      readPlaylist().flush(set('XABCD')); // for the labels of the library read
      await settled();
    });

    it.each([
      { name: 'a removal', change: () => store.remove(1) },
      { name: 'an insert', change: () => store.insert('below') },
    ])('$name in a preview is not sent either', async ({ change }) => {
      await opened();
      await selected(3);
      store.setCandidate(suggestion('Match', '9A', 117.02, 2025));
      await refreshFinds(set('XABCD'), () => store.previewMove({ from: 3, to: 2 }));

      const changing = change();
      await settled();
      readPlaylist().flush(set('XABCD'));
      await settled();
      matchesAt(4).flush(matched('For D'));
      await changing;

      expect(store.changeError()?.code).toBe('playlist_changed');
      expect(order()).toBe('XABCD');
      expect(store.candidate()?.title).toBe('Match');
    });

    it('nor once the read for a BPM correction found another list', async () => {
      await opened();
      const correcting = store.correctBpm('rec-B', 2);
      http.expectOne('/api/commands/correct-bpm').flush(null, NO_CONTENT);
      await settled();
      readPlaylist().flush(set('XABCD'));
      await correcting;

      await refusedAsChanged(store.move({ from: 3, to: 0 }), set('XABCD'));
    });

    it('it is sent when the next read finds the list on screen again', async () => {
      await opened();
      await refreshFinds(set('XABCD'), () => store.startDrag());
      store.cancelMove();
      http.expectOne(REFRESH).flush(null, NO_CONTENT);
      await settled();
      readPlaylist().flush(set('ABCD'));
      await settled();

      const moving = store.move({ from: 3, to: 0 });
      await answered('DABC');

      expect(await moving).toBe(true);
    });

    it('and after a refusal, on the list that came with it', async () => {
      await opened();
      await refreshFinds(set('XABCD'), () => store.startDrag());
      await refusedAsChanged(store.move({ from: 3, to: 0 }), set('XABCD'));

      const again = store.move({ from: 4, to: 0 });
      await answered('DXABC');

      expect(await again).toBe(true);
    });

    it('a move waits for a library read too, and goes on with its snapshot; the matches are read again after it', async () => {
      await opened();
      await selected(3);
      await libraryRead();

      const moving = store.move({ from: 3, to: 0 });
      await settled();
      http.expectNone('/api/commands/move-track');
      readPlaylist().flush(set('ABCD', 's1-cached'));
      await settled();
      expect(order()).toBe('DABC');
      const command = sentMove();
      expect(command.request.body).toMatchObject({ snapshotId: 's1-cached' });
      command.flush(null, NO_CONTENT);
      await settled();
      readPlaylist().flush(set('DABC', 's2'));
      await moving;
      await settled();
      readPlaylist().flush(set('DABC', 's2'));
      await settled();
      matchesAt(0).flush(matched('With its new labels'));
      await settled();

      expect(matches()).toEqual(['With its new labels']);
    });

    describe('while an insert is refused', () => {
      /** The insert is on its way, with the candidate "Match" below B. */
      async function inserting(): Promise<{ readonly done: Promise<void>; readonly command: TestRequest }> {
        const done = store.insert('below');
        await settled();
        return { done, command: http.expectOne('/api/commands/insert-track') };
      }

      /** After the refusal the library read runs: its matches show, the message and the candidate stay. */
      async function rereadKeepsTheMessage(): Promise<void> {
        await settled();
        readPlaylist().flush(set('ABCD'));
        await settled();
        expect(matches()).toEqual(['Match']); // until the new ones are there
        matchesAt(1).flush(matched('With its new labels'));
        await settled();
        expect(matches()).toEqual(['With its new labels']);
        expect(store.changeError()?.code).toBe('change_refused');
        expect(store.candidate()?.title).toBe('Match');
      }

      beforeEach(async () => {
        await opened();
        await selected(1);
        store.setCandidate(suggestion('Match', '9A', 117.02, 2025));
      });

      it('a library read that ends meanwhile runs after it', async () => {
        const { done, command } = await inserting();
        await libraryRead();
        command.flush({ error: 'change_refused', requestId: 'r-1' }, REFUSED);
        await settled();
        readPlaylist().flush(set('ABCD'));
        await done;

        await rereadKeepsTheMessage();
      });

      it('one that is answered meanwhile is read again after it', async () => {
        await libraryRead();
        const reread = readPlaylist();
        const { done, command } = await inserting();
        reread.flush(set('ABCD'));
        await settled();
        command.flush({ error: 'change_refused', requestId: 'r-1' }, REFUSED);
        await settled();
        readPlaylist().flush(set('ABCD'));
        await done;

        await rereadKeepsTheMessage();
      });

      it('one that is answered only after it is read again too', async () => {
        await libraryRead();
        const reread = readPlaylist();
        const { done, command } = await inserting();
        command.flush({ error: 'change_refused', requestId: 'r-1' }, REFUSED);
        await settled();
        readPlaylist().flush(set('ABCD'));
        await done;
        reread.flush(set('ABCD'));

        await rereadKeepsTheMessage();
      });
    });

    it('a refresh asked for during a change runs after it when Spotify could not be asked', async () => {
      await opened();
      const moving = store.move({ from: 3, to: 0 });
      await store.refresh();
      sentMove().flush({ error: 'source_unavailable', requestId: 'r-1' }, { status: 503, statusText: 'Unavailable' });
      await settled();
      readPlaylist().flush(set('ABCD'));
      expect(await moving).toBe(false);

      http.expectOne(REFRESH).flush(null, NO_CONTENT);
      await settled();
      readPlaylist().flush(set('ABCD'));
      await settled();
      expect(store.changeError()?.code).toBe('source_unavailable');
    });

    it.each(['playlist_changed', 'change_refused'])('after %s it does not: the API compared the playlist with Spotify itself', async (error) => {
      await opened();
      const moving = store.move({ from: 3, to: 0 });
      await store.refresh();
      sentMove().flush({ error, requestId: 'r-1' }, REFUSED);
      await settled();
      readPlaylist().flush(set('ABCD'));
      await moving;
      await settled(); // nothing more is asked
    });

    it('one asked for while their next drag is on, after the change, still runs', async () => {
      await opened();
      const selecting = store.select(3);
      const old = matchesAt(3);
      const moving = store.move({ from: 3, to: 0 });
      await answered('DABC');
      const matchesOfD = matchesAt(0); // the change is made, its matches are on their way
      store.startDrag();
      await store.refresh();
      matchesOfD.flush(matched('For D'));
      await moving;
      old.flush(matched('Old'));
      await selecting;

      store.cancelMove();
      http.expectOne(REFRESH).flush(null, NO_CONTENT);
      await settled();
      readPlaylist().flush(set('DABC', 's2'));
      await settled();
    });

    it('one that only brings another snapshot during a drag is done: it does not run again', async () => {
      await opened();
      await refreshFinds(set('ABCD', 's1-cached'), () => store.startDrag());
      store.cancelMove();
      await settled();

      const moving = store.move({ from: 3, to: 0 });
      const command = sentMove();
      expect(command.request.body).toMatchObject({ snapshotId: 's1-cached' });
      command.flush(null, NO_CONTENT);
      await settled();
      readPlaylist().flush(set('DABC', 's2'));
      await moving;
    });

    it('a list read for a BPM correction that only has another snapshot does not stop a move', async () => {
      await opened();
      const correcting = store.correctBpm('rec-B', 2);
      http.expectOne('/api/commands/correct-bpm').flush(null, NO_CONTENT);
      await settled();
      readPlaylist().flush(set('ABCD', 's1-cached'));
      await correcting;

      const moving = store.move({ from: 3, to: 0 });
      await answered('DABC');

      expect(await moving).toBe(true);
    });

    it('a list read for a BPM correction before a move does not stop the next one', async () => {
      await opened();
      const correcting = store.correctBpm('rec-B', 2);
      http.expectOne('/api/commands/correct-bpm').flush(null, NO_CONTENT);
      await settled();
      const beforeTheMove = readPlaylist();
      const moving = store.move({ from: 3, to: 0 });
      await answered('DABC');
      await moving;
      beforeTheMove.flush(set('ABCD'));
      await correcting;

      const next = store.move({ from: 1, to: 0 });
      await answered('ADBC', 's3');

      expect(await next).toBe(true);
    });

    it('a library read that ends during a refresh runs after it', async () => {
      await opened();
      const refreshing = store.refresh();
      await libraryRead();
      http.expectOne(REFRESH).flush(null, NO_CONTENT);
      await settled();
      readPlaylist().flush(set('ABCD'));
      await settled();
      readPlaylist().flush(set('ABCD'));
      await refreshing;
      expect(store.refreshing()).toBe(false);
    });

    it('a refresh that finds the same tracks under another snapshot changes neither the matches nor the candidate', async () => {
      await opened();
      await selected(1);
      store.setCandidate(suggestion('Match', '9A', 117.02, 2025));

      const refreshing = store.refresh();
      http.expectOne(REFRESH).flush(null, NO_CONTENT);
      await settled();
      readPlaylist().flush(set('ABCD', 's2'));
      await refreshing;

      expect(store.playlist()?.snapshotId).toBe('s2');
      expect(matches()).toEqual(['Match']);
      expect(store.candidate()?.title).toBe('Match');
    });
  });

  describe('and a BPM correction on its way', () => {
    const corrected = (tracks: string, snapshotId: string): PlaylistDetail => {
      const detail = set(tracks, snapshotId);
      return { ...detail, items: detail.items.map((track) => (track.title === 'B' ? { ...track, bpm: 224.22, bpmFactor: 2 } : track)) };
    };
    const bpmOfB = (): number | null | undefined => store.playlist()?.items.find(({ title }) => title === 'B')?.bpm;

    it('shows the corrected BPM in a preview, where the tracks are in it', async () => {
      await opened();
      store.previewMove({ from: 3, to: 0 });

      const correcting = store.correctBpm('rec-B', 2);
      http.expectOne('/api/commands/correct-bpm').flush(null, NO_CONTENT);
      await settled();
      readPlaylist().flush(corrected('ABCD', 's1'));
      await correcting;

      expect(order()).toBe('DABC');
      expect(bpmOfB()).toBe(224.22);
      store.cancelMove();
      expect(order()).toBe('ABCD');
    });

    it('shows it when the track moved meanwhile, whichever answer comes last', async () => {
      await opened();
      const correcting = store.correctBpm('rec-B', 2);
      const moving = store.move({ from: 3, to: 0 });
      sentMove().flush(null, NO_CONTENT);
      await settled();
      const afterMove = readPlaylist(); // read before the correction was saved
      http.expectOne('/api/commands/correct-bpm').flush(null, NO_CONTENT);
      await settled();
      const afterCorrection = readPlaylist();
      afterMove.flush(set('DABC', 's2'));
      await moving;
      afterCorrection.flush(corrected('DABC', 's2'));
      await correcting;

      expect(order()).toBe('DABC');
      expect(bpmOfB()).toBe(224.22);
    });

    it('a list read for it that is not the one on screen changes nothing', async () => {
      await opened();
      const correcting = store.correctBpm('rec-B', 2);
      http.expectOne('/api/commands/correct-bpm').flush(null, NO_CONTENT);
      await settled();
      const read = readPlaylist();
      store.startDrag();
      read.flush(corrected('XABCD', 's1'));
      await correcting;

      expect(order()).toBe('ABCD');
      store.cancelMove();
    });
  });
});
