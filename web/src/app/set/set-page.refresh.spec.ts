import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { PlayerStore } from '../player/player.store';
import { SetPageComponent } from './set-page.component';
import { NO_RECENT, NOTHING_PLAYS, item, playlist } from './set.testing';

const NO_CONTENT = { status: 204, statusText: 'No Content' };

/** US9 through the DOM: the refresh button of the source playlist, and the page on its way back to focus. */
describe('SetPageComponent, refresh', () => {
  let fixture: ComponentFixture<SetPageComponent>;
  let http: HttpTestingController;

  beforeEach(async () => {
    TestBed.configureTestingModule({ providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting(), NO_RECENT] });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(SetPageComponent);
    fixture.componentRef.setInput('playlistId', 'p-1');
    await fixture.whenStable();
    http.expectOne('/api/labels').flush([]);
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Warm Field'), item(1, 'Track D')]));
    await settle();
  });

  afterEach(() => {
    TestBed.inject(PlayerStore).freeze();
    http.verify();
  });

  const root = (): HTMLElement => fixture.nativeElement as HTMLElement;
  const button = (): HTMLButtonElement => root().querySelector<HTMLButtonElement>('button[aria-label="Refresh source playlist"]')!;
  const titles = (): string[] => Array.from(root().querySelectorAll('app-source-playlist .title')).map((title) => title.textContent);

  async function settle(): Promise<void> {
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();
  }

  async function answered(snapshotId: string, tracks: readonly string[]): Promise<void> {
    http.expectOne({ method: 'POST', url: '/api/commands/refresh-source-playlist' }).flush(null, NO_CONTENT);
    await settle();
    http.expectOne('/api/playlists/p-1').flush({ ...playlist(tracks.map((title, position) => item(position, title))), snapshotId });
    await settle();
  }

  it('shows the playlist as Spotify has it after the refresh button', async () => {
    expect(titles()).toEqual(['Warm Field', 'Track D']);

    button().click();
    await fixture.whenStable();
    expect(button().disabled).toBe(true);
    await answered('s2', ['Warm Field']);

    expect(titles()).toEqual(['Warm Field']);
    expect(root().querySelector('app-source-playlist .card-head .sub')?.textContent).toBe('1 track');
    expect(button().disabled).toBe(false);
  });

  it('keeps the list when the snapshot is the same', async () => {
    button().click();
    await answered('s1', ['Warm Field', 'Track D']);

    expect(titles()).toEqual(['Warm Field', 'Track D']);
  });

  it('shows a failed refresh with its request id', async () => {
    button().click();
    http.expectOne('/api/commands/refresh-source-playlist').flush({ error: 'boom', requestId: 'r-3' }, { status: 500, statusText: 'Server Error' });
    await settle();

    expect(root().querySelector('app-source-playlist [role=alert]')?.textContent).toContain('Request id: r-3');
    expect(titles()).toEqual(['Warm Field', 'Track D']);
  });

  it('says until when Spotify limits Flowkey when the refresh is refused for it', async () => {
    const retryAt = new Date();
    retryAt.setHours(23, 59, 0, 0);
    button().click();
    http.expectOne('/api/commands/refresh-source-playlist').flush({ error: 'source_unavailable', requestId: 'r-4', retryAt: retryAt.toISOString() }, { status: 503, statusText: 'Service Unavailable' });
    await settle();

    expect(root().querySelector('app-source-playlist [role=alert]')?.textContent?.replace(/\s+/g, ' ').trim()).toBe('Spotify is limiting Flowkey right now; try again after 23:59. Request id: r-4');
  });

  it('refreshes when she comes back to the window', async () => {
    window.dispatchEvent(new Event('blur'));
    await settle();
    http.expectNone('/api/commands/refresh-source-playlist');

    window.dispatchEvent(new Event('focus'));
    await settle();
    http.expectOne('/api/player?reason=focus').flush(NOTHING_PLAYS);
    await answered('s2', ['Warm Field']);

    expect(titles()).toEqual(['Warm Field']);
  });
});
