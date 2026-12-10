import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { Router } from '@angular/router';
import { App } from './app';
import { appConfig } from './app.config';
import { PlayerStore } from './player/player.store';

describe('App', () => {
  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [...appConfig.providers, provideHttpClientTesting()] });
  });

  it('before the first navigation pins no player bar and Labels leads to /labels', async () => {
    const fixture = TestBed.createComponent(App);
    await fixture.whenStable();
    const root = fixture.nativeElement as HTMLElement;

    expect(root.querySelector('app-player-bar footer')).toBeNull();
    expect(root.querySelector('header .btn')?.getAttribute('href')).toBe('/labels');
  });

  it('says above the header, on every screen, that the library is test data', async () => {
    const fixture = TestBed.createComponent(App);
    await fixture.whenStable();
    const root = fixture.nativeElement as HTMLElement;
    const banner = root.firstElementChild;

    expect(banner?.getAttribute('role')).toBe('note');
    expect(banner?.nextElementSibling?.tagName).toBe('HEADER');
    expect(banner?.textContent.replace(/\s+/g, ' ').trim()).toBe('Test data — this is a sample library. Real Spotify connection coming soon.');
    expect(banner?.querySelector('strong')?.textContent).toBe('Test data');
  });

  it('shows the playlist picker on / under the Flowkey header', async () => {
    const fixture = TestBed.createComponent(App);
    await TestBed.inject(Router).navigateByUrl('/');
    await fixture.whenStable();
    TestBed.inject(HttpTestingController).expectOne('/api/playlists').flush([]);
    await fixture.whenStable();

    const root = fixture.nativeElement as HTMLElement;
    expect(root.querySelector('header .brand')?.textContent).toBe('Flowkey');
    expect(root.querySelector('header .btn')?.textContent).toBe('Labels');
    expect(root.querySelector('header .btn')?.getAttribute('href')).toBe('/labels');
    expect(root.querySelector('main app-playlist-picker h1')?.textContent).toBe('Open a playlist');
    expect(document.title).toBe('Flowkey');
  });

  it('shows the index status and a Refresh button in the header, and Refresh reads the status again', async () => {
    const fixture = TestBed.createComponent(App);
    await TestBed.inject(Router).navigateByUrl('/');
    await fixture.whenStable();
    const http = TestBed.inject(HttpTestingController);
    http.expectOne('/api/playlists').flush([]);
    http.expectOne('/api/index').flush({ tracks: 10083, withKeyAndBpm: 7412 });
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();
    const root = fixture.nativeElement as HTMLElement;
    const refresh = (): HTMLButtonElement => root.querySelector<HTMLButtonElement>('header button')!;

    expect(root.querySelector('header .sub')?.textContent).toBe('Index: 7,412 of 10,083 tracks with key/BPM');
    expect(refresh().textContent.trim()).toBe('Refresh');

    refresh().click();
    await fixture.whenStable();
    expect(refresh().disabled).toBe(true);
    http.expectOne({ method: 'POST', url: '/api/commands/refresh-index' }).flush(null, { status: 204, statusText: 'No Content' });
    await new Promise((resolve) => setTimeout(resolve));
    http.expectOne('/api/index').flush({ tracks: 10100, withKeyAndBpm: 7500 });
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();

    expect(root.querySelector('header .sub')?.textContent).toBe('Index: 7,500 of 10,100 tracks with key/BPM');
    expect(refresh().disabled).toBe(false);
  });

  it('shows a failed index refresh in the header with its request id', async () => {
    const fixture = TestBed.createComponent(App);
    await TestBed.inject(Router).navigateByUrl('/');
    await fixture.whenStable();
    const http = TestBed.inject(HttpTestingController);
    http.expectOne('/api/playlists').flush([]);
    http.expectOne('/api/index').flush({ error: 'boom', requestId: 'r-1' }, { status: 500, statusText: 'Server Error' });
    await fixture.whenStable();
    const root = fixture.nativeElement as HTMLElement;
    expect(root.querySelector('header .sub')).toBeNull();

    root.querySelector<HTMLButtonElement>('header button')!.click();
    http.expectOne('/api/commands/refresh-index').flush({ error: 'boom', requestId: 'r-2' }, { status: 500, statusText: 'Server Error' });
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();

    expect(root.querySelector('header [role=alert]')?.textContent).toContain('Request id: r-2');
  });

  it('opens a playlist on /set/:playlistId', async () => {
    const fixture = TestBed.createComponent(App);
    await TestBed.inject(Router).navigateByUrl('/set/p-1');
    await fixture.whenStable();
    TestBed.inject(HttpTestingController)
      .expectOne('/api/playlists/p-1')
      .flush({ id: 'p-1', name: 'Perjantaitanssit 21.11.2026', snapshotId: 's1', editable: true, items: [] });
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();

    expect((fixture.nativeElement as HTMLElement).querySelector('main app-set-page h1')?.textContent.trim()).toBe('Perjantaitanssit 21.11.2026');
    expect(document.title).toBe('Flowkey – set');
  });

  it('on a set screen pins the player bar before anything was played, and the Labels link knows the way back, also from the labels screen', async () => {
    const fixture = TestBed.createComponent(App);
    const router = TestBed.inject(Router);
    await router.navigateByUrl('/set/p-1');
    await fixture.whenStable();
    const http = TestBed.inject(HttpTestingController);
    http.expectOne('/api/playlists/p-1').flush({ id: 'p-1', name: 'Perjantaitanssit 21.11.2026', snapshotId: 's1', editable: true, items: [] });
    http.expectOne('/api/labels').flush([]);
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();
    const root = fixture.nativeElement as HTMLElement;

    expect(root.querySelector('app-player-bar footer.idle')).not.toBeNull();
    expect(root.querySelector('header .btn')?.getAttribute('href')).toBe('/labels?from=p-1');

    await router.navigateByUrl('/labels?from=p-1');
    await fixture.whenStable();
    http.expectOne('/api/labels').flush([]);
    http.expectOne('/api/playlists').flush([]);
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();

    expect(root.querySelector('app-player-bar footer')).toBeNull();
    expect(root.querySelector('header .btn')?.getAttribute('href')).toBe('/labels?from=p-1');
    expect(root.querySelector('main app-labels-page nav a')?.getAttribute('href')).toBe('/set/p-1');
  });

  it('opens the labels screen on /labels', async () => {
    const fixture = TestBed.createComponent(App);
    await TestBed.inject(Router).navigateByUrl('/labels');
    await fixture.whenStable();
    const http = TestBed.inject(HttpTestingController);
    http.expectOne('/api/labels').flush([]);
    http.expectOne('/api/playlists').flush([]);
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();

    expect((fixture.nativeElement as HTMLElement).querySelector('main app-labels-page h1')?.textContent).toBe('Labels');
    expect((fixture.nativeElement as HTMLElement).querySelector('header .btn')?.getAttribute('href')).toBe('/labels');
    expect(document.title).toBe('Flowkey – labels');
  });

  it('shows the player bar under the page once a track is played', async () => {
    const fixture = TestBed.createComponent(App);
    await TestBed.inject(Router).navigateByUrl('/');
    await fixture.whenStable();
    const http = TestBed.inject(HttpTestingController);
    http.expectOne('/api/playlists').flush([]);
    const root = fixture.nativeElement as HTMLElement;
    expect(root.querySelector('app-player-bar footer')).toBeNull();

    void TestBed.inject(PlayerStore).play({ recordingId: 'rec-d', title: 'Track D', artists: ['Mika Holm'], key: null, bpm: null, bpmFactor: 1, durationMs: 200_000, source: 'fake', reference: 'ref-d' });
    http.expectOne('/api/commands/play').flush(null, { status: 204, statusText: 'No Content' });
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();

    expect(root.querySelector('app-player-bar footer .title')?.textContent).toBe('Track D');
    expect(root.querySelector('main + app-player-bar')).not.toBeNull();
    TestBed.inject(PlayerStore).reset();
  });
});
