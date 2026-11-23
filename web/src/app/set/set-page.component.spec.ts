import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { Suggestions } from '../api/types';
import { SetPageComponent } from './set-page.component';
import { item, playlist, suggestion, suggestions } from './set.testing';

describe('SetPageComponent', () => {
  let fixture: ComponentFixture<SetPageComponent>;
  let http: HttpTestingController;

  beforeEach(async () => {
    TestBed.configureTestingModule({ providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting()] });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(SetPageComponent);
    fixture.componentRef.setInput('playlistId', 'p-1');
    await fixture.whenStable();
  });

  afterEach(() => {
    http.verify();
  });

  const root = (): HTMLElement => fixture.nativeElement as HTMLElement;
  /** The words she reads in an element, one space between the texts of its parts. */
  const words = (element: Element | null): string => {
    if (element === null) {
      return '';
    }
    const walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT);
    const parts: string[] = [];
    for (let node = walker.nextNode(); node !== null; node = walker.nextNode()) {
      parts.push(node.textContent ?? '');
    }
    return parts.join(' ').replace(/\s+/g, ' ').trim();
  };
  const text = (selector: string): string => words(root().querySelector(selector));
  const all = (selector: string): string[] => Array.from(root().querySelectorAll(selector), words);
  const rows = (): HTMLButtonElement[] => Array.from(root().querySelectorAll<HTMLButtonElement>('app-source-playlist button'));

  async function settle(): Promise<void> {
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();
  }

  async function open(editable = true): Promise<void> {
    http
      .expectOne({ method: 'GET', url: '/api/playlists/p-1' })
      .flush(playlist([item(0, 'Ochre Morning', '4A', 91.88), item(1, 'Lantern Steps', null, null), item(5, 'Copper Wire', '8A', 112.11)], editable));
    await settle();
  }

  async function select(row: number, answer: Suggestions): Promise<void> {
    rows()[row]?.click();
    await fixture.whenStable();
    http.expectOne(`/api/playlists/p-1/items/${answer === noKey ? 1 : 5}/suggestions`).flush(answer);
    await settle();
  }

  const noKey: Suggestions = { reason: 'no_key_or_bpm', keys: [], bpm: null, suggestions: [] };

  it('says it is opening until the playlist arrives', () => {
    expect(text('p')).toBe('Opening the playlist…');
    http.expectOne('/api/playlists/p-1');
  });

  it('shows the source playlist with number, title, artists, key and BPM, and a hint to select a track', async () => {
    await open();

    expect(text('h1')).toBe('Perjantaitanssit 21.11.2026');
    expect(text('app-source-playlist h2')).toBe('Source playlist 3 tracks');
    expect(rows().map(words)).toEqual([
      '1 Ochre Morning Nordvik Collective 4A 92',
      '2 Lantern Steps Nordvik Collective – –',
      '6 Copper Wire Nordvik Collective 8A 112',
    ]);
    expect(text('app-selected-track')).toBe('Select a track in the source playlist to see its matches.');
    expect(text('app-suggestions')).toBe('');
    expect(text('nav a')).toBe('All playlists');
  });

  it('marks a read-only playlist', async () => {
    await open(false);

    expect(text('h1')).toBe('Perjantaitanssit 21.11.2026 read-only');
  });

  it('selecting a track shows its card and its suggestions in the order of the API', async () => {
    await open();

    rows()[2]?.click();
    await fixture.whenStable();
    expect(rows()[2]?.getAttribute('aria-pressed')).toBe('true');
    expect(rows()[0]?.getAttribute('aria-pressed')).toBe('false');
    expect(rows()[2]?.classList.contains('selected')).toBe(true);
    expect(text('app-selected-track')).toBe('Selected · #6 Copper Wire Nordvik Collective Key 8A BPM 112');
    expect(text('app-suggestions')).toBe('Loading the suggestions…');
    http.expectOne('/api/playlists/p-1/items/5/suggestions').flush(suggestions([
      suggestion('Iron Lattice', '9A', 117.02, 2025, 2026),
      suggestion('Tremor Garden', '8B', 106.11, 2025, null),
      suggestion('Moss & Ember', '8A', 112.02, null, 2017),
    ]));
    await settle();

    expect(text('app-suggestions .summary')).toBe('Key 8A · 7A · 9A · 8B — BPM 102–122 — 3 matches');
    expect(all('app-suggestions th')).toEqual(['Track', 'Key', 'BPM', 'Found', 'Released']);
    expect(all('app-suggestions tbody tr')).toEqual([
      'Iron Lattice Mika Holm, Lune 9A +1 117 +5 2025 2026',
      'Tremor Garden Mika Holm, Lune 8B A↔B 106 −6 2025 –',
      'Moss & Ember Mika Holm, Lune 8A = 112 ±0 – 2017',
    ]);
  });

  it('counts one match as a match', async () => {
    await open();
    await select(2, suggestions([suggestion('Iron Lattice', '9A', 117.02, 2025)]));

    expect(text('app-suggestions .summary')).toBe('Key 8A · 7A · 9A · 8B — BPM 102–122 — 1 match');
  });

  it('shows no table when nothing matches', async () => {
    await open();
    await select(2, suggestions([]));

    expect(text('app-suggestions .summary')).toBe('Key 8A · 7A · 9A · 8B — BPM 102–122 — 0 matches');
    expect(root().querySelector('app-suggestions table')).toBeNull();
  });

  it('says why a track without key or BPM gets no suggestions', async () => {
    await open();
    await select(1, noKey);

    expect(text('app-selected-track')).toBe('Selected · #2 Lantern Steps Nordvik Collective Key – BPM –');
    expect(text('app-suggestions')).toBe('No key or BPM known for this track, so no suggestions.');
  });

  it('shows the request id when the suggestions fail', async () => {
    await open();
    rows()[2]?.click();
    await fixture.whenStable();
    http.expectOne('/api/playlists/p-1/items/5/suggestions').flush({ error: 'internal_error', requestId: 'r-9' }, { status: 500, statusText: 'Error' });
    await settle();

    expect(text('app-suggestions [role=alert]')).toBe('Could not load the suggestions. Request id: r-9');
  });

  it('says only that the suggestions failed when there is no request id', async () => {
    await open();
    rows()[2]?.click();
    await fixture.whenStable();
    http.expectOne('/api/playlists/p-1/items/5/suggestions').flush(null, { status: 502, statusText: 'Bad Gateway' });
    await settle();

    expect(text('app-suggestions [role=alert]')).toBe('Could not load the suggestions.');
  });

  it('shows the request id when the playlist cannot be opened', async () => {
    http.expectOne('/api/playlists/p-1').flush({ error: 'unknown_playlist', requestId: 'r-8' }, { status: 404, statusText: 'Not Found' });
    await settle();

    expect(text('[role=alert]')).toBe('Could not open this playlist. Request id: r-8');
    expect(rows()).toEqual([]);
  });

  it('says only that it could not open when there is no request id', async () => {
    http.expectOne('/api/playlists/p-1').flush(null, { status: 502, statusText: 'Bad Gateway' });
    await settle();

    expect(text('[role=alert]')).toBe('Could not open this playlist.');
  });
});
