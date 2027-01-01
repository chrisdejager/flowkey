import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { Router } from '@angular/router';
import { App } from './app';
import { appConfig } from './app.config';
import { About, CreatePlaylist, Me } from './api/types';
import { PlayerStore } from './player/player.store';
import { modalDialogs } from './sidebar/dialog.testing';
import { IDLE } from './index/index.testing';

const TEST_DJ: Me = { name: 'Test DJ', testData: true, demo: false };
/** The sidebar's first page: the first 20 of all the DJ's playlists. */
const FIRST_PAGE = '/api/playlists?q=&offset=0&limit=20';

describe('App', () => {
  beforeEach(() => {
    localStorage.clear();
    TestBed.configureTestingModule({ providers: [...appConfig.providers, provideHttpClientTesting()] });
  });

  /** Creates the app and navigates to a guarded screen, answering the guard's GET /api/me with the DJ. */
  async function openAs(url: string, me: Me = TEST_DJ): Promise<ComponentFixture<App>> {
    const fixture = TestBed.createComponent(App);
    const navigation = TestBed.inject(Router).navigateByUrl(url);
    await new Promise((resolve) => setTimeout(resolve));
    TestBed.inject(HttpTestingController).expectOne('/api/me').flush(me);
    await navigation;
    await fixture.whenStable();
    return fixture;
  }

  async function openLogin(): Promise<ComponentFixture<App>> {
    const fixture = TestBed.createComponent(App);
    await TestBed.inject(Router).navigateByUrl('/login');
    await fixture.whenStable();
    return fixture;
  }

  /** Answers the GET /api/about of the links that go with every screen. */
  async function answerAbout(fixture: ComponentFixture<App>, about: About): Promise<HTMLAnchorElement | null> {
    TestBed.inject(HttpTestingController).expectOne('/api/about').flush(about);
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();
    return (fixture.nativeElement as HTMLElement).querySelector<HTMLAnchorElement>('app-source-footer footer a.source');
  }

  it('links the source of the commit that runs under the login screen, in a new tab', async () => {
    const fixture = await openLogin();

    const link = await answerAbout(fixture, { sourceUrl: 'https://github.com/chrisdejager/flowkey', commit: '3f9c2e1a' });

    expect((fixture.nativeElement as HTMLElement).querySelector('main app-login-page')).not.toBeNull();
    expect(link?.textContent.trim()).toBe('Source code');
    expect(link?.getAttribute('href')).toBe('https://github.com/chrisdejager/flowkey/tree/3f9c2e1a');
    expect(link?.getAttribute('target')).toBe('_blank');
    expect(link?.getAttribute('rel')).toBe('noopener');
  });

  it('links the repository itself in the sidebar after login when the build is local', async () => {
    const fixture = await openAs('/');
    TestBed.inject(HttpTestingController).expectOne(FIRST_PAGE).flush({ items: [], total: 0 });

    const link = await answerAbout(fixture, { sourceUrl: 'https://github.com/chrisdejager/flowkey', commit: 'local' });

    expect(link?.textContent.trim()).toBe('Source code');
    expect(link?.getAttribute('href')).toBe('https://github.com/chrisdejager/flowkey');
    expect(link?.closest('aside')?.getAttribute('aria-label')).toBe('Sidebar');
    expect((fixture.nativeElement as HTMLElement).querySelectorAll('app-source-footer')).toHaveLength(1);
  });

  it('shows no source link while it does not know where the source is', async () => {
    const fixture = await openLogin();
    expect((fixture.nativeElement as HTMLElement).querySelector('app-source-footer a.source')).toBeNull();

    TestBed.inject(HttpTestingController).expectOne('/api/about').flush({ error: 'internal', requestId: 'r-1' }, { status: 500, statusText: 'Server Error' });
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();

    expect((fixture.nativeElement as HTMLElement).querySelector('app-source-footer a.source')).toBeNull();
  });

  it.each(['the login screen', 'the sidebar'])('credits GetSongBPM in %s, also while the source is not known', async (where) => {
    const fixture = where === 'the sidebar' ? await openAs('/labels') : await openLogin();

    const credit = (fixture.nativeElement as HTMLElement).querySelector<HTMLAnchorElement>('app-source-footer footer a.credit');

    expect(credit?.textContent.trim()).toBe('Key and BPM data: GetSongBPM');
    expect(credit?.getAttribute('href')).toBe('https://getsongbpm.com');
    expect(credit?.getAttribute('target')).toBe('_blank');
    expect(credit?.getAttribute('rel')).toBe('noopener');
    TestBed.inject(HttpTestingController).expectOne('/api/about');
  });

  it('before the first navigation shows neither banner, sidebar, player bar nor links', async () => {
    const fixture = TestBed.createComponent(App);
    await fixture.whenStable();
    const root = fixture.nativeElement as HTMLElement;

    expect(root.querySelector('.test-data')).toBeNull();
    expect(root.querySelector('aside')).toBeNull();
    expect(root.querySelector('app-player-bar')).toBeNull();
    expect(root.querySelector('app-source-footer')).toBeNull();
    expect(root.querySelector('main')).not.toBeNull();
    TestBed.inject(HttpTestingController).expectNone(() => true);
  });

  it('says above everything else, on every screen, that the library is test data when it runs on fakes', async () => {
    const root = (await openAs('/')).nativeElement as HTMLElement;
    const banner = root.firstElementChild;

    expect(banner?.getAttribute('role')).toBe('note');
    expect(banner?.nextElementSibling?.querySelector('app-sidebar + main')).not.toBeNull();
    expect(banner?.textContent.replace(/\s+/g, ' ').trim()).toBe('Test data — this is a sample library.');
    expect(banner?.querySelector('strong')?.textContent).toBe('Test data');
  });

  it('says on the demo that it is a made-up library that goes back every night, in place of the test-data note', async () => {
    const root = (await openAs('/', { ...TEST_DJ, demo: true })).nativeElement as HTMLElement;
    const banner = root.firstElementChild;

    expect(banner?.getAttribute('role')).toBe('note');
    expect(banner?.nextElementSibling?.querySelector('app-sidebar + main')).not.toBeNull();
    expect(banner?.textContent.replace(/\s+/g, ' ').trim()).toBe('Demo — a made-up library. Everything you change goes back every night.');
    expect(banner?.querySelector('strong')?.textContent).toBe('Demo');
    expect(root.querySelectorAll('[role="note"]')).toHaveLength(1);
  });

  it('shows no banner on their real library', async () => {
    const root = (await openAs('/', { ...TEST_DJ, testData: false, demo: false })).nativeElement as HTMLElement;

    expect(root.querySelector('.test-data')).toBeNull();
    expect(root.querySelector('[role="note"]')).toBeNull();
  });

  it('says who is signed in, and Log out ends the session and opens the login screen without the sidebar', async () => {
    const fixture = await openAs('/');
    const root = fixture.nativeElement as HTMLElement;
    const http = TestBed.inject(HttpTestingController);

    expect(root.querySelector('aside .account')?.textContent.trim()).toBe('Signed in as Test DJ');
    const logOut = [...root.querySelectorAll<HTMLButtonElement>('aside button')].find((button) => button.textContent.trim() === 'Log out');
    logOut!.click();
    http.expectOne({ method: 'POST', url: '/api/auth/logout' }).flush(null, { status: 204, statusText: 'No Content' });
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();

    expect(TestBed.inject(Router).url).toBe('/login');
    expect(root.querySelector('aside')).toBeNull();
    expect(root.querySelector('.test-data')).toBeNull();
    expect(root.querySelector('app-player-bar')).toBeNull();
    expect(root.querySelector('main app-login-page a')?.textContent).toBe('Log in with Spotify');
    expect(document.title).toBe('Flowkey – log in');
    http.expectOne('/api/index');
    http.expectNone('/api/index');
  });

  it('sends the DJ to the login screen when nobody is logged in', async () => {
    const fixture = TestBed.createComponent(App);
    const navigation = TestBed.inject(Router).navigateByUrl('/labels');
    await new Promise((resolve) => setTimeout(resolve));
    TestBed.inject(HttpTestingController).expectOne('/api/me').flush({ error: 'not_logged_in', requestId: 'r-1' }, { status: 401, statusText: 'Unauthorized' });
    await navigation;
    await fixture.whenStable();

    expect(TestBed.inject(Router).url).toBe('/login');
    expect((fixture.nativeElement as HTMLElement).querySelector('aside')).toBeNull();
  });

  it('while their first read runs lets the DJ in at once, and the sidebar follows the read', async () => {
    const fixture = await openAs('/');
    const http = TestBed.inject(HttpTestingController);
    http.expectOne(FIRST_PAGE).flush({ items: [], total: 0 });
    vi.useFakeTimers();
    try {
      http.expectOne('/api/index').flush({ tracks: 0, withKeyAndBpm: 0, lookup: IDLE });
      await vi.advanceTimersByTimeAsync(0);
      http.expectOne('/api/sync').flush({ state: 'running', playlistsDone: 3, playlistsTotal: 47, playlistsListed: 47, likedSongs: false,
        finishedAt: null, error: null, resumesAt: null });
      await vi.advanceTimersByTimeAsync(0);
      fixture.detectChanges();
      const root = fixture.nativeElement as HTMLElement;

      expect(TestBed.inject(Router).url).toBe('/');
      expect(root.querySelector('main app-home-page h1')?.textContent).toBe('Open a playlist');
      expect(root.querySelector('aside .reading')?.textContent.trim()).toBe('Reading 3 of 47 playlists');
    } finally {
      vi.useRealTimers();
    }
  });

  it('says on / what to do beside the sidebar, with Labels in it', async () => {
    const fixture = await openAs('/');
    TestBed.inject(HttpTestingController).expectOne(FIRST_PAGE).flush({ items: [], total: 0 });
    await fixture.whenStable();

    const root = fixture.nativeElement as HTMLElement;
    expect(root.querySelector('aside .brand')?.textContent).toBe('Flowkey');
    expect(root.querySelector('aside .labels')?.textContent).toBe('Labels');
    expect(root.querySelector('aside .labels')?.getAttribute('href')).toBe('/labels');
    expect(root.querySelector('aside .labels')?.getAttribute('aria-current')).toBeNull();
    expect(root.querySelector('main app-home-page h1')?.textContent).toBe('Open a playlist');
    expect(document.title).toBe('Flowkey');
  });

  it('sends the DJ to the login screen when their latest read waits for their login, and asks nothing more there', async () => {
    const fixture = await openAs('/');
    const http = TestBed.inject(HttpTestingController);
    http.expectOne(FIRST_PAGE).flush({ items: [], total: 0 });
    http.expectOne('/api/index').flush({ tracks: 10083, withKeyAndBpm: 7412, lookup: IDLE });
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

  it('opens a playlist on /set/:playlistId', async () => {
    const fixture = await openAs('/set/p-1');
    TestBed.inject(HttpTestingController)
      .expectOne('/api/playlists/p-1')
      .flush({ id: 'p-1', name: 'Perjantaitanssit 21.11.2026', snapshotId: 's1', editable: true, holdsOtherEntries: false, itemsKnown: true, items: [], otherEntries: [] });
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();

    expect((fixture.nativeElement as HTMLElement).querySelector('main app-set-page h1')?.textContent.trim()).toBe('Perjantaitanssit 21.11.2026');
    expect(document.title).toBe('Flowkey – set');
  });

  it('on a set screen pins the player bar before anything was played, and the Labels link knows the way back, also from the labels screen', async () => {
    const fixture = await openAs('/set/p-1');
    const router = TestBed.inject(Router);
    const http = TestBed.inject(HttpTestingController);
    http.expectOne('/api/playlists/p-1').flush({ id: 'p-1', name: 'Perjantaitanssit 21.11.2026', snapshotId: 's1', editable: true, holdsOtherEntries: false, itemsKnown: true, items: [], otherEntries: [] });
    http.expectOne('/api/labels').flush([]);
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();
    const root = fixture.nativeElement as HTMLElement;

    expect(root.querySelector('app-player-bar footer.idle')).not.toBeNull();
    expect(root.querySelector('aside .labels')?.getAttribute('href')).toBe('/labels?from=p-1');

    await router.navigateByUrl('/labels?from=p-1');
    await fixture.whenStable();
    http.expectOne('/api/labels').flush([]);
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();

    expect(root.querySelector('app-player-bar footer')).toBeNull();
    expect(root.querySelector('aside .labels')?.getAttribute('href')).toBe('/labels?from=p-1');
    expect(root.querySelector('aside .labels')?.getAttribute('aria-current')).toBe('page');
    expect(root.querySelector('main app-labels-page nav a')?.getAttribute('href')).toBe('/set/p-1');
  });

  it('a playlist the DJ makes in the sidebar opens, and is in their lists, also when it is their first', async () => {
    modalDialogs();
    const fixture = await openAs('/');
    const http = TestBed.inject(HttpTestingController);
    http.expectOne(FIRST_PAGE).flush({ items: [], total: 0 });
    const settle = async (ms = 0): Promise<void> => {
      await new Promise((resolve) => setTimeout(resolve, ms));
      await fixture.whenStable();
    };
    await settle();
    const root = fixture.nativeElement as HTMLElement;
    root.querySelector<HTMLButtonElement>('app-new-playlist button')!.click();
    const field = root.querySelector<HTMLInputElement>('dialog input')!;
    field.value = 'Friday';
    field.dispatchEvent(new Event('input'));
    root.querySelector('dialog form')!.dispatchEvent(new SubmitEvent('submit', { cancelable: true }));
    const request = http.expectOne('/api/commands/create-playlist');
    const id = (request.request.body as CreatePlaylist).playlistId;
    request.flush(null);
    await settle(650);

    const made = { id, name: 'Friday', trackCount: 0, editable: true };
    http.expectOne(FIRST_PAGE).flush({ items: [made], total: 1 });
    http.expectOne(`/api/playlists/${id}`).flush({ id, name: 'Friday', snapshotId: 's0', editable: true, holdsOtherEntries: false, itemsKnown: true, items: [], otherEntries: [] });
    await settle();
    http.expectOne(`/api/playlists?ids=${id}`).flush({ items: [made], total: 1 });
    await settle();

    expect(TestBed.inject(Router).url).toBe(`/set/${id}`);
    expect(root.querySelector('main h1')?.textContent).toBe('Friday');
    expect(root.querySelector('ul[aria-label=Recent] a[aria-current=page] .name')?.textContent).toBe('Friday');
    expect(root.querySelector('ul[aria-label=Playlists] .name')?.textContent).toBe('Friday');
  });

  it('opens the labels screen on /labels', async () => {
    const fixture = await openAs('/labels');
    const http = TestBed.inject(HttpTestingController);
    http.expectOne('/api/labels').flush([]);
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();

    expect((fixture.nativeElement as HTMLElement).querySelector('main app-labels-page h1')?.textContent).toBe('Labels');
    expect((fixture.nativeElement as HTMLElement).querySelector('aside .labels')?.getAttribute('href')).toBe('/labels');
    expect(document.title).toBe('Flowkey – labels');
  });

  it('starts with a link that takes the keyboard past the sidebar to the screen itself', async () => {
    const root = (await openAs('/labels')).nativeElement as HTMLElement;
    const skip = root.querySelector<HTMLAnchorElement>('a, button, input');
    expect(skip?.textContent).toBe('Skip to content');

    const click = new MouseEvent('click', { bubbles: true, cancelable: true });
    skip!.dispatchEvent(click);

    expect(click.defaultPrevented).toBe(true); // the page's base would make #content another page
    expect(document.activeElement).toBe(root.querySelector('main'));
  });

  it('has no such link on the login screen, which has nothing to skip', async () => {
    expect(((await openLogin()).nativeElement as HTMLElement).querySelector('.skip')).toBeNull();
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
    expect(root.querySelector('.body + app-player-bar')).not.toBeNull();
    TestBed.inject(PlayerStore).freeze();
  });

  it('the player bar\'s "from <playlist>" opens that playlist anew from another set screen, with the track selected', async () => {
    const fixture = await openAs('/set/p-1');
    const http = TestBed.inject(HttpTestingController);
    const detail = (id: string, name: string, reference: string) => ({
      id, name, snapshotId: 's1', editable: true, holdsOtherEntries: false, itemsKnown: true, otherEntries: [],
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
