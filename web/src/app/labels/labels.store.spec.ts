import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { Label, PlaylistSummary } from '../api/types';
import { LabelsStore } from './labels.store';

const flowing: Label = { id: 'l-1', name: 'Flowing', playlists: [{ id: 'p-1', name: 'Flowing 2025' }] };
const playlists: readonly PlaylistSummary[] = [
  { id: 'p-1', name: 'Flowing 2025', trackCount: 12, editable: true },
  { id: 'p-2', name: 'Flowing 2026', trackCount: 4, editable: true },
];
const noContent = { status: 204, statusText: 'No Content' };

describe('LabelsStore', () => {
  let store: LabelsStore;
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [LabelsStore, provideHttpClient(), provideHttpClientTesting()] });
    store = TestBed.inject(LabelsStore);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => {
    http.verify();
  });

  async function settled(): Promise<void> {
    await new Promise((resolve) => setTimeout(resolve));
  }

  async function loaded(labels: readonly Label[] = [flowing]): Promise<void> {
    const loading = store.load();
    http.expectOne({ method: 'GET', url: '/api/labels' }).flush(labels);
    http.expectOne({ method: 'GET', url: '/api/playlists' }).flush(playlists);
    await loading;
  }

  /** Answers the reload of the labels after a command. */
  async function reloaded(labels: readonly Label[]): Promise<void> {
    await settled();
    http.expectOne({ method: 'GET', url: '/api/labels' }).flush(labels);
    await settled();
  }

  it('loads her labels and playlists', async () => {
    expect(store.labels()).toBeNull();
    expect(store.playlists()).toEqual([]);

    await loaded();

    expect(store.labels()).toEqual([flowing]);
    expect(store.playlists()).toEqual(playlists);
    expect(store.failure()).toBeNull();
  });

  it('keeps the request id of a failed load', async () => {
    const loading = store.load();
    http.expectOne('/api/labels').flush({ error: 'x', requestId: 'r-1' }, { status: 500, statusText: 'Error' });
    http.expectOne('/api/playlists').flush(playlists);
    await loading;

    expect(store.failure()).toEqual({ requestId: 'r-1' });
    expect(store.labels()).toBeNull();
  });

  it('create posts a client-made id and the name, then shows the labels again', async () => {
    await loaded([]);

    const creating = store.create('  Flowing ');
    expect(store.busy()).toBe(true);
    const post = http.expectOne({ method: 'POST', url: '/api/commands/create-label' });
    expect(post.request.body).toEqual({ labelId: expect.stringMatching(/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[0-9a-f]{4}-[0-9a-f]{12}$/) as string, name: 'Flowing' });
    post.flush(null, noContent);
    await reloaded([flowing]);

    expect(await creating).toBe(true);
    expect(store.labels()).toEqual([flowing]);
    expect(store.busy()).toBe(false);
    expect(store.error()).toBeNull();
  });

  it('create sends nothing for an empty name', async () => {
    expect(await store.create('   ')).toBe(false);

    http.expectNone('/api/commands/create-label');
    expect(store.busy()).toBe(false);
  });

  it('a retry after a failed create sends the same id, a new name or a new label a new one', async () => {
    await loaded([]);
    const ids: string[] = [];
    async function attempt(name: string, answer: 'fail' | 'ok'): Promise<void> {
      const creating = store.create(name);
      const post = http.expectOne('/api/commands/create-label');
      ids.push((post.request.body as { labelId: string }).labelId);
      if (answer === 'fail') {
        post.flush(null, { status: 502, statusText: 'Bad Gateway' });
      } else {
        post.flush(null, noContent);
        await reloaded([]);
      }
      await creating;
    }

    await attempt('Flowing', 'fail');
    expect(store.error()).toEqual({ code: null, requestId: null, name: 'Flowing' });
    await attempt('Flowing', 'ok');
    await attempt('Flowing', 'ok');
    await attempt('Lyrisch', 'fail');
    await attempt('Staccato', 'ok');

    expect(ids[1]).toBe(ids[0]);
    expect(ids[2]).not.toBe(ids[1]);
    expect(new Set(ids).size).toBe(4);
  });

  it('a taken name shows its code and request id, and changes nothing', async () => {
    await loaded();

    const creating = store.create('flowing');
    http.expectOne('/api/commands/create-label').flush({ error: 'label_name_taken', requestId: 'r-2' }, { status: 409, statusText: 'Conflict' });
    expect(await creating).toBe(false);

    expect(store.error()).toEqual({ code: 'label_name_taken', requestId: 'r-2', name: 'flowing' });
    expect(store.busy()).toBe(false);
    expect(store.labels()).toEqual([flowing]);
  });

  it('link posts the label and the playlist and shows the labels again', async () => {
    await loaded();

    const linking = store.link('l-1', 'p-2');
    const post = http.expectOne({ method: 'POST', url: '/api/commands/link-label-playlist' });
    expect(post.request.body).toEqual({ labelId: 'l-1', playlistId: 'p-2' });
    post.flush(null, noContent);
    const both = { ...flowing, playlists: [...flowing.playlists, { id: 'p-2', name: 'Flowing 2026' }] };
    await reloaded([both]);

    expect(await linking).toBe(true);
    expect(store.labels()).toEqual([both]);
  });

  it('linkMany links the playlists one after the other and shows the labels again once', async () => {
    await loaded();

    const linking = store.linkMany('l-1', ['p-2', 'p-3']);
    const first = http.expectOne({ method: 'POST', url: '/api/commands/link-label-playlist' });
    expect(first.request.body).toEqual({ labelId: 'l-1', playlistId: 'p-2' });
    first.flush(null, { status: 204, statusText: 'No Content' });
    await settled();
    const second = http.expectOne({ method: 'POST', url: '/api/commands/link-label-playlist' });
    expect(second.request.body).toEqual({ labelId: 'l-1', playlistId: 'p-3' });
    second.flush(null, { status: 204, statusText: 'No Content' });
    await settled();
    const linked = { ...flowing, playlists: [...flowing.playlists, { id: 'p-2', name: 'Flowing 2026' }, { id: 'p-3', name: 'Flowing 2027' }] };
    http.expectOne({ method: 'GET', url: '/api/labels' }).flush([linked]);

    expect(await linking).toBe(true);
    expect(store.labels()).toEqual([linked]);
  });

  it('linkMany that fails halfway shows the error and the labels as they are now', async () => {
    await loaded();

    const linking = store.linkMany('l-1', ['p-2', 'p-3']);
    http.expectOne('/api/commands/link-label-playlist').flush(null, { status: 204, statusText: 'No Content' });
    await settled();
    http.expectOne('/api/commands/link-label-playlist').flush({ error: 'unknown_playlist', requestId: 'r-5' }, { status: 404, statusText: 'Not Found' });
    await settled();
    http.expectOne({ method: 'GET', url: '/api/labels' }).flush([]);

    expect(await linking).toBe(false);
    expect(store.labels()).toEqual([]);
    expect(store.error()).toEqual({ code: 'unknown_playlist', requestId: 'r-5', name: '' });
  });

  it('unlink posts the label and the playlist and shows the labels again', async () => {
    await loaded();

    const unlinking = store.unlink('l-1', 'p-1');
    const post = http.expectOne({ method: 'POST', url: '/api/commands/unlink-label-playlist' });
    expect(post.request.body).toEqual({ labelId: 'l-1', playlistId: 'p-1' });
    post.flush(null, noContent);
    await reloaded([{ ...flowing, playlists: [] }]);

    expect(await unlinking).toBe(true);
    expect(store.labels()?.[0]?.playlists).toEqual([]);
  });

  it('a second command while one is on its way sends nothing', async () => {
    await loaded();

    void store.link('l-1', 'p-2');
    expect(await store.unlink('l-1', 'p-1')).toBe(false);

    expect(http.match('/api/commands/unlink-label-playlist')).toHaveLength(0);
    http.expectOne('/api/commands/link-label-playlist');
  });

  it('a failed link shows the error, and the next command clears it', async () => {
    await loaded();

    const failing = store.link('l-9', 'p-2');
    http.expectOne('/api/commands/link-label-playlist').flush({ error: 'unknown_label', requestId: 'r-3' }, { status: 404, statusText: 'Not Found' });
    expect(await failing).toBe(false);
    expect(store.error()).toEqual({ code: 'unknown_label', requestId: 'r-3', name: '' });

    const unlinking = store.unlink('l-1', 'p-1');
    expect(store.error()).toBeNull();
    http.expectOne('/api/commands/unlink-label-playlist').flush({ error: 'unknown_label', requestId: 'r-4' }, { status: 404, statusText: 'Not Found' });
    expect(await unlinking).toBe(false);
    expect(store.error()).toEqual({ code: 'unknown_label', requestId: 'r-4', name: '' });
  });
});
