import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { PlaylistDetail, PlaylistOfTrack } from '../api/types';
import { SetStore } from './set.store';
import { NO_RECENT, item, playlist, suggestion, suggestions } from './set.testing';

/** Mode Playlists in the store: the list of a track, the opened playlist, and taking over a sequence. */
describe('SetStore, mode Playlists', () => {
  let store: SetStore;
  let http: HttpTestingController;

  const afterglow: PlaylistOfTrack = { id: 'p-2', name: 'Afterglow favourites', position: 1, sourcePosition: 1, trackCount: 4 };
  const earlier: PlaylistOfTrack = { id: 'p-3', name: 'Perjantaitanssit 12.9.2025', position: 8, sourcePosition: 8, trackCount: 22 };

  beforeEach(async () => {
    TestBed.configureTestingModule({ providers: [SetStore, provideHttpClient(), provideHttpClientTesting(), NO_RECENT] });
    store = TestBed.inject(SetStore);
    http = TestBed.inject(HttpTestingController);
    const opening = store.open('p-1');
    http
      .expectOne({ method: 'GET', url: '/api/playlists/p-1' })
      .flush(playlist([item(0, 'Warm Field'), item(1, 'Copper Wire'), item(2, 'Kinetic Bloom')]));
    await opening;
  });

  afterEach(() => {
    http.verify();
  });

  async function settled(): Promise<void> {
    await new Promise((resolve) => setTimeout(resolve));
  }

  /** Selects a track while in mode Playlists, answered with these playlists. */
  async function selectedInPlaylists(position: number, list: readonly PlaylistOfTrack[]): Promise<void> {
    const selecting = store.select(position);
    http.expectOne(`/api/playlists/p-1/items/${position}/playlists`).flush(list);
    await selecting;
  }

  /** Switches to mode Playlists with track 1 selected: its suggestions were loaded, its playlists come now. */
  async function inPlaylistsMode(list: readonly PlaylistOfTrack[] = [afterglow, earlier]): Promise<void> {
    const selecting = store.select(1);
    http.expectOne('/api/playlists/p-1/items/1/suggestions').flush(suggestions([]));
    await selecting;
    const switching = store.setMode('playlists');
    http.expectOne('/api/playlists/p-1/items/1/playlists').flush(list);
    await switching;
  }

  const earlierSet = (): PlaylistDetail => ({
    id: 'p-3',
    name: 'Perjantaitanssit 12.9.2025',
    snapshotId: 'e1',
    editable: true,
    holdsOtherEntries: false, itemsKnown: true,
    otherEntries: [],
    items: [item(7, 'Ember Path'), item(8, 'Copper Wire'), item(9, 'Basalt Choir'), item(10, 'Iron Lattice')],
  });

  async function opened(): Promise<void> {
    const opening = store.togglePlaylist('p-3');
    http.expectOne({ method: 'GET', url: '/api/playlists/p-3' }).flush(earlierSet());
    await opening;
  }

  it('counts the matches of the active mode, once they are there; Search has none', async () => {
    expect(store.matchCount()).toBeNull();
    const selecting = store.select(1);
    expect(store.matchCount()).toBeNull();
    http.expectOne('/api/playlists/p-1/items/1/suggestions').flush(suggestions([suggestion('Track P', '8A', 110, 2026)]));
    await selecting;
    expect(store.matchCount()).toBe(1);

    const switching = store.setMode('playlists');
    expect(store.matchCount()).toBeNull();
    http.expectOne('/api/playlists/p-1/items/1/playlists').flush([afterglow, earlier]);
    await switching;
    expect(store.matchCount()).toBe(2);

    await store.setMode('search');
    expect(store.matchCount()).toBeNull();
  });

  it('starts in mode Suggestions', () => {
    expect(store.mode()).toBe('suggestions');
    expect(store.playlistsOfTrack()).toBeNull();
    expect(store.openedId()).toBeNull();
    expect(store.showAll()).toBe(false);
  });

  it('a mode chosen before a selection is only noted, and the first selection loads that mode', async () => {
    await store.setMode('playlists');
    expect(store.mode()).toBe('playlists');
    http.expectNone((request) => request.url.includes('/items/'));

    await selectedInPlaylists(1, [afterglow]);

    expect(store.playlistsOfTrack()).toEqual([afterglow]);
  });

  it('in mode Playlists a selection loads the playlists of the track, not its suggestions', async () => {
    await store.setMode('playlists');

    const selecting = store.select(1);
    expect(store.playlistsOfTrack()).toBeNull();
    http.expectNone('/api/playlists/p-1/items/1/suggestions');
    http.expectOne({ method: 'GET', url: '/api/playlists/p-1/items/1/playlists' }).flush([earlier, afterglow]);
    await selecting;

    expect(store.playlistsOfTrack()).toEqual([earlier, afterglow]);
    expect(store.playlistsError()).toBeNull();
  });

  it('switching mode loads the other mode once for the selected track, and keeps what it has', async () => {
    await inPlaylistsMode();
    expect(store.playlistsOfTrack()).toEqual([afterglow, earlier]);

    await store.setMode('suggestions'); // its suggestions are there from the selection
    await store.setMode('playlists');

    expect(store.playlistsOfTrack()).toEqual([afterglow, earlier]);
  });

  it('switching to Suggestions loads them when the selection was made in mode Playlists', async () => {
    await store.setMode('playlists');
    await selectedInPlaylists(1, [afterglow]);

    const switching = store.setMode('suggestions');
    http.expectOne('/api/playlists/p-1/items/1/suggestions').flush(suggestions([]));
    await switching;

    expect(store.suggestions()).not.toBeNull();
  });

  it('choosing the mode the DJ is in keeps the candidate', async () => {
    await store.setMode('playlists');
    await selectedInPlaylists(1, [afterglow]);
    store.setCandidate({ title: 'Basalt Choir', source: 'fake', reference: 'ref-Basalt Choir' });

    await store.setMode('playlists');

    expect(store.candidate()?.title).toBe('Basalt Choir');
  });

  it('choosing the mode the DJ is in loads nothing again', async () => {
    await store.setMode('playlists');
    await selectedInPlaylists(1, [afterglow]);

    await store.setMode('playlists');

    http.expectNone((request) => request.url.includes('/items/'));
  });

  it('choosing Suggestions while they are loaded loads nothing again', async () => {
    const selecting = store.select(1);
    http.expectOne('/api/playlists/p-1/items/1/suggestions').flush(suggestions([]));
    await selecting;

    await store.setMode('suggestions');

    http.expectNone((request) => request.url.includes('/items/'));
  });

  it('knows which tracks the source playlist holds, by source and reference', () => {
    expect(store.isInSource(item(0, 'Warm Field'))).toBe(true);
    expect(store.isInSource(item(9, 'Basalt Choir'))).toBe(false);
    expect(store.isInSource({ ...item(0, 'Warm Field'), source: 'spotify' })).toBe(false);
    expect(store.isInSource({ ...item(0, 'Warm Field'), reference: 'Warm Field' })).toBe(false);
  });

  it('the mode change drops the candidate', async () => {
    await inPlaylistsMode();
    store.setCandidate(item(9, 'Basalt Choir'));

    await store.setMode('suggestions');

    expect(store.candidate()).toBeNull();
  });

  it('drops the answer for an earlier selection', async () => {
    await store.setMode('playlists');
    const first = store.select(0);
    const late = http.expectOne('/api/playlists/p-1/items/0/playlists');
    const second = store.select(1);
    http.expectOne('/api/playlists/p-1/items/1/playlists').flush([earlier]);
    await second;
    late.flush([afterglow]);
    await first;

    expect(store.playlistsOfTrack()).toEqual([earlier]);
  });

  it('keeps the request id of a failed load, and the next selection clears it', async () => {
    await store.setMode('playlists');
    const failing = store.select(1);
    http.expectOne('/api/playlists/p-1/items/1/playlists').flush({ error: 'x', requestId: 'r-9' }, { status: 500, statusText: 'Error' });
    await failing;
    expect(store.playlistsError()).toEqual({ requestId: 'r-9' });
    expect(store.playlistsOfTrack()).toBeNull();

    await selectedInPlaylists(0, []);

    expect(store.playlistsError()).toBeNull();
  });

  it('drops a failure for an earlier selection', async () => {
    await store.setMode('playlists');
    const first = store.select(0);
    const late = http.expectOne('/api/playlists/p-1/items/0/playlists');
    await selectedInPlaylists(1, [earlier]);
    late.flush({ error: 'x', requestId: 'r-1' }, { status: 500, statusText: 'Error' });
    await first;

    expect(store.playlistsError()).toBeNull();
  });

  it('opens a playlist, loads it whole, and closes it with a second click', async () => {
    await inPlaylistsMode();

    const opening = store.togglePlaylist('p-3');
    expect(store.openedId()).toBe('p-3');
    expect(store.opened()).toBeNull();
    http.expectOne({ method: 'GET', url: '/api/playlists/p-3' }).flush(earlierSet());
    await opening;
    expect(store.opened()?.items).toHaveLength(4);
    expect(store.openedPosition()).toBe(8);

    await store.togglePlaylist('p-3');

    expect(store.openedId()).toBeNull();
    expect(store.opened()).toBeNull();
    expect(store.openedPosition()).toBeNull();
  });

  it('opening another playlist replaces the open one, and starts with the window again', async () => {
    await inPlaylistsMode();
    await opened();
    store.showAllTracks();
    expect(store.showAll()).toBe(true);

    const other = store.togglePlaylist('p-2');
    expect(store.showAll()).toBe(false);
    expect(store.opened()).toBeNull();
    http.expectOne('/api/playlists/p-2').flush({ ...earlierSet(), id: 'p-2' });
    await other;

    expect(store.openedId()).toBe('p-2');
    expect(store.openedPosition()).toBe(1);
  });

  it('an answer for a playlist the DJ has closed meanwhile is dropped', async () => {
    await inPlaylistsMode();
    const opening = store.togglePlaylist('p-3');
    const late = http.expectOne('/api/playlists/p-3');
    await store.togglePlaylist('p-3');
    late.flush(earlierSet());
    await opening;

    expect(store.opened()).toBeNull();
    expect(store.openedId()).toBeNull();
  });

  it('keeps the request id when the opened playlist cannot be loaded, until the DJ opens another', async () => {
    await inPlaylistsMode();
    const opening = store.togglePlaylist('p-3');
    http.expectOne('/api/playlists/p-3').flush({ error: 'x', requestId: 'r-4' }, { status: 500, statusText: 'Error' });
    await opening;
    expect(store.openedError()).toEqual({ requestId: 'r-4' });

    const next = store.togglePlaylist('p-2');
    expect(store.openedError()).toBeNull();
    http.expectOne('/api/playlists/p-2').flush(earlierSet());
    await next;
  });

  it('closing a playlist that failed to load clears its failure', async () => {
    await inPlaylistsMode();
    const opening = store.togglePlaylist('p-3');
    http.expectOne('/api/playlists/p-3').flush({ error: 'x', requestId: 'r-4' }, { status: 500, statusText: 'Error' });
    await opening;

    await store.togglePlaylist('p-3');

    expect(store.openedId()).toBeNull();
    expect(store.openedError()).toBeNull();
  });

  it('a failure for a playlist the DJ has left is dropped', async () => {
    await inPlaylistsMode();
    const opening = store.togglePlaylist('p-3');
    const late = http.expectOne('/api/playlists/p-3');
    await store.togglePlaylist('p-3');
    late.flush({ error: 'x', requestId: 'r-5' }, { status: 500, statusText: 'Error' });
    await opening;

    expect(store.openedError()).toBeNull();
  });

  it('a new selection closes the opened playlist', async () => {
    await inPlaylistsMode();
    await opened();
    store.showAllTracks();

    await selectedInPlaylists(2, [earlier]);

    expect(store.openedId()).toBeNull();
    expect(store.opened()).toBeNull();
    expect(store.showAll()).toBe(false);
  });

  /** Takes Basalt Choir of the opened playlist as the candidate and inserts it below the selected track (position 1). */
  async function takenOver(newList: readonly PlaylistOfTrack[]): Promise<void> {
    store.setCandidate(store.opened()?.items[2] ?? item(0, 'missing'));
    const inserting = store.insert('below');
    const post = http.expectOne({ method: 'POST', url: '/api/commands/insert-track' });
    expect(post.request.body).toEqual({ playlistId: 'p-1', snapshotId: 's1', position: 2, source: 'fake', reference: 'ref-Basalt Choir' });
    post.flush(null, { status: 204, statusText: 'No Content' });
    await settled();
    http
      .expectOne({ method: 'GET', url: '/api/playlists/p-1' })
      .flush({ ...playlist([item(0, 'Warm Field'), item(1, 'Copper Wire'), item(2, 'Basalt Choir'), item(3, 'Kinetic Bloom')]), snapshotId: 's2' });
    await settled();
    http.expectOne('/api/playlists/p-1/items/2/playlists').flush(newList);
    await inserting;
  }

  it('an insert from the opened playlist selects the inserted track and keeps the playlist open around it', async () => {
    await inPlaylistsMode();
    await opened();
    expect(store.openedPosition()).toBe(8);

    await takenOver([afterglow, { ...earlier, position: 9 }]);

    expect(store.selectedItem()?.title).toBe('Basalt Choir');
    expect(store.candidate()).toBeNull();
    expect(store.openedId()).toBe('p-3');
    expect(store.opened()?.items).toHaveLength(4);
    expect(store.openedPosition()).toBe(9);
  });

  it('keeps showing everything when the DJ took over a sequence from the whole playlist', async () => {
    await inPlaylistsMode();
    await opened();
    store.showAllTracks();

    await takenOver([earlier]);

    expect(store.showAll()).toBe(true);
  });

  it('closes the opened playlist when the inserted track is not in it', async () => {
    await inPlaylistsMode();
    await opened();

    await takenOver([afterglow]);

    expect(store.openedId()).toBeNull();
    expect(store.opened()).toBeNull();
    expect(store.showAll()).toBe(false);
  });

  it('keeps the opened playlist while the playlists of the inserted track are on their way', async () => {
    await inPlaylistsMode();
    await opened();
    store.setCandidate(item(9, 'Basalt Choir'));

    const inserting = store.insert('below');
    http.expectOne('/api/commands/insert-track').flush(null, { status: 204, statusText: 'No Content' });
    await settled();
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Warm Field'), item(1, 'Copper Wire'), item(2, 'Basalt Choir')]));
    await settled();

    expect(store.openedId()).toBe('p-3');
    expect(store.playlistsOfTrack()).toBeNull();
    expect(store.openedPosition()).toBeNull();
    http.expectOne('/api/playlists/p-1/items/2/playlists').flush([earlier]);
    await inserting;
  });

  it('a refused insert keeps the opened playlist and the selection', async () => {
    await inPlaylistsMode();
    await opened();
    store.setCandidate(item(9, 'Basalt Choir'));

    const inserting = store.insert('below');
    http.expectOne('/api/commands/insert-track').flush({ error: 'change_refused', requestId: 'r-2' }, { status: 409, statusText: 'Conflict' });
    await settled();
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Warm Field'), item(1, 'Copper Wire'), item(2, 'Kinetic Bloom')]));
    await inserting;

    expect(store.changeError()?.code).toBe('change_refused');
    expect(store.openedId()).toBe('p-3');
    expect(store.selected()).toBe(1);
    expect(store.candidate()?.title).toBe('Basalt Choir');
  });

  async function onlyTrackRemoved(): Promise<void> {
    const removing = store.remove(0);
    await settled();
    http.expectOne('/api/commands/remove-track').flush(null, { status: 204, statusText: 'No Content' });
    await settled();
    http.expectOne('/api/playlists/p-1').flush(playlist([]));
    await removing;
  }

  async function withOnlyTrack(): Promise<void> {
    const reopening = store.open('p-1');
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Warm Field')]));
    await reopening;
  }

  it('removing the only track leaves no playlists and no opened playlist', async () => {
    await withOnlyTrack();
    await inPlaylistsModeAt(0);
    await opened();

    await onlyTrackRemoved();

    expect(store.selected()).toBeNull();
    expect(store.playlistsOfTrack()).toBeNull();
    expect(store.openedId()).toBeNull();
    expect(store.opened()).toBeNull();
  });

  it('an answer still on its way when the only track is removed is dropped', async () => {
    await withOnlyTrack();
    await store.setMode('playlists');
    const selecting = store.select(0);
    const late = http.expectOne('/api/playlists/p-1/items/0/playlists');

    await onlyTrackRemoved();
    late.flush([earlier]);
    await selecting;

    expect(store.playlistsOfTrack()).toBeNull();
  });

  async function inPlaylistsModeAt(position: number): Promise<void> {
    await store.setMode('playlists');
    await selectedInPlaylists(position, [afterglow, earlier]);
  }
});
