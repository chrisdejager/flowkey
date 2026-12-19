import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { SessionStore } from './session.store';

describe('SessionStore', () => {
  let store: SessionStore;
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [provideHttpClient(), provideHttpClientTesting()] });
    store = TestBed.inject(SessionStore);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('knows nobody before it is loaded', () => {
    expect(store.me()).toBeNull();
  });

  it('loads and keeps who is logged in', async () => {
    const loading = store.load();
    http.expectOne({ method: 'GET', url: '/api/me' }).flush({ name: 'Test DJ', testData: true, library: 'ready' });

    expect(await loading).toEqual({ name: 'Test DJ', testData: true, library: 'ready' });
    expect(store.me()).toEqual({ name: 'Test DJ', testData: true, library: 'ready' });
  });

  it('gives null for a 401 and forgets who was logged in', async () => {
    const first = store.load();
    http.expectOne('/api/me').flush({ name: 'Test DJ', testData: true, library: 'ready' });
    await first;

    const loading = store.load();
    http.expectOne('/api/me').flush({ error: 'not_logged_in', requestId: 'r-1' }, { status: 401, statusText: 'Unauthorized' });

    expect(await loading).toBeNull();
    expect(store.me()).toBeNull();
  });

  it('throws any other failure and keeps who it knew', async () => {
    const first = store.load();
    http.expectOne('/api/me').flush({ name: 'Test DJ', testData: true, library: 'ready' });
    await first;

    const loading = store.load();
    http.expectOne('/api/me').flush({ error: 'boom', requestId: 'r-2' }, { status: 500, statusText: 'Server Error' });

    await expect(loading).rejects.toMatchObject({ status: 500 });
    expect(store.me()?.name).toBe('Test DJ');
  });

  it('logs out and forgets who was logged in', async () => {
    const first = store.load();
    http.expectOne('/api/me').flush({ name: 'Test DJ', testData: true, library: 'ready' });
    await first;

    const leaving = store.logout();
    http.expectOne({ method: 'POST', url: '/api/auth/logout' }).flush(null, { status: 204, statusText: 'No Content' });
    await leaving;

    expect(store.me()).toBeNull();
  });
});
