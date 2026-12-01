import { ErrorHandler } from '@angular/core';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { Router, provideRouter } from '@angular/router';
import { PlaylistSummary } from '../api/types';
import { PlaylistPickerComponent } from './playlist-picker.component';
import { rememberPlaylist } from './playlist-search';

describe('PlaylistPickerComponent', () => {
  let fixture: ComponentFixture<PlaylistPickerComponent>;
  let http: HttpTestingController;

  let errors: unknown[];

  beforeEach(async () => {
    localStorage.clear();
    errors = [];
    TestBed.configureTestingModule({ providers: [{ provide: ErrorHandler, useValue: { handleError: (error: unknown) => errors.push(error) } }, provideRouter([{ path: 'set/:id', children: [] }]), provideHttpClient(), provideHttpClientTesting()] });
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

  const field = (): HTMLInputElement => (fixture.nativeElement as HTMLElement).querySelector<HTMLInputElement>('input[role=searchbox]')!;
  async function type(query: string): Promise<void> {
    field().value = query;
    field().dispatchEvent(new Event('input'));
    await fixture.whenStable();
  }
  const key = async (name: string): Promise<void> => {
    field().dispatchEvent(new KeyboardEvent('keydown', { key: name }));
    await fixture.whenStable();
  };
  const library: readonly PlaylistSummary[] = [
    { id: 'p-1', name: 'Afterglow favourites', trackCount: 4, editable: false },
    { id: 'p-2', name: 'Flowing 2023', trackCount: 1, editable: true },
    { id: 'p-3', name: 'Flowing 2026', trackCount: 0, editable: true },
    { id: 'p-4', name: 'Stilte 2026', trackCount: 9, editable: true },
  ];

  it('says it is loading until the playlists arrive', () => {
    expect(text()).toBe('Open a playlist | Loading your playlists…');
    http.expectOne('/api/playlists');
  });

  it('shows the first playlists with their track count and a hint to search when none was opened yet, marking the read-only ones', async () => {
    await answer(library.slice(0, 3));

    expect(items()).toEqual(['Afterglow favourites 4 tracks read-only', 'Flowing 2023 1 track', 'Flowing 2026 0 tracks']);
    expect(text()).toBe('Open a playlist | The first of your 3 playlists. Search to find the others.');
    const links = Array.from((fixture.nativeElement as HTMLElement).querySelectorAll('li a'), (a) => a.getAttribute('href'));
    expect(links).toEqual(['/set/p-1', '/set/p-2', '/set/p-3']);
  });

  it('shows only the first ten playlists without a query', async () => {
    await answer(Array.from({ length: 12 }, (_, i) => ({ id: `p-${i}`, name: `List ${i}`, trackCount: 1, editable: true })));

    expect(items()).toHaveLength(10);
  });

  it('labels the search field and focuses it', async () => {
    await answer(library);

    expect(document.activeElement).toBe(field());
    expect(field().getAttribute('aria-label')).toBe('Search playlists');
    expect(field().placeholder).toBe('Search playlists');
  });

  it('shows the recently opened playlists, most recent first, instead', async () => {
    rememberPlaylist('p-4');
    rememberPlaylist('gone');
    rememberPlaylist('p-2');
    await answer(library);

    expect(items()).toEqual(['Flowing 2023 1 track', 'Stilte 2026 9 tracks']);
    expect(text()).toBe('Open a playlist | Recently opened');
  });

  it('opening a playlist by its link remembers it', async () => {
    await answer(library);

    (fixture.nativeElement as HTMLElement).querySelectorAll('li a').item(2).dispatchEvent(new MouseEvent('click', { bubbles: true, button: 0 }));
    await fixture.whenStable();

    expect(JSON.parse(localStorage.getItem('flowkey.recent-playlists') ?? '[]')).toEqual(['p-3']);
  });

  it('filters while typing, ignoring case, on any part of the name', async () => {
    await answer(library);

    await type('  2026 ');
    expect(items()).toEqual(['Flowing 2026 0 tracks', 'Stilte 2026 9 tracks']);
    await type('GLOW');
    expect(items()).toEqual(['Afterglow favourites 4 tracks read-only']);
    expect(text()).toBe('Open a playlist');
  });

  it('treats a query of spaces as none', async () => {
    await answer(library);

    await type('   ');

    expect(items()).toHaveLength(4);
    expect(text()).toBe('Open a playlist | The first of your 4 playlists. Search to find the others.');
  });

  it('says when no playlist matches', async () => {
    await answer(library);

    await type('zzz');

    expect(items()).toEqual([]);
    expect(text()).toBe('Open a playlist | No playlists match “zzz”.');
  });

  it('Enter opens the first hit and remembers it', async () => {
    await answer(library);
    const navigate = vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);

    await type('flowing');
    await key('Enter');

    expect(navigate).toHaveBeenCalledExactlyOnceWith(['/set', 'p-2']);
    expect(JSON.parse(localStorage.getItem('flowkey.recent-playlists') ?? '[]')).toEqual(['p-2']);
  });

  it('Enter opens nothing without a query or without a hit', async () => {
    await answer(library);
    const navigate = vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);

    await key('Enter');
    await type('   ');
    await key('Enter');
    await type('zzz');
    await key('Enter');

    expect(navigate).not.toHaveBeenCalled();
    expect(localStorage.getItem('flowkey.recent-playlists')).toBeNull();
    expect(errors).toEqual([]);
  });

  it('Escape clears the query and brings the list back', async () => {
    await answer(library);
    await type('flowing');

    await key('Escape');

    expect(field().value).toBe('');
    expect(items()).toHaveLength(4);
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
