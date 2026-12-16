import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { PlaylistDetail, PlaylistOfTrack } from '../api/types';
import { SetPageComponent } from './set-page.component';
import { item, playlist, suggestions } from './set.testing';

/** The set page in mode Playlists: the list of a track, a playlist opened around it, and taking over a sequence. */
describe('SetPageComponent, mode Playlists', () => {
  let fixture: ComponentFixture<SetPageComponent>;
  let http: HttpTestingController;

  const afterglow: PlaylistOfTrack = { id: 'p-2', name: 'Afterglow favourites', position: 1, sourcePosition: 1, trackCount: 4 };
  const earlier: PlaylistOfTrack = { id: 'p-3', name: 'Perjantaitanssit 12.9.2025', position: 8, sourcePosition: 8, trackCount: 12 };

  beforeEach(async () => {
    TestBed.configureTestingModule({ providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting()] });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(SetPageComponent);
    fixture.componentRef.setInput('playlistId', 'p-1');
    await fixture.whenStable();
    http.expectOne('/api/labels').flush([{ id: 'l-1', name: 'Flowing', playlists: [] }]);
    http
      .expectOne('/api/playlists/p-1')
      .flush(playlist([item(0, 'Ochre Morning', '4A', 91.88), item(1, 'Lantern Steps', '6A', 104), item(5, 'Copper Wire', '8A', 112.11)]));
    await settle();
  });

  afterEach(() => {
    http.verify();
  });

  const root = (): HTMLElement => fixture.nativeElement as HTMLElement;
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
  const click = async (element: Element | null | undefined): Promise<void> => {
    (element as HTMLElement).click();
    await fixture.whenStable();
  };
  const tab = (name: string): HTMLButtonElement | undefined =>
    Array.from(root().querySelectorAll<HTMLButtonElement>('nav.modes button')).find((button) => words(button) === name);
  const playlistRows = (): HTMLButtonElement[] => Array.from(root().querySelectorAll<HTMLButtonElement>('app-playlists-mode .plrow'));
  const trackButtons = (): HTMLButtonElement[] => Array.from(root().querySelectorAll<HTMLButtonElement>('app-playlists-mode td.track button'));
  const slots = (): HTMLButtonElement[] => Array.from(root().querySelectorAll<HTMLButtonElement>('app-source-playlist .slot'));

  async function settle(): Promise<void> {
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();
  }

  /** Selects Copper Wire (position 5) and goes to mode Playlists; the suggestions come first, then the playlists. */
  async function inPlaylistsMode(list: readonly PlaylistOfTrack[] = [afterglow, earlier]): Promise<void> {
    await click(root().querySelectorAll('app-source-playlist button.row')[2]);
    http.expectOne('/api/playlists/p-1/items/5/suggestions').flush(suggestions([]));
    await settle();
    await click(tab('Playlists'));
    http.expectOne('/api/playlists/p-1/items/5/playlists').flush(list);
    await settle();
  }

  /** The earlier set: 12 tracks, Copper Wire at position 8 (#9), Ochre Morning (also in the source playlist) at #8. */
  const earlierSet = (): PlaylistDetail => ({
    id: 'p-3',
    name: 'Perjantaitanssit 12.9.2025',
    snapshotId: 'e1',
    editable: true,
    holdsOtherEntries: false,
    otherEntries: [],
    items: [
      ...Array.from({ length: 7 }, (_, at) => item(at, `Opener ${at}`)),
      { ...item(7, 'Ochre Morning', '4A', 91.88), foundYear: null },
      item(8, 'Copper Wire', '8A', 112.11),
      item(9, 'Basalt Choir', '8A', 110.55, ['Flowing']),
      item(10, 'Iron Lattice', '9A', 117.02),
      item(11, 'Closer'),
    ],
  });

  async function opened(): Promise<void> {
    await click(playlistRows()[1]);
    http.expectOne('/api/playlists/p-3').flush(earlierSet());
    await settle();
  }

  it('has a tab for each mode, Suggestions current at first', () => {
    expect(all('nav.modes button')).toEqual(['Suggestions', 'Playlists']);
    expect(tab('Suggestions')?.getAttribute('aria-current')).toBe('page');
    expect(tab('Playlists')?.getAttribute('aria-current')).toBeNull();
  });

  it('shows the playlists of the selected track in the order of the API with position and track count', async () => {
    await inPlaylistsMode();

    expect(tab('Playlists')?.getAttribute('aria-current')).toBe('page');
    expect(tab('Suggestions')?.getAttribute('aria-current')).toBeNull();
    expect(root().querySelector('app-suggestions')).toBeNull();
    expect(text('app-playlists-mode .note')).toBe('Copper Wire is in 2 other playlists. Open one to see the 2 tracks before and after it.');
    expect(all('app-playlists-mode .plrow')).toEqual(['▸ Afterglow favourites #2 of 4', '▸ Perjantaitanssit 12.9.2025 #9 of 12']);
    expect(playlistRows().map((row) => row.getAttribute('aria-expanded'))).toEqual(['false', 'false']);
  });

  it('says one playlist in the singular', async () => {
    await inPlaylistsMode([afterglow]);

    expect(text('app-playlists-mode .note')).toBe('Copper Wire is in 1 other playlist. Open one to see the 2 tracks before and after it.');
  });

  it('says the track is in no other playlist', async () => {
    await inPlaylistsMode([]);

    expect(text('app-playlists-mode')).toBe('Copper Wire is in no other playlist.');
    expect(playlistRows()).toEqual([]);
  });

  it('says it is loading, and shows the request id when the playlists fail', async () => {
    await click(root().querySelectorAll('app-source-playlist button.row')[2]);
    http.expectOne('/api/playlists/p-1/items/5/suggestions').flush(suggestions([]));
    await settle();
    await click(tab('Playlists'));
    expect(text('app-playlists-mode')).toBe('Loading the playlists…');

    http.expectOne('/api/playlists/p-1/items/5/playlists').flush({ error: 'x', requestId: 'r-7' }, { status: 500, statusText: 'Error' });
    await settle();

    expect(text('app-playlists-mode [role=alert]')).toBe('Could not load the playlists. Request id: r-7');
  });

  it('says only that the playlists failed when there is no request id', async () => {
    await click(root().querySelectorAll('app-source-playlist button.row')[2]);
    http.expectOne('/api/playlists/p-1/items/5/suggestions').flush(suggestions([]));
    await settle();
    await click(tab('Playlists'));

    http.expectOne('/api/playlists/p-1/items/5/playlists').error(new ProgressEvent('error'));
    await settle();

    expect(text('app-playlists-mode [role=alert]')).toBe('Could not load the playlists.');
  });

  it('shows nothing in mode Playlists before a track is selected', async () => {
    await click(tab('Playlists'));

    expect(text('app-playlists-mode')).toBe('');
    expect(text('app-selected-track')).toContain('Select a track');
  });

  it('opens a playlist with the 2 tracks before and after the selected one, which is highlighted', async () => {
    await inPlaylistsMode();

    await click(playlistRows()[1]);
    expect(text('app-playlists-mode .open')).toBe('Opening Perjantaitanssit 12.9.2025…');
    http.expectOne('/api/playlists/p-3').flush(earlierSet());
    await settle();

    expect(playlistRows()[1]?.getAttribute('aria-expanded')).toBe('true');
    expect(text('app-playlists-mode .plrow[aria-expanded=true]')).toBe('▾ Perjantaitanssit 12.9.2025 #9 of 12');
    expect(all('app-playlists-mode thead th')).toEqual(['Play', '#', 'Track', 'Key', 'BPM', 'Found', 'Labels', 'More options']);
    expect(all('app-playlists-mode tbody tr')).toEqual([
      '7 Opener 6 Nordvik Collective 8A 112 2023',
      '8 Ochre Morning Nordvik Collective · already in source playlist 4A 92 –',
      '9 Copper Wire Nordvik Collective · selected 8A 112 2023',
      '10 Basalt Choir Nordvik Collective 8A 111 2023 Flowing',
      '11 Iron Lattice Nordvik Collective 9A 117 2023',
    ]);
    expect(Array.from(root().querySelectorAll('app-playlists-mode tbody tr'), (tr) => tr.classList.contains('selected'))).toEqual([false, false, true, false, false]);
    expect(text('app-playlists-mode .link')).toBe('Show all (12)');
  });

  it('marks a track that is in the source playlist, but not the highlighted one twice, and shows a missing key and BPM as a dash', async () => {
    await inPlaylistsMode();
    await click(playlistRows()[1]);
    http.expectOne('/api/playlists/p-3').flush({ ...earlierSet(), items: [item(7, 'No Data', null, null), item(8, 'Copper Wire'), item(9, 'Lantern Steps')] });
    await settle();

    expect(all('app-playlists-mode tbody tr')).toEqual([
      '8 No Data Nordvik Collective – – 2023',
      '9 Copper Wire Nordvik Collective · selected 8A 112 2023',
      '10 Lantern Steps Nordvik Collective · already in source playlist 8A 112 2023',
    ]);
  });

  it('numbers an opened playlist as Spotify does, with its other entries greyed between the tracks and no buttons on them', async () => {
    await inPlaylistsMode([{ ...earlier, sourcePosition: 9, trackCount: 15 }]);
    expect(text('app-playlists-mode .plrow')).toBe('▸ Perjantaitanssit 12.9.2025 #10 of 15');
    await click(playlistRows()[0]);
    const set = earlierSet();
    // Spotify: a local file first, then the tracks, a removed track after Copper Wire (position 8) and one at the end.
    http.expectOne('/api/playlists/p-3').flush({
      ...set,
      holdsOtherEntries: true,
      editable: false,
      items: set.items.map((track) => ({ ...track, sourcePosition: track.position + (track.position > 8 ? 2 : 1) })),
      otherEntries: [
        { sourcePosition: 0, kind: 'local_file', name: null, by: null },
        { sourcePosition: 10, kind: 'unavailable', name: null, by: null },
        { sourcePosition: 14, kind: 'episode', name: 'Breathwork 12', by: null },
      ],
    });
    await settle();

    expect(all('app-playlists-mode tbody tr')).toEqual([
      '8 Opener 6 Nordvik Collective 8A 112 2023',
      '9 Ochre Morning Nordvik Collective · already in source playlist 4A 92 –',
      '10 Copper Wire Nordvik Collective · selected 8A 112 2023',
      '11 Unavailable track Spotify no longer has this track: Flowkey cannot play or change it.',
      '12 Basalt Choir Nordvik Collective 8A 111 2023 Flowing',
      '13 Iron Lattice Nordvik Collective 9A 117 2023',
    ]);
    const greyed = root().querySelector('app-playlists-mode tr.other');
    expect(greyed?.querySelectorAll('button, app-play-button, app-track-options')).toHaveLength(0);
    expect(greyed?.getAttribute('title')).toBe('Spotify no longer has this track: Flowkey cannot play or change it.');
    expect(text('app-playlists-mode .link')).toBe('Show all (15)');

    await click(root().querySelector('app-playlists-mode .link'));
    expect(text('app-playlists-mode tbody tr:first-child')).toBe('1 Local file Local file A local file: Flowkey cannot play or change it.');
    expect(text('app-playlists-mode tbody tr:last-child')).toBe('15 Breathwork 12 Episode An episode: Flowkey cannot play or change it.');
  });

  it('shows the whole playlist with "Show all", and no button then', async () => {
    await inPlaylistsMode();
    await opened();

    await click(root().querySelector('app-playlists-mode .link'));

    expect(all('app-playlists-mode tbody tr')).toHaveLength(12);
    expect(text('app-playlists-mode tbody tr:first-child')).toBe('1 Opener 0 Nordvik Collective 8A 112 2023');
    expect(root().querySelector('app-playlists-mode .link')).toBeNull();
  });

  it('has no "Show all" when the window already holds the whole playlist', async () => {
    await inPlaylistsMode();
    await click(playlistRows()[1]);
    http.expectOne('/api/playlists/p-3').flush({ ...earlierSet(), items: [item(7, 'Ember Path'), item(8, 'Copper Wire')] });
    await settle();

    expect(root().querySelector('app-playlists-mode .link')).toBeNull();
  });

  it('a second click closes the opened playlist; another one replaces it', async () => {
    await inPlaylistsMode();
    await opened();

    await click(playlistRows()[1]);
    expect(root().querySelector('app-playlists-mode .open')).toBeNull();

    await click(playlistRows()[1]);
    http.expectOne('/api/playlists/p-3').flush(earlierSet());
    await settle();
    await click(playlistRows()[0]);
    http.expectOne('/api/playlists/p-2').flush({ ...earlierSet(), id: 'p-2' });
    await settle();

    expect(playlistRows().map((row) => row.getAttribute('aria-expanded'))).toEqual(['true', 'false']);
    expect(root().querySelectorAll('app-playlists-mode .open')).toHaveLength(1);
  });

  it('shows the request id when the opened playlist cannot be loaded', async () => {
    await inPlaylistsMode();
    await click(playlistRows()[1]);

    http.expectOne('/api/playlists/p-3').flush({ error: 'x', requestId: 'r-8' }, { status: 500, statusText: 'Error' });
    await settle();

    expect(text('app-playlists-mode .open [role=alert]')).toBe('Could not open Perjantaitanssit 12.9.2025. Request id: r-8');
  });

  it('says only that it could not open the playlist when there is no request id', async () => {
    await inPlaylistsMode();
    await click(playlistRows()[1]);

    http.expectOne('/api/playlists/p-3').error(new ProgressEvent('error'));
    await settle();

    expect(text('app-playlists-mode .open [role=alert]')).toBe('Could not open Perjantaitanssit 12.9.2025.');
  });

  it('a click on a track makes it the candidate, one at most, and shows the insert slots', async () => {
    await inPlaylistsMode();
    await opened();
    expect(slots()).toEqual([]);

    await click(trackButtons()[2]); // Basalt Choir; Copper Wire has no button, the buttons are Opener 6, Ochre Morning, Basalt Choir, Iron Lattice

    expect(trackButtons().map((b) => b.getAttribute('aria-pressed'))).toEqual(['false', 'false', 'true', 'false']);
    expect(all('app-source-playlist .slot')).toEqual(['+ Insert here: Basalt Choir', '+ Insert here: Basalt Choir']);

    await click(trackButtons()[3]);

    expect(trackButtons().map((b) => b.getAttribute('aria-pressed'))).toEqual(['false', 'false', 'false', 'true']);
    expect(all('app-source-playlist .slot')).toEqual(['+ Insert here: Iron Lattice', '+ Insert here: Iron Lattice']);
    expect(Array.from(root().querySelectorAll('app-playlists-mode tbody tr'), (tr) => tr.classList.contains('candidate'))).toEqual([false, false, false, false, true]);
  });

  it('the candidate goes when she changes the mode', async () => {
    await inPlaylistsMode();
    await opened();
    await click(trackButtons()[2]);

    await click(tab('Suggestions'));

    expect(slots()).toEqual([]);
  });

  it('takes over a sequence: the inserted track is selected and the playlist stays open around it', async () => {
    await inPlaylistsMode();
    await opened();
    await click(trackButtons()[2]); // Basalt Choir

    await click(slots()[1]); // below Copper Wire
    const post = http.expectOne({ method: 'POST', url: '/api/commands/insert-track' });
    expect(post.request.body).toEqual({ playlistId: 'p-1', snapshotId: 's1', position: 6, source: 'fake', reference: 'ref-Basalt Choir' });
    post.flush(null, { status: 204, statusText: 'No Content' });
    await settle();
    http.expectOne('/api/playlists/p-1').flush({
      ...playlist([item(0, 'Ochre Morning', '4A', 91.88), item(5, 'Copper Wire', '8A', 112.11), item(6, 'Basalt Choir', '8A', 110.55)]),
      snapshotId: 's2',
    });
    await settle();
    http.expectOne('/api/playlists/p-1/items/6/playlists').flush([afterglow, { ...earlier, position: 9 }]);
    await settle();

    expect(text('app-selected-track')).toBe('Selected · #7 Basalt Choir Nordvik Collective Key 8A BPM 111');
    expect(slots()).toEqual([]);
    expect(playlistRows().map((row) => row.getAttribute('aria-expanded'))).toEqual(['false', 'true']);
    expect(all('app-playlists-mode tbody tr')).toEqual([
      '8 Ochre Morning Nordvik Collective · already in source playlist 4A 92 –',
      '9 Copper Wire Nordvik Collective · already in source playlist 8A 112 2023',
      '10 Basalt Choir Nordvik Collective · selected 8A 111 2023 Flowing',
      '11 Iron Lattice Nordvik Collective 9A 117 2023',
      '12 Closer Nordvik Collective 8A 112 2023',
    ]);
  });

  it('closes the opened playlist when she selects another track of the source playlist', async () => {
    await inPlaylistsMode();
    await opened();

    await click(root().querySelectorAll('app-source-playlist button.row')[0]);
    http.expectOne('/api/playlists/p-1/items/0/playlists').flush([afterglow]);
    await settle();

    expect(root().querySelector('app-playlists-mode .open')).toBeNull();
    expect(all('app-playlists-mode .plrow')).toEqual(['▸ Afterglow favourites #2 of 4']);
  });
});
