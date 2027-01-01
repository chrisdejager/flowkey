import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { EnvironmentInjector, createEnvironmentInjector } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { IndexStore } from '../index/index.store';
import { RecentPlaylists } from '../playlists/recent-playlists';
import { SetStore } from './set.store';
import { NO_RECENT, item, playlist, suggestion, suggestions } from './set.testing';
import { IDLE } from '../index/index.testing';

describe('SetStore', () => {
  let store: SetStore;
  let http: HttpTestingController;
  let remembered: import('vitest').MockInstance<RecentPlaylists['remember']>;

  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [SetStore, provideHttpClient(), provideHttpClientTesting(), NO_RECENT] });
    store = TestBed.inject(SetStore);
    http = TestBed.inject(HttpTestingController);
    remembered = vi.spyOn(TestBed.inject(RecentPlaylists), 'remember');
  });

  afterEach(() => {
    http.verify();
  });

  /** Lets the store's awaits run, so its next request is out. */
  async function settled(): Promise<void> {
    await new Promise((resolve) => setTimeout(resolve));
  }

  async function opened(titles: readonly string[] = ['Warm Field', 'Copper Wire']): Promise<void> {
    const opening = store.open('p-1');
    http.expectOne({ method: 'GET', url: '/api/playlists/p-1' }).flush(playlist(titles.map((title, position) => item(position, title))));
    await opening;
  }

  it('opens the playlist with nothing selected', async () => {
    expect(store.playlist()).toBeNull();
    expect(store.isInSource(item(0, 'Warm Field'))).toBe(false);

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
    expect(remembered).not.toHaveBeenCalled();
  });

  it('opens again after a failure, without the failure meanwhile', async () => {
    const failing = store.open('p-1');
    http.expectOne('/api/playlists/p-1').flush({ error: 'boom', requestId: 'r-1' }, { status: 502, statusText: 'Bad Gateway' });
    await failing;

    const opening = store.open('p-1');
    expect(store.failure()).toBeNull();
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Warm Field')]));
    await opening;

    expect(store.playlist()?.items).toHaveLength(1);
    expect(store.failure()).toBeNull();
  });

  it('remembers a playlist it opened, for "Recent" in the sidebar', async () => {
    await opened();

    expect(remembered).toHaveBeenCalledExactlyOnceWith('p-1');
  });

  it('does not put a playlist first again that arrives after the DJ went on to another one, but its track count is read', async () => {
    const readAgain = vi.spyOn(TestBed.inject(RecentPlaylists), 'load');
    const screen = createEnvironmentInjector([SetStore], TestBed.inject(EnvironmentInjector));
    const opening = screen.get(SetStore).open('p-1');
    screen.destroy();
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Warm Field')]));
    await opening;

    expect(remembered).not.toHaveBeenCalled();
    expect(readAgain).toHaveBeenCalledOnce();
  });

  it('opened with a track to select (the player bar\'s "from <playlist>"), it selects its first position once the playlist is there', async () => {
    const opening = store.open('p-1', 'fake:ref-Copper Wire');
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Warm Field'), item(3, 'Copper Wire'), item(4, 'Copper Wire')]));
    await settled();

    expect(store.selected()).toBe(3);
    http.expectOne('/api/playlists/p-1/items/3/suggestions').flush(suggestions([]));
    await opening;
  });

  it('selects nothing for a track the playlist does not hold, nor for its reference in another source', async () => {
    const opening = store.open('p-1', 'other:ref-Copper Wire');
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Warm Field'), item(1, 'Copper Wire')]));
    await opening;
    await store.selectReference('fake:ref-Nowhere');

    expect(store.selected()).toBeNull();
  });

  it('selects a track of the open playlist by its reference', async () => {
    await opened();

    const selecting = store.selectReference('fake:ref-Copper Wire');

    expect(store.selected()).toBe(1);
    http.expectOne('/api/playlists/p-1/items/1/suggestions').flush(suggestions([]));
    await selecting;
  });

  it('selects nothing by reference before the playlist is there', async () => {
    await store.selectReference('fake:ref-Copper Wire');

    expect(store.selected()).toBeNull();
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

  it('starts with no label filter and newest found', () => {
    expect(store.labelFilter()).toEqual([]);
    expect(store.sort()).toBe('found');
  });

  it('a label or sort chosen before any selection only notes the choice, and the first selection uses it', async () => {
    await opened();

    await store.toggleLabel('l-1');
    await store.setSort('bpm');
    expect(store.labelFilter()).toEqual(['l-1']);
    expect(store.sort()).toBe('bpm');

    const selecting = store.select(0);
    http.expectOne('/api/playlists/p-1/items/0/suggestions?labels=l-1&sort=bpm').flush(suggestions([]));
    await selecting;
  });

  it('a choice with no playlist open does nothing', async () => {
    await store.toggleLabel('l-1');
    await store.setSort('release');

    expect(store.labelFilter()).toEqual(['l-1']);
    http.expectNone(() => true);
  });

  it('toggling labels and the sort reloads the selected track, keeps the old list meanwhile and keeps the candidate', async () => {
    await withACandidate();

    const toggling = store.toggleLabel('l-2');
    expect(store.suggestions()?.suggestions.map((s) => s.title)).toEqual(['Basalt Choir']);
    expect(store.candidate()?.title).toBe('Basalt Choir');
    http.expectOne('/api/playlists/p-1/items/1/suggestions?labels=l-2').flush(suggestions([suggestion('Iron Lattice', '9A', 117.02, 2025)]));
    await toggling;
    expect(store.suggestions()?.suggestions.map((s) => s.title)).toEqual(['Iron Lattice']);

    const more = store.toggleLabel('l-1');
    http.expectOne('/api/playlists/p-1/items/1/suggestions?labels=l-2,l-1').flush(suggestions([]));
    await more;
    const sorting = store.setSort('release');
    http.expectOne('/api/playlists/p-1/items/1/suggestions?labels=l-2,l-1&sort=release').flush(suggestions([]));
    await sorting;
    const less = store.toggleLabel('l-2');
    http.expectOne('/api/playlists/p-1/items/1/suggestions?labels=l-1&sort=release').flush(suggestions([]));
    await less;

    expect(store.labelFilter()).toEqual(['l-1']);
    expect(store.candidate()?.title).toBe('Basalt Choir');
  });

  it('shows the matches in the keys the DJ chose, without loading', async () => {
    await opened();
    const selecting = store.select(1);
    http.expectOne('/api/playlists/p-1/items/1/suggestions').flush(
      suggestions([suggestion('Basalt Choir', '8A', 111, 2025), suggestion('Iron Lattice', '9A', 117.02, 2025), suggestion('Tremor Garden', '8B', 106, 2025), suggestion('Ember Path', '9A', 110, 2024)]),
    );
    await selecting;
    const shown = () => store.suggestions()?.suggestions.map((s) => s.title);
    expect(store.keyFilter()).toEqual([]);

    store.toggleKey('9A');
    expect(shown()).toEqual(['Iron Lattice', 'Ember Path']);
    expect(store.matchCount()).toBe(2);

    store.toggleKey('8B');
    expect(store.keyFilter()).toEqual(['9A', '8B']);
    expect(shown()).toEqual(['Iron Lattice', 'Tremor Garden', 'Ember Path']);

    store.toggleKey('9A');
    expect(shown()).toEqual(['Tremor Garden']);
    store.toggleKey('8B');
    expect(shown()).toHaveLength(4);
  });

  it('the chosen keys stay for the same track and go with another one', async () => {
    expect(store.keyFilter()).toEqual([]);
    await opened(['Ochre Morning', 'Copper Wire', 'Warm Field']);
    const select = async (position: number): Promise<void> => {
      const selecting = store.select(position);
      expect(store.suggestions()).toBeNull();
      http.expectOne(`/api/playlists/p-1/items/${position}/suggestions`).flush(suggestions([]));
      await selecting;
    };
    await select(1);
    store.toggleKey('9A');

    await select(1);
    expect(store.keyFilter()).toEqual(['9A']);

    await select(2);
    expect(store.keyFilter()).toEqual([]);

    store.toggleKey('9A');
    await select(7); // the playlist holds no track there
    expect(store.keyFilter()).toEqual([]);
  });

  it('the label filter and sort stay when the DJ selects another track', async () => {
    await withACandidate();
    const toggling = store.toggleLabel('l-2');
    http.expectOne('/api/playlists/p-1/items/1/suggestions?labels=l-2').flush(suggestions([]));
    await toggling;

    const selecting = store.select(0);
    http.expectOne('/api/playlists/p-1/items/0/suggestions?labels=l-2').flush(suggestions([]));
    await selecting;
  });

  it('only the answer of the latest load counts, also when it comes first', async () => {
    await withACandidate();

    const toggling = store.toggleLabel('l-2');
    const sorting = store.setSort('bpm');
    const stale = http.expectOne('/api/playlists/p-1/items/1/suggestions?labels=l-2');
    http.expectOne('/api/playlists/p-1/items/1/suggestions?labels=l-2&sort=bpm').flush(suggestions([suggestion('Latest', '8A', 112, 2025)]));
    await sorting;
    stale.flush(suggestions([suggestion('Stale', '8A', 112, 2025)]));
    await toggling;

    expect(store.suggestions()?.suggestions.map((s) => s.title)).toEqual(['Latest']);
  });

  it('a failed reload shows the failure, and the next one clears it', async () => {
    await withACandidate();

    const failing = store.toggleLabel('l-2');
    http.expectOne('/api/playlists/p-1/items/1/suggestions?labels=l-2').flush({ error: 'x', requestId: 'r-5' }, { status: 500, statusText: 'Error' });
    await failing;
    expect(store.suggestionsError()).toEqual({ requestId: 'r-5' });

    const again = store.toggleLabel('l-2');
    expect(store.suggestionsError()).toBeNull();
    http.expectOne('/api/playlists/p-1/items/1/suggestions').flush(suggestions([]));
    await again;
  });

  it('suggestions still on their way when the only track is removed are dropped, and a later choice loads nothing', async () => {
    const opening = store.open('p-1');
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Warm Field')]));
    await opening;
    const selecting = store.select(0);
    const late = http.expectOne('/api/playlists/p-1/items/0/suggestions');

    const removing = store.remove(0);
    await settled();
    http.expectOne({ method: 'POST', url: '/api/commands/remove-track' }).flush(null, { status: 204, statusText: 'No Content' });
    await settled();
    http.expectOne('/api/playlists/p-1').flush(playlist([]));
    await removing;
    late.flush(suggestions([suggestion('Too late', '8A', 112, 2025)]));
    await selecting;
    await store.setSort('bpm');

    expect(store.suggestions()).toBeNull();
    expect(store.selected()).toBeNull();
  });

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
    expect(store.changing()).toBe(true);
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
    expect(store.changing()).toBe(false);
    expect(store.changeError()).toBeNull();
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
    await settled();
    http.expectOne('/api/playlists/p-1/items/0/suggestions').flush(suggestions([]));
    await inserting;

    expect(store.selectedItem()?.title).toBe('Copper Wire'); // so a next try inserts next to the same track
    expect(store.changeError()).toEqual({ code: 'change_refused', requestId: 'r-5', retryAt: null });
    expect(store.playlist()?.snapshotId).toBe('s3');
    expect(store.changing()).toBe(false);
    expect(store.candidate()?.title).toBe('Basalt Choir');
  });

  it('a change Spotify limits keeps the moment it names', async () => {
    await withACandidate();

    const inserting = store.insert('below');
    http.expectOne('/api/commands/insert-track').flush({ error: 'source_unavailable', requestId: 'r-6', retryAt: '2026-12-19T13:30:00+00:00' }, { status: 503, statusText: 'Service Unavailable' });
    await settled();
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Warm Field'), item(1, 'Copper Wire')]));
    await inserting;

    expect(store.changeError()).toEqual({ code: 'source_unavailable', requestId: 'r-6', retryAt: new Date('2026-12-19T13:30:00Z') });
  });

  it('a failure without a code keeps the request id and the next insert clears it', async () => {
    await withACandidate();

    const failing = store.insert('below');
    http.expectOne('/api/commands/insert-track').flush(null, { status: 502, statusText: 'Bad Gateway' });
    await settled();
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Warm Field'), item(1, 'Copper Wire')]));
    await failing;
    expect(store.changeError()).toEqual({ code: null, requestId: null, retryAt: null });

    void store.insert('below');
    expect(store.changeError()).toBeNull();
    http.expectOne('/api/commands/insert-track');
  });

  it('a new selection clears the insert error', async () => {
    await withACandidate();
    const failing = store.insert('below');
    http.expectOne('/api/commands/insert-track').flush({ error: 'playlist_changed', requestId: 'r-6' }, { status: 409, statusText: 'Conflict' });
    await settled();
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Warm Field'), item(1, 'Copper Wire')]));
    await failing;
    expect(store.changeError()?.code).toBe('playlist_changed');

    void store.select(0);
    expect(store.changeError()).toBeNull();
    http.expectOne('/api/playlists/p-1/items/0/suggestions');
  });

  /** Selects a track of the open playlist, answered with no suggestions. */
  async function selected(position: number): Promise<void> {
    const selecting = store.select(position);
    http.expectOne(`/api/playlists/p-1/items/${position}/suggestions`).flush(suggestions([]));
    await selecting;
  }

  /**
   * Removes the track at a position: the API answers 204, the playlist reloads with the remaining titles, and the
   * suggestions of the track selected afterwards (if any) come in. Returns the command that was posted.
   */
  async function removed(position: number, remaining: readonly string[], suggestionsFor: number | null): Promise<unknown> {
    const removing = store.remove(position);
    expect(store.changing()).toBe(true);
    const post = http.expectOne({ method: 'POST', url: '/api/commands/remove-track' });
    post.flush(null, { status: 204, statusText: 'No Content' });
    await settled();
    http
      .expectOne({ method: 'GET', url: '/api/playlists/p-1' })
      .flush({ ...playlist(remaining.map((title, at) => item(at, title))), snapshotId: 's2' });
    await settled();
    if (suggestionsFor !== null) {
      http.expectOne(`/api/playlists/p-1/items/${suggestionsFor}/suggestions`).flush(suggestions([suggestion('Iron Lattice', '9A', 117.02, 2025)]));
    }
    await removing;
    expect(store.changing()).toBe(false);
    expect(store.changeError()).toBeNull();
    return post.request.body;
  }

  it('removing the selected track posts it and selects the one before it, with its suggestions', async () => {
    await opened(['Ochre Morning', 'Warm Field', 'Copper Wire']);
    await selected(2);

    const body = await removed(2, ['Ochre Morning', 'Warm Field'], 1);

    expect(body).toEqual({ playlistId: 'p-1', snapshotId: 's1', position: 2, source: 'fake', reference: 'ref-Copper Wire' });
    expect(store.playlist()?.snapshotId).toBe('s2');
    expect(store.selected()).toBe(1);
    expect(store.selectedItem()?.title).toBe('Warm Field');
    expect(store.suggestions()?.suggestions.map((s) => s.title)).toEqual(['Iron Lattice']);
  });

  it('removing the first track, selected, selects the one that is now first', async () => {
    await opened(['Ochre Morning', 'Warm Field']);
    await selected(0);

    await removed(0, ['Warm Field'], 0);

    expect(store.selectedItem()?.title).toBe('Warm Field');
  });

  it('removing a track before the selected one keeps the selected track, and reloads its suggestions', async () => {
    await opened(['Ochre Morning', 'Warm Field', 'Copper Wire']);
    await selected(2);

    await removed(0, ['Warm Field', 'Copper Wire'], 1);

    expect(store.selectedItem()?.title).toBe('Copper Wire');
  });

  it('removing a track after the selected one keeps the selected track, and reloads its suggestions', async () => {
    await opened(['Ochre Morning', 'Warm Field', 'Copper Wire']);
    await selected(0);

    await removed(2, ['Ochre Morning', 'Warm Field'], 0);

    expect(store.selectedItem()?.title).toBe('Ochre Morning');
  });

  it('removing a track further after the selected one keeps the selected track too', async () => {
    await opened(['Ochre Morning', 'Warm Field', 'Copper Wire']);
    await selected(1);

    await removed(2, ['Ochre Morning', 'Warm Field'], 1);

    expect(store.selectedItem()?.title).toBe('Warm Field');
  });

  it('removing the only track leaves nothing selected', async () => {
    await opened(['Ochre Morning']);
    await selected(0);

    await removed(0, [], null);

    expect(store.selected()).toBeNull();
    expect(store.suggestions()).toBeNull();
    expect(store.playlist()?.items).toEqual([]);
  });

  it('removing with nothing selected selects nothing', async () => {
    await opened(['Ochre Morning', 'Warm Field']);

    await removed(1, ['Ochre Morning'], null);

    expect(store.selected()).toBeNull();
  });

  it('removing drops the candidate with the new selection', async () => {
    await withACandidate();

    await removed(0, ['Copper Wire'], 0);

    expect(store.candidate()).toBeNull();
  });

  it('removes nothing before the playlist is open, for a position it does not show, or while a change is on its way', async () => {
    await store.remove(0);
    await opened(['Ochre Morning', 'Warm Field']);
    await store.remove(2);
    void store.remove(0);
    await store.remove(1);

    expect(http.match('/api/commands/remove-track')).toHaveLength(1);
  });

  it('a refused removal shows the error, reloads the playlist and keeps the selected track selected at its place there', async () => {
    await opened(['Ochre Morning', 'Warm Field']);
    await selected(1);

    const removing = store.remove(0);
    http.expectOne('/api/commands/remove-track').flush({ error: 'change_refused', requestId: 'r-9' }, { status: 409, statusText: 'Conflict' });
    await settled();
    http.expectOne('/api/playlists/p-1').flush({ ...playlist([item(0, 'Warm Field')]), snapshotId: 's3' });
    await settled();
    http.expectOne('/api/playlists/p-1/items/0/suggestions').flush(suggestions([]));
    await removing;

    expect(store.changeError()).toEqual({ code: 'change_refused', requestId: 'r-9', retryAt: null });
    expect(store.playlist()?.snapshotId).toBe('s3');
    expect(store.changing()).toBe(false);
    expect(store.selected()).toBe(0);
    expect(store.selectedItem()?.title).toBe('Warm Field');
  });

  it('selects nothing before the playlist is open', async () => {
    await store.select(0);

    expect(store.selected()).toBeNull();
    expect(store.selectedItem()).toBeNull();
    http.expectNone('/api/playlists/p-1/items/0/suggestions');
  });

  describe('while none of their tracks has a key and BPM', () => {
    beforeEach(async () => {
      const loading = TestBed.inject(IndexStore).load();
      http.expectOne('/api/index').flush({ tracks: 2, withKeyAndBpm: 0, lookup: IDLE });
      await settled();
      http.expectOne('/api/sync').flush({ state: 'done', finishedAt: '2026-12-15T10:00:00Z', error: null });
      await loading;
      await opened();
    });

    it('selecting a track, a label or a sort asks for no suggestions: nothing could match', async () => {
      await store.select(1);
      await store.toggleLabel('l-1');
      await store.setSort('bpm');

      expect(store.selectedItem()?.title).toBe('Copper Wire');
      expect(store.suggestions()).toBeNull();
      expect(store.suggestionsError()).toBeNull();
      http.expectNone(() => true);
    });

    it('mode Playlists still loads the playlists of the track', async () => {
      await store.select(1);
      const switching = store.setMode('playlists');
      http.expectOne('/api/playlists/p-1/items/1/playlists').flush([]);
      await switching;

      expect(store.playlistsOfTrack()).toEqual([]);
    });
  });
});
