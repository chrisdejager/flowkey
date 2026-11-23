import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { SetStore } from './set.store';
import { item, playlist, suggestion, suggestions } from './set.testing';

describe('SetStore', () => {
  let store: SetStore;
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [SetStore, provideHttpClient(), provideHttpClientTesting()] });
    store = TestBed.inject(SetStore);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => {
    http.verify();
  });

  /** Lets the store's awaits run, so its next request is out. */
  async function settled(): Promise<void> {
    await new Promise((resolve) => setTimeout(resolve));
  }

  async function opened(): Promise<void> {
    const opening = store.open('p-1');
    http.expectOne({ method: 'GET', url: '/api/playlists/p-1' }).flush(playlist([item(0, 'Warm Field'), item(1, 'Copper Wire')]));
    await opening;
  }

  it('opens the playlist with nothing selected', async () => {
    expect(store.playlist()).toBeNull();

    await opened();

    expect(store.playlist()?.items.map((i) => i.title)).toEqual(['Warm Field', 'Copper Wire']);
    expect(store.selected()).toBeNull();
    expect(store.selectedItem()).toBeNull();
    expect(store.failure()).toBeNull();
  });

  it('keeps the request id of a failed open', async () => {
    const opening = store.open('p-1');
    http.expectOne('/api/playlists/p-1').flush({ error: 'unknown_playlist', requestId: 'r-1' }, { status: 404, statusText: 'Not Found' });
    await opening;

    expect(store.failure()).toEqual({ requestId: 'r-1' });
    expect(store.playlist()).toBeNull();
  });

  it('selecting a track loads its suggestions', async () => {
    await opened();

    const selecting = store.select(1);
    expect(store.selected()).toBe(1);
    expect(store.selectedItem()?.title).toBe('Copper Wire');
    expect(store.suggestions()).toBeNull();
    http.expectOne({ method: 'GET', url: '/api/playlists/p-1/items/1/suggestions' }).flush(suggestions([suggestion('Iron Lattice', '9A', 117.02, 2025)]));
    await selecting;

    expect(store.suggestions()?.suggestions.map((s) => s.title)).toEqual(['Iron Lattice']);
  });

  it('drops the answer for an earlier selection', async () => {
    await opened();

    const first = store.select(0);
    const second = store.select(1);
    const [forFirst, forSecond] = [
      http.expectOne('/api/playlists/p-1/items/0/suggestions'),
      http.expectOne('/api/playlists/p-1/items/1/suggestions'),
    ];
    forSecond.flush(suggestions([suggestion('For Copper Wire', '8A', 112, 2025)]));
    await second;
    forFirst.flush(suggestions([suggestion('For Warm Field', '5A', 101, 2025)]));
    await first;

    expect(store.suggestions()?.suggestions.map((s) => s.title)).toEqual(['For Copper Wire']);
  });

  it('a new selection clears the old suggestions and failure', async () => {
    await opened();
    const loading = store.select(0);
    http.expectOne('/api/playlists/p-1/items/0/suggestions').flush(suggestions([suggestion('For Warm Field', '5A', 101, 2025)]));
    await loading;

    const failing = store.select(1);
    expect(store.suggestions()).toBeNull();
    http.expectOne('/api/playlists/p-1/items/1/suggestions').flush({ error: 'x', requestId: 'r-2' }, { status: 500, statusText: 'Error' });
    await failing;
    expect(store.suggestionsError()).toEqual({ requestId: 'r-2' });

    const again = store.select(0);
    expect(store.suggestionsError()).toBeNull();
    http.expectOne('/api/playlists/p-1/items/0/suggestions').flush(suggestions([]));
    await again;
  });

  it('drops a failure for an earlier selection', async () => {
    await opened();

    const first = store.select(0);
    const second = store.select(1);
    const forFirst = http.expectOne('/api/playlists/p-1/items/0/suggestions');
    http.expectOne('/api/playlists/p-1/items/1/suggestions').flush(suggestions([]));
    await second;
    forFirst.flush({ error: 'x', requestId: 'r-3' }, { status: 500, statusText: 'Error' });
    await first;

    expect(store.suggestionsError()).toBeNull();
    expect(store.suggestions()?.suggestions).toEqual([]);
  });

  /** Copper Wire (position 1) selected, Basalt Choir the candidate. */
  async function withACandidate(): Promise<void> {
    await opened();
    const selecting = store.select(1);
    http.expectOne('/api/playlists/p-1/items/1/suggestions').flush(suggestions([suggestion('Basalt Choir', '8A', 111, 2025)]));
    await selecting;
    store.setCandidate(suggestion('Basalt Choir', '8A', 111, 2025));
  }

  it('a click on a suggestion makes it the candidate; a new selection clears it', async () => {
    await withACandidate();
    expect(store.candidate()?.title).toBe('Basalt Choir');

    const selecting = store.select(0);
    expect(store.candidate()).toBeNull();
    http.expectOne('/api/playlists/p-1/items/0/suggestions').flush(suggestions([]));
    await selecting;
  });

  it("insert('below') posts position + 1 and selects the inserted track, without a candidate", async () => {
    await withACandidate();

    const inserting = store.insert('below');
    expect(store.inserting()).toBe(true);
    const post = http.expectOne({ method: 'POST', url: '/api/commands/insert-track' });
    expect(post.request.body).toEqual({ playlistId: 'p-1', snapshotId: 's1', position: 2, source: 'fake', reference: 'ref-Basalt Choir' });
    post.flush(null, { status: 204, statusText: 'No Content' });
    await settled();
    http
      .expectOne({ method: 'GET', url: '/api/playlists/p-1' })
      .flush({ ...playlist([item(0, 'Warm Field'), item(1, 'Copper Wire'), item(2, 'Basalt Choir')]), snapshotId: 's2' });
    await settled();
    http.expectOne('/api/playlists/p-1/items/2/suggestions').flush(suggestions([suggestion('Iron Lattice', '9A', 117.02, 2025)]));
    await inserting;

    expect(store.playlist()?.snapshotId).toBe('s2');
    expect(store.selected()).toBe(2);
    expect(store.selectedItem()?.title).toBe('Basalt Choir');
    expect(store.candidate()).toBeNull();
    expect(store.inserting()).toBe(false);
    expect(store.insertError()).toBeNull();
    expect(store.suggestions()?.suggestions.map((s) => s.title)).toEqual(['Iron Lattice']);
  });

  it("insert('above') posts the selected position", async () => {
    await withACandidate();

    void store.insert('above');
    expect(http.expectOne('/api/commands/insert-track').request.body).toMatchObject({ position: 1 });
  });

  it('a second click while inserting sends nothing', async () => {
    await withACandidate();

    void store.insert('below');
    await store.insert('above');

    expect(http.match('/api/commands/insert-track')).toHaveLength(1);
  });

  it('inserts nothing before the playlist is open, without a selection or without a candidate', async () => {
    store.setCandidate(suggestion('Basalt Choir', '8A', 111, 2025));
    await store.insert('below');
    await opened();
    await store.insert('below');
    const selecting = store.select(1); // clears the candidate
    http.expectOne('/api/playlists/p-1/items/1/suggestions').flush(suggestions([]));
    await selecting;
    await store.insert('below');

    http.expectNone('/api/commands/insert-track');
  });

  it('a refused change shows the error and reloads the playlist as the source has it', async () => {
    await withACandidate();

    const inserting = store.insert('below');
    http.expectOne('/api/commands/insert-track').flush({ error: 'change_refused', requestId: 'r-5' }, { status: 409, statusText: 'Conflict' });
    await settled();
    http.expectOne('/api/playlists/p-1').flush({ ...playlist([item(0, 'Copper Wire')]), snapshotId: 's3' });
    await inserting;

    expect(store.insertError()).toEqual({ code: 'change_refused', requestId: 'r-5' });
    expect(store.playlist()?.snapshotId).toBe('s3');
    expect(store.inserting()).toBe(false);
    expect(store.candidate()?.title).toBe('Basalt Choir');
  });

  it('a failure without a code keeps the request id and the next insert clears it', async () => {
    await withACandidate();

    const failing = store.insert('below');
    http.expectOne('/api/commands/insert-track').flush(null, { status: 502, statusText: 'Bad Gateway' });
    await settled();
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Warm Field'), item(1, 'Copper Wire')]));
    await failing;
    expect(store.insertError()).toEqual({ code: null, requestId: null });

    void store.insert('below');
    expect(store.insertError()).toBeNull();
    http.expectOne('/api/commands/insert-track');
  });

  it('a new selection clears the insert error', async () => {
    await withACandidate();
    const failing = store.insert('below');
    http.expectOne('/api/commands/insert-track').flush({ error: 'playlist_changed', requestId: 'r-6' }, { status: 409, statusText: 'Conflict' });
    await settled();
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Warm Field'), item(1, 'Copper Wire')]));
    await failing;
    expect(store.insertError()?.code).toBe('playlist_changed');

    void store.select(0);
    expect(store.insertError()).toBeNull();
    http.expectOne('/api/playlists/p-1/items/0/suggestions');
  });

  it('selects nothing before the playlist is open', async () => {
    await store.select(0);

    expect(store.selected()).toBeNull();
    expect(store.selectedItem()).toBeNull();
    http.expectNone('/api/playlists/p-1/items/0/suggestions');
  });
});
