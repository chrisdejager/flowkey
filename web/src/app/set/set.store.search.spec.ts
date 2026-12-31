import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { SetStore } from './set.store';
import { NO_RECENT, found, item, playlist, suggestions } from './set.testing';

/** Mode Search in the store: the results are LibrarySearchStore's, the candidate and the insert are the store's. */
describe('SetStore, mode Search', () => {
  let store: SetStore;
  let http: HttpTestingController;

  const hit = found('Track P');
  const before = playlist([item(0, 'Warm Field'), item(1, 'Copper Wire')]);

  beforeEach(async () => {
    TestBed.configureTestingModule({ providers: [SetStore, provideHttpClient(), provideHttpClientTesting(), NO_RECENT] });
    store = TestBed.inject(SetStore);
    http = TestBed.inject(HttpTestingController);
    const opening = store.open('p-1');
    http.expectOne('/api/playlists/p-1').flush(before);
    await opening;
    await store.setMode('search');
  });

  afterEach(() => {
    http.verify();
  });

  async function settled(): Promise<void> {
    await new Promise((resolve) => setTimeout(resolve));
  }

  it('loads nothing for the selected track; Suggestions does so when the DJ goes back', async () => {
    expect(store.mode()).toBe('search');
    await store.select(1);
    http.expectNone(() => true);

    const switching = store.setMode('suggestions');
    http.expectOne('/api/playlists/p-1/items/1/suggestions').flush(suggestions([]));
    await switching;
    expect(store.suggestions()).not.toBeNull();
  });

  it('switching to Search with a track selected loads nothing and drops the candidate of the other list', async () => {
    await store.select(1);
    const switching = store.setMode('playlists');
    http.expectOne('/api/playlists/p-1/items/1/playlists').flush([]);
    await switching;
    store.setCandidate(hit);

    await store.setMode('search');

    expect(store.candidate()).toBeNull();
    http.expectNone(() => true);
  });

  it('a found track stays the candidate when the DJ selects the track it goes next to, or another one', async () => {
    store.setCandidate(hit);

    await store.select(0);
    expect(store.candidate()).toEqual(hit);
    await store.select(1);
    expect(store.candidate()).toEqual(hit);
  });

  it('a found track needs a place until the DJ selects a track', async () => {
    expect(store.needsPlace()).toBe(false);
    store.setCandidate(hit);
    expect(store.needsPlace()).toBe(true);
    await store.select(0);
    expect(store.needsPlace()).toBe(false);
  });

  it('there is no place to ask for in a playlist the DJ may not change, nor before it is there', async () => {
    const other = TestBed.runInInjectionContext(() => new SetStore());
    other.setCandidate(hit);
    expect(other.needsPlace()).toBe(false);

    const opening = other.open('p-1');
    http.expectOne('/api/playlists/p-1').flush({ ...before, editable: false });
    await opening;
    expect(other.needsPlace()).toBe(false);
  });

  it('after an insert the inserted track is selected, there is no candidate, and the mode stays', async () => {
    await store.select(1);
    store.setCandidate(hit);

    const inserting = store.insert('below');
    const request = http.expectOne('/api/commands/insert-track');
    expect(request.request.body).toEqual({ playlistId: 'p-1', snapshotId: 's1', position: 2, source: 'fake', reference: 'ref-Track P' });
    request.flush(null);
    await settled();
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Warm Field'), item(1, 'Copper Wire'), item(2, 'Track P')]));
    await inserting;

    expect(store.selected()).toBe(2);
    expect(store.candidate()).toBeNull();
    expect(store.mode()).toBe('search');
  });

  it('a track the DJ picks while an insert is on its way stays the candidate for the next one', async () => {
    await store.select(1);
    store.setCandidate(hit);
    const next = found('Track Q');

    const inserting = store.insert('below');
    http.expectOne('/api/commands/insert-track').flush(null);
    store.setCandidate(next);
    await settled();
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Warm Field'), item(1, 'Copper Wire'), item(2, 'Track P')]));
    await inserting;

    expect(store.selected()).toBe(2);
    expect(store.candidate()).toEqual(next);
  });

  it('after a refused insert the candidate stays, to try again', async () => {
    await store.select(1);
    store.setCandidate(hit);

    const inserting = store.insert('below');
    http.expectOne('/api/commands/insert-track').flush({ error: 'playlist_changed', requestId: 'r-1' }, { status: 409, statusText: 'Conflict' });
    await settled();
    http.expectOne('/api/playlists/p-1').flush(before);
    await inserting;

    expect(store.candidate()).toEqual(hit);
    expect(store.changeError()?.code).toBe('playlist_changed');
  });
});
