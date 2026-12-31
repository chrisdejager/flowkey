import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { PlayerStore } from '../player/player.store';
import { SetPageComponent } from './set-page.component';
import { NO_RECENT, item, playlist, suggestion, suggestions } from './set.testing';

/**
 * The play buttons of the three lists: each plays its own track from 0:00, a track of the source or an opened playlist
 * as part of that playlist (its id goes along); in the source playlist that is all, elsewhere it also makes the track
 * the candidate.
 */
describe('SetPageComponent, play buttons', () => {
  let fixture: ComponentFixture<SetPageComponent>;
  let http: HttpTestingController;

  beforeEach(async () => {
    TestBed.configureTestingModule({ providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting(), NO_RECENT] });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(SetPageComponent);
    fixture.componentRef.setInput('playlistId', 'p-1');
    await fixture.whenStable();
    http.expectOne('/api/labels').flush([]);
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Ochre Morning', '4A', 91.88), item(1, 'Copper Wire', '8A', 112.11)]));
    await settle();
  });

  afterEach(() => {
    TestBed.inject(PlayerStore).freeze();
    http.verify();
  });

  const root = (): HTMLElement => fixture.nativeElement as HTMLElement;
  const first = (selector: string): HTMLButtonElement => root().querySelector<HTMLButtonElement>(selector)!;

  async function settle(): Promise<void> {
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();
  }

  /** Clicks the play button with this label (inside `within`) and expects the play command, in that playlist when one is named. */
  async function plays(label: string, reference: string, playlistId: string | null, within = ''): Promise<void> {
    first(`${within} button[aria-label="${label}"]`).click();
    const request = http.expectOne({ method: 'POST', url: '/api/commands/play' });
    expect(request.request.body).toStrictEqual({ source: 'fake', reference, positionMs: 0, ...(playlistId === null ? {} : { playlistId }) });
    request.flush(null, { status: 204, statusText: 'No Content' });
    await settle();
  }

  it('plays a track of the source playlist in that playlist without selecting it', async () => {
    await plays('Play Copper Wire', 'ref-Copper Wire', 'p-1');

    expect(TestBed.inject(PlayerStore).track()?.title).toBe('Copper Wire');
    expect(TestBed.inject(PlayerStore).state()).toBe('playing');
    expect(root().querySelector('app-source-playlist .selected')).toBeNull();
  });

  it('has a play button on every row of the source playlist, also in a read-only one', () => {
    expect(root().querySelectorAll('app-source-playlist app-play-button button').length).toBe(2);
  });

  it('plays a suggestion and makes it the candidate', async () => {
    first('app-source-playlist button.row').click();
    await fixture.whenStable();
    http.expectOne('/api/playlists/p-1/items/0/suggestions').flush(suggestions([suggestion('Basalt Choir', '8A', 112, 2025)]));
    await settle();

    await plays('Play Basalt Choir', 'ref-Basalt Choir', null);

    expect(root().querySelector('app-suggestions li.candidate')).not.toBeNull();
    expect(root().querySelectorAll('.slot').length).toBe(2);
    expect(TestBed.inject(PlayerStore).track()?.durationMs).toBe(200_000);
  });

  it('plays a track of an opened playlist in that playlist and makes it the candidate, except the selected one', async () => {
    first('app-source-playlist button.row').click();
    await fixture.whenStable();
    http.expectOne('/api/playlists/p-1/items/0/suggestions').flush(suggestions([]));
    await settle();
    const tab = Array.from(root().querySelectorAll<HTMLButtonElement>('nav.modes button')).find((b) => b.textContent?.trim() === 'Playlists');
    tab?.click();
    await fixture.whenStable();
    http.expectOne('/api/playlists/p-1/items/0/playlists').flush([{ id: 'p-2', name: 'Afterglow', position: 1, trackCount: 3 }]);
    await settle();
    first('app-playlists-mode .plrow').click();
    await fixture.whenStable();
    http.expectOne('/api/playlists/p-2').flush({ ...playlist([item(0, 'Slow River Drum'), item(1, 'Ochre Morning'), item(2, 'Warm Field')]), id: 'p-2' });
    await settle();

    await plays('Play Ochre Morning', 'ref-Ochre Morning', 'p-2', 'app-playlists-mode');
    expect(root().querySelector('app-playlists-mode tr.candidate')).toBeNull();

    await plays('Play Warm Field', 'ref-Warm Field', 'p-2', 'app-playlists-mode');
    expect(root().querySelector('app-playlists-mode tr.candidate .title')?.textContent).toBe('Warm Field');
  });
});
