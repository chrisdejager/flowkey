import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { Router, provideRouter } from '@angular/router';
import { LibraryReadStatus } from '../api/types';
import { ReadingPageComponent } from './reading-page.component';
import { SessionStore } from './session.store';

describe('ReadingPageComponent', () => {
  let http: HttpTestingController;
  let navigate: ReturnType<typeof vi.spyOn>;

  beforeEach(() => {
    vi.useFakeTimers();
    TestBed.configureTestingModule({ providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting()] });
    http = TestBed.inject(HttpTestingController);
    navigate = vi.spyOn(TestBed.inject(Router), 'navigateByUrl').mockResolvedValue(true);
  });

  afterEach(() => {
    http.verify();
    vi.useRealTimers();
  });

  const read = (state: LibraryReadStatus['state'], error: string | null = null, progress: Partial<LibraryReadStatus> = {}): LibraryReadStatus => ({
    state,
    playlistsDone: 0,
    playlistsTotal: null,
    playlistsListed: 0,
    likedSongs: false,
    finishedAt: null,
    error,
    resumesAt: null,
    ...progress,
  });
  const counts = (root: HTMLElement): string[] => Array.from(root.querySelectorAll('.counts span'), (span) => span.textContent.trim());

  async function render(): Promise<ComponentFixture<ReadingPageComponent>> {
    const fixture = TestBed.createComponent(ReadingPageComponent);
    await vi.advanceTimersByTimeAsync(0);
    return fixture;
  }

  async function shown(fixture: ComponentFixture<ReadingPageComponent>): Promise<HTMLElement> {
    await vi.advanceTimersByTimeAsync(0);
    fixture.detectChanges();
    return fixture.nativeElement as HTMLElement;
  }

  it('shows how many of her playlists are read and asks every 2 s how the read is doing', async () => {
    const fixture = await render();
    http.expectOne({ method: 'GET', url: '/api/sync' }).flush(read('running', null, { playlistsDone: 612, playlistsTotal: 1503 }));
    const root = await shown(fixture);

    expect(root.querySelector('h1')?.textContent).toBe('Reading your Spotify library');
    expect(root.querySelector('section')?.getAttribute('aria-busy')).toBe('true');
    const bar = root.querySelector('progress');
    expect(bar?.getAttribute('aria-label')).toBe('Playlists read');
    expect(bar?.max).toBe(1503);
    expect(bar?.value).toBe(612);
    expect(counts(root)).toEqual(['612 of 1,503 playlists', 'Liked songs: to do']);
    expect(root.querySelector('.counts')?.getAttribute('aria-live')).toBe('polite');

    await vi.advanceTimersByTimeAsync(1999);
    http.expectNone('/api/sync');
    await vi.advanceTimersByTimeAsync(1);
    http.expectOne('/api/sync').flush(read('running', null, { playlistsDone: 1503, playlistsTotal: 1503, likedSongs: true }));
    await shown(fixture);
    expect(bar?.value).toBe(1503);
    expect(counts(root)).toEqual(['1,503 of 1,503 playlists', 'Liked songs: done']);
    await vi.advanceTimersByTimeAsync(2000);
    http.expectOne('/api/sync');
    expect(navigate).not.toHaveBeenCalled();
  });

  it('says when a read that waits for Spotify goes on, and keeps asking', async () => {
    const resumesAt = new Date(new Date().setHours(23, 59, 0, 0)).toISOString();
    const fixture = await render();
    http.expectOne('/api/sync').flush(read('waiting', null, { playlistsDone: 120, playlistsTotal: 10000, resumesAt }));
    const root = await shown(fixture);

    expect(counts(root)).toEqual(['120 of 10,000 playlists', 'Liked songs: to do']);
    expect(root.querySelector('.waiting')?.textContent.trim()).toBe('Spotify asks Flowkey to wait; reading goes on at 23:59.');
    expect(root.querySelector('.alert')).toBeNull();
    await vi.advanceTimersByTimeAsync(2000);
    http.expectOne('/api/sync').flush(read('running', null, { playlistsDone: 121, playlistsTotal: 10000 }));
    await shown(fixture);
    expect(root.querySelector('.waiting')).toBeNull();
    await vi.advanceTimersByTimeAsync(2000);
    http.expectOne('/api/sync');
  });

  it('shows 0 of 0 for a library without playlists', async () => {
    const fixture = await render();
    http.expectOne('/api/sync').flush(read('running', null, { playlistsDone: 0, playlistsTotal: 0 }));
    const root = await shown(fixture);

    const bar = root.querySelector('progress');
    expect([bar?.value, bar?.max]).toEqual([1, 1]);
    expect(counts(root)).toEqual(['0 of 0 playlists', 'Liked songs: to do']);
    http.expectNone('/api/sync');
  });

  it('before her playlists are listed shows a bar without a value', async () => {
    const fixture = await render();
    http.expectOne('/api/sync').flush(read('queued'));
    const root = await shown(fixture);

    const bar = root.querySelector('progress');
    expect(bar?.getAttribute('aria-label')).toBe('Playlists read');
    expect(bar?.hasAttribute('value')).toBe(false);
    expect(counts(root)).toEqual(['Listing your playlists…']);
    await vi.advanceTimersByTimeAsync(2000);
    http.expectOne('/api/sync');
  });

  it('shows a bar without a value until the first answer', async () => {
    const fixture = await render();
    const root = await shown(fixture);

    expect(root.querySelector('progress')?.hasAttribute('value')).toBe(false);
    expect(counts(root)).toEqual(['Listing your playlists…']);
    http.expectOne('/api/sync');
  });

  it('once the read is done loads her session anew and opens the picker', async () => {
    await render();
    http.expectOne('/api/sync').flush(read('done'));
    await vi.advanceTimersByTimeAsync(0);
    expect(navigate).not.toHaveBeenCalled();
    http.expectOne('/api/me').flush({ name: 'Test DJ', testData: true, library: 'ready' });
    await vi.advanceTimersByTimeAsync(0);

    expect(TestBed.inject(SessionStore).me()?.library).toBe('ready');
    expect(navigate).toHaveBeenCalledExactlyOnceWith('/');
  });

  it('opens the picker also when loading her session fails', async () => {
    await render();
    http.expectOne('/api/sync').flush(read('done'));
    await vi.advanceTimersByTimeAsync(0);
    http.expectOne('/api/me').flush({ error: 'boom', requestId: 'r-1' }, { status: 500, statusText: 'Server Error' });
    await vi.advanceTimersByTimeAsync(0);

    expect(navigate).toHaveBeenCalledExactlyOnceWith('/');
  });

  it('shows a failed read and "Try again" queues a read and asks again', async () => {
    const fixture = await render();
    http.expectOne('/api/sync').flush(read('failed', 'source_error'));
    const root = await shown(fixture);

    expect(root.querySelector('[role=alert]')?.textContent.trim()).toBe('Reading your library did not work.');
    expect(root.querySelector('progress')).toBeNull();
    expect(root.querySelector('section')?.getAttribute('aria-busy')).toBe('false');
    await vi.advanceTimersByTimeAsync(2000);
    http.expectNone('/api/sync');

    root.querySelector<HTMLButtonElement>('button')!.click();
    await shown(fixture);
    expect(root.querySelector('[role=alert]')).toBeNull();
    http.expectOne({ method: 'POST', url: '/api/commands/refresh-index' }).flush(null, { status: 204, statusText: 'No Content' });
    await vi.advanceTimersByTimeAsync(0);
    http.expectOne('/api/sync').flush(read('queued'));
  });

  it('sends her to the login screen when Spotify no longer accepts her login', async () => {
    const fixture = await render();
    http.expectOne('/api/sync').flush(read('failed', 'login_required'));
    const root = await shown(fixture);

    expect(navigate).toHaveBeenCalledExactlyOnceWith('/login');
    expect(root.querySelector('[role=alert]')).toBeNull();
    await vi.advanceTimersByTimeAsync(2000);
    http.expectNone('/api/sync');
  });

  it('shows a failed question with its request id', async () => {
    const fixture = await render();
    http.expectOne('/api/sync').flush({ error: 'boom', requestId: 'r-7' }, { status: 500, statusText: 'Server Error' });
    const root = await shown(fixture);

    expect(root.querySelector('[role=alert]')?.textContent.replace(/\s+/g, ' ').trim()).toBe(
      'Could not check how the reading is doing. Request id: r-7',
    );
    await vi.advanceTimersByTimeAsync(2000);
    http.expectNone('/api/sync');
  });

  it('shows when "Try again" could not queue a read', async () => {
    const fixture = await render();
    http.expectOne('/api/sync').flush(read('failed', 'source_error'));
    const root = await shown(fixture);

    root.querySelector<HTMLButtonElement>('button')!.click();
    http.expectOne('/api/commands/refresh-index').flush({ error: 'boom', requestId: 'r-8' }, { status: 500, statusText: 'Server Error' });
    await shown(fixture);

    expect(root.querySelector('[role=alert]')?.textContent.replace(/\s+/g, ' ').trim()).toBe(
      'Could not start reading your library. Request id: r-8',
    );
    http.expectNone('/api/sync');
  });

  it('stops asking once she left the page', async () => {
    const fixture = await render();
    http.expectOne('/api/sync').flush(read('running'));
    await vi.advanceTimersByTimeAsync(0);
    fixture.destroy();

    await vi.advanceTimersByTimeAsync(10_000);
    http.expectNone('/api/sync');
  });

  it('drops an answer that comes after she left', async () => {
    const fixture = await render();
    const pending = http.expectOne('/api/sync');
    fixture.destroy();
    pending.flush(read('done'));
    await vi.advanceTimersByTimeAsync(0);

    http.expectNone('/api/me');
    expect(navigate).not.toHaveBeenCalled();
  });
});
