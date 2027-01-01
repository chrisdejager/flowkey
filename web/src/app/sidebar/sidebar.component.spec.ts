import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { Router } from '@angular/router';
import { App } from '../app';
import { appConfig } from '../app.config';
import { Me } from '../api/types';
import { PlayerStore } from '../player/player.store';
import { resizeTo } from '../screen.testing';
import { modalDialogs } from './dialog.testing';
import { MissedPlaylist } from './missed-playlist.component';
import { IDLE } from '../index/index.testing';

/** The sidebar in the shell (App): collapsed to its icons on a wide screen, over the page on a narrow one. */
describe('SidebarComponent, in the shell', () => {
  const TEST_DJ: Me = { name: 'Test DJ', testData: true, demo: false };
  let fixture: ComponentFixture<App>;
  let http: HttpTestingController;

  beforeEach(() => {
    modalDialogs();
    localStorage.clear();
    TestBed.configureTestingModule({ providers: [...appConfig.providers, provideHttpClientTesting()] });
    http = TestBed.inject(HttpTestingController);
  });

  const root = (): HTMLElement => fixture.nativeElement as HTMLElement;
  const aside = (): HTMLElement => root().querySelector('aside')!;
  const named = (name: string, inside: Element = root()): HTMLElement | undefined =>
    Array.from(inside.querySelectorAll<HTMLElement>('button, a')).find((each) => (each.getAttribute('aria-label') ?? each.textContent.trim()) === name);
  const menu = (): HTMLButtonElement => root().querySelector('main > button.menu')!;
  const over = (): boolean => aside().classList.contains('over');
  /** What cannot be reached now, by its selector. */
  const inert = (): string[] => ['.test-data', '.skip', 'main', 'app-player-bar', 'app-sidebar'].filter((selector) => root().querySelector(selector)!.hasAttribute('inert'));
  const BEHIND = ['.test-data', '.skip', 'main', 'app-player-bar'];

  async function settle(ms = 0): Promise<void> {
    await new Promise((resolve) => setTimeout(resolve, ms));
    await fixture.whenStable();
  }

  async function click(element: HTMLElement | undefined): Promise<void> {
    element!.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
    await settle();
  }

  async function press(key: string, on: Element): Promise<KeyboardEvent> {
    const event = new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true });
    on.dispatchEvent(event);
    await settle();
    return event;
  }

  /** The app on the labels screen, with one playlist in the sidebar. */
  async function start(): Promise<void> {
    fixture = TestBed.createComponent(App);
    const navigation = TestBed.inject(Router).navigateByUrl('/labels');
    await new Promise((resolve) => setTimeout(resolve));
    http.expectOne('/api/me').flush(TEST_DJ);
    await navigation;
    await settle();
    http.expectOne('/api/playlists?q=&offset=0&limit=20').flush({ items: [{ id: 'p-1', name: 'Friday', trackCount: 2, editable: true }], total: 1 });
    http.expectOne('/api/labels').flush([]);
    await settle();
  }

  it('on a wide screen collapses to its icons: expand, New playlist and Labels, each with its name; it stays that way after a reload', async () => {
    await start();
    expect(aside().classList.contains('collapsed')).toBe(false);
    expect(named('New playlist', aside())!.title).toBe('');

    named('Collapse the sidebar', aside())!.focus();
    await click(named('Collapse the sidebar', aside()));

    expect(aside().classList.contains('collapsed')).toBe(true);
    expect(document.activeElement).toBe(named('Expand the sidebar', aside()));
    expect(named('Expand the sidebar', aside())!.title).toBe('Expand the sidebar');
    expect(named('New playlist', aside())!.title).toBe('New playlist');
    expect(named('Labels', aside())!.title).toBe('Labels');
    expect(inert()).toEqual([]);

    fixture.destroy();
    TestBed.resetTestingModule();
    TestBed.configureTestingModule({ providers: [...appConfig.providers, provideHttpClientTesting()] });
    http = TestBed.inject(HttpTestingController);
    await start();
    expect(aside().classList.contains('collapsed')).toBe(true);
    await click(named('Expand the sidebar', aside()));
    expect(aside().classList.contains('collapsed')).toBe(false);
  });

  it('collapsed keeps what the DJ searched for', async () => {
    await start();
    const field = aside().querySelector<HTMLInputElement>('app-playlist-nav input')!;
    field.value = 'fri';
    field.dispatchEvent(new Event('input'));

    await click(named('Collapse the sidebar', aside()));
    await click(named('Expand the sidebar', aside()));

    expect(aside().querySelector<HTMLInputElement>('app-playlist-nav input')!.value).toBe('fri');
  });

  it('collapsed says at its button that there is a message about their library', async () => {
    await start();
    http.expectOne('/api/index').flush({ tracks: 0, withKeyAndBpm: 0, lookup: IDLE });
    await settle();
    http.expectOne('/api/sync').flush({ state: 'failed', playlistsDone: 0, playlistsTotal: 1, likedSongs: false, finishedAt: null, error: 'internal' });
    await settle();
    await click(named('Collapse the sidebar', aside()));

    expect(named('Expand the sidebar: there is a message about your library', aside())!.querySelector('.mark')).not.toBeNull();
    resizeTo('narrow');
    await settle();
    expect(menu().getAttribute('aria-label')).toBe('Open the sidebar: there is a message about your library');
    expect(menu().querySelector('.mark')).not.toBeNull();
  });

  it('on a narrow screen opens over the page: the focus goes in, the page waits behind it, and its button closes it', async () => {
    resizeTo('narrow');
    await start();
    expect(over()).toBe(false);
    expect(inert()).toEqual([]);
    expect(menu().getAttribute('aria-label')).toBe('Open the sidebar');

    await click(menu());
    expect(over()).toBe(true);
    expect(inert()).toEqual(BEHIND);
    expect(document.activeElement).toBe(named('Close the sidebar', aside()));

    await click(named('Close the sidebar', aside()));
    expect(over()).toBe(false);
    expect(inert()).toEqual([]);
    expect(document.activeElement).toBe(menu());
  });

  it('Enter that the DJ holds on the menu button does not close it again, nor collapse and expand it on a wide screen', async () => {
    await start();
    const held = (on: Element): boolean => !on.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', repeat: true, bubbles: true, cancelable: true }));
    expect(held(named('Collapse the sidebar', aside())!)).toBe(true); // the browser makes no click of it

    resizeTo('narrow');
    await settle();
    expect(held(menu())).toBe(true);
    await click(menu());
    expect(held(named('Close the sidebar', aside())!)).toBe(true);
  });

  it('closes by a click beside it, and with Escape', async () => {
    resizeTo('narrow');
    await start();

    await click(menu());
    await click(root().querySelector<HTMLElement>('.beside')!); // the second tap of a double-tap on the menu button, while the sidebar slides in
    expect(over()).toBe(true);
    await settle(360);
    await click(root().querySelector<HTMLElement>('.beside')!);
    expect(over()).toBe(false);
    expect(document.activeElement).toBe(menu());

    await click(menu());
    await press('Escape', document.activeElement!);
    expect(over()).toBe(false);
    expect(document.activeElement).toBe(menu());
  });

  it('Escape first does what it does inside it: it clears the search, or closes the dialog', async () => {
    resizeTo('narrow');
    await start();
    await click(menu());
    const field = aside().querySelector<HTMLInputElement>('app-playlist-nav input')!;
    field.value = 'fri';
    field.dispatchEvent(new Event('input'));
    await settle();

    await press('Escape', field);
    expect(field.value).toBe('');
    expect(over()).toBe(true);

    await click(named('New playlist', aside()));
    await press('Escape', aside().querySelector('dialog input')!); // the browser closes the dialog
    expect(over()).toBe(true);

    await press('Escape', field);
    expect(over()).toBe(false);
  });

  it('closes when the DJ opens a playlist, also the one that is open already, with a click or with Enter in the search', async () => {
    resizeTo('narrow');
    await start();
    const row = (): HTMLElement => aside().querySelector<HTMLElement>('ul[aria-label=Playlists] a')!;

    await click(menu());
    await click(row());
    expect(TestBed.inject(Router).url).toBe('/set/p-1');
    expect(over()).toBe(false);
    expect(inert()).toEqual([]);
    expect(document.activeElement).toBe(menu());

    await click(menu());
    await click(row());
    expect(over()).toBe(false);

    await click(menu());
    const field = aside().querySelector<HTMLInputElement>('app-playlist-nav input')!;
    field.value = 'fri';
    field.dispatchEvent(new Event('input'));
    await settle(400);
    http.expectOne('/api/playlists?q=fri&offset=0&limit=20').flush({ items: [{ id: 'p-1', name: 'Friday', trackCount: 2, editable: true }], total: 1 });
    await settle();
    await press('Enter', field);
    expect(over()).toBe(false);
  });

  it('closes when the DJ opens Labels', async () => {
    resizeTo('narrow');
    await start();
    await click(menu());

    await click(named('Labels', aside()));

    expect(over()).toBe(false);
    expect(TestBed.inject(Router).url).toBe('/labels');
  });

  it('closes when the playlist the DJ makes in it opens', async () => {
    resizeTo('narrow');
    await start();
    await click(menu());
    await click(named('New playlist', aside()));
    const field = aside().querySelector<HTMLInputElement>('dialog input')!;
    field.value = 'Saturday';
    field.dispatchEvent(new Event('input'));
    aside().querySelector('dialog form')!.dispatchEvent(new SubmitEvent('submit', { cancelable: true }));
    http.expectOne('/api/commands/create-playlist').flush(null);
    await settle();
    expect(over()).toBe(true);

    await settle(650);

    expect(over()).toBe(false);
    expect(TestBed.inject(Router).url).toMatch(/^\/set\//);
  });

  it('closes when the DJ logs out in it, and nothing of the login screen waits behind it', async () => {
    resizeTo('narrow');
    await start();
    await click(menu());

    await click(named('Log out', aside()));
    http.expectOne({ method: 'POST', url: '/api/auth/logout' }).flush(null, { status: 204, statusText: 'No Content' });
    await settle();

    expect(TestBed.inject(Router).url).toBe('/login');
    expect(root().querySelector('[inert], .menu, .beside')).toBeNull();
  });

  it('a screen that gets wide while it is open leaves nothing inert and the focus where it is; narrow again, it is closed', async () => {
    resizeTo('narrow');
    await start();
    await click(menu());
    aside().querySelector<HTMLInputElement>('app-playlist-nav input')!.focus();

    resizeTo('wide');
    await settle();
    expect(over()).toBe(false);
    expect(inert()).toEqual([]);
    expect(document.activeElement).toBe(aside().querySelector<HTMLInputElement>('app-playlist-nav input'));

    resizeTo('narrow');
    await settle();
    expect(over()).toBe(false);
    expect(inert()).toEqual([]);
  });

  it('a playlist that could not be made shows its message above the player bar while the sidebar does not', async () => {
    await start();
    const message = (inside: string): string => root().querySelector(`${inside} app-missed-playlist [role=alert] p`)?.textContent.replace(/\s+/g, ' ').trim() ?? '';
    const TEXT = '“Friday”: Spotify refused to create the playlist. Request id: r-1';
    TestBed.inject(MissedPlaylist).failure.set({ name: 'Friday', message: 'Spotify refused to create the playlist.', requestId: 'r-1' });
    await settle();
    expect(message('aside')).toBe(TEXT);
    expect(message('.body ~')).toBe('');

    resizeTo('narrow');
    await settle();
    expect(message('aside')).toBe('');
    expect(message('.body ~')).toBe(TEXT);

    await click(named('Dismiss'));
    expect(root().querySelector('app-missed-playlist [role=alert]')).toBeNull();
    expect(document.activeElement).toBe(root().querySelector('main'));
    TestBed.inject(PlayerStore).freeze();
  });
});
