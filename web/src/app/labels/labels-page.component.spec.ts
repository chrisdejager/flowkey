import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { Label, PlaylistSummary } from '../api/types';
import { LabelsPageComponent } from './labels-page.component';

const flowing: Label = { id: 'l-1', name: 'Flowing', playlists: [{ id: 'p-1', name: 'Flowing 2025' }] };
const lyrisch: Label = { id: 'l-2', name: 'Lyrisch', playlists: [] };
const playlists: readonly PlaylistSummary[] = [
  { id: 'p-1', name: 'Flowing 2025', trackCount: 12, editable: true },
  { id: 'p-2', name: 'Flowing 2026', trackCount: 4, editable: true },
];
const noContent = { status: 204, statusText: 'No Content' };

describe('LabelsPageComponent', () => {
  let fixture: ComponentFixture<LabelsPageComponent>;
  let http: HttpTestingController;

  beforeEach(async () => {
    TestBed.configureTestingModule({ providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting()] });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(LabelsPageComponent);
    await fixture.whenStable();
  });

  afterEach(() => {
    http.verify();
  });

  const root = (): HTMLElement => fixture.nativeElement as HTMLElement;
  /** The words she reads in an element, one space between the texts of its parts. */
  const words = (element: Element | null | undefined): string => {
    if (!element) {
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
  const rows = (): string[] => Array.from(root().querySelectorAll('ul.labels > li'), words);
  const search = (row: number): HTMLInputElement =>
    root().querySelectorAll<HTMLElement>('ul.labels > li').item(row).querySelector<HTMLInputElement>('input[role=searchbox]')!;
  /** Types into a label's search field; the server answers with her playlists whose name holds the query. */
  const type = async (row: number, query: string): Promise<void> => {
    const field = search(row);
    field.value = query;
    field.dispatchEvent(new Event('input'));
    await fixture.whenStable();
    answerSearches();
    await settle();
  };
  function answerSearches(): void {
    for (const request of http.match((candidate) => candidate.url === '/api/playlists')) {
      const q = (request.request.params.get('q') ?? '').toLowerCase();
      const hits = playlists.filter((playlist) => playlist.name.toLowerCase().includes(q));
      request.flush({ items: hits, total: hits.length });
    }
  }
  const hitRows = (row: number): string[] =>
    Array.from(root().querySelectorAll('ul.labels > li').item(row).querySelectorAll('app-link-playlists .hits li'), words);
  const checkboxes = (row: number): HTMLInputElement[] =>
    Array.from(root().querySelectorAll('ul.labels > li').item(row).querySelectorAll<HTMLInputElement>('input[type=checkbox]'));
  const buttonNamed = (row: number, name: RegExp): HTMLButtonElement =>
    Array.from(root().querySelectorAll('ul.labels > li').item(row).querySelectorAll<HTMLButtonElement>('app-link-playlists button')).find((b) => name.test(words(b)))!;
  const unlinkButtons = (): HTMLButtonElement[] => Array.from(root().querySelectorAll<HTMLButtonElement>('.linked button'));
  const input = (): HTMLInputElement => root().querySelector<HTMLInputElement>('form input')!;
  const create = (): HTMLButtonElement => root().querySelector<HTMLButtonElement>('form button')!;

  async function settle(): Promise<void> {
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();
  }

  async function open(labels: readonly Label[] = [flowing, lyrisch]): Promise<void> {
    http.expectOne({ method: 'GET', url: '/api/labels' }).flush(labels);
    await settle();
  }

  async function reload(labels: readonly Label[]): Promise<void> {
    await settle();
    http.expectOne({ method: 'GET', url: '/api/labels' }).flush(labels);
    await settle();
  }

  it('says it is loading until the labels arrive', () => {
    expect(text('p')).toBe('Loading your labels…');
    http.expectOne('/api/labels');
  });

  it('lists the labels in the order of the API with their playlists, and offers the playlists that are not linked yet', async () => {
    await open();

    expect(text('h1')).toBe('Labels');
    expect(text('nav a')).toBe('All playlists');
    expect(Array.from(root().querySelectorAll('.labels .chip'), (chip) => chip.className)).toEqual(['chip name chip-0', 'chip name chip-1']);
    expect(rows()).toEqual(['Flowing Flowing 2025 ×', 'Lyrisch No playlists linked yet.']);
    expect(unlinkButtons().map((b) => b.getAttribute('aria-label'))).toEqual(['Unlink Flowing 2025 from Flowing']);
  });

  it('opened from a set screen, offers only Back to that playlist', async () => {
    fixture.componentRef.setInput('from', 'p 9');
    await open();

    const links = Array.from(root().querySelectorAll<HTMLAnchorElement>('nav a'));
    expect(links.map(words)).toEqual(['Back']);
    expect(links[0]?.getAttribute('href')).toBe('/set/p%209');
  });

  it('opened from elsewhere, offers only All playlists', async () => {
    fixture.componentRef.setInput('from', '');
    await open();

    expect(Array.from(root().querySelectorAll('nav a'), words)).toEqual(['All playlists']);
  });

  it('shows no playlists to link until she searches', async () => {
    await open();

    expect(search(1).getAttribute('aria-label')).toBe('Search playlists to link to Lyrisch');
    expect(hitRows(1)).toEqual([]);
    http.expectNone((request) => request.url === '/api/playlists');
  });

  it('searching shows the hits, the linked ones as linked and not selectable, and says when nothing matches', async () => {
    await open();

    await type(0, 'FLOWING');
    expect(hitRows(0)).toEqual(['Flowing 2025 linked', 'Flowing 2026 4 tracks']);
    expect(checkboxes(0).map((box) => [box.checked, box.disabled])).toEqual([[true, true], [false, false]]);

    await type(0, ' zzz ');
    expect(text('ul.labels > li app-link-playlists p')).toBe('No playlists match “zzz”.');

    await type(0, '  ');
    expect(hitRows(0)).toEqual([]);
    expect(text('ul.labels > li app-link-playlists p')).toBe('');
  });

  it('does not take the focus, a box can be unchecked again, Deselect all touches the hits only', async () => {
    await open();
    expect(root().contains(document.activeElement)).toBe(false);

    await type(0, 'flowing');
    buttonNamed(0, /Select all/).click();
    await fixture.whenStable();
    expect(checkboxes(0).map((box) => box.checked)).toEqual([true, true]);
    expect(words(buttonNamed(0, /^Link/))).toBe('Link 1 playlist');

    checkboxes(0)[1]?.click();
    await fixture.whenStable();
    expect(words(buttonNamed(0, /^Link/))).toBe('Link 0 playlists');
    checkboxes(0)[1]?.click();
    await type(0, '2025');
    buttonNamed(0, /Deselect all/).click();
    await type(0, 'flowing');

    expect(words(buttonNamed(0, /^Link/))).toBe('Link 1 playlist');
    expect(checkboxes(0).map((box) => box.checked)).toEqual([true, true]);
  });

  it('keeps the picks of an earlier query as chips she can remove, and links exactly those', async () => {
    await open([lyrisch]);
    const chips = (): string[] => Array.from(root().querySelectorAll('app-link-playlists .picks li'), words);

    await type(0, 'flowing 2026');
    checkboxes(0)[0]?.click();
    await type(0, 'flowing 2025');
    checkboxes(0)[0]?.click();
    await type(0, 'zzz');

    expect(chips()).toEqual(['Flowing 2026 ×', 'Flowing 2025 ×']);
    expect(text('.chosen')).toContain('2 chosen');
    root().querySelector<HTMLButtonElement>('button[aria-label="Remove Flowing 2025"]')?.click();
    await fixture.whenStable();
    expect(chips()).toEqual(['Flowing 2026 ×']);
    await type(0, 'flowing');
    expect(buttonNamed(0, /^Link/).textContent.trim()).toBe('Link 1 playlist');
    buttonNamed(0, /^Link/).click();
    await fixture.whenStable();
    expect(http.expectOne({ method: 'POST', url: '/api/commands/link-label-playlist' }).request.body).toEqual({ labelId: 'l-2', playlistId: 'p-2' });
  });

  it('the bulk buttons and the checkboxes wait while a command is on its way', async () => {
    await open([lyrisch]);
    await type(0, 'flowing');
    checkboxes(0)[0]?.click();
    await fixture.whenStable();
    buttonNamed(0, /^Link/).click();
    await fixture.whenStable();

    expect(buttonNamed(0, /Select all/).disabled).toBe(true);
    expect(buttonNamed(0, /Deselect all/).disabled).toBe(true);
    expect(checkboxes(0).every((box) => box.disabled)).toBe(true);
    http.expectOne('/api/commands/link-label-playlist').flush(null, noContent);
    await reload([flowing, lyrisch]);
  });

  it('the linked marker is part of the label of its checkbox', async () => {
    await open();
    await type(0, 'flowing 2025');

    expect(words(checkboxes(0)[0]?.closest('label'))).toBe('Flowing 2025 linked');
  });

  it('Select all and Deselect all work over the current hits, and one button links the chosen ones', async () => {
    await open([lyrisch]);
    await type(0, 'flowing');

    expect(buttonNamed(0, /^Link/).disabled).toBe(true);
    buttonNamed(0, /Select all/).click();
    await fixture.whenStable();
    expect(checkboxes(0).map((box) => box.checked)).toEqual([true, true]);
    expect(words(buttonNamed(0, /^Link/))).toBe('Link 2 playlists');

    buttonNamed(0, /Deselect all/).click();
    await fixture.whenStable();
    expect(words(buttonNamed(0, /^Link/))).toBe('Link 0 playlists');

    checkboxes(0)[1]?.click();
    await fixture.whenStable();
    expect(words(buttonNamed(0, /^Link/))).toBe('Link 1 playlist');
    checkboxes(0)[0]?.click();
    await fixture.whenStable();

    buttonNamed(0, /^Link 2/).click();
    await fixture.whenStable();
    const first = http.expectOne({ method: 'POST', url: '/api/commands/link-label-playlist' });
    expect(first.request.body).toEqual({ labelId: 'l-2', playlistId: 'p-2' });
    expect(buttonNamed(0, /^Link/).disabled).toBe(true);
    first.flush(null, noContent);
    await settle();
    const second = http.expectOne({ method: 'POST', url: '/api/commands/link-label-playlist' });
    expect(second.request.body).toEqual({ labelId: 'l-2', playlistId: 'p-1' });
    second.flush(null, noContent);
    await reload([flowing, { ...lyrisch, playlists: playlists.map(({ id, name }) => ({ id, name })) }]);

    expect(hitRows(1)).toEqual(['Flowing 2025 linked', 'Flowing 2026 linked']);
    expect(words(buttonNamed(1, /^Link/))).toBe('Link 0 playlists');
  });

  it('shows the first 20 hits, More the next, and Select all takes the hits shown', async () => {
    await open([lyrisch]);
    const many = Array.from({ length: 21 }, (_, i) => ({ id: `s-${i + 1}`, name: `Set ${i + 1}`, trackCount: 1, editable: true }));
    const field = search(0);
    field.value = 'set';
    field.dispatchEvent(new Event('input'));
    await fixture.whenStable();
    http.expectOne('/api/playlists?q=set&offset=0&limit=20').flush({ items: many.slice(0, 20), total: 21 });
    await settle();
    expect(hitRows(0)).toHaveLength(20);

    buttonNamed(0, /^More$/).click();
    await fixture.whenStable();
    expect(buttonNamed(0, /^More$/).disabled).toBe(true);
    http.expectOne('/api/playlists?q=set&offset=20&limit=20').flush({ items: many.slice(20), total: 21 });
    await settle();
    expect(hitRows(0)).toHaveLength(21);
    expect(buttonNamed(0, /^More$/)).toBeUndefined();

    buttonNamed(0, /Select all/).click();
    await fixture.whenStable();
    expect(words(buttonNamed(0, /^Link/))).toBe('Link 21 playlists');
  });

  it('shows a failed search with its request id', async () => {
    await open([lyrisch]);
    const field = search(0);
    field.value = 'set';
    field.dispatchEvent(new Event('input'));
    await fixture.whenStable();
    http.expectOne('/api/playlists?q=set&offset=0&limit=20').flush({ error: 'boom', requestId: 'r-4' }, { status: 500, statusText: 'Server Error' });
    await settle();

    expect(text('app-link-playlists [role=alert]')).toBe('Could not search your playlists. Request id: r-4');
    expect(hitRows(0)).toEqual([]);
  });

  it('says there are no labels yet', async () => {
    await open([]);

    expect(rows()).toEqual(['No labels yet. Create the first one below.']);
  });

  it('shows the request id when the labels cannot be loaded', async () => {
    http.expectOne('/api/labels').flush({ error: 'x', requestId: 'r-1' }, { status: 500, statusText: 'Error' });
    await settle();

    expect(text('[role=alert]')).toBe('Could not load your labels. Request id: r-1');
  });

  it('says only that it could not load when there is no request id', async () => {
    http.expectOne('/api/labels').flush(null, { status: 502, statusText: 'Bad Gateway' });
    await settle();

    expect(text('[role=alert]')).toBe('Could not load your labels.');
  });

  it('creating a label posts the typed name, shows it, and empties the field', async () => {
    await open([flowing]);
    input().value = 'Lyrisch';

    const submit = new Event('submit', { cancelable: true });
    root().querySelector('form')?.dispatchEvent(submit);
    expect(submit.defaultPrevented).toBe(true);
    await fixture.whenStable();
    const post = http.expectOne({ method: 'POST', url: '/api/commands/create-label' });
    expect(post.request.body).toMatchObject({ name: 'Lyrisch' });
    expect(create().disabled).toBe(true);
    expect(input().disabled).toBe(true);
    post.flush(null, noContent);
    await reload([flowing, lyrisch]);

    expect(rows().map((row) => row.split(' ')[0])).toEqual(['Flowing', 'Lyrisch']);
    expect(input().value).toBe('');
    expect(create().disabled).toBe(false);
  });

  it('a taken name shows the message and keeps what she typed', async () => {
    await open([flowing]);
    input().value = 'flowing';

    create().click();
    await fixture.whenStable();
    http.expectOne('/api/commands/create-label').flush({ error: 'label_name_taken', requestId: 'r-2' }, { status: 409, statusText: 'Conflict' });
    await settle();

    expect(text('[role=alert]')).toBe('You already have a label "flowing". Request id: r-2');
    expect(input().value).toBe('flowing');
  });

  it('an invalid name and another failure show their messages', async () => {
    await open([flowing]);
    input().value = 'x';
    create().click();
    await fixture.whenStable();
    http.expectOne('/api/commands/create-label').flush({ error: 'invalid_label_name', requestId: 'r-3' }, { status: 400, statusText: 'Bad Request' });
    await settle();
    expect(text('[role=alert]')).toBe('A label name has 1 to 40 characters. Request id: r-3');

    create().click();
    await fixture.whenStable();
    http.expectOne('/api/commands/create-label').flush(null, { status: 502, statusText: 'Bad Gateway' });
    await settle();
    expect(text('[role=alert]')).toBe('Could not change the labels.');
  });

  it('an empty name sends nothing', async () => {
    await open([flowing]);

    create().click();
    await settle();

    http.expectNone('/api/commands/create-label');
  });

  it('the cross unlinks the playlist', async () => {
    await open();

    unlinkButtons()[0]?.click();
    await fixture.whenStable();
    const post = http.expectOne({ method: 'POST', url: '/api/commands/unlink-label-playlist' });
    expect(post.request.body).toEqual({ labelId: 'l-1', playlistId: 'p-1' });
    expect(unlinkButtons()[0]?.disabled).toBe(true);
    post.flush(null, noContent);
    await reload([{ ...flowing, playlists: [] }, lyrisch]);

    expect(rows()[0]).toBe('Flowing No playlists linked yet.');
  });
});
