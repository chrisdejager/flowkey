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
  const select = (row: number): HTMLSelectElement | null => root().querySelectorAll<HTMLSelectElement>('ul.labels > li').item(row).querySelector('select');
  const unlinkButtons = (): HTMLButtonElement[] => Array.from(root().querySelectorAll<HTMLButtonElement>('.linked button'));
  const input = (): HTMLInputElement => root().querySelector<HTMLInputElement>('input')!;
  const create = (): HTMLButtonElement => root().querySelector<HTMLButtonElement>('form button')!;

  async function settle(): Promise<void> {
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();
  }

  async function open(labels: readonly Label[] = [flowing, lyrisch]): Promise<void> {
    http.expectOne({ method: 'GET', url: '/api/labels' }).flush(labels);
    http.expectOne({ method: 'GET', url: '/api/playlists' }).flush(playlists);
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
    http.expectOne('/api/playlists');
  });

  it('lists the labels in the order of the API with their playlists, and offers the playlists that are not linked yet', async () => {
    await open();

    expect(text('h1')).toBe('Labels');
    expect(text('nav a')).toBe('All playlists');
    expect(Array.from(root().querySelectorAll('.labels .chip'), (chip) => chip.className)).toEqual(['chip name chip-0', 'chip name chip-1']);
    expect(rows()).toEqual(['Flowing Flowing 2025 × Link a playlist… Flowing 2026', 'Lyrisch No playlists linked yet. Link a playlist… Flowing 2025 Flowing 2026']);
    expect(unlinkButtons().map((b) => b.getAttribute('aria-label'))).toEqual(['Unlink Flowing 2025 from Flowing']);
  });

  it('offers no link choice when every playlist is linked', async () => {
    await open([{ ...flowing, playlists: playlists.map(({ id, name }) => ({ id, name })) }]);

    expect(select(0)).toBeNull();
  });

  it('says there are no labels yet', async () => {
    await open([]);

    expect(rows()).toEqual(['No labels yet. Create the first one below.']);
  });

  it('shows the request id when the labels cannot be loaded', async () => {
    http.expectOne('/api/labels').flush({ error: 'x', requestId: 'r-1' }, { status: 500, statusText: 'Error' });
    http.expectOne('/api/playlists').flush(playlists);
    await settle();

    expect(text('[role=alert]')).toBe('Could not load your labels. Request id: r-1');
  });

  it('says only that it could not load when there is no request id', async () => {
    http.expectOne('/api/labels').flush(null, { status: 502, statusText: 'Bad Gateway' });
    http.expectOne('/api/playlists').flush(playlists);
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

  it('choosing a playlist links it and shows it among the linked ones', async () => {
    await open();
    const choice = select(0)!;

    choice.value = 'p-2';
    choice.dispatchEvent(new Event('change'));
    await fixture.whenStable();
    const post = http.expectOne({ method: 'POST', url: '/api/commands/link-label-playlist' });
    expect(post.request.body).toEqual({ labelId: 'l-1', playlistId: 'p-2' });
    expect(select(0)?.disabled).toBe(true);
    post.flush(null, noContent);
    await reload([{ ...flowing, playlists: [...flowing.playlists, { id: 'p-2', name: 'Flowing 2026' }] }, lyrisch]);

    expect(rows()[0]).toBe('Flowing Flowing 2025 × Flowing 2026 ×');
    expect(select(0)).toBeNull();
  });

  it('choosing the prompt links nothing', async () => {
    await open();

    (select(0)!).dispatchEvent(new Event('change'));
    await settle();

    http.expectNone('/api/commands/link-label-playlist');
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

    expect(rows()[0]).toBe('Flowing No playlists linked yet. Link a playlist… Flowing 2025 Flowing 2026');
  });
});
