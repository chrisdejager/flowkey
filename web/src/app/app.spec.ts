import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { Router } from '@angular/router';
import { App } from './app';
import { appConfig } from './app.config';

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
    expect(root.querySelector('header')?.textContent).toBe('Flowkey');
    expect(root.querySelector('main app-playlist-picker h1')?.textContent).toBe('Open a playlist');
    expect(document.title).toBe('Flowkey');
  });
});
