import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { PlaylistDetail } from '../api/types';
import { SetPageComponent } from './set-page.component';
import { NO_RECENT, found, item, playlist, suggestions, words } from './set.testing';

/** The set page on an empty playlist: "Pick a first track" from the DJ's library (US11). */
describe('SetPageComponent, an empty playlist', () => {
  let fixture: ComponentFixture<SetPageComponent>;
  let http: HttpTestingController;

  const trackA = found('Track A', false, '8A', 110);
  const trackB = found('Track B', false, '9A', 112);
  const LIBRARY = '/api/playlists/p-1/library-tracks?q=';

  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting(), NO_RECENT] });
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => {
    http.verify();
  });

  const root = (): HTMLElement => fixture.nativeElement as HTMLElement;
  const text = (selector: string): string => words(root().querySelector(selector));
  const columns = (): (string | null)[] => Array.from(root().querySelectorAll('.columns > section'), (column) => column.getAttribute('aria-label'));
  const shielded = (): boolean => root().querySelector('.columns > .shield') !== null;
  const pick = (at: number): HTMLButtonElement => root().querySelectorAll<HTMLButtonElement>('app-library-search button.choose')[at];

  async function settle(ms = 0): Promise<void> {
    await new Promise((resolve) => setTimeout(resolve, ms));
    await fixture.whenStable();
  }

  async function open(detail: PlaylistDetail): Promise<void> {
    fixture = TestBed.createComponent(SetPageComponent);
    fixture.componentRef.setInput('playlistId', 'p-1');
    await fixture.whenStable();
    http.expectOne('/api/labels').flush([]);
    http.expectOne('/api/playlists/p-1').flush(detail);
    await settle();
  }

  async function openEmpty(): Promise<void> {
    await open(playlist([]));
    http.expectOne(LIBRARY).flush({ tracks: [trackA, trackB], total: 2 });
    await settle();
    expect(shielded()).toBe(false);
  }

  it('says so on the left, and searches their library on the right in place of the matches', async () => {
    await openEmpty();

    expect(text('.count')).toBe('0 tracks');
    expect(text('app-source-playlist .nothing')).toBe('This playlist is empty Add a first track from your library. From then on you get matches by key and BPM.');
    expect(root().querySelector('app-source-playlist ol')).toBeNull();
    expect(columns()).toEqual(['Source playlist', 'First track']);
    expect(text('.right h2')).toBe('Pick a first track');
    expect(root().querySelectorAll('app-library-search li')).toHaveLength(2);
    expect(root().querySelector('nav.modes, app-selected-track')).toBeNull();
  });

  it('a click on a track inserts it at the start and shows its matches; until it settled, nothing takes a click', async () => {
    await openEmpty();

    pick(0).click();
    pick(0).click();
    await settle();
    expect(shielded()).toBe(true);
    await settle(500); // the pause after the matches show counts from the answer
    const request = http.expectOne('/api/commands/insert-track');
    expect(request.request.body).toEqual({ playlistId: 'p-1', snapshotId: 's1', position: 0, source: 'fake', reference: 'ref-Track A' });
    request.flush(null);
    await settle();
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Track A')]));
    await settle();
    http.expectOne('/api/playlists/p-1/items/0/suggestions').flush(suggestions([]));
    await settle();

    expect(columns()).toEqual(['Source playlist', 'Matches']);
    expect(text('app-selected-track h2')).toBe('Track A');
    expect(text('nav.modes [aria-current=page]')).toBe('Suggestions');
    expect(root().querySelector('.slot')).toBeNull();
    await settle(300);
    expect(shielded()).toBe(true);
    await settle(400);
    expect(shielded()).toBe(false);
  });

  it.each([
    ['on nothing', null],
    ['where the DJ put it meanwhile', 'button[aria-label="Refresh source playlist"]'],
  ])('the focus goes to the new row when it is %s once the found track is gone', async (_, elsewhere) => {
    await openEmpty();
    document.body.append(root());
    pick(0).focus();
    pick(0).click();
    pick(0).click(); // Enter held down
    await settle();
    if (elsewhere !== null) {
      root().querySelector<HTMLElement>(elsewhere)!.focus();
    }
    http.expectOne('/api/commands/insert-track').flush(null);
    await settle();
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Track A')]));
    await settle();

    // Its suggestions are still on their way.
    expect(document.activeElement).toBe(root().querySelector(elsewhere ?? 'app-source-playlist button.row'));
    http.expectOne('/api/playlists/p-1/items/0/suggestions').flush(suggestions([]));
    await settle();
    root().remove();
  });

  it('nothing takes a click either while Spotify takes longer', async () => {
    await openEmpty();
    pick(0).click();
    await settle(700);

    expect(shielded()).toBe(true);
    expect(root().querySelector('.first')!.classList.contains('busy')).toBe(true);
    http.expectOne('/api/commands/insert-track').flush({ error: 'change_refused', requestId: 'r-1' }, { status: 409, statusText: 'Conflict' });
    await settle();
    http.expectOne('/api/playlists/p-1').flush(playlist([]));
    await settle();
    http.expectOne(LIBRARY).flush({ tracks: [trackA, trackB], total: 2 });
    await settle();

    expect(shielded()).toBe(false);
    expect(text('app-source-playlist [role=alert]')).toBe('Spotify refused the change. The playlist now shows what Spotify has. Request id: r-1');
    expect(text('.right h2')).toBe('Pick a first track');
  });

  it('playing a track only plays it', async () => {
    await openEmpty();

    root().querySelector<HTMLButtonElement>('app-library-search app-play-button button')!.click();
    await settle();

    const play = http.expectOne('/api/commands/play');
    expect(play.request.body).toMatchObject({ reference: 'ref-Track A' });
    play.flush(null);
    await settle();
    expect(root().querySelector('.candidate')).toBeNull();
    expect(shielded()).toBe(false);
  });

  it('a refusal that comes at once does not let the second click of a double-click pick again', async () => {
    await openEmpty();
    pick(0).click();
    http.expectOne('/api/commands/insert-track').flush({ error: 'change_refused', requestId: 'r-1' }, { status: 409, statusText: 'Conflict' });
    await settle();
    http.expectOne('/api/playlists/p-1').flush(playlist([]));
    await settle();
    http.expectOne(LIBRARY).flush({ tracks: [trackA, trackB], total: 2 });
    await settle();

    expect(shielded()).toBe(true);
    await settle(700);
    expect(shielded()).toBe(false);
  });

  it('read-only it only says that it is empty', async () => {
    await open(playlist([], false));

    expect(text('.count')).toBe('0 tracks · read-only');
    expect(text('app-source-playlist .nothing')).toBe('This playlist is empty');
    expect(columns()).toEqual(['Source playlist']);
  });

  it('a followed playlist whose tracks Spotify keeps closed is not called empty', async () => {
    await open({ ...playlist([], false), itemsKnown: false });

    expect(text('.count')).toBe('read-only');
    expect(text('app-source-playlist .nothing')).toBe('Spotify does not show Flowkey the tracks of this playlist.');
    expect(columns()).toEqual(['Source playlist']);
  });

  it('removing the last track leads back to "Pick a first track"', async () => {
    await open(playlist([item(0, 'Track A')]));

    root().querySelector<HTMLButtonElement>('button.remove')!.click();
    await settle();
    http.expectOne('/api/commands/remove-track').flush(null);
    await settle();
    http.expectOne('/api/playlists/p-1').flush(playlist([]));
    await settle();
    http.expectOne(LIBRARY).flush({ tracks: [trackA], total: 1 });
    await settle();

    expect(text('.right h2')).toBe('Pick a first track');
  });
});
