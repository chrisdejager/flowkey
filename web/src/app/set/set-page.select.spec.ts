import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { Location } from '@angular/common';
import { provideLocationMocks } from '@angular/common/testing';
import { Component } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { Router, provideRouter, withComponentInputBinding } from '@angular/router';
import { RouterTestingHarness } from '@angular/router/testing';
import { SetPageComponent } from './set-page.component';
import { NO_RECENT, item, playlist, suggestions } from './set.testing';

/**
 * `?select=<source>:<reference>` (the player bar's "from <playlist>" link): the set page selects the first position of
 * that track once the playlist is there, then drops the parameter from the URL. Through the router, as the app has it.
 */
/** Another screen, to leave the set page for and to come back from. */
@Component({ selector: 'app-elsewhere', template: '<p>Elsewhere</p>' })
class ElsewhereComponent {}

describe('SetPageComponent, ?select=', () => {
  let harness: RouterTestingHarness;
  let http: HttpTestingController;

  beforeEach(async () => {
    TestBed.configureTestingModule({
      providers: [
        provideRouter([{ path: 'set/:playlistId', component: SetPageComponent }, { path: 'elsewhere', component: ElsewhereComponent }], withComponentInputBinding()),
        provideLocationMocks(),
        provideHttpClient(),
        provideHttpClientTesting(),
        NO_RECENT,
      ],
    });
    http = TestBed.inject(HttpTestingController);
    harness = await RouterTestingHarness.create();
  });

  afterEach(() => {
    http.verify();
  });

  const root = (): HTMLElement => harness.routeNativeElement!;
  const selectedRow = (): string | undefined => root().querySelector('app-source-playlist button.row.selected .title')?.textContent.trim();

  async function settle(): Promise<void> {
    await new Promise((resolve) => setTimeout(resolve));
    await harness.fixture.whenStable();
  }

  async function opened(url: string): Promise<void> {
    await harness.navigateByUrl(url);
    http.expectOne('/api/labels').flush([]);
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Ochre Morning'), item(1, 'Copper Wire'), item(2, 'Ochre Morning')]));
    await settle();
  }

  it('selects the first position of the track once the playlist is there, then drops ?select= from the URL', async () => {
    await opened('/set/p-1?select=fake:ref-Ochre%20Morning');

    http.expectOne('/api/playlists/p-1/items/0/suggestions').flush(suggestions([]));
    await settle();

    expect(selectedRow()).toBe('Ochre Morning');
    expect(TestBed.inject(Router).url).toBe('/set/p-1');
  });

  it('still selects the track when the playlist opens only at Try again', async () => {
    await harness.navigateByUrl('/set/p-1?select=fake:ref-Copper%20Wire');
    http.expectOne('/api/labels').flush([]);
    http.expectOne('/api/playlists/p-1').flush(null, { status: 502, statusText: 'Bad Gateway' });
    await settle();

    root().querySelector<HTMLButtonElement>('[role=alert] + button')!.click();
    http.expectOne('/api/playlists/p-1').flush(playlist([item(0, 'Ochre Morning'), item(1, 'Copper Wire')]));
    await settle();
    http.expectOne('/api/playlists/p-1/items/1/suggestions').flush(suggestions([]));
    await settle();

    expect(selectedRow()).toBe('Copper Wire');
  });

  it('selects nothing for a track the playlist does not hold, and drops ?select= all the same', async () => {
    await opened('/set/p-1?select=fake:ref-Nowhere');

    expect(selectedRow()).toBeUndefined();
    expect(TestBed.inject(Router).url).toBe('/set/p-1');
  });

  it('opens the playlist without a selection when there is no ?select=', async () => {
    await opened('/set/p-1');

    expect(selectedRow()).toBeUndefined();
    expect(TestBed.inject(Router).url).toBe('/set/p-1');
  });

  it('on the playlist already open, a link with ?select= selects the track without opening the playlist again', async () => {
    await opened('/set/p-1');

    await harness.navigateByUrl('/set/p-1?select=fake:ref-Copper%20Wire');
    http.expectOne('/api/playlists/p-1/items/1/suggestions').flush(suggestions([]));
    await settle();

    expect(selectedRow()).toBe('Copper Wire');
    expect(TestBed.inject(Router).url).toBe('/set/p-1');
  });

  it('takes ?select= out of the URL while the playlist loads, so leaving meanwhile stays left', async () => {
    await opened('/set/p-1?select=fake:ref-Copper%20Wire');
    expect(TestBed.inject(Router).url).toBe('/set/p-1');

    await harness.navigateByUrl('/elsewhere');
    http.expectOne('/api/playlists/p-1/items/1/suggestions').flush(suggestions([]));
    await settle();

    expect(TestBed.inject(Router).url).toBe('/elsewhere');
  });

  it('replaces the URL with ?select= in the history: back goes to where the DJ came from', async () => {
    await harness.navigateByUrl('/elsewhere');
    await opened('/set/p-1?select=fake:ref-Copper%20Wire');
    http.expectOne('/api/playlists/p-1/items/1/suggestions').flush(suggestions([]));
    await settle();

    const location = TestBed.inject(Location);
    expect(location.path()).toBe('/set/p-1');
    location.back();

    expect(location.path()).toBe('/elsewhere');
  });
});
