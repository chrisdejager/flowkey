import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { Router } from '@angular/router';
import { App } from './app';
import { appConfig } from './app.config';
import { About, Me } from './api/types';
import { PlayerStore } from './player/player.store';

const TEST_DJ: Me = { name: 'Test DJ', testData: true, demo: false };
/** The picker's first page: the first 20 of all her playlists. */
const FIRST_PAGE = '/api/playlists?q=&offset=0&limit=20';

describe('App', () => {
  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [...appConfig.providers, provideHttpClientTesting()] });
  });

  /** Creates the app and navigates to a guarded screen, answering the guard's GET /api/me with her. */
  async function openAs(url: string, me: Me = TEST_DJ): Promise<ComponentFixture<App>> {
    const fixture = TestBed.createComponent(App);
    const navigation = TestBed.inject(Router).navigateByUrl(url);
    await new Promise((resolve) => setTimeout(resolve));
    TestBed.inject(HttpTestingController).expectOne('/api/me').flush(me);
    await navigation;
    await fixture.whenStable();
    return fixture;
  }

  /** Answers the footer's GET /api/about. */
  async function answerAbout(fixture: ComponentFixture<App>, about: About): Promise<HTMLAnchorElement | null> {
    TestBed.inject(HttpTestingController).expectOne('/api/about').flush(about);
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();
    return (fixture.nativeElement as HTMLElement).querySelector<HTMLAnchorElement>('app-source-footer footer a.source');
  }

  it('links the source of the commit that runs in the footer of the login screen, in a new tab', async () => {
    const fixture = TestBed.createComponent(App);
    const navigation = TestBed.inject(Router).navigateByUrl('/login');
    await navigation;
    await fixture.whenStable();

    const link = await answerAbout(fixture, { sourceUrl: 'https://github.com/chrisdejager/flowkey', commit: '3f9c2e1a' });

    expect((fixture.nativeElement as HTMLElement).querySelector('main app-login-page')).not.toBeNull();
    expect(link?.textContent.trim()).toBe('Source code');
    expect(link?.getAttribute('href')).toBe('https://github.com/chrisdejager/flowkey/tree/3f9c2e1a');
    expect(link?.getAttribute('target')).toBe('_blank');
    expect(link?.getAttribute('rel')).toBe('noopener');
  });

  it('links the repository itself in the footer under the player bar after login when the build is local', async () => {
    const fixture = await openAs('/');
    TestBed.inject(HttpTestingController).expectOne(FIRST_PAGE).flush({ items: [], total: 0 });

    const link = await answerAbout(fixture, { sourceUrl: 'https://github.com/chrisdejager/flowkey', commit: 'local' });

    expect(link?.textContent.trim()).toBe('Source code');
    expect(link?.getAttribute('href')).toBe('https://github.com/chrisdejager/flowkey');
    expect((fixture.nativeElement as HTMLElement).lastElementChild?.tagName).toBe('APP-SOURCE-FOOTER');
    expect((fixture.nativeElement as HTMLElement).querySelector('app-player-bar + app-source-footer')).not.toBeNull();
  });

  it('shows no source link while it does not know where the source is', async () => {
    const fixture = TestBed.createComponent(App);
    await fixture.whenStable();
    expect((fixture.nativeElement as HTMLElement).querySelector('app-source-footer a.source')).toBeNull();

    TestBed.inject(HttpTestingController).expectOne('/api/about').flush({ error: 'internal', requestId: 'r-1' }, { status: 500, statusText: 'Server Error' });
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();

    expect((fixture.nativeElement as HTMLElement).querySelector('app-source-footer a.source')).toBeNull();
  });

  it('credits GetSongBPM in the footer of every screen, also while the source is not known', async () => {
    const fixture = TestBed.createComponent(App);
    await fixture.whenStable();

    const credit = (fixture.nativeElement as HTMLElement).querySelector<HTMLAnchorElement>('app-source-footer footer a.credit');

    expect(credit?.textContent.trim()).toBe('Key and BPM data: GetSongBPM');
    expect(credit?.getAttribute('href')).toBe('https://getsongbpm.com');
    expect(credit?.getAttribute('target')).toBe('_blank');
    expect(credit?.getAttribute('rel')).toBe('noopener');
    TestBed.inject(HttpTestingController).expectOne('/api/about');
  });

  it('before the first navigation shows neither banner, header nor player bar', async () => {
    const fixture = TestBed.createComponent(App);
    await fixture.whenStable();
    const root = fixture.nativeElement as HTMLElement;

    expect(root.querySelector('.test-data')).toBeNull();
    expect(root.querySelector('header')).toBeNull();
    expect(root.querySelector('app-player-bar')).toBeNull();
    expect(root.querySelector('main')).not.toBeNull();
    TestBed.inject(HttpTestingController).expectNone('/api/index');
  });

  it('says above the header, on every screen, that the library is test data when it runs on fakes', async () => {
    const root = (await openAs('/')).nativeElement as HTMLElement;
    const banner = root.firstElementChild;

    expect(banner?.getAttribute('role')).toBe('note');
    expect(banner?.nextElementSibling?.tagName).toBe('HEADER');
    expect(banner?.textContent.replace(/\s+/g, ' ').trim()).toBe('Test data — this is a sample library. flowkey.chrisdejager.nl runs on your Spotify.');
    expect(banner?.querySelector('strong')?.textContent).toBe('Test data');
  });

  it('says on the demo that it is a made-up library that goes back every night, in place of the test-data note', async () => {
    const root = (await openAs('/', { ...TEST_DJ, demo: true })).nativeElement as HTMLElement;
    const banner = root.firstElementChild;

    expect(banner?.getAttribute('role')).toBe('note');
    expect(banner?.nextElementSibling?.tagName).toBe('HEADER');
    expect(banner?.textContent.replace(/\s+/g, ' ').trim()).toBe('Demo — a made-up library. Everything you change goes back every night.');
    expect(banner?.querySelector('strong')?.textContent).toBe('Demo');
    expect(root.querySelectorAll('[role="note"]')).toHaveLength(1);
  });

  it('shows no banner on her real library', async () => {
    const root = (await openAs('/', { ...TEST_DJ, testData: false, demo: false })).nativeElement as HTMLElement;

    expect(root.querySelector('.test-data')).toBeNull();
    expect(root.firstElementChild?.tagName).toBe('HEADER');
  });

  it('says who is signed in, and Log out ends the session and opens the login screen without the header', async () => {
    const fixture = await openAs('/');
    const root = fixture.nativeElement as HTMLElement;
    const http = TestBed.inject(HttpTestingController);

    expect(root.querySelector('header .account')?.textContent.trim()).toBe('Signed in as Test DJ');
    const logOut = [...root.querySelectorAll<HTMLButtonElement>('header button')].find((button) => button.textContent.trim() === 'Log out');
    logOut!.click();
    http.expectOne({ method: 'POST', url: '/api/auth/logout' }).flush(null, { status: 204, statusText: 'No Content' });
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();

    expect(TestBed.inject(Router).url).toBe('/login');
    expect(root.querySelector('header')).toBeNull();
    expect(root.querySelector('.test-data')).toBeNull();
    expect(root.querySelector('app-player-bar')).toBeNull();
    expect(root.querySelector('main app-login-page a')?.textContent).toBe('Log in with Spotify');
    expect(document.title).toBe('Flowkey – log in');
    http.expectOne('/api/index');
    http.expectNone('/api/index');
  });

  it('sends her to the login screen when nobody is logged in', async () => {
    const fixture = TestBed.createComponent(App);
    const navigation = TestBed.inject(Router).navigateByUrl('/labels');
    await new Promise((resolve) => setTimeout(resolve));
    TestBed.inject(HttpTestingController).expectOne('/api/me').flush({ error: 'not_logged_in', requestId: 'r-1' }, { status: 401, statusText: 'Unauthorized' });
    await navigation;
    await fixture.whenStable();

    expect(TestBed.inject(Router).url).toBe('/login');
    expect((fixture.nativeElement as HTMLElement).querySelector('header')).toBeNull();
  });

  it('while her first read runs opens the picker under the header at once, and the header follows the read', async () => {
    const fixture = await openAs('/');
    const http = TestBed.inject(HttpTestingController);
    http.expectOne(FIRST_PAGE).flush({ items: [], total: 0 });
    vi.useFakeTimers();
    try {
      http.expectOne('/api/index').flush({ tracks: 0, withKeyAndBpm: 0 });
      await vi.advanceTimersByTimeAsync(0);
      http.expectOne('/api/sync').flush({ state: 'running', playlistsDone: 3, playlistsTotal: 47, playlistsListed: 47, likedSongs: false,
        finishedAt: null, error: null, resumesAt: null });
      await vi.advanceTimersByTimeAsync(0);
      fixture.detectChanges();
      const root = fixture.nativeElement as HTMLElement;

      expect(TestBed.inject(Router).url).toBe('/');
      expect(root.querySelector('main app-playlist-picker h1')?.textContent).toBe('Open a playlist');
      expect(root.querySelector('header .reading')?.textContent.trim()).toBe('Reading 3 of 47 playlists');
    } finally {
      vi.useRealTimers();
    }
  });

  it('shows a failed read in the header, and Try again reads her library again', async () => {
    const fixture = await openAs('/');
    const http = TestBed.inject(HttpTestingController);
    http.expectOne(FIRST_PAGE).flush({ items: [], total: 0 });
    http.expectOne('/api/index').flush({ tracks: 0, withKeyAndBpm: 0 });
    await new Promise((resolve) => setTimeout(resolve));
    http.expectOne('/api/sync').flush({ state: 'failed', playlistsDone: 0, playlistsTotal: null, playlistsListed: 0, likedSongs: false,
      finishedAt: '2026-12-19T12:16:01Z', error: 'source_busy', resumesAt: null });
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();
    const root = fixture.nativeElement as HTMLElement;
    const button = (): HTMLButtonElement => root.querySelector<HTMLButtonElement>('header .actions > button')!;

    expect(root.querySelector('header [role=alert]')?.textContent.trim()).toBe('Reading your library did not work.');
    expect(button().textContent.trim()).toBe('Try again');

    button().click();
    await fixture.whenStable();
    http.expectOne({ method: 'POST', url: '/api/commands/refresh-index' }).flush(null, { status: 204, statusText: 'No Content' });
    await new Promise((resolve) => setTimeout(resolve));
    http.expectOne('/api/sync');
    await fixture.whenStable();

    expect(root.querySelector('header [role=alert]')).toBeNull();
    expect(button().textContent.trim()).toBe('Refresh');
  });

  it('shows the playlist picker on / under the Flowkey header', async () => {
    const fixture = await openAs('/');
    TestBed.inject(HttpTestingController).expectOne(FIRST_PAGE).flush({ items: [], total: 0 });
    await fixture.whenStable();

    const root = fixture.nativeElement as HTMLElement;
    expect(root.querySelector('header .brand')?.textContent).toBe('Flowkey');
    expect(root.querySelector('header .btn')?.textContent).toBe('Labels');
    expect(root.querySelector('header .btn')?.getAttribute('href')).toBe('/labels');
    expect(root.querySelector('main app-playlist-picker h1')?.textContent).toBe('Open a playlist');
    expect(document.title).toBe('Flowkey');
  });

  it('shows the index status and a Refresh button in the header, and Refresh reads the status again', async () => {
    const fixture = await openAs('/');
    const http = TestBed.inject(HttpTestingController);
    http.expectOne(FIRST_PAGE).flush({ items: [], total: 0 });
    http.expectOne('/api/index').flush({ tracks: 10083, withKeyAndBpm: 7412 });
    await new Promise((resolve) => setTimeout(resolve));
    http.expectOne('/api/sync').flush({ state: 'done', playlistsDone: 1, playlistsTotal: 1, likedSongs: true, finishedAt: '2026-12-15T10:00:00Z', error: null });
    await fixture.whenStable();
    const root = fixture.nativeElement as HTMLElement;
    const refresh = (): HTMLButtonElement => root.querySelector<HTMLButtonElement>('header button')!;

    expect(root.querySelector('header .index')?.textContent).toBe('Index: 7,412 of 10,083 tracks with key/BPM');
    expect(refresh().textContent.trim()).toBe('Refresh');

    refresh().click();
    await fixture.whenStable();
    expect(refresh().disabled).toBe(true);
    http.expectOne({ method: 'POST', url: '/api/commands/refresh-index' }).flush(null, { status: 204, statusText: 'No Content' });
    await new Promise((resolve) => setTimeout(resolve));
    http
      .expectOne('/api/sync')
      .flush({ state: 'done', playlistsDone: 3, playlistsTotal: 3, likedSongs: true, finishedAt: '2026-12-15T10:00:00Z', error: null });
    await new Promise((resolve) => setTimeout(resolve));
    http.expectOne('/api/index').flush({ tracks: 10100, withKeyAndBpm: 7500 });
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();

    expect(root.querySelector('header .index')?.textContent).toBe('Index: 7,500 of 10,100 tracks with key/BPM');
    expect(refresh().disabled).toBe(false);
  });

  it('shows in the header how far a refresh is while she keeps working', async () => {
    const fixture = await openAs('/');
    const http = TestBed.inject(HttpTestingController);
    http.expectOne(FIRST_PAGE).flush({ items: [], total: 0 });
    http.expectOne('/api/index').flush({ tracks: 10083, withKeyAndBpm: 7412 });
    await new Promise((resolve) => setTimeout(resolve));
    http.expectOne('/api/sync').flush({ state: 'done', playlistsDone: 1, playlistsTotal: 1, likedSongs: true, finishedAt: '2026-12-15T10:00:00Z', error: null });
    await fixture.whenStable();
    const root = fixture.nativeElement as HTMLElement;
    const progress = (): string | undefined => root.querySelector('header .reading')?.textContent.trim();
    expect(progress()).toBeUndefined();

    vi.useFakeTimers();
    try {
      root.querySelector<HTMLButtonElement>('header button')!.click();
      await vi.advanceTimersByTimeAsync(0);
      fixture.detectChanges();
      expect(progress()).toBe('Reading your library…');
      expect(root.querySelector('header progress')).toBeNull();
      http.expectOne('/api/commands/refresh-index').flush(null, { status: 204, statusText: 'No Content' });
      await vi.advanceTimersByTimeAsync(0);
      http.expectOne('/api/sync').flush({ state: 'running', playlistsDone: 612, playlistsTotal: 1503, likedSongs: false, finishedAt: null, error: null });
      await vi.advanceTimersByTimeAsync(0);
      fixture.detectChanges();

      expect(progress()).toBe('Reading 612 of 1,503 playlists');
      expect(root.querySelector('header .reading')?.getAttribute('aria-live')).toBe('polite');
      const bar = root.querySelector<HTMLProgressElement>('header progress');
      expect(bar?.max).toBe(1503);
      expect(bar?.value).toBe(612);
      expect(bar?.getAttribute('aria-label')).toBe('Playlists read');
    } finally {
      vi.useRealTimers();
    }
  });

  it('after a reload shows in the header how far a refresh that is on its way is', async () => {
    const fixture = await openAs('/');
    const http = TestBed.inject(HttpTestingController);
    http.expectOne(FIRST_PAGE).flush({ items: [], total: 0 });
    vi.useFakeTimers();
    try {
      http.expectOne('/api/index').flush({ tracks: 10083, withKeyAndBpm: 7412 });
      await vi.advanceTimersByTimeAsync(0);
      http.expectOne('/api/sync').flush({ state: 'running', playlistsDone: 612, playlistsTotal: 1503, likedSongs: false, finishedAt: null, error: null });
      await vi.advanceTimersByTimeAsync(0);
      fixture.detectChanges();
      const root = fixture.nativeElement as HTMLElement;

      expect(root.querySelector('header .reading')?.textContent.trim()).toBe('Reading 612 of 1,503 playlists');
      expect(root.querySelector<HTMLButtonElement>('header button')?.disabled).toBe(true);
    } finally {
      vi.useRealTimers();
    }
  });

  it('says in the header when a read that used its daily budget goes on', async () => {
    const fixture = await openAs('/');
    const http = TestBed.inject(HttpTestingController);
    http.expectOne(FIRST_PAGE).flush({ items: [], total: 0 });
    vi.useFakeTimers();
    try {
      http.expectOne('/api/index').flush({ tracks: 10083, withKeyAndBpm: 7412 });
      await vi.advanceTimersByTimeAsync(0);
      http.expectOne('/api/sync').flush({ state: 'waiting', playlistsDone: 550, playlistsTotal: 1540, playlistsListed: 1540, likedSongs: false,
        finishedAt: null, error: null, resumesAt: new Date(new Date().setHours(23, 59, 0, 0)).toISOString(), waitReason: 'budget' });
      await vi.advanceTimersByTimeAsync(0);
      fixture.detectChanges();

      expect((fixture.nativeElement as HTMLElement).querySelector('header .reading')?.textContent.trim()).toBe('Daily Spotify budget used; reading goes on at 23:59.');
    } finally {
      vi.useRealTimers();
    }
  });

  it('counts in the header the playlists a read has listed so far, before it reads them', async () => {
    const fixture = await openAs('/');
    const http = TestBed.inject(HttpTestingController);
    http.expectOne(FIRST_PAGE).flush({ items: [], total: 0 });
    vi.useFakeTimers();
    try {
      http.expectOne('/api/index').flush({ tracks: 10083, withKeyAndBpm: 7412 });
      await vi.advanceTimersByTimeAsync(0);
      http.expectOne('/api/sync').flush({ state: 'running', playlistsDone: 0, playlistsTotal: null, playlistsListed: 2350, likedSongs: false,
        finishedAt: null, error: null, resumesAt: null });
      await vi.advanceTimersByTimeAsync(0);
      fixture.detectChanges();
      const root = fixture.nativeElement as HTMLElement;

      expect(root.querySelector('header .reading')?.textContent.trim()).toBe('Listing your playlists: 2,350');
      expect(root.querySelector('header .reading')?.getAttribute('aria-live')).toBe('polite');
      expect(root.querySelector('header progress')).toBeNull();
    } finally {
      vi.useRealTimers();
    }
  });

  it('says in the header that her library is read while the read is still queued', async () => {
    const fixture = await openAs('/');
    const http = TestBed.inject(HttpTestingController);
    http.expectOne(FIRST_PAGE).flush({ items: [], total: 0 });
    vi.useFakeTimers();
    try {
      http.expectOne('/api/index').flush({ tracks: 10083, withKeyAndBpm: 7412 });
      await vi.advanceTimersByTimeAsync(0);
      http.expectOne('/api/sync').flush({ state: 'queued', playlistsDone: 0, playlistsTotal: null, playlistsListed: 0, likedSongs: false,
        finishedAt: null, error: null, resumesAt: null });
      await vi.advanceTimersByTimeAsync(0);
      fixture.detectChanges();
      const root = fixture.nativeElement as HTMLElement;

      expect(root.querySelector('header .reading')?.textContent.trim()).toBe('Reading your library…');
      expect(root.querySelector<HTMLButtonElement>('header button')?.disabled).toBe(true);
    } finally {
      vi.useRealTimers();
    }
  });

  it('says in the header when a read that waits for Spotify goes on', async () => {
    const fixture = await openAs('/');
    const http = TestBed.inject(HttpTestingController);
    http.expectOne(FIRST_PAGE).flush({ items: [], total: 0 });
    vi.useFakeTimers();
    try {
      http.expectOne('/api/index').flush({ tracks: 10083, withKeyAndBpm: 7412 });
      await vi.advanceTimersByTimeAsync(0);
      http.expectOne('/api/sync').flush({ state: 'waiting', playlistsDone: 120, playlistsTotal: 10000, likedSongs: false, finishedAt: null, error: null,
        resumesAt: new Date(new Date().setHours(23, 59, 0, 0)).toISOString() });
      await vi.advanceTimersByTimeAsync(0);
      fixture.detectChanges();
      const root = fixture.nativeElement as HTMLElement;

      expect(root.querySelector('header .reading')?.textContent.trim()).toBe('Spotify asks Flowkey to wait; reading goes on at 23:59.');
      expect(root.querySelector('header .reading')?.getAttribute('aria-live')).toBe('polite');
      expect(root.querySelector<HTMLProgressElement>('header progress')?.value).toBe(120);
      expect(root.querySelector<HTMLButtonElement>('header button')?.disabled).toBe(true);
    } finally {
      vi.useRealTimers();
    }
  });

  it('sends her to the login screen when her latest read waits for her login, and asks nothing more there', async () => {
    const fixture = await openAs('/');
    const http = TestBed.inject(HttpTestingController);
    http.expectOne(FIRST_PAGE).flush({ items: [], total: 0 });
    http.expectOne('/api/index').flush({ tracks: 10083, withKeyAndBpm: 7412 });
    await new Promise((resolve) => setTimeout(resolve));
    http.expectOne('/api/sync').flush({ state: 'failed', playlistsDone: 612, playlistsTotal: 1503, likedSongs: false, finishedAt: '2026-12-16T10:00:00Z', error: 'login_required' });
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();

    expect(TestBed.inject(Router).url).toBe('/login');
    expect((fixture.nativeElement as HTMLElement).querySelector('main app-login-page')).not.toBeNull();
    http.expectNone('/api/me');
    http.expectNone('/api/index');
    http.expectNone('/api/sync');
  });

  it('shows 0 of 0 in the header for a library without playlists', async () => {
    const fixture = await openAs('/');
    const http = TestBed.inject(HttpTestingController);
    http.expectOne(FIRST_PAGE).flush({ items: [], total: 0 });
    http.expectOne('/api/index').flush({ tracks: 0, withKeyAndBpm: 0 });
    await new Promise((resolve) => setTimeout(resolve));
    http.expectOne('/api/sync').flush({ state: 'done', playlistsDone: 1, playlistsTotal: 1, likedSongs: true, finishedAt: '2026-12-15T10:00:00Z', error: null });
    await fixture.whenStable();
    const root = fixture.nativeElement as HTMLElement;

    vi.useFakeTimers();
    try {
      root.querySelector<HTMLButtonElement>('header button')!.click();
      http.expectOne('/api/commands/refresh-index').flush(null, { status: 204, statusText: 'No Content' });
      await vi.advanceTimersByTimeAsync(0);
      http.expectOne('/api/sync').flush({ state: 'running', playlistsDone: 0, playlistsTotal: 0, likedSongs: false, finishedAt: null, error: null });
      await vi.advanceTimersByTimeAsync(0);
      fixture.detectChanges();

      expect(root.querySelector('header .reading')?.textContent.trim()).toBe('Reading 0 of 0 playlists');
      const bar = root.querySelector<HTMLProgressElement>('header progress');
      expect([bar?.value, bar?.max]).toEqual([1, 1]);
    } finally {
      vi.useRealTimers();
    }
  });

  it('shows a failed index refresh in the header with its request id', async () => {
    const fixture = await openAs('/');
    const http = TestBed.inject(HttpTestingController);
    http.expectOne(FIRST_PAGE).flush({ items: [], total: 0 });
    http.expectOne('/api/index').flush({ error: 'boom', requestId: 'r-1' }, { status: 500, statusText: 'Server Error' });
    await fixture.whenStable();
    const root = fixture.nativeElement as HTMLElement;
    expect(root.querySelector('header .index')).toBeNull();

    root.querySelector<HTMLButtonElement>('header button')!.click();
    http.expectOne('/api/commands/refresh-index').flush({ error: 'boom', requestId: 'r-2' }, { status: 500, statusText: 'Server Error' });
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();

    expect(root.querySelector('header [role=alert]')?.textContent.replace(/\s+/g, ' ').trim()).toBe('Could not refresh the index. Request id: r-2');
    expect(root.querySelector<HTMLButtonElement>('header .actions > button')?.textContent.trim()).toBe('Refresh');
  });

  it('opens a playlist on /set/:playlistId', async () => {
    const fixture = await openAs('/set/p-1');
    TestBed.inject(HttpTestingController)
      .expectOne('/api/playlists/p-1')
      .flush({ id: 'p-1', name: 'Perjantaitanssit 21.11.2026', snapshotId: 's1', editable: true, holdsOtherEntries: false, items: [], otherEntries: [] });
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();

    expect((fixture.nativeElement as HTMLElement).querySelector('main app-set-page h1')?.textContent.trim()).toBe('Perjantaitanssit 21.11.2026');
    expect(document.title).toBe('Flowkey – set');
  });

  it('on a set screen pins the player bar before anything was played, and the Labels link knows the way back, also from the labels screen', async () => {
    const fixture = await openAs('/set/p-1');
    const router = TestBed.inject(Router);
    const http = TestBed.inject(HttpTestingController);
    http.expectOne('/api/playlists/p-1').flush({ id: 'p-1', name: 'Perjantaitanssit 21.11.2026', snapshotId: 's1', editable: true, holdsOtherEntries: false, items: [], otherEntries: [] });
    http.expectOne('/api/labels').flush([]);
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();
    const root = fixture.nativeElement as HTMLElement;

    expect(root.querySelector('app-player-bar footer.idle')).not.toBeNull();
    expect(root.querySelector('header .btn')?.getAttribute('href')).toBe('/labels?from=p-1');

    await router.navigateByUrl('/labels?from=p-1');
    await fixture.whenStable();
    http.expectOne('/api/labels').flush([]);
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();

    expect(root.querySelector('app-player-bar footer')).toBeNull();
    expect(root.querySelector('header .btn')?.getAttribute('href')).toBe('/labels?from=p-1');
    expect(root.querySelector('main app-labels-page nav a')?.getAttribute('href')).toBe('/set/p-1');
  });

  it('opens the labels screen on /labels', async () => {
    const fixture = await openAs('/labels');
    const http = TestBed.inject(HttpTestingController);
    http.expectOne('/api/labels').flush([]);
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();

    expect((fixture.nativeElement as HTMLElement).querySelector('main app-labels-page h1')?.textContent).toBe('Labels');
    expect((fixture.nativeElement as HTMLElement).querySelector('header .btn')?.getAttribute('href')).toBe('/labels');
    expect(document.title).toBe('Flowkey – labels');
  });

  it('shows the player bar under the page once a track is played', async () => {
    const fixture = await openAs('/');
    const http = TestBed.inject(HttpTestingController);
    http.expectOne(FIRST_PAGE).flush({ items: [], total: 0 });
    const root = fixture.nativeElement as HTMLElement;
    expect(root.querySelector('app-player-bar footer')).toBeNull();

    void TestBed.inject(PlayerStore).play({ recordingId: 'rec-d', title: 'Track D', artists: ['Mika Holm'], key: null, bpm: null, bpmFactor: 1, durationMs: 200_000, source: 'fake', reference: 'ref-d', inLibrary: true });
    http.expectOne('/api/commands/play').flush(null, { status: 204, statusText: 'No Content' });
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();

    expect(root.querySelector('app-player-bar footer .title')?.textContent).toBe('Track D');
    expect(root.querySelector('main + app-player-bar')).not.toBeNull();
    TestBed.inject(PlayerStore).freeze();
  });

  it('the player bar\'s "from <playlist>" opens that playlist anew from another set screen, with the track selected', async () => {
    const fixture = await openAs('/set/p-1');
    const http = TestBed.inject(HttpTestingController);
    const detail = (id: string, name: string, reference: string) => ({
      id, name, snapshotId: 's1', editable: true, holdsOtherEntries: false, otherEntries: [],
      items: [{ position: 0, sourcePosition: 0, recordingId: `rec-${reference}`, title: 'Copper Wire', artists: ['Nordvik Collective'], key: '9A', bpm: 104, bpmFactor: 1,
        foundYear: 2023, durationMs: 221_000, source: 'fake', reference, labels: [] }],
    });
    http.expectOne('/api/playlists/p-1').flush(detail('p-1', 'Perjantaitanssit 21.11.2026', 'ref-x'));
    http.expectOne('/api/labels').flush([]);
    void TestBed.inject(PlayerStore).sync('focus');
    const copper = { recordingId: 'rec-ref-c', title: 'Copper Wire', artists: ['Nordvik Collective'], key: '9A', bpm: 104, bpmFactor: 1 as const, durationMs: 221_000, source: 'fake', reference: 'ref-c', inLibrary: true as const };
    http.expectOne('/api/player?reason=focus').flush({ state: 'paused', positionMs: 84_000, track: copper, playlist: { id: 'p-2', name: 'Flowing 2025' }, device: null });
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();
    const root = fixture.nativeElement as HTMLElement;

    root.querySelector<HTMLAnchorElement>('app-player-bar a.from')?.click();
    await new Promise((resolve) => setTimeout(resolve));
    http.expectOne('/api/playlists/p-2').flush(detail('p-2', 'Flowing 2025', 'ref-c'));
    http.expectOne('/api/labels').flush([]);
    await new Promise((resolve) => setTimeout(resolve));
    http.expectOne('/api/playlists/p-2/items/0/suggestions').flush({ reason: null, keys: [], bpm: null, suggestions: [] });
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();

    expect(root.querySelector('main app-set-page h1')?.textContent.trim()).toBe('Flowing 2025');
    expect(root.querySelector('app-source-playlist button.row.selected .title')?.textContent).toBe('Copper Wire');
    expect(TestBed.inject(Router).url).toBe('/set/p-2');
  });
});
