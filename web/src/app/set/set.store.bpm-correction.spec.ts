import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { PlayerStore } from '../player/player.store';
import { SetStore } from './set.store';
import { NO_RECENT, item, playlist, suggestion, suggestions } from './set.testing';

describe('SetStore, BPM correction', () => {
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

  const half = item(1, 'Copper Wire', '8A', 56.06);
  const doubled = item(1, 'Copper Wire', '8A', 112.11, [], 2);

  async function opened(): Promise<void> {
    const opening = store.open('p-1');
    http.expectOne({ method: 'GET', url: '/api/playlists/p-1' }).flush(playlist([item(0, 'Warm Field'), half]));
    await opening;
  }

  async function selected(position: number): Promise<void> {
    const selecting = store.select(position);
    http.expectOne(`/api/playlists/p-1/items/${position}/suggestions`).flush(suggestions([suggestion('Iron Lattice', '9A', 117.02, 2025)]));
    await selecting;
  }

  it('sends their factor, then shows the source playlist and the suggestions as the API has them now', async () => {
    await opened();
    await selected(1);
    store.setCandidate(suggestion('Iron Lattice', '9A', 117.02, 2025));

    const correcting = store.correctBpm('rec-Copper Wire', 2);
    expect(store.correcting()).toBe(true);
    const sent = http.expectOne({ method: 'POST', url: '/api/commands/correct-bpm' });
    expect(sent.request.body).toEqual({ recordingId: 'rec-Copper Wire', factor: 2 });
    sent.flush(null, { status: 204, statusText: 'No Content' });
    await settled();
    http.expectOne({ method: 'GET', url: '/api/playlists/p-1' }).flush(playlist([item(0, 'Warm Field'), doubled]));
    http.expectOne('/api/playlists/p-1/items/1/suggestions').flush(suggestions([suggestion('Basalt Choir', '8A', 112.02, 2025)]));
    await correcting;

    expect(store.correcting()).toBe(false);
    expect(store.selectedItem()).toEqual(doubled);
    expect(store.suggestions()?.suggestions.map((s) => s.title)).toEqual(['Basalt Choir']);
    expect(store.candidate()?.title).toBe('Iron Lattice'); // the selection and the candidate stay
    expect(store.correctionError()).toBeNull();
  });

  it('rereads an opened playlist in mode Playlists and drops the hidden suggestions, so they load fresh in mode Suggestions', async () => {
    await opened();
    await selected(1);
    const switching = store.setMode('playlists');
    http.expectOne('/api/playlists/p-1/items/1/playlists').flush([{ id: 'p-3', name: 'Flowing 2026', position: 0, trackCount: 1 }]);
    await switching;
    const opening = store.togglePlaylist('p-3');
    http.expectOne({ method: 'GET', url: '/api/playlists/p-3' }).flush({ ...playlist([item(0, 'Copper Wire', '8A', 56.06)]), id: 'p-3' });
    await opening;

    const correcting = store.correctBpm('rec-Copper Wire', 2);
    http.expectOne('/api/commands/correct-bpm').flush(null, { status: 204, statusText: 'No Content' });
    await settled();
    http.expectOne({ method: 'GET', url: '/api/playlists/p-1' }).flush(playlist([item(0, 'Warm Field'), doubled]));
    http.expectOne({ method: 'GET', url: '/api/playlists/p-3' }).flush({ ...playlist([item(0, 'Copper Wire', '8A', 112.11, [], 2)]), id: 'p-3' });
    await correcting;

    expect(store.opened()?.items[0]?.bpm).toBe(112.11);
    expect(store.suggestions()).toBeNull();
    const back = store.setMode('suggestions');
    http.expectOne('/api/playlists/p-1/items/1/suggestions').flush(suggestions([]));
    await back;
  });

  it('keeps the bar in step: the track that plays shows its corrected BPM', async () => {
    await opened();
    const player = TestBed.inject(PlayerStore);
    const playing = player.play({ ...half, inLibrary: true });
    http.expectOne('/api/commands/play').flush(null, { status: 204, statusText: 'No Content' });
    await playing;

    const correcting = store.correctBpm('rec-Copper Wire', 2);
    http.expectOne('/api/commands/correct-bpm').flush(null, { status: 204, statusText: 'No Content' });
    await settled();
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Warm Field'), doubled]));
    await correcting;

    expect(player.track()).toMatchObject({ title: 'Copper Wire', bpm: 112.12, bpmFactor: 2 });
    player.freeze();
  });

  it('keeps the request id of a refused correction and reads nothing again', async () => {
    await opened();

    const correcting = store.correctBpm('rec-Copper Wire', 0.5);
    http.expectOne('/api/commands/correct-bpm').flush({ error: 'internal_error', requestId: 'r-9' }, { status: 500, statusText: 'Server Error' });
    await correcting;

    expect(store.correctionError()).toEqual({ requestId: 'r-9' });
    expect(store.correcting()).toBe(false);
    expect(store.selectedItem()).toBeNull();
  });

  it('forgets an earlier refusal when the DJ corrects again', async () => {
    await opened();
    const refused = store.correctBpm('rec-Copper Wire', 2);
    http.expectOne('/api/commands/correct-bpm').flush({ error: 'internal_error', requestId: 'r-9' }, { status: 500, statusText: 'Server Error' });
    await refused;

    const correcting = store.correctBpm('rec-Copper Wire', 2);
    expect(store.correctionError()).toBeNull();
    http.expectOne('/api/commands/correct-bpm').flush(null, { status: 204, statusText: 'No Content' });
    await settled();
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Warm Field'), doubled]));
    await correcting;
  });

  it('sends one correction at a time: a second click while one is on its way sends nothing', async () => {
    await opened();

    const correcting = store.correctBpm('rec-Copper Wire', 2);
    await store.correctBpm('rec-Warm Field', 2);
    http.expectOne('/api/commands/correct-bpm').flush(null, { status: 204, statusText: 'No Content' });
    await settled();
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Warm Field'), doubled]));
    await correcting;
  });

  it('leaves a source playlist that changed meanwhile to the refresh that changed it', async () => {
    await opened();
    const shown = store.playlist();

    const correcting = store.correctBpm('rec-Copper Wire', 2);
    http.expectOne('/api/commands/correct-bpm').flush(null, { status: 204, statusText: 'No Content' });
    await settled();
    http.expectOne('/api/playlists/p-1').flush({ ...playlist([item(0, 'Warm Field'), doubled]), snapshotId: 's2' });
    await correcting;

    expect(store.playlist()).toBe(shown);
  });

  it('reads no list before a playlist is open', async () => {
    const correcting = store.correctBpm('rec-Copper Wire', 2);
    http.expectOne('/api/commands/correct-bpm').flush(null, { status: 204, statusText: 'No Content' });
    await correcting;

    expect(store.correctionError()).toBeNull();
    expect(store.refreshError()).toBeNull();
    expect(store.playlist()).toBeNull();
  });

  it('keeps a source playlist read meanwhile: the answer of the correction is not newer', async () => {
    await opened();

    const correcting = store.correctBpm('rec-Copper Wire', 2);
    http.expectOne('/api/commands/correct-bpm').flush(null, { status: 204, statusText: 'No Content' });
    await settled();
    const reopening = store.open('p-1');
    const [reread, reopened] = http.match('/api/playlists/p-1');
    reopened?.flush(playlist([item(0, 'Warm Field'), doubled, item(2, 'Tide Pool')]));
    await reopening;
    reread?.flush(playlist([item(0, 'Warm Field'), doubled]));
    await correcting;

    expect(store.playlist()?.items.map((i) => i.title)).toEqual(['Warm Field', 'Copper Wire', 'Tide Pool']);
  });

  it('leaves an opened playlist closed when the DJ closed it meanwhile', async () => {
    await opened();
    await selected(1);
    const switching = store.setMode('playlists');
    http.expectOne('/api/playlists/p-1/items/1/playlists').flush([{ id: 'p-3', name: 'Flowing 2026', position: 0, trackCount: 1 }]);
    await switching;
    const opening = store.togglePlaylist('p-3');
    http.expectOne('/api/playlists/p-3').flush({ ...playlist([item(0, 'Copper Wire', '8A', 56.06)]), id: 'p-3' });
    await opening;

    const correcting = store.correctBpm('rec-Copper Wire', 2);
    http.expectOne('/api/commands/correct-bpm').flush(null, { status: 204, statusText: 'No Content' });
    await settled();
    await store.togglePlaylist('p-3');
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Warm Field'), doubled]));
    http.expectOne('/api/playlists/p-3').flush({ ...playlist([item(0, 'Copper Wire', '8A', 112.11, [], 2)]), id: 'p-3' });
    await correcting;

    expect(store.openedId()).toBeNull();
    expect(store.opened()).toBeNull();
  });

  it('sends no correction while a refresh is on its way: its read would hide the newer playlist of the refresh', async () => {
    await opened();
    const refreshing = store.refresh();
    expect(store.correctionWaits()).toBe(true);

    await store.correctBpm('rec-Copper Wire', 2);

    http.expectNone('/api/commands/correct-bpm');
    expect(store.correcting()).toBe(false);
    http.expectOne('/api/commands/refresh-source-playlist').flush(null, { status: 204, statusText: 'No Content' });
    await settled();
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Warm Field'), half]));
    await refreshing;
    expect(store.correctionWaits()).toBe(false);
  });

  it('sends no correction while a change is on its way', async () => {
    await opened();
    const removing = store.remove(0);
    expect(store.correctionWaits()).toBe(true);

    await store.correctBpm('rec-Copper Wire', 2);

    http.expectNone('/api/commands/correct-bpm');
    http.expectOne('/api/commands/remove-track').flush(null, { status: 204, statusText: 'No Content' });
    await settled();
    http.expectOne('/api/playlists/p-1').flush(playlist([half]));
    await removing;
  });

  it('holds a refresh asked for during a correction and runs it after, so the newer playlist of the refresh stays', async () => {
    await opened();
    const correcting = store.correctBpm('rec-Copper Wire', 2);
    expect(store.correctionWaits()).toBe(true);

    await store.refresh();
    http.expectNone('/api/commands/refresh-source-playlist');
    expect(store.refreshing()).toBe(false);

    http.expectOne('/api/commands/correct-bpm').flush(null, { status: 204, statusText: 'No Content' });
    await settled();
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Warm Field'), doubled]));
    await settled();
    expect(store.refreshing()).toBe(true);
    http.expectOne('/api/commands/refresh-source-playlist').flush(null, { status: 204, statusText: 'No Content' });
    await settled();
    http.expectOne('/api/playlists/p-1').flush({ ...playlist([doubled]), snapshotId: 's2' });
    await correcting;

    expect(store.playlist()?.snapshotId).toBe('s2');
    expect(store.playlist()?.items.map((i) => i.title)).toEqual(['Copper Wire']);
    expect(store.refreshing()).toBe(false);
  });

  it('reports a source playlist it cannot read again as a failed refresh, not as a refused correction', async () => {
    await opened();
    const correcting = store.correctBpm('rec-Copper Wire', 2);
    http.expectOne('/api/commands/correct-bpm').flush(null, { status: 204, statusText: 'No Content' });
    await settled();
    http.expectOne('/api/playlists/p-1').flush({ error: 'internal_error', requestId: 'req-9' }, { status: 500, statusText: 'Server Error' });
    await correcting;

    expect(store.refreshError()).toEqual({ requestId: 'req-9', retryAt: null });
    expect(store.correctionError()).toBeNull();
    expect(store.playlist()?.items.map((i) => i.bpm)).toEqual([112.11, 56.06]); // the list stays
    expect(store.correcting()).toBe(false);
  });

  it('reports an opened playlist it cannot read again as its load would', async () => {
    await opened();
    await selected(1);
    const switching = store.setMode('playlists');
    http.expectOne('/api/playlists/p-1/items/1/playlists').flush([{ id: 'p-3', name: 'Flowing 2026', position: 0, trackCount: 1 }]);
    await switching;
    const opening = store.togglePlaylist('p-3');
    http.expectOne('/api/playlists/p-3').flush({ ...playlist([item(0, 'Copper Wire', '8A', 56.06)]), id: 'p-3' });
    await opening;

    const correcting = store.correctBpm('rec-Copper Wire', 2);
    http.expectOne('/api/commands/correct-bpm').flush(null, { status: 204, statusText: 'No Content' });
    await settled();
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Warm Field'), doubled]));
    http.expectOne('/api/playlists/p-3').flush({ error: 'internal_error', requestId: 'req-4' }, { status: 500, statusText: 'Server Error' });
    await correcting;

    expect(store.openedError()).toEqual({ requestId: 'req-4' });
    expect(store.correctionError()).toBeNull();
    expect(store.refreshError()).toBeNull();
  });

  it('says nothing about an opened playlist the DJ closed meanwhile that it cannot read again', async () => {
    await opened();
    await selected(1);
    const switching = store.setMode('playlists');
    http.expectOne('/api/playlists/p-1/items/1/playlists').flush([{ id: 'p-3', name: 'Flowing 2026', position: 0, trackCount: 1 }]);
    await switching;
    const opening = store.togglePlaylist('p-3');
    http.expectOne('/api/playlists/p-3').flush({ ...playlist([item(0, 'Copper Wire', '8A', 56.06)]), id: 'p-3' });
    await opening;

    const correcting = store.correctBpm('rec-Copper Wire', 2);
    http.expectOne('/api/commands/correct-bpm').flush(null, { status: 204, statusText: 'No Content' });
    await settled();
    await store.togglePlaylist('p-3');
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Warm Field'), doubled]));
    http.expectOne('/api/playlists/p-3').flush({ error: 'internal_error', requestId: 'req-4' }, { status: 500, statusText: 'Server Error' });
    await correcting;

    expect(store.openedError()).toBeNull();
  });
});
