import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { Component } from '@angular/core';
import { Location } from '@angular/common';
import { TestBed } from '@angular/core/testing';
import { Router, provideRouter } from '@angular/router';
import { RouterTestingHarness } from '@angular/router/testing';
import { HomePageComponent } from './home-page.component';

@Component({ template: 'the set screen' })
class SetScreenStub {}

describe('HomePageComponent', () => {
  let http: HttpTestingController;
  let harness: RouterTestingHarness;

  beforeEach(() => {
    localStorage.clear();
    TestBed.configureTestingModule({
      providers: [
        provideRouter([{ path: '', component: HomePageComponent }, { path: 'set/:playlistId', component: SetScreenStub }]),
        provideHttpClient(),
        provideHttpClientTesting(),
      ],
    });
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => {
    http.verify();
  });

  const words = (): string => Array.from(harness.routeNativeElement?.children ?? [], (child) => child.textContent.trim()).join(' | ');
  const EXPLAINS = 'Open a playlist | Pick one of your playlists in the sidebar, search for it, or start with a new one. Next time Flowkey opens the last one by itself.';

  async function open(...remembered: readonly string[]): Promise<void> {
    if (remembered.length > 0) {
      localStorage.setItem('flowkey.recent-playlists', JSON.stringify(remembered));
    }
    harness = await RouterTestingHarness.create('/');
  }
  async function settle(): Promise<void> {
    await new Promise((resolve) => setTimeout(resolve));
    await harness.fixture.whenStable();
  }

  it('says what to do when the DJ opened no playlist in this browser yet', async () => {
    await open();

    expect(words()).toBe(EXPLAINS);
    expect(TestBed.inject(Router).url).toBe('/');
  });

  it('goes on to the playlist the DJ opened last, in place of itself in the history', async () => {
    const replace = vi.spyOn(TestBed.inject(Location), 'replaceState');
    await open('p-2', 'p-1');
    expect(words()).toBe('Opening your last playlist…');

    http.expectOne('/api/playlists?ids=p-2,p-1').flush({ items: [{ id: 'p-2', name: 'Two', trackCount: 1, editable: true }, { id: 'p-1', name: 'One', trackCount: 1, editable: true }], total: 2 });
    await settle();

    expect(TestBed.inject(Router).url).toBe('/set/p-2');
    expect(replace).toHaveBeenLastCalledWith('/set/p-2', '', expect.anything());
  });

  it('goes on to the one before it when the last is gone', async () => {
    await open('gone', 'p-1');
    http.expectOne('/api/playlists?ids=gone,p-1').flush({ items: [{ id: 'p-1', name: 'One', trackCount: 1, editable: true }], total: 1 });
    await settle();

    expect(TestBed.inject(Router).url).toBe('/set/p-1');
  });

  it('says what to do when none of them is there any more, or they cannot be read', async () => {
    await open('gone');
    http.expectOne('/api/playlists?ids=gone').flush({ error: 'boom' }, { status: 500, statusText: 'Server Error' });
    await settle();

    expect(words()).toBe(EXPLAINS);
    expect(TestBed.inject(Router).url).toBe('/');
  });
});
