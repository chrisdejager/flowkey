import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { PlaylistSummary } from '../api/types';
import { PlaylistPickerComponent } from './playlist-picker.component';

describe('PlaylistPickerComponent', () => {
  let fixture: ComponentFixture<PlaylistPickerComponent>;
  let http: HttpTestingController;

  beforeEach(async () => {
    TestBed.configureTestingModule({ providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting()] });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(PlaylistPickerComponent);
    await fixture.whenStable();
  });

  afterEach(() => {
    http.verify();
  });

  /** The text below the heading, as she reads it. */
  const text = (): string =>
    Array.from((fixture.nativeElement as HTMLElement).querySelectorAll('h1, p'), (element) =>
      element.textContent.replace(/\s+/g, ' ').trim(),
    ).join(' | ');
  const items = (): string[] =>
    Array.from((fixture.nativeElement as HTMLElement).querySelectorAll('li'), (li) =>
      Array.from(li.children, (part) => part.textContent.trim()).join(' '),
    );

  /** The answer resolves the component's promise a microtask after the flush; then the view is rendered. */
  async function settle(): Promise<void> {
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();
  }

  async function answer(body: readonly PlaylistSummary[]): Promise<void> {
    http.expectOne({ method: 'GET', url: '/api/playlists' }).flush(body);
    await settle();
  }

  it('says it is loading until the playlists arrive', () => {
    expect(text()).toBe('Open a playlist | Loading your playlists…');
    http.expectOne('/api/playlists');
  });

  it('lists the playlists in the order of the API with their track count, marking the read-only ones', async () => {
    await answer([
      { id: 'p-1', name: 'Afterglow favourites', trackCount: 4, editable: false },
      { id: 'p-2', name: 'Flowing 2023', trackCount: 1, editable: true },
      { id: 'p-3', name: 'Stilte 2026', trackCount: 0, editable: true },
    ]);

    expect(items()).toEqual(['Afterglow favourites 4 tracks read-only', 'Flowing 2023 1 track', 'Stilte 2026 0 tracks']);
    expect(text()).toBe('Open a playlist');
    const links = Array.from((fixture.nativeElement as HTMLElement).querySelectorAll('li a'), (a) => a.getAttribute('href'));
    expect(links).toEqual(['/set/p-1', '/set/p-2', '/set/p-3']);
  });

  it('says how to get playlists when there are none', async () => {
    await answer([]);

    expect(items()).toEqual([]);
    expect(text()).toBe('Open a playlist | No playlists yet. Run make fixtures to load the sample.');
  });

  it('shows the request id of a failed load from the error body', async () => {
    http
      .expectOne('/api/playlists')
      .flush({ error: 'internal_error', requestId: 'abc-123' }, { status: 500, statusText: 'Server Error' });
    await settle();

    const alert = (fixture.nativeElement as HTMLElement).querySelector('[role=alert]');
    expect(alert?.textContent.replace(/\s+/g, ' ').trim()).toBe('Could not load your playlists. Request id: abc-123');
    expect(items()).toEqual([]);
  });

  it('falls back to the request id header when the body has none', async () => {
    http
      .expectOne('/api/playlists')
      .flush('Bad Gateway', { status: 502, statusText: 'Bad Gateway', headers: { 'X-Request-Id': 'nginx-1' } });
    await settle();

    expect(text()).toBe('Open a playlist | Could not load your playlists. Request id: nginx-1');
  });

  it('says only that it failed when there is no request id at all', async () => {
    http.expectOne('/api/playlists').flush({ requestId: 42 }, { status: 502, statusText: 'Bad Gateway' });
    await settle();

    expect(text()).toBe('Open a playlist | Could not load your playlists.');
  });
});
