import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { Suggestions } from '../api/types';
import { IndexStore } from '../index/index.store';
import { SetPageComponent } from './set-page.component';
import { NO_RECENT, item, playlist, suggestion, suggestions } from './set.testing';

describe('SetPageComponent', () => {
  let fixture: ComponentFixture<SetPageComponent>;
  let http: HttpTestingController;

  beforeEach(async () => {
    TestBed.configureTestingModule({ providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting(), NO_RECENT] });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(SetPageComponent);
    fixture.componentRef.setInput('playlistId', 'p-1');
    await fixture.whenStable();
    http.expectOne('/api/labels').flush([
      { id: 'l-1', name: 'Lyrisch', playlists: [] },
      { id: 'l-2', name: 'Flowing', playlists: [] },
    ]);
  });

  afterEach(() => {
    http.verify();
  });

  const root = (): HTMLElement => fixture.nativeElement as HTMLElement;
  /** The words she reads in an element, one space between the texts of its parts. */
  const words = (element: Element | null): string => {
    if (element === null) {
      return '';
    }
    // The more-options menu (⋯) is out of sight until a row is hovered (set-page.track-options.spec.ts), so it is not read here.
    const walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT, (node) =>
      node.parentElement?.closest('app-track-options') ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_ACCEPT,
    );
    const parts: string[] = [];
    for (let node = walker.nextNode(); node !== null; node = walker.nextNode()) {
      parts.push(node.textContent ?? '');
    }
    return parts.join(' ').replace(/\s+/g, ' ').trim();
  };
  const text = (selector: string): string => words(root().querySelector(selector));
  const all = (selector: string): string[] => Array.from(root().querySelectorAll(selector), words);
  const rows = (): HTMLButtonElement[] => Array.from(root().querySelectorAll<HTMLButtonElement>('app-source-playlist button.row'));

  async function settle(): Promise<void> {
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();
  }

  async function open(editable = true, holdsOtherEntries = false): Promise<void> {
    http
      .expectOne({ method: 'GET', url: '/api/playlists/p-1' })
      .flush(playlist([item(0, 'Ochre Morning', '4A', 91.88), item(1, 'Lantern Steps', null, null), item(5, 'Copper Wire', '8A', 112.11)], editable, holdsOtherEntries));
    await settle();
  }

  async function select(row: number, answer: Suggestions): Promise<void> {
    rows()[row]?.click();
    await fixture.whenStable();
    http.expectOne(`/api/playlists/p-1/items/${answer === noKey ? 1 : 5}/suggestions`).flush(answer);
    await settle();
  }

  const noKey: Suggestions = { reason: 'no_key_or_bpm', keys: [], bpm: null, suggestions: [] };

  it('says it is opening until the playlist arrives', () => {
    expect(text('p')).toBe('Opening the playlist…');
    http.expectOne('/api/playlists/p-1');
  });

  it('shows the source playlist with number, title, artists, key and BPM, and a hint to select a track', async () => {
    await open();

    expect(text('h1')).toBe('Perjantaitanssit 21.11.2026');
    expect(text('app-source-playlist h2')).toBe('Source playlist 3 tracks');
    expect(all('app-source-playlist .head .cols > span')).toEqual(['#', 'Track', 'Key', 'BPM']);
    expect(root().querySelector('app-source-playlist .head + ol')).not.toBeNull();
    expect(rows().map(words)).toEqual([
      '1 Ochre Morning Nordvik Collective 4A 92',
      '2 Lantern Steps Nordvik Collective – –',
      '6 Copper Wire Nordvik Collective 8A 112',
    ]);
    expect(text('app-selected-track')).toBe('Select a track in the source playlist to see its matches.');
    expect(text('app-suggestions')).toBe('');
    expect(Array.from(root().querySelectorAll('.columns > section'), (column) => column.getAttribute('aria-label'))).toEqual(['Source playlist', 'Matches']);
  });

  it('marks a read-only playlist', async () => {
    await open(false);

    expect(text('h1')).toBe('Perjantaitanssit 21.11.2026 read-only');
  });

  it('says why a playlist with a local file, an episode or a track Spotify removed is read-only', async () => {
    await open(false, true);

    expect(text('h1')).toBe('Perjantaitanssit 21.11.2026 read-only: it holds a local file, an episode or a track Spotify removed');
  });

  it('shows a local file, an episode and a removed track as greyed rows at their own places, numbered as in Spotify, without buttons', async () => {
    http.expectOne({ method: 'GET', url: '/api/playlists/p-1' }).flush(
      playlist([{ ...item(0, 'Ochre Morning', '4A', 91.88), sourcePosition: 1 }, { ...item(1, 'Copper Wire', '8A', 112.11), sourcePosition: 3 }], false, true, [
        { sourcePosition: 0, kind: 'local_file', name: 'Drum Circle', by: 'Someone' },
        { sourcePosition: 2, kind: 'episode', name: 'Breathwork 12', by: 'The Slow Show' },
        { sourcePosition: 4, kind: 'unavailable', name: null, by: null },
      ]),
    );
    await settle();

    expect(text('app-source-playlist h2')).toBe('Source playlist 5 tracks');
    expect(all('app-source-playlist ol > li')).toEqual([
      '1 Drum Circle Someone · Local file A local file: Flowkey cannot play or change it.',
      '2 Ochre Morning Nordvik Collective 4A 92',
      '3 Breathwork 12 The Slow Show · Episode An episode: Flowkey cannot play or change it.',
      '4 Copper Wire Nordvik Collective 8A 112',
      '5 Unavailable track Spotify no longer has this track: Flowkey cannot play or change it.',
    ]);
    const greyed = Array.from(root().querySelectorAll('app-source-playlist li.other'));
    expect(greyed.map((row) => row.querySelectorAll('button, app-play-button, app-track-options').length)).toEqual([0, 0, 0]);
    // One accessible text, the visually hidden sentence: no title saying it again.
    expect(greyed.map((row) => row.hasAttribute('title'))).toEqual([false, false, false]);
    expect(greyed[2]?.querySelector('.visually-hidden')?.textContent).toBe('Spotify no longer has this track: Flowkey cannot play or change it.');
    expect(root().querySelectorAll('app-source-playlist li.item:not(.other) app-play-button')).toHaveLength(2);

    rows()[1]?.click();
    await fixture.whenStable();
    http.expectOne('/api/playlists/p-1/items/1/suggestions').flush(suggestions([]));
    await settle();
    expect(text('app-selected-track .where')).toBe('Selected · #4');
  });

  it('selecting a track shows its card and its suggestions in the order of the API', async () => {
    await open();

    rows()[2]?.click();
    await fixture.whenStable();
    expect(rows()[2]?.getAttribute('aria-pressed')).toBe('true');
    expect(rows()[0]?.getAttribute('aria-pressed')).toBe('false');
    expect(rows()[2]?.classList.contains('selected')).toBe(true);
    expect(text('app-selected-track')).toBe('Selected · #6 Copper Wire Nordvik Collective Key 8A BPM 112');
    expect(text('app-suggestions .summary')).toBe('Loading the suggestions…');
    http.expectOne('/api/playlists/p-1/items/5/suggestions').flush(suggestions([
      suggestion('Iron Lattice', '9A', 117.02, 2025, 2026),
      suggestion('Tremor Garden', '8B', 106.11, 2025, null),
      suggestion('Moss & Ember', '8A', 112.02, null, 2017),
    ]));
    await settle();

    expect(text('app-suggestions .summary')).toBe('Key 8A · 7A · 9A · 8B — BPM 102–122 — 3 matches');
    expect(all('app-suggestions th')).toEqual(['Play', 'Track', 'Key', 'BPM', 'Found', 'Released', 'More options']);
    expect(all('app-suggestions tbody tr')).toEqual([
      'Iron Lattice Mika Holm, Lune 9A +1 117 +5 2025 2026',
      'Tremor Garden Mika Holm, Lune 8B A↔B 106 −6 2025 –',
      'Moss & Ember Mika Holm, Lune 8A = 112 ±0 – 2017',
    ]);
  });

  it('counts one match as a match', async () => {
    await open();
    await select(2, suggestions([suggestion('Iron Lattice', '9A', 117.02, 2025)]));

    expect(text('app-suggestions .summary')).toBe('Key 8A · 7A · 9A · 8B — BPM 102–122 — 1 match');
  });

  it('shows no table when nothing matches', async () => {
    await open();
    await select(2, suggestions([]));

    expect(text('app-suggestions .summary')).toBe('Key 8A · 7A · 9A · 8B — BPM 102–122 — 0 matches');
    expect(root().querySelector('app-suggestions table')).toBeNull();
  });

  it('says why a track without key or BPM gets no suggestions', async () => {
    await open();
    await select(1, noKey);

    expect(text('app-selected-track')).toBe('Selected · #2 Lantern Steps Nordvik Collective Key – BPM –');
    expect(text('app-suggestions .summary')).toBe('No key or BPM known for this track, so no suggestions.');
  });

  async function indexStatus(withKeyAndBpm: number): Promise<void> {
    const loading = TestBed.inject(IndexStore).load();
    http.expectOne('/api/index').flush({ tracks: 3, withKeyAndBpm });
    await settle();
    http.expectOne('/api/sync').flush({ state: 'done', finishedAt: '2026-12-15T10:00:00Z', error: null });
    await loading;
  }

  it('while none of her tracks has a key and BPM, says suggestions are coming for the selected track, and asks for none', async () => {
    await indexStatus(0);
    await open();

    expect(text('app-selected-track')).toBe('Select a track in the source playlist to see its matches.');
    expect(text('app-suggestions')).toBe('');
    rows()[1]?.click();
    await settle();

    expect(text('app-selected-track')).toBe('Selected · #2 Lantern Steps Nordvik Collective Key – BPM –');
    // As she reads it: the text as the page has it, so a lost space between the parts shows.
    expect(root().querySelector('app-suggestions [role=note]')?.textContent.replace(/\s+/g, ' ').trim()).toBe(
      'Suggestions by key and BPM are coming. Your tracks have no key and BPM yet; the next update adds them. Until then, Playlists shows every earlier set this track was in.',
    );
    expect(root().querySelector('app-suggestions .controls')).toBeNull();
    http.expectNone('/api/playlists/p-1/items/1/suggestions');
  });

  it('with some of her tracks having a key and BPM, shows the suggestions as before and no notice', async () => {
    await indexStatus(2);
    await open();
    await select(2, suggestions([suggestion('Iron Lattice', '9A', 117.02, 2025)]));

    expect(text('app-suggestions .summary')).toBe('Key 8A · 7A · 9A · 8B — BPM 102–122 — 1 match');
    expect(root().querySelector('app-suggestions [role=note]')).toBeNull();
  });

  it('shows the request id when the suggestions fail', async () => {
    await open();
    rows()[2]?.click();
    await fixture.whenStable();
    http.expectOne('/api/playlists/p-1/items/5/suggestions').flush({ error: 'internal_error', requestId: 'r-9' }, { status: 500, statusText: 'Error' });
    await settle();

    expect(text('app-suggestions [role=alert]')).toBe('Could not load the suggestions. Request id: r-9');
  });

  it('says only that the suggestions failed when there is no request id', async () => {
    await open();
    rows()[2]?.click();
    await fixture.whenStable();
    http.expectOne('/api/playlists/p-1/items/5/suggestions').flush(null, { status: 502, statusText: 'Bad Gateway' });
    await settle();

    expect(text('app-suggestions [role=alert]')).toBe('Could not load the suggestions.');
  });

  /** The source playlist as she reads it: rows and insert slots in order. */
  const left = (): string[] => all('app-source-playlist li');
  const slots = (): HTMLButtonElement[] => Array.from(root().querySelectorAll<HTMLButtonElement>('app-source-playlist button.slot'));
  const suggestionButtons = (): HTMLButtonElement[] => Array.from(root().querySelectorAll<HTMLButtonElement>('app-suggestions tbody td:nth-child(2) button'));

  /** Copper Wire selected, its matches Basalt Choir and Iron Lattice; Basalt Choir clicked. */
  async function candidate(editable = true): Promise<void> {
    await open(editable);
    await select(2, suggestions([suggestion('Basalt Choir', '8A', 110.55, 2025), suggestion('Iron Lattice', '9A', 117.02, 2025)]));
    suggestionButtons()[0]?.click();
    await fixture.whenStable();
  }

  it('a click on a suggestion makes it the candidate, plays nothing, and shows the insert slots around the selected track', async () => {
    await open();
    await select(2, suggestions([suggestion('Basalt Choir', '8A', 110.55, 2025), suggestion('Iron Lattice', '9A', 117.02, 2025)]));
    expect(slots()).toEqual([]);

    suggestionButtons()[0]?.click();
    await fixture.whenStable();

    expect(suggestionButtons().map((b) => b.getAttribute('aria-pressed'))).toEqual(['true', 'false']);
    expect(Array.from(root().querySelectorAll('app-suggestions tbody tr'), (tr) => tr.classList.contains('candidate'))).toEqual([true, false]);
    expect(left()).toEqual([
      '1 Ochre Morning Nordvik Collective 4A 92',
      '2 Lantern Steps Nordvik Collective – –',
      '+ Insert here: Basalt Choir',
      '6 Copper Wire Nordvik Collective 8A 112',
      '+ Insert here: Basalt Choir',
    ]);
    expect(slots().map((b) => b.getAttribute('aria-label'))).toEqual(['Insert Basalt Choir above Copper Wire', 'Insert Basalt Choir below Copper Wire']);
    // http.verify() in afterEach: nothing was sent, so nothing plays.
  });

  it('another click changes the candidate; one candidate at most', async () => {
    await candidate();

    suggestionButtons()[1]?.click();
    await fixture.whenStable();

    expect(suggestionButtons().map((b) => b.getAttribute('aria-pressed'))).toEqual(['false', 'true']);
    expect(all('app-source-playlist .slot')).toEqual(['+ Insert here: Iron Lattice', '+ Insert here: Iron Lattice']);
  });

  it('shows no insert slots in a read-only playlist', async () => {
    await candidate(false);

    expect(suggestionButtons()[0]?.getAttribute('aria-pressed')).toBe('true');
    expect(slots()).toEqual([]);
  });

  it('the slot below inserts there; the inserted track is selected, without candidate and slots, with its suggestions', async () => {
    await candidate();

    slots()[1]?.click();
    await fixture.whenStable();
    const post = http.expectOne({ method: 'POST', url: '/api/commands/insert-track' });
    expect(post.request.body).toEqual({ playlistId: 'p-1', snapshotId: 's1', position: 6, source: 'fake', reference: 'ref-Basalt Choir' });
    expect(slots().map((b) => b.disabled)).toEqual([true, true]);
    post.flush(null, { status: 204, statusText: 'No Content' });
    await settle();
    http.expectOne('/api/playlists/p-1').flush({
      ...playlist([item(0, 'Ochre Morning', '4A', 91.88), item(5, 'Copper Wire', '8A', 112.11), item(6, 'Basalt Choir', '8A', 110.55)]),
      snapshotId: 's2',
    });
    await settle();
    http.expectOne('/api/playlists/p-1/items/6/suggestions').flush(suggestions([suggestion('Iron Lattice', '9A', 117.02, 2025)]));
    await settle();

    expect(rows().map((r) => r.getAttribute('aria-pressed'))).toEqual(['false', 'false', 'true']);
    expect(text('app-selected-track')).toBe('Selected · #7 Basalt Choir Nordvik Collective Key 8A BPM 111');
    expect(slots()).toEqual([]);
    expect(all('app-suggestions tbody tr')).toEqual(['Iron Lattice Mika Holm, Lune 9A +1 117 +6 2025 2024']);
    expect(suggestionButtons()[0]?.getAttribute('aria-pressed')).toBe('false');
  });

  it('the slot above inserts at the selected position', async () => {
    await candidate();

    slots()[0]?.click();
    await fixture.whenStable();

    expect(http.expectOne('/api/commands/insert-track').request.body).toMatchObject({ position: 5 });
  });

  it('a refused change shows the message and the playlist as the source has it', async () => {
    await candidate();

    slots()[1]?.click();
    await fixture.whenStable();
    http.expectOne('/api/commands/insert-track').flush({ error: 'change_refused', requestId: 'r-7' }, { status: 409, statusText: 'Conflict' });
    await settle();
    http.expectOne('/api/playlists/p-1').flush({ ...playlist([item(0, 'Lantern Steps', null, null), item(1, 'Copper Wire')]), snapshotId: 's3' });
    await settle();

    expect(text('app-source-playlist [role=alert]')).toBe('Spotify refused the change. The playlist now shows what Spotify has. Request id: r-7');
    expect(rows().map(words)).toEqual(['1 Lantern Steps Nordvik Collective – –', '2 Copper Wire Nordvik Collective 8A 112']);
  });

  it('a changed playlist says so; another failure says it could not insert', async () => {
    await candidate();
    slots()[1]?.click();
    await fixture.whenStable();
    http.expectOne('/api/commands/insert-track').flush({ error: 'playlist_changed', requestId: 'r-8' }, { status: 409, statusText: 'Conflict' });
    await settle();
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Ochre Morning', '4A', 91.88), item(5, 'Copper Wire', '8A', 112.11)]));
    await settle();
    expect(text('app-source-playlist [role=alert]')).toBe('The playlist changed in Spotify. It now shows what Spotify has; try again. Request id: r-8');

    slots()[1]?.click();
    await fixture.whenStable();
    http.expectOne('/api/commands/insert-track').flush(null, { status: 502, statusText: 'Bad Gateway' });
    await settle();
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Ochre Morning', '4A', 91.88), item(5, 'Copper Wire', '8A', 112.11)]));
    await settle();
    expect(text('app-source-playlist [role=alert]')).toBe('Could not change the playlist.');
  });

  it('a busy Spotify, Spotify limiting Flowkey and a playlist with a local file each say so', async () => {
    await candidate();
    slots()[1]?.click();
    await fixture.whenStable();
    http.expectOne('/api/commands/insert-track').flush({ error: 'source_unavailable', requestId: 'r-11' }, { status: 503, statusText: 'Service Unavailable' });
    await settle();
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Ochre Morning', '4A', 91.88), item(5, 'Copper Wire', '8A', 112.11)]));
    await settle();
    expect(text('app-source-playlist [role=alert]')).toBe('Spotify is busy. Try again in a moment. Request id: r-11');

    const retryAt = new Date();
    retryAt.setHours(23, 59, 0, 0);
    slots()[1]?.click();
    await fixture.whenStable();
    http.expectOne('/api/commands/insert-track').flush({ error: 'source_unavailable', requestId: 'r-13', retryAt: retryAt.toISOString() }, { status: 503, statusText: 'Service Unavailable' });
    await settle();
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Ochre Morning', '4A', 91.88), item(5, 'Copper Wire', '8A', 112.11)]));
    await settle();
    expect(text('app-source-playlist [role=alert]')).toBe('Spotify is limiting Flowkey right now; try again after 23:59. Request id: r-13');

    slots()[1]?.click();
    await fixture.whenStable();
    http.expectOne('/api/commands/insert-track').flush({ error: 'playlist_holds_other_entries', requestId: 'r-12' }, { status: 409, statusText: 'Conflict' });
    await settle();
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Ochre Morning', '4A', 91.88), item(5, 'Copper Wire', '8A', 112.11)], false, true));
    await settle();
    expect(text('app-source-playlist [role=alert]')).toBe(
      'This playlist holds a local file, an episode or a track Spotify removed, so Flowkey does not change it. Change it in Spotify. Request id: r-12',
    );
    expect(slots()).toEqual([]);
  });

  const removeButtons = (): HTMLButtonElement[] => Array.from(root().querySelectorAll<HTMLButtonElement>('app-source-playlist button.remove'));

  it('shows a remove button per row in an editable playlist', async () => {
    await open();

    expect(removeButtons().map((b) => b.getAttribute('aria-label'))).toEqual(['Remove Ochre Morning', 'Remove Lantern Steps', 'Remove Copper Wire']);
    expect(root().querySelectorAll('app-source-playlist .head .tail').length).toBe(2); // remove and ⋯
  });

  it('shows no remove buttons in a read-only playlist', async () => {
    await open(false);

    expect(removeButtons()).toEqual([]);
    expect(root().querySelectorAll('app-source-playlist .head .tail').length).toBe(1); // only the column of ⋯
  });

  it('removing the selected track selects the track before it and shows its suggestions', async () => {
    await open();
    await select(2, suggestions([]));

    removeButtons()[2]?.click();
    await fixture.whenStable();
    const post = http.expectOne({ method: 'POST', url: '/api/commands/remove-track' });
    expect(post.request.body).toEqual({ playlistId: 'p-1', snapshotId: 's1', position: 5, source: 'fake', reference: 'ref-Copper Wire' });
    expect(removeButtons().map((b) => b.disabled)).toEqual([true, true, true]);
    post.flush(null, { status: 204, statusText: 'No Content' });
    await settle();
    http.expectOne('/api/playlists/p-1').flush({ ...playlist([item(0, 'Ochre Morning', '4A', 91.88), item(1, 'Lantern Steps', null, null), item(4, 'Glass Feathers')]), snapshotId: 's2' });
    await settle();
    http.expectOne('/api/playlists/p-1/items/4/suggestions').flush(suggestions([]));
    await settle();

    expect(rows().map((r) => r.getAttribute('aria-pressed'))).toEqual(['false', 'false', 'true']);
    expect(text('app-selected-track')).toContain('#5 Glass Feathers');
  });

  it('a refused removal shows the message and the playlist as the source has it', async () => {
    await open();

    removeButtons()[0]?.click();
    await fixture.whenStable();
    http.expectOne('/api/commands/remove-track').flush({ error: 'change_refused', requestId: 'r-10' }, { status: 409, statusText: 'Conflict' });
    await settle();
    http.expectOne('/api/playlists/p-1').flush({ ...playlist([item(0, 'Copper Wire')]), snapshotId: 's3' });
    await settle();

    expect(text('app-source-playlist [role=alert]')).toBe('Spotify refused the change. The playlist now shows what Spotify has. Request id: r-10');
    expect(rows().map(words)).toEqual(['1 Copper Wire Nordvik Collective 8A 112']);
  });

  it('shows the labels of a track on its row, on the selected track and on every suggestion', async () => {
    http
      .expectOne({ method: 'GET', url: '/api/playlists/p-1' })
      .flush(playlist([item(0, 'Ochre Morning', '4A', 91.88), item(1, 'Warm Field', '8A', 110.55, ['Flowing', 'Lyrisch']), item(5, 'Copper Wire', '8A', 112.11)]));
    await settle();
    expect(rows().map(words)).toEqual([
      '1 Ochre Morning Nordvik Collective 4A 92',
      '2 Warm Field Nordvik Collective Flowing Lyrisch 8A 111',
      '6 Copper Wire Nordvik Collective 8A 112',
    ]);

    rows()[1]?.click();
    await fixture.whenStable();
    http
      .expectOne('/api/playlists/p-1/items/1/suggestions')
      .flush(suggestions([suggestion('Red Clay Dance', '9A', 117.02, 2023, 2024, ['Flowing']), suggestion('Iron Lattice', '9A', 117.02, 2025)]));
    await settle();

    expect(text('app-selected-track')).toBe('Selected · #2 Warm Field Nordvik Collective Flowing Lyrisch Key 8A BPM 111');
    expect(all('app-suggestions tbody tr')).toEqual([
      'Red Clay Dance Mika Holm, Lune Flowing 9A +1 117 +6 2023 2024',
      'Iron Lattice Mika Holm, Lune 9A +1 117 +6 2025 2024',
    ]);
    expect(all('app-suggestions .chip')).toEqual(['Flowing']);
    // her second label takes the second colour; Lyrisch, her first, the first
    expect(root().querySelector('app-suggestions .chip')?.classList.contains('chip-1')).toBe(true);
    expect(root().querySelector('app-selected-track .chip:last-child')?.classList.contains('chip-0')).toBe(true);
  });

  const pills = (): HTMLButtonElement[] => Array.from(root().querySelectorAll<HTMLButtonElement>('app-suggestions .filter'));
  const sortSelect = (): HTMLSelectElement => root().querySelector<HTMLSelectElement>('app-suggestions select')!;

  it('lists her labels in her order as filter buttons and the three sorts, newest found chosen', async () => {
    await open();
    await select(2, suggestions([suggestion('Iron Lattice', '9A', 117.02, 2025)]));

    expect(pills().map(words)).toEqual(['Lyrisch', 'Flowing']);
    expect(pills().map((pill) => pill.getAttribute('aria-pressed'))).toEqual(['false', 'false']);
    expect(all('app-suggestions option')).toEqual(['Newest found', 'Newest release', 'Closest BPM']);
    expect(sortSelect().value).toBe('found');
    expect(root().querySelector('app-suggestions [role=group]')?.getAttribute('aria-label')).toBe('Filter by label');
  });

  it('shows no filter or sort before a track is selected', async () => {
    await open();

    expect(root().querySelector('app-suggestions .controls')).toBeNull();
  });

  it('choosing labels asks for the matches with any of them; a second click takes the label out again', async () => {
    await open();
    await select(2, suggestions([suggestion('Iron Lattice', '9A', 117.02, 2025), suggestion('Red Clay Dance', '8A', 112, 2023, 2008, ['Flowing'])]));

    pills()[1]?.click();
    await fixture.whenStable();
    expect(pills()[1]?.getAttribute('aria-pressed')).toBe('true');
    expect(all('app-suggestions tbody tr')).toHaveLength(2); // the list stays until the new one is there
    http.expectOne('/api/playlists/p-1/items/5/suggestions?labels=l-2').flush(suggestions([suggestion('Red Clay Dance', '8A', 112, 2023, 2008, ['Flowing'])]));
    await settle();
    expect(all('app-suggestions tbody tr')).toEqual(['Red Clay Dance Mika Holm, Lune Flowing 8A = 112 ±0 2023 2008']);

    pills()[0]?.click();
    await fixture.whenStable();
    http.expectOne('/api/playlists/p-1/items/5/suggestions?labels=l-2,l-1').flush(suggestions([]));
    await settle();
    expect(text('app-suggestions .summary')).toBe('Key 8A · 7A · 9A · 8B — BPM 102–122 — 0 matches');

    pills()[1]?.click();
    await fixture.whenStable();
    expect(pills().map((pill) => pill.getAttribute('aria-pressed'))).toEqual(['true', 'false']);
    http.expectOne('/api/playlists/p-1/items/5/suggestions?labels=l-1').flush(suggestions([]));
    await settle();
  });

  it('choosing a sort asks for it, and the first one is back without a sort in the URL', async () => {
    await open();
    await select(2, suggestions([suggestion('Iron Lattice', '9A', 117.02, 2025)]));

    sortSelect().value = 'release';
    sortSelect().dispatchEvent(new Event('change'));
    await fixture.whenStable();
    http.expectOne('/api/playlists/p-1/items/5/suggestions?sort=release').flush(suggestions([suggestion('Basalt Choir', '8A', 112, 2024, 2025)]));
    await settle();
    expect(all('app-suggestions tbody tr')).toEqual(['Basalt Choir Mika Holm, Lune 8A = 112 ±0 2024 2025']);
    expect(sortSelect().value).toBe('release');

    sortSelect().value = 'bpm';
    sortSelect().dispatchEvent(new Event('change'));
    await fixture.whenStable();
    http.expectOne('/api/playlists/p-1/items/5/suggestions?sort=bpm').flush(suggestions([]));
    await settle();

    sortSelect().value = 'found';
    sortSelect().dispatchEvent(new Event('change'));
    await fixture.whenStable();
    http.expectOne('/api/playlists/p-1/items/5/suggestions').flush(suggestions([]));
    await settle();
  });

  it('ignores a sort it does not know', async () => {
    await open();
    await select(2, suggestions([]));
    const option = document.createElement('option');
    option.value = 'loudest';
    sortSelect().append(option);

    sortSelect().value = 'loudest';
    sortSelect().dispatchEvent(new Event('change'));
    await fixture.whenStable();

    http.expectNone((request) => request.url.includes('suggestions'));
  });

  it('shows the request id when new suggestions fail to load', async () => {
    await open();
    await select(2, suggestions([]));

    pills()[0]?.click();
    await fixture.whenStable();
    http.expectOne('/api/playlists/p-1/items/5/suggestions?labels=l-1').flush({ error: 'x', requestId: 'r-9' }, { status: 500, statusText: 'Error' });
    await settle();

    expect(text('app-suggestions [role=alert]')).toBe('Could not load the suggestions. Request id: r-9');
  });

  it('shows no table when nothing matches the chosen labels', async () => {
    await open();
    await select(2, suggestions([suggestion('Iron Lattice', '9A', 117.02, 2025)]));
    pills()[0]?.click();
    await fixture.whenStable();
    http.expectOne('/api/playlists/p-1/items/5/suggestions?labels=l-1').flush(suggestions([]));
    await settle();

    expect(text('app-suggestions .summary')).toBe('Key 8A · 7A · 9A · 8B — BPM 102–122 — 0 matches');
    expect(root().querySelector('app-suggestions table')).toBeNull();
    expect(pills()[0]?.getAttribute('aria-pressed')).toBe('true');
  });

  it('shows the request id when the playlist cannot be opened', async () => {
    http.expectOne('/api/playlists/p-1').flush({ error: 'unknown_playlist', requestId: 'r-8' }, { status: 404, statusText: 'Not Found' });
    await settle();

    expect(text('[role=alert]')).toBe('Could not open this playlist. Request id: r-8');
    expect(rows()).toEqual([]);
  });

  it('says only that it could not open when there is no request id', async () => {
    http.expectOne('/api/playlists/p-1').flush(null, { status: 502, statusText: 'Bad Gateway' });
    await settle();

    expect(text('[role=alert]')).toBe('Could not open this playlist.');
  });

  it('Try again opens a playlist that could not be opened', async () => {
    http.expectOne('/api/playlists/p-1').flush(null, { status: 502, statusText: 'Bad Gateway' });
    await settle();

    root().querySelector<HTMLButtonElement>('[role=alert] + button')!.click();
    await fixture.whenStable();
    expect(text('p')).toBe('Opening the playlist…');
    await open();

    expect(text('h1')).toBe('Perjantaitanssit 21.11.2026');
    expect(root().querySelector('[role=alert]')).toBeNull();
  });
});
