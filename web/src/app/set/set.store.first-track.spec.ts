import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { PlaylistDetail } from '../api/types';
import { SetStore } from './set.store';
import { NO_RECENT, found, item, playlist, suggestions } from './set.testing';

/** Starting a set (US11): the first track of an empty playlist. */
describe('SetStore, the first track', () => {
  let store: SetStore;
  let http: HttpTestingController;

  const trackA = found('Track A');

  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [SetStore, provideHttpClient(), provideHttpClientTesting(), NO_RECENT] });
    store = TestBed.inject(SetStore);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => {
    http.verify();
  });

  async function open(detail: PlaylistDetail): Promise<void> {
    const opening = store.open('p-1');
    http.expectOne('/api/playlists/p-1').flush(detail);
    await opening;
  }

  async function settled(): Promise<void> {
    await new Promise((resolve) => setTimeout(resolve));
  }

  it('knows an empty playlist: no tracks, no other entries, and not one whose tracks are closed', async () => {
    expect(store.empty()).toBe(false);
    await open(playlist([]));
    expect(store.empty()).toBe(true);
    await open(playlist([], false));
    expect(store.empty()).toBe(true);
    await open(playlist([item(0, 'Warm Field')]));
    expect(store.empty()).toBe(false);
    await open(playlist([], false, true, [{ sourcePosition: 0, kind: 'episode', name: 'Breathwork 12', by: null }]));
    expect(store.empty()).toBe(false);
    await open({ ...playlist([], false), itemsKnown: false });
    expect(store.empty()).toBe(false);
  });

  it('is inserted at the start and selected, with its suggestions, whatever mode was on', async () => {
    await open(playlist([]));
    await store.setMode('search');

    const inserting = store.insertFirst(trackA);
    expect(store.changing()).toBe(true);
    const request = http.expectOne('/api/commands/insert-track');
    expect(request.request.body).toEqual({ playlistId: 'p-1', snapshotId: 's1', position: 0, source: 'fake', reference: 'ref-Track A' });
    request.flush(null);
    await settled();
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Track A')]));
    await settled();
    http.expectOne('/api/playlists/p-1/items/0/suggestions').flush(suggestions([]));
    await inserting;

    expect(store.selected()).toBe(0);
    expect(store.mode()).toBe('suggestions');
    expect(store.suggestions()).not.toBeNull();
    expect(store.changing()).toBe(false);
    expect(store.empty()).toBe(false);
  });

  it('a second pick while the first is on its way does nothing', async () => {
    await open(playlist([]));

    const inserting = store.insertFirst(trackA);
    await store.insertFirst(trackA);
    await store.insertFirst(found('Track B'));

    http.expectOne('/api/commands/insert-track').flush({ error: 'change_refused', requestId: 'r-1' }, { status: 409, statusText: 'Conflict' });
    await settled();
    http.expectOne('/api/playlists/p-1').flush(playlist([]));
    await inserting;
  });

  it('a refusal shows the playlist as the source has it, with the reason, and the DJ can pick again', async () => {
    await open(playlist([]));

    const inserting = store.insertFirst(trackA);
    http.expectOne('/api/commands/insert-track').flush({ error: 'change_refused', requestId: 'r-1' }, { status: 409, statusText: 'Conflict' });
    await settled();
    http.expectOne('/api/playlists/p-1').flush(playlist([]));
    await inserting;

    expect(store.changeError()).toEqual({ code: 'change_refused', requestId: 'r-1', retryAt: null });
    expect(store.changing()).toBe(false);
    expect(store.empty()).toBe(true);
    expect(store.selected()).toBeNull();

    void store.insertFirst(trackA);
    http.expectOne('/api/commands/insert-track');
  });

  it('is for an empty playlist only', async () => {
    await store.insertFirst(trackA);
    http.expectNone(() => true);

    await open(playlist([item(0, 'Warm Field')]));
    await store.insertFirst(trackA);
    http.expectNone(() => true);
  });

  it('removing the last track leaves an empty playlist without a selection', async () => {
    await open(playlist([item(0, 'Track A')]));
    const selecting = store.select(0);
    http.expectOne('/api/playlists/p-1/items/0/suggestions').flush(suggestions([]));
    await selecting;

    const removing = store.remove(0);
    http.expectOne('/api/commands/remove-track').flush(null);
    await settled();
    http.expectOne('/api/playlists/p-1').flush(playlist([]));
    await removing;

    expect(store.empty()).toBe(true);
    expect(store.selected()).toBeNull();
    expect(store.candidate()).toBeNull();
  });
});
