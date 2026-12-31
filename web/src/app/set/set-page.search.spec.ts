import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { FoundTrack, FoundTracks } from '../api/types';
import { PlayerStore } from '../player/player.store';
import { SEARCH_PAUSE_MS } from './library-search.store';
import { SetPageComponent } from './set-page.component';
import { NO_RECENT, found, item, playlist, slotsReady, words } from './set.testing';

/** The set page in mode Search: the DJ's whole library by title or artist, and a found track as the candidate (US12). */
describe('SetPageComponent, mode Search', () => {
  let fixture: ComponentFixture<SetPageComponent>;
  let http: HttpTestingController;

  const warmField = item(0, 'Warm Field');
  const copperWire = item(1, 'Copper Wire');
  const trackP: FoundTrack = { ...found('Track P', false, '3B', 90), artists: ['Nomad Choir'], labels: ['Flowing'] };
  const answer = (...tracks: FoundTrack[]): FoundTracks => ({ tracks, total: tracks.length });

  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting(), NO_RECENT] });
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => {
    http.verify();
  });

  const root = (): HTMLElement => fixture.nativeElement as HTMLElement;
  const text = (selector: string): string => words(root().querySelector(selector));
  const rows = (): string[] => Array.from(root().querySelectorAll('app-library-search li'), words);
  const field = (): HTMLInputElement => root().querySelector('app-library-search input')!;
  const pick = (at: number): HTMLButtonElement => root().querySelectorAll<HTMLButtonElement>('app-library-search button.choose')[at];
  const slots = (): string[] => Array.from(root().querySelectorAll('.slot'), words);
  const url = (query = ''): string => `/api/playlists/p-1/library-tracks?q=${query}`;

  async function settle(ms = 0): Promise<void> {
    await new Promise((resolve) => setTimeout(resolve, ms));
    await fixture.whenStable();
  }

  async function click(element: Element | null | undefined): Promise<void> {
    (element as HTMLElement).click();
    await settle();
  }

  async function type(query: string): Promise<void> {
    field().value = query;
    field().dispatchEvent(new Event('input'));
    await settle(SEARCH_PAUSE_MS + 20);
  }

  /** The page on its playlist, in mode Search with this first answer; nothing is selected yet. */
  async function searching(first: FoundTracks, editable = true): Promise<void> {
    fixture = TestBed.createComponent(SetPageComponent);
    fixture.componentRef.setInput('playlistId', 'p-1');
    await fixture.whenStable();
    http.expectOne('/api/labels').flush([{ id: 'l-1', name: 'Flowing', playlists: [] }]);
    http.expectOne('/api/playlists/p-1').flush(playlist([warmField, copperWire], editable));
    await settle();
    await click(Array.from(root().querySelectorAll('nav.modes button')).find((tab) => words(tab) === 'Search'));
    expect(text('app-library-search [role=status]')).toBe('Searching your library…');
    http.expectOne(url()).flush(first);
    await settle();
  }

  const select = (at: number): Promise<void> => click(root().querySelectorAll('app-source-playlist button.row')[at]);

  it('is the third tab; it starts with their newest finds, also before the DJ selects a track', async () => {
    await searching(answer(trackP, found('Undated')));

    expect(Array.from(root().querySelectorAll('nav.modes button'), words)).toEqual(['Suggestions', 'Playlists', 'Search']);
    expect(text('nav.modes [aria-current=page]')).toBe('Search');
    expect(root().querySelector('app-suggestions, app-playlists-mode')).toBeNull();
    expect(field().getAttribute('aria-label')).toBe('Search your library');
    expect(field().placeholder).toBe('Search your library');
    expect(text('app-library-search [role=status]')).toBe('2 tracks, whatever the key and BPM');
    expect(root().querySelector('app-library-search ul')?.getAttribute('aria-label')).toBe('Found tracks');
    expect(rows()).toEqual([
      'Track P Nomad Choir Flowing Key 3B BPM 90 Found 2024 Released rel. 2024',
      'Undated Mika Holm, Lune Key – BPM – Found 2024 Released rel. 2024',
    ]);
  });

  it('a track without a key has no colour', async () => {
    await searching(answer(trackP, found('Undated')));

    expect(Array.from(root().querySelectorAll('app-library-search app-key'), (key) => key.querySelector('.pill') !== null)).toEqual([true, false]);
  });

  it('a track that is in the source playlist says so, and can be inserted again, as in mode Playlists', async () => {
    await searching(answer(found('Warm Field', true)));
    await select(1);

    expect(rows()).toEqual(['Warm Field Mika Holm, Lune Key – BPM – in set']);
    await click(pick(0));
    expect(slots()).toEqual(['+ Insert here: Warm Field', '+ Insert here: Warm Field']);
  });

  it('searches what the DJ types, without the spaces around it, from the top of the list', async () => {
    await searching(answer(trackP, found('Undated')));
    const list = root().querySelector('app-library-search ul')!;
    list.scrollTop = 400;

    await type(' nomad ');

    http.expectOne(url('nomad')).flush({ tracks: [trackP], total: 1 });
    await settle();
    expect(rows()).toHaveLength(1);
    expect(list.scrollTop).toBe(0);

    await type('nomad'); // the same words: nothing to ask
    await type('nomad zzz');
    http.expectOne(url('nomad%20zzz')).flush({ tracks: [], total: 0 });
    await settle();
    expect(text('app-library-search [role=status]')).toBe('Nothing found.');
    expect(root().querySelector('app-library-search ul')).toBeNull();
  });

  it('says how many there are when it shows only the first, and that typing more narrows it', async () => {
    await searching({ tracks: [trackP], total: 1841 });

    expect(text('app-library-search [role=status]')).toBe('The newest 1 of 1,841 tracks, whatever the key and BPM. Type more to narrow it down.');
  });

  it('a click makes a found track the candidate without playing it', async () => {
    await searching(answer(trackP, found('Undated')));
    await select(1);
    await click(pick(0));

    expect(Array.from(root().querySelectorAll('app-library-search li'), (row) => row.classList.contains('candidate'))).toEqual([true, false]);
    expect(pick(0).getAttribute('aria-pressed')).toBe('true');
    expect(slots()).toEqual(['+ Insert here: Track P', '+ Insert here: Track P']);
    expect(text('app-library-search .place')).toBe('');
  });

  it('its play button plays a found track and makes it the candidate too', async () => {
    const play = vi.spyOn(TestBed.inject(PlayerStore), 'play').mockResolvedValue();
    await searching(answer(trackP));

    await click(root().querySelector('app-library-search app-play-button button'));

    expect(play).toHaveBeenCalledWith(expect.objectContaining({ reference: 'ref-Track P', playlistId: undefined }));
    expect(root().querySelector('app-library-search li.candidate')).not.toBeNull();
  });

  it('before a selection a found track waits for the track it goes next to, which a screen reader hears', async () => {
    await searching(answer(trackP));
    const place = root().querySelector('app-library-search .place');
    expect(place?.getAttribute('role')).toBe('status'); // there before its text, or it is not read out
    expect(words(place)).toBe('');
    await click(pick(0));
    expect(slots()).toEqual([]);
    expect(root().querySelector('app-library-search .place')).toBe(place);
    expect(text('app-library-search .place')).toBe('Select the track in the source playlist that it goes next to.');

    await select(0);

    expect(slots()).toEqual(['+ Insert here: Track P', '+ Insert here: Track P']);
    expect(text('app-library-search .place')).toBe('');
  });

  it('the second click of a double-click never inserts: the slots are out of action while they are new, unseen', async () => {
    await searching(answer(trackP));
    await click(pick(0));
    await select(1);
    const slot = (): HTMLButtonElement => root().querySelector<HTMLButtonElement>('.slot')!;
    expect(slot().getAttribute('aria-disabled')).toBe('true');
    expect(slot().disabled).toBe(false);

    await click(slot());
    await settle(200);
    await click(slot());
    http.expectNone('/api/commands/insert-track');
    await slotsReady(root());

    await select(0); // they move, so it starts again
    await click(slot());
    http.expectNone('/api/commands/insert-track');
    await slotsReady(root());

    // A slow double-click is one for the browser still, after the pause.
    slot().dispatchEvent(new MouseEvent('click', { detail: 2 }));
    await settle();
    http.expectNone('/api/commands/insert-track');

    slot().dispatchEvent(new MouseEvent('click', { detail: 1 }));
    await settle();
    expect(http.expectOne('/api/commands/insert-track').request.body).toMatchObject({ position: 0, reference: 'ref-Track P' });
  });

  it('asks for no place in a playlist the DJ may not change', async () => {
    await searching(answer(trackP), false);
    await click(pick(0));

    expect(text('app-library-search .place')).toBe('');
  });

  it('after an insert their search stays, the track says "in set" and it is the selected one', async () => {
    await searching(answer(found('Undated')));
    await type('nomad');
    http.expectOne(url('nomad')).flush(answer(trackP));
    await settle();
    await select(1);
    await click(pick(0));

    await slotsReady(root());
    await click(root().querySelectorAll('.slot')[1]);
    http.expectOne('/api/commands/insert-track').flush(null);
    await settle();
    http.expectOne('/api/playlists/p-1').flush(playlist([warmField, copperWire, item(2, 'Track P', '3B', 90)]));
    await settle();
    http.expectOne(url('nomad')).flush(answer({ ...trackP, inPlaylist: true }));
    await settle();

    expect(field().value).toBe('nomad');
    expect(rows()).toEqual(['Track P Nomad Choir Flowing Key 3B BPM 90 in set']);
    expect(text('app-selected-track h2')).toBe('Track P');
    expect(root().querySelector('.candidate')).toBeNull();
    expect(slots()).toEqual([]);
  });

  it('a failed search shows the request id and can be tried again', async () => {
    await searching(answer(trackP));
    await type('nomad');
    http.expectOne(url('nomad')).flush({ error: 'internal', requestId: 'r-9' }, { status: 500, statusText: 'Internal Server Error' });
    await settle();
    expect(text('app-library-search [role=alert]')).toBe('Could not search your library. Request id: r-9');
    expect(rows()).toEqual([]);

    await click(root().querySelector('app-library-search .again'));
    http.expectOne(url('nomad')).flush(null, { status: 502, statusText: 'Bad Gateway' });
    await settle();
    expect(text('app-library-search [role=alert]')).toBe('Could not search your library.');

    await click(root().querySelector('app-library-search .again'));
    http.expectOne(url('nomad')).flush(answer(trackP));
    await settle();
    expect(root().querySelector('app-library-search [role=alert]')).toBeNull();
    expect(rows()).toHaveLength(1);
  });
});
