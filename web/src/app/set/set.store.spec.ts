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

  it('selects nothing before the playlist is open', async () => {
    await store.select(0);

    expect(store.selected()).toBeNull();
    expect(store.selectedItem()).toBeNull();
    http.expectNone('/api/playlists/p-1/items/0/suggestions');
  });
});
