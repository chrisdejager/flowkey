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

    void TestBed.inject(PlayerStore).play({ title: 'Track D', artists: ['Mika Holm'], key: null, bpm: null, durationMs: 200_000, source: 'fake', reference: 'ref-d' });
    http.expectOne('/api/commands/play').flush(null, { status: 204, statusText: 'No Content' });
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();

    expect(root.querySelector('app-player-bar footer .title')?.textContent).toBe('Track D');
    expect(root.querySelector('main + app-player-bar')).not.toBeNull();
    TestBed.inject(PlayerStore).reset();
  });
});
