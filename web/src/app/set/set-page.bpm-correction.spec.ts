import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { SetPageComponent } from './set-page.component';
import { item, playlist, suggestion, suggestions } from './set.testing';

/** The BPM correction on the set page: the control on hover of a row, the marker of a corrected BPM, in every list. */
describe('SetPageComponent, BPM correction', () => {
  let fixture: ComponentFixture<SetPageComponent>;
  let http: HttpTestingController;

  const ochre = item(0, 'Ochre Morning', '4A', 91.88);
  const lantern = item(1, 'Lantern Steps', null, null);
  const copper = item(5, 'Copper Wire', '8A', 56.06);
  const doubledCopper = item(5, 'Copper Wire', '8A', 112.12, [], 2);

  beforeEach(async () => {
    TestBed.configureTestingModule({ providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting()] });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(SetPageComponent);
    fixture.componentRef.setInput('playlistId', 'p-1');
    await fixture.whenStable();
    http.expectOne('/api/labels').flush([]);
  });

  afterEach(() => {
    http.verify();
  });

  const root = (): HTMLElement => fixture.nativeElement as HTMLElement;
  const words = (element: Element | null | undefined): string => (element?.textContent ?? '').replace(/\s+/g, ' ').trim();
  const sourceRows = (): HTMLLIElement[] => Array.from(root().querySelectorAll<HTMLLIElement>('app-source-playlist li.item'));
  /** The correction buttons of a row (or any element), by their text. */
  const control = (row: Element | undefined): string[] => Array.from(row?.querySelectorAll('app-bpm-correction button') ?? [], words);
  const button = (row: Element | undefined, label: string): HTMLButtonElement | null =>
    row?.querySelector<HTMLButtonElement>(`app-bpm-correction button[aria-label="${label}"]`) ?? null;
  const marker = (row: Element | undefined): string | null => row?.querySelector('app-bpm .marker')?.getAttribute('aria-label') ?? null;

  async function settle(): Promise<void> {
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();
  }

  async function open(editable = true): Promise<void> {
    http.expectOne({ method: 'GET', url: '/api/playlists/p-1' }).flush(playlist([ochre, lantern, copper], editable));
    await settle();
  }

  async function selectCopper(): Promise<void> {
    sourceRows()[2]?.querySelector<HTMLButtonElement>('button.row')?.click();
    await fixture.whenStable();
    http
      .expectOne('/api/playlists/p-1/items/5/suggestions')
      .flush(suggestions([suggestion('Iron Lattice', '9A', 58.51, 2025), suggestion('Basalt Choir', '8A', 112.02, 2025, 2024, [], 0.5)]));
    await settle();
  }

  /** Answers the correction with 204 and checks what was sent. */
  async function corrected(recordingId: string, factor: number): Promise<void> {
    const sent = http.expectOne({ method: 'POST', url: '/api/commands/correct-bpm' });
    expect(sent.request.body).toEqual({ recordingId, factor });
    sent.flush(null, { status: 204, statusText: 'No Content' });
    await settle();
  }

  it('offers ×2 and ½ next to the BPM of every source row that has one, and nothing on a row without', async () => {
    await open();

    expect(sourceRows().map(control)).toEqual([['×2', '½'], [], ['×2', '½']]);
    expect(button(sourceRows()[0], 'Double the BPM of Ochre Morning')?.title).toBe('Double the BPM');
    expect(button(sourceRows()[0], 'Halve the BPM of Ochre Morning')?.title).toBe('Halve the BPM');
  });

  it('keeps the control out of sight until the row is hovered, so the list stays clean', async () => {
    await open();

    const hosts = Array.from(root().querySelectorAll('app-bpm-correction'));
    expect(hosts.length).toBeGreaterThan(0);
    expect(hosts.map((host) => getComputedStyle(host).visibility)).toEqual(hosts.map(() => 'hidden'));
  });

  it('offers the control in a read-only playlist too: a correction is hers, not the playlist’s', async () => {
    await open(false);

    expect(sourceRows().map(control)).toEqual([['×2', '½'], [], ['×2', '½']]);
  });

  it('doubles a BPM on a click: the row shows the corrected BPM with its marker and offers the way back', async () => {
    await open();
    expect(marker(sourceRows()[2])).toBeNull();

    button(sourceRows()[2], 'Double the BPM of Copper Wire')?.click();
    await corrected('rec-Copper Wire', 2);
    http.expectOne({ method: 'GET', url: '/api/playlists/p-1' }).flush(playlist([ochre, lantern, doubledCopper]));
    await settle();

    expect(words(sourceRows()[2]?.querySelector('.bpm'))).toBe('112');
    expect(marker(sourceRows()[2])).toBe('corrected ×2 from 56');
    expect(control(sourceRows()[2])).toEqual(['↺']);
    expect(button(sourceRows()[2], 'Back to the original BPM of Copper Wire, 56')?.title).toBe('Back to the original BPM (56)');
  });

  it('halves a BPM and takes a correction away again', async () => {
    http.expectOne({ method: 'GET', url: '/api/playlists/p-1' }).flush(playlist([ochre, lantern, doubledCopper]));
    await settle();

    button(sourceRows()[0], 'Halve the BPM of Ochre Morning')?.click();
    await corrected('rec-Ochre Morning', 0.5);
    http.expectOne('/api/playlists/p-1').flush(playlist([ochre, lantern, doubledCopper]));
    await settle();

    button(sourceRows()[2], 'Back to the original BPM of Copper Wire, 56')?.click();
    await corrected('rec-Copper Wire', 1);
    http.expectOne('/api/playlists/p-1').flush(playlist([ochre, lantern, copper]));
    await settle();

    expect(marker(sourceRows()[2])).toBeNull();
    expect(control(sourceRows()[2])).toEqual(['×2', '½']);
  });

  it('waits while a correction is on its way', async () => {
    await open();

    button(sourceRows()[2], 'Double the BPM of Copper Wire')?.click();
    await fixture.whenStable();

    expect(button(sourceRows()[0], 'Double the BPM of Ochre Morning')?.disabled).toBe(true);
    await corrected('rec-Copper Wire', 2);
    http.expectOne('/api/playlists/p-1').flush(playlist([ochre, lantern, doubledCopper]));
    await settle();
    expect(button(sourceRows()[0], 'Double the BPM of Ochre Morning')?.disabled).toBe(false);
  });

  it('says so with the request id when the correction fails', async () => {
    await open();

    button(sourceRows()[2], 'Double the BPM of Copper Wire')?.click();
    await fixture.whenStable();
    http.expectOne('/api/commands/correct-bpm').flush({ error: 'internal_error', requestId: 'req-7' }, { status: 500, statusText: 'Server Error' });
    await settle();

    expect(words(root().querySelector('.correction[role=alert]'))).toBe('Could not correct the BPM. Request id: req-7');
    expect(marker(sourceRows()[2])).toBeNull();
  });

  it('marks a corrected BPM among the suggestions and offers the control there, and the matches follow a correction', async () => {
    await open();
    await selectCopper();
    const matches = (): HTMLTableRowElement[] => Array.from(root().querySelectorAll<HTMLTableRowElement>('app-suggestions tbody tr'));

    expect(matches().map(marker)).toEqual([null, 'corrected ½ from 224']);
    expect(matches().map(control)).toEqual([['×2', '½'], ['↺']]);
    expect(Array.from(root().querySelectorAll('app-suggestions th'), words)).toEqual(['Play', 'Track', 'Key', 'BPM', 'Correct the BPM', 'Found', 'Released']);

    button(matches()[0], 'Double the BPM of Iron Lattice')?.click();
    await corrected('rec-Iron Lattice', 2);
    http.expectOne('/api/playlists/p-1').flush(playlist([ochre, lantern, copper]));
    http
      .expectOne('/api/playlists/p-1/items/5/suggestions')
      .flush(suggestions([suggestion('Iron Lattice', '9A', 117.02, 2025, 2024, [], 2)]));
    await settle();

    expect(matches().map(marker)).toEqual(['corrected ×2 from 59']);
  });

  it('marks the corrected BPM of the selected track in its card', async () => {
    http.expectOne({ method: 'GET', url: '/api/playlists/p-1' }).flush(playlist([ochre, lantern, doubledCopper]));
    await settle();
    await selectCopper();

    expect(marker(root().querySelector('app-selected-track') ?? undefined)).toBe('corrected ×2 from 56');
    expect(root().querySelector('app-selected-track app-bpm-correction')).toBeNull();
  });

  it('offers the control in an opened playlist of mode Playlists, and reads it again after a correction', async () => {
    await open();
    await selectCopper();
    Array.from(root().querySelectorAll<HTMLButtonElement>('nav.modes button')).find((tab) => words(tab) === 'Playlists')?.click();
    await fixture.whenStable();
    http.expectOne('/api/playlists/p-1/items/5/playlists').flush([{ id: 'p-3', name: 'Flowing 2026', position: 0, trackCount: 2 }]);
    await settle();
    root().querySelector<HTMLButtonElement>('app-playlists-mode .plrow')?.click();
    await fixture.whenStable();
    http.expectOne('/api/playlists/p-3').flush({ ...playlist([item(0, 'Copper Wire', '8A', 56.06), item(1, 'Tide Pool', '8A', 57)]), id: 'p-3' });
    await settle();
    const rows = (): HTMLTableRowElement[] => Array.from(root().querySelectorAll<HTMLTableRowElement>('app-playlists-mode tbody tr'));

    expect(rows().map(control)).toEqual([['×2', '½'], ['×2', '½']]);
    expect(Array.from(root().querySelectorAll('app-playlists-mode th'), words)).toEqual(['Play', '#', 'Track', 'Key', 'BPM', 'Correct the BPM', 'Found', 'Labels']);

    button(rows()[1], 'Double the BPM of Tide Pool')?.click();
    await corrected('rec-Tide Pool', 2);
    http.expectOne('/api/playlists/p-1').flush(playlist([ochre, lantern, copper]));
    http.expectOne('/api/playlists/p-3').flush({ ...playlist([item(0, 'Copper Wire', '8A', 56.06), item(1, 'Tide Pool', '8A', 114, [], 2)]), id: 'p-3' });
    await settle();

    expect(rows().map(marker)).toEqual([null, 'corrected ×2 from 57']);
  });
});
