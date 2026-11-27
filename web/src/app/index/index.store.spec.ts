import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { IndexStore } from './index.store';

describe('IndexStore', () => {
  let store: IndexStore;
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [provideHttpClient(), provideHttpClientTesting()] });
    store = TestBed.inject(IndexStore);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('has no status before it is loaded', () => {
    expect(store.status()).toBeNull();
    expect(store.refreshing()).toBe(false);
    expect(store.refreshes()).toBe(0);
  });

  it('loads the status', async () => {
    const loading = store.load();
    http.expectOne({ method: 'GET', url: '/api/index' }).flush({ tracks: 10083, withKeyAndBpm: 7412 });
    await loading;

    expect(store.status()).toEqual({ tracks: 10083, withKeyAndBpm: 7412 });
  });

  it('keeps the status null when it cannot be loaded', async () => {
    const loading = store.load();
    http.expectOne('/api/index').flush({ error: 'boom', requestId: 'r-1' }, { status: 500, statusText: 'Server Error' });
    await loading;

    expect(store.status()).toBeNull();
  });

  it('refreshes the index, then reads the new status and counts the refresh', async () => {
    const refreshing = store.refresh();
    expect(store.refreshing()).toBe(true);
    http.expectOne({ method: 'POST', url: '/api/commands/refresh-index' }).flush(null, { status: 204, statusText: 'No Content' });
    await new Promise((resolve) => setTimeout(resolve));
    http.expectOne({ method: 'GET', url: '/api/index' }).flush({ tracks: 5, withKeyAndBpm: 5 });
    await refreshing;

    expect(store.status()).toEqual({ tracks: 5, withKeyAndBpm: 5 });
    expect(store.refreshing()).toBe(false);
    expect(store.refreshes()).toBe(1);
    expect(store.error()).toBeNull();
  });

  it('sends one refresh at a time', async () => {
    const first = store.refresh();
    void store.refresh();
    http.expectOne('/api/commands/refresh-index').flush(null, { status: 204, statusText: 'No Content' });
    await new Promise((resolve) => setTimeout(resolve));
    http.expectOne('/api/index').flush({ tracks: 1, withKeyAndBpm: 1 });
    await first;
  });

  it('shows a failed refresh with its request id and does not count it', async () => {
    const refreshing = store.refresh();
    http.expectOne('/api/commands/refresh-index').flush({ error: 'boom', requestId: 'r-7' }, { status: 500, statusText: 'Server Error' });
    await refreshing;

    expect(store.error()).toEqual({ requestId: 'r-7' });
    expect(store.refreshing()).toBe(false);
    expect(store.refreshes()).toBe(0);
  });

  it('clears an earlier failure when the next refresh starts', async () => {
    const failing = store.refresh();
    http.expectOne('/api/commands/refresh-index').flush({ error: 'boom', requestId: 'r-7' }, { status: 500, statusText: 'Server Error' });
    await failing;

    void store.refresh();
    expect(store.error()).toBeNull();
    http.expectOne('/api/commands/refresh-index');
  });
});
