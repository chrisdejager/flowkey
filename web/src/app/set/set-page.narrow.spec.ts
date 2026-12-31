import { CdkDrag, CdkDropList } from '@angular/cdk/drag-drop';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { By } from '@angular/platform-browser';
import { provideRouter } from '@angular/router';
import { PlaylistDetail } from '../api/types';
import { PlayerStore } from '../player/player.store';
import { resizeTo } from '../screen.testing';
import { SetPageComponent } from './set-page.component';
import { NO_RECENT, found, item, playlist, slotsReady, suggestion, suggestions, words } from './set.testing';

/**
 * The set page on a narrow screen: the playlist or its matches, one at a time. jsdom lays nothing out, so which column is out of sight is
 * the class that hides it; what the DJ sees is in web/e2e/phone.spec.ts.
 */
describe('SetPageComponent, on a narrow screen', () => {
  let fixture: ComponentFixture<SetPageComponent>;
  let http: HttpTestingController;
  const scrolled = vi.fn();

  beforeEach(() => {
    Element.prototype.scrollIntoView = scrolled; // not in jsdom
    TestBed.configureTestingModule({ providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting(), NO_RECENT] });
    http = TestBed.inject(HttpTestingController);
    resizeTo('narrow');
  });

  afterEach(() => {
    http.verify();
    scrolled.mockReset();
  });

  const root = (): HTMLElement => fixture.nativeElement as HTMLElement;
  const switchButtons = (): HTMLButtonElement[] => Array.from(root().querySelectorAll<HTMLButtonElement>('.switch button'));
  const shown = (): string => words(switchButtons().find((button) => button.getAttribute('aria-pressed') === 'true') ?? null);
  const matchesShown = (): boolean => root().querySelector('.columns')!.classList.contains('matches');
  const row = (at: number): HTMLButtonElement => root().querySelectorAll<HTMLButtonElement>('app-source-playlist button.row')[at];
  const slots = (): HTMLButtonElement[] => Array.from(root().querySelectorAll<HTMLButtonElement>('.slot'));
  const shielded = (): boolean => root().querySelector('.columns > .shield') !== null;
  const mode = (name: string): Element | undefined => Array.from(root().querySelectorAll('nav.modes button')).find((tab) => words(tab) === name);

  async function settle(ms = 0): Promise<void> {
    await new Promise((resolve) => setTimeout(resolve, ms));
    await fixture.whenStable();
  }

  async function click(element: Element | null | undefined): Promise<void> {
    element!.dispatchEvent(new MouseEvent('click', { bubbles: true, detail: 1 }));
    await settle();
  }

  async function open(detail: PlaylistDetail = playlist([item(0, 'Warm Field'), item(1, 'Copper Wire'), item(2, 'Iron Bell')])): Promise<void> {
    fixture = TestBed.createComponent(SetPageComponent);
    fixture.componentRef.setInput('playlistId', 'p-1');
    await fixture.whenStable();
    http.expectOne('/api/labels').flush([]);
    http.expectOne('/api/playlists/p-1').flush(detail);
    await settle();
  }

  /** The DJ selects a track, and its matches are there. */
  async function select(at: number, titles: readonly string[] = ['Track D', 'Track E']): Promise<void> {
    await click(row(at));
    http.expectOne(`/api/playlists/p-1/items/${at}/suggestions`).flush(suggestions(titles.map((title) => suggestion(title, '8A', 112, 2024))));
    await settle();
  }

  const show = (name: 'Playlist' | 'Matches'): Promise<void> => click(switchButtons().find((button) => words(button).startsWith(name)));
  const suggested = (at: number): Element => root().querySelectorAll('app-suggestions button.choose')[at];

  it('starts with the playlist; selecting a track stays there, and the switch says how many matches it has', async () => {
    await open();
    expect(root().querySelector('.switch')?.getAttribute('aria-label')).toBe('Show');
    expect(switchButtons().map(words)).toEqual(['Playlist', 'Matches']);
    expect(shown()).toBe('Playlist');

    await select(1);

    expect(shown()).toBe('Playlist');
    expect(matchesShown()).toBe(false);
    expect(switchButtons().map(words)).toEqual(['Playlist', 'Matches 2']);

    await show('Matches');
    expect(shown()).toBe('Matches 2');
    expect(matchesShown()).toBe(true);
    await show('Playlist');
    expect(matchesShown()).toBe(false);
  });

  it('counts the playlists of the track in mode Playlists, and nothing in Search', async () => {
    await open();
    await select(1, []);
    expect(words(switchButtons()[1])).toBe('Matches 0');

    await click(mode('Playlists'));
    expect(words(switchButtons()[1])).toBe('Matches');
    http.expectOne('/api/playlists/p-1/items/1/playlists').flush([{ id: 'p-2', name: 'Flowing', position: 0, sourcePosition: 0, trackCount: 3 }]);
    await settle();
    expect(words(switchButtons()[1])).toBe('Matches 1');

    await click(mode('Search'));
    http.expectOne('/api/playlists/p-1/library-tracks?q=').flush({ tracks: [], total: 0 });
    await settle();
    expect(words(switchButtons()[1])).toBe('Matches');
  });

  it('a suggestion the DJ picks brings the DJ to the insert slots; no second tap lands on anything there', async () => {
    await open();
    await select(1);
    await show('Matches');
    (suggested(0) as HTMLElement).focus();

    await click(suggested(0));

    expect(shown()).toBe('Playlist');
    expect(slots()).toHaveLength(2);
    expect(scrolled.mock.contexts).toEqual([row(1).closest('li')]);
    expect(scrolled).toHaveBeenCalledWith({ block: 'center' });
    expect(document.activeElement).toBe(row(1));
    expect(shielded()).toBe(true);
    await click(slots()[1]);
    http.expectNone('/api/commands/insert-track');
    await settle(650);
    expect(shielded()).toBe(false);
  });

  it('after the insert the DJ stays with the playlist, with the inserted track in view and the focus on it', async () => {
    await open();
    await select(1);
    await show('Matches');
    await click(suggested(0));
    await slotsReady(root());
    scrolled.mockReset();
    slots()[1].focus();

    await click(slots()[1]);
    http.expectOne('/api/commands/insert-track').flush(null);
    await settle();
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Warm Field'), item(1, 'Copper Wire'), item(2, 'Track D'), item(3, 'Iron Bell')]));
    await settle();
    http.expectOne('/api/playlists/p-1/items/2/suggestions').flush(suggestions([]));
    await settle();

    expect(shown()).toBe('Playlist');
    expect(scrolled.mock.contexts).toEqual([row(2)]);
    expect(scrolled).toHaveBeenCalledWith({ block: 'nearest' });
    expect(document.activeElement).toBe(row(2));
  });

  it('playing a match stays with the matches; the slots it brought take no click when the DJ comes to the playlist, for a moment', async () => {
    await open();
    await select(1);
    await show('Matches');
    vi.spyOn(TestBed.inject(PlayerStore), 'play').mockResolvedValue();

    await click(root().querySelector('app-suggestions app-play-button button'));
    expect(matchesShown()).toBe(true);
    expect(slots()).toHaveLength(2);
    expect(scrolled).not.toHaveBeenCalled();
    await slotsReady(root());
    expect(slots()[0].getAttribute('aria-disabled')).toBeNull();

    // The same track, picked: it is the candidate already, and only the switch puts its slots under the DJ's finger.
    await click(suggested(0));
    expect(shown()).toBe('Playlist');
    expect(slots()[0].getAttribute('aria-disabled')).toBe('true');
    await slotsReady(root());
    expect(slots()[0].getAttribute('aria-disabled')).toBeNull();
  });

  it('a track of an opened playlist brings the DJ there too', async () => {
    await open();
    await select(1);
    await click(mode('Playlists'));
    http.expectOne('/api/playlists/p-1/items/1/playlists').flush([{ id: 'p-2', name: 'Flowing', position: 0, sourcePosition: 0, trackCount: 2 }]);
    await settle();
    await show('Matches');
    await click(root().querySelector('.plrow'));
    http.expectOne('/api/playlists/p-2').flush({ ...playlist([item(0, 'Copper Wire'), item(1, 'Track Q')]), id: 'p-2' });
    await settle();

    await click(root().querySelector('app-playlists-mode button.choose'));

    expect(shown()).toBe('Playlist');
    expect(slots().map(words)).toEqual(['+ Insert here: Track Q', '+ Insert here: Track Q']);
  });

  it('a found track without a selected one says there what to do; once the DJ selects one, its slots are in view', async () => {
    await open();
    await click(mode('Search'));
    http.expectOne('/api/playlists/p-1/library-tracks?q=').flush({ tracks: [found('Track P')], total: 1 });
    await settle();
    await show('Matches');

    await click(root().querySelector('app-library-search button.choose'));

    expect(shown()).toBe('Playlist');
    expect(words(root().querySelector('.left .place'))).toBe('Select the track that “Track P” goes next to.');
    expect(document.activeElement).toBe(switchButtons()[0]);
    expect(scrolled).not.toHaveBeenCalled();

    await click(row(2));
    expect(root().querySelector('.left .place')).toBeNull();
    expect(slots()).toHaveLength(2);
    expect(scrolled.mock.contexts).toEqual([row(2).closest('li')]);
    expect(scrolled).toHaveBeenCalledWith({ block: 'nearest' });
  });

  it('with a candidate, the list stays where the DJ scrolled it when another track is moved across the selected one or removed above it', async () => {
    const tracks = [item(0, 'Warm Field'), item(1, 'Copper Wire'), item(2, 'Iron Bell')];
    await open(playlist(tracks));
    await click(mode('Search'));
    http.expectOne('/api/playlists/p-1/library-tracks?q=').flush({ tracks: [found('Track P')], total: 1 });
    await settle();
    await click(row(1));
    await show('Matches');
    await click(root().querySelector('app-library-search button.choose'));
    expect(scrolled).toHaveBeenCalledTimes(1);

    fixture.debugElement.queryAll(By.directive(CdkDrag))[2].triggerEventHandler('cdkDragStarted', {});
    fixture.debugElement.query(By.directive(CdkDropList)).triggerEventHandler('cdkDropListDropped', { previousIndex: 2, currentIndex: 0, event: new Event('touchend') });
    await settle();
    http.expectOne('/api/commands/move-track').flush(null);
    await settle();
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Iron Bell'), item(1, 'Warm Field'), item(2, 'Copper Wire')]));
    await settle();
    expect(row(2).getAttribute('aria-pressed')).toBe('true');
    expect(scrolled).toHaveBeenCalledTimes(1);

    root().querySelector<HTMLButtonElement>('button[aria-label="Remove Iron Bell"]')!.click();
    http.expectOne('/api/commands/remove-track').flush(null);
    await settle();
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Warm Field'), item(1, 'Copper Wire')]));
    await settle();
    http.expectOne('/api/playlists/p-1/library-tracks?q=').flush({ tracks: [found('Track P')], total: 1 });
    await settle();
    expect(row(1).getAttribute('aria-pressed')).toBe('true');
    expect(slots()).toHaveLength(2);
    expect(scrolled).toHaveBeenCalledTimes(1);
  });

  it('Enter that the DJ holds after a pick does not select the track it brought the DJ to, which would drop the pick', async () => {
    await open();
    await select(1);
    await show('Matches');
    await click(suggested(0));

    const enter = (repeat: boolean): boolean => row(1).dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', repeat, bubbles: true, cancelable: true }));

    expect(enter(true)).toBe(false); // the browser makes no click of it
    expect(enter(false)).toBe(true);
  });

  it('the switch says that the matches could not load, in both modes; selecting a track again takes it away', async () => {
    await open();
    const failed = { status: 500, statusText: 'Server Error' };
    await click(row(1));
    http.expectOne('/api/playlists/p-1/items/1/suggestions').flush({ error: 'internal', requestId: 'r-1' }, failed);
    await settle();
    expect(switchButtons()[1].textContent.replace(/\s+/g, ' ').trim()).toBe('Matches, could not load!');
    expect(switchButtons()[1].querySelector('.failed')?.getAttribute('aria-hidden')).toBe('true');

    await click(mode('Playlists'));
    expect(words(switchButtons()[1])).toBe('Matches');
    http.expectOne('/api/playlists/p-1/items/1/playlists').flush({ error: 'internal', requestId: 'r-2' }, failed);
    await settle();
    expect(switchButtons()[1].querySelector('.failed')).not.toBeNull();

    await click(row(0));
    expect(switchButtons()[1].querySelector('.failed')).toBeNull();
    http.expectOne('/api/playlists/p-1/items/0/playlists').flush([]);
    await settle();
  });

  it('in a playlist the DJ may not change a pick stays with the matches: there is no place to insert it', async () => {
    await open(playlist([item(0, 'Warm Field'), item(1, 'Copper Wire')], false));
    await select(1);
    await show('Matches');

    await click(suggested(0));

    expect(matchesShown()).toBe(true);
    expect(shielded()).toBe(false);
  });

  it('an empty playlist offers "First track"; the one the DJ picks shows its matches', async () => {
    await open(playlist([]));
    http.expectOne('/api/playlists/p-1/library-tracks?q=').flush({ tracks: [found('Track A')], total: 1 });
    await settle();
    expect(switchButtons().map(words)).toEqual(['Playlist', 'First track']);
    expect(shown()).toBe('Playlist');
    await click(switchButtons()[1]);
    expect(matchesShown()).toBe(true);

    const pick = root().querySelector<HTMLButtonElement>('app-library-search button.choose')!;
    pick.focus();
    await click(pick);
    http.expectOne('/api/commands/insert-track').flush(null);
    await settle();
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Track A')]));
    await settle();
    http.expectOne('/api/playlists/p-1/items/0/suggestions').flush(suggestions([suggestion('Track D', '8A', 112, 2024)]));
    await settle();

    expect(shown()).toBe('Matches 1');
    expect(document.activeElement).toBe(switchButtons()[1]);
  });

  it('has no switch where there are no matches: an empty playlist the DJ may not change', async () => {
    await open(playlist([], false));

    expect(root().querySelector('.switch')).toBeNull();
    expect(matchesShown()).toBe(false);
  });

  it('while the matches show, says above them what went wrong with the playlist', async () => {
    await open();
    await select(1);
    await show('Matches');
    expect(root().querySelector('app-playlist-alerts.card [role=alert]')).toBeNull();

    await click(root().querySelector('[aria-label="Refresh source playlist"]'));
    http.expectOne({ method: 'POST', url: '/api/commands/refresh-source-playlist' }).flush({ error: 'internal', requestId: 'r-1' }, { status: 500, statusText: 'Server Error' });
    await settle();

    expect(words(root().querySelector('app-playlist-alerts.card [role=alert]'))).toBe('Could not refresh the playlist. Request id: r-1');
    await show('Playlist');
    expect(root().querySelector('app-playlist-alerts.card')).toBeNull();
    expect(words(root().querySelector('app-source-playlist [role=alert]'))).toBe('Could not refresh the playlist. Request id: r-1');
  });

  it('"from <playlist>" of the player bar, for the playlist that is open, brings the DJ to its track', async () => {
    await open();
    await select(0);
    await show('Matches');

    fixture.componentRef.setInput('select', 'fake:ref-Iron Bell');
    await settle();
    http.expectOne('/api/playlists/p-1/items/2/suggestions').flush(suggestions([]));
    await settle();

    expect(shown()).toBe('Playlist');
    expect(row(2).getAttribute('aria-pressed')).toBe('true');
  });

  it('a screen that gets wide and narrow again keeps what the DJ was doing', async () => {
    await open();
    await click(mode('Search'));
    http.expectOne('/api/playlists/p-1/library-tracks?q=').flush({ tracks: [found('Track P')], total: 1 });
    await settle();
    await click(row(1));
    const field = root().querySelector<HTMLInputElement>('app-library-search input')!;
    field.value = 'track';
    field.dispatchEvent(new Event('input'));
    await settle(250);
    http.expectOne('/api/playlists/p-1/library-tracks?q=track').flush({ tracks: [found('Track P')], total: 1 });
    await settle();
    await show('Matches');

    resizeTo('wide');
    await settle();
    expect(root().querySelector('.switch')).toBeNull();
    await click(root().querySelector('app-library-search button.choose'));
    expect(shielded()).toBe(false);
    resizeTo('narrow');
    await settle();

    expect(shown()).toBe('Matches');
    expect(field.isConnected).toBe(true);
    expect(field.value).toBe('track');
    expect(row(1).getAttribute('aria-pressed')).toBe('true');
    expect(slots()).toHaveLength(2);
  });
});
