import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { IndexStatus, LibraryReadStatus } from '../api/types';
import { IndexStore, LOOKUP_POLL_MS } from '../index/index.store';
import { LibraryStatusComponent } from './library-status.component';
import { IDLE } from '../index/index.testing';

const STATUS: IndexStatus = { tracks: 10083, withKeyAndBpm: 7412, lookup: IDLE };
const NO_CONTENT = { status: 204, statusText: 'No Content' };

describe('LibraryStatusComponent', () => {
  let fixture: ComponentFixture<LibraryStatusComponent>;
  let http: HttpTestingController;

  // Fake timers: a read on its way is asked after every 2 s, so whenStable would never come.
  beforeEach(() => {
    vi.useFakeTimers();
    TestBed.configureTestingModule({ providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting()] });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(LibraryStatusComponent);
  });

  afterEach(() => {
    http.verify();
    vi.useRealTimers();
  });

  const root = (): HTMLElement => fixture.nativeElement as HTMLElement;
  const text = (selector: string): string | undefined => root().querySelector(selector)?.textContent.replace(/\s+/g, ' ').trim();
  const button = (): HTMLButtonElement => root().querySelector('button')!;
  const bar = (): (number | undefined)[] => {
    const progress = root().querySelector<HTMLProgressElement>('progress');
    return [progress?.value, progress?.max];
  };

  async function render(): Promise<void> {
    await vi.advanceTimersByTimeAsync(0);
    fixture.detectChanges();
  }

  const read = (as: Partial<LibraryReadStatus>): LibraryReadStatus => ({
    state: 'running', playlistsDone: 0, playlistsTotal: null, playlistsListed: 0, likedSongs: false, finishedAt: null, error: null, resumesAt: null, waitReason: null, ...as,
  });
  const done = read({ state: 'done', playlistsDone: 1, playlistsTotal: 1, playlistsListed: 1, likedSongs: true, finishedAt: '2026-12-15T10:00:00Z' });

  /** As App does once the DJ is known: the index status, then how their latest read is. */
  async function load(latest: LibraryReadStatus, status = STATUS): Promise<void> {
    void TestBed.inject(IndexStore).load();
    http.expectOne('/api/index').flush(status);
    await vi.advanceTimersByTimeAsync(0);
    http.expectOne('/api/sync').flush(latest);
    await render();
  }

  /** Clicks Refresh and answers its command; the read it queued is `latest`. */
  async function refresh(latest: LibraryReadStatus): Promise<void> {
    button().click();
    await render();
    http.expectOne({ method: 'POST', url: '/api/commands/refresh-index' }).flush(null, NO_CONTENT);
    await vi.advanceTimersByTimeAsync(0);
    http.expectOne('/api/sync').flush(latest);
    await render();
  }

  it('says after the count that key and BPM are being looked up, or when that goes on, and asks again every minute', async () => {
    vi.setSystemTime(new Date(2026, 11, 29, 12, 0));
    await load(done, { ...STATUS, lookup: { state: 'looking_up', resumesAt: null } });
    expect(text('.count')).toBe('7,412 of 10,083 tracks with key and BPM · looking up');

    await vi.advanceTimersByTimeAsync(LOOKUP_POLL_MS);
    http.expectOne('/api/index').flush({ ...STATUS, withKeyAndBpm: 7420, lookup: { state: 'waiting', resumesAt: new Date(2026, 11, 29, 14, 30).toISOString() } });
    await render();
    expect(text('.count')).toBe('7,420 of 10,083 tracks with key and BPM · goes on at 14:30');

    await vi.advanceTimersByTimeAsync(LOOKUP_POLL_MS);
    http.expectOne('/api/index').flush({ ...STATUS, withKeyAndBpm: 7440 });
    await render();
    expect(text('.count')).toBe('7,440 of 10,083 tracks with key and BPM');
  });

  it('shows nothing but Refresh until the status is known', async () => {
    await render();

    expect(text('.count')).toBeUndefined();
    expect(text('.reading')).toBeUndefined();
    expect(button().getAttribute('aria-label')).toBe('Refresh');
  });

  it('says how many tracks have a key and BPM, and Refresh reads their library and the count again', async () => {
    await load(done);
    expect(text('.count')).toBe('7,412 of 10,083 tracks with key and BPM');
    expect(button().disabled).toBe(false);

    await refresh(done);
    http.expectOne('/api/index').flush({ tracks: 10100, withKeyAndBpm: 7500, lookup: IDLE });
    await render();

    expect(text('.count')).toBe('7,500 of 10,100 tracks with key and BPM');
    expect(button().disabled).toBe(false);
  });

  it('shows how far a refresh is while the DJ keeps working', async () => {
    await load(done);
    button().click();
    await render();
    expect(text('.reading')).toBe('Reading your library…');
    expect(button().disabled).toBe(true);
    expect(root().querySelector('progress')).toBeNull();

    http.expectOne('/api/commands/refresh-index').flush(null, NO_CONTENT);
    await vi.advanceTimersByTimeAsync(0);
    http.expectOne('/api/sync').flush(read({ playlistsDone: 612, playlistsTotal: 1503 }));
    await render();

    expect(text('.reading')).toBe('Reading 612 of 1,503 playlists');
    expect(root().querySelector('.reading')?.getAttribute('aria-live')).toBe('polite');
    expect(bar()).toEqual([612, 1503]);
    expect(root().querySelector('progress')?.getAttribute('aria-label')).toBe('Playlists read');
  });

  it('shows 0 of 0, and a full bar, for a library without playlists', async () => {
    await load(done, { tracks: 0, withKeyAndBpm: 0, lookup: IDLE });
    await refresh(read({ playlistsTotal: 0 }));

    expect(text('.reading')).toBe('Reading 0 of 0 playlists');
    expect(bar()).toEqual([1, 1]);
  });

  it.each([
    ['still queued', read({ state: 'queued' }), 'Reading your library…', undefined],
    ['listing their playlists', read({ playlistsListed: 2350 }), 'Listing your playlists: 2,350', undefined],
    ['on its way', read({ playlistsDone: 612, playlistsTotal: 1503 }), 'Reading 612 of 1,503 playlists', 612],
    ['waiting for Spotify', read({ state: 'waiting', playlistsDone: 120, playlistsTotal: 10000 }), 'Spotify asks Flowkey to wait; reading goes on at 23:59.', 120],
    ['out of its daily budget', read({ state: 'waiting', playlistsDone: 550, playlistsTotal: 1540, waitReason: 'budget' }), 'Daily Spotify budget used; reading goes on at 23:59.', 550],
  ])('after a reload shows how far a read is that is %s', async (_, latest, says, value) => {
    const resumesAt = latest.state === 'waiting' ? new Date(new Date().setHours(23, 59, 0, 0)).toISOString() : null;
    await load({ ...latest, resumesAt });

    expect(text('.reading')).toBe(says);
    expect(root().querySelector('.reading')?.getAttribute('aria-live')).toBe('polite');
    expect(bar()[0]).toBe(value);
    expect(button().disabled).toBe(true);
  });

  it('shows a read that failed, and Try again reads their library again', async () => {
    await load(read({ state: 'failed', finishedAt: '2026-12-19T12:16:01Z', error: 'source_busy' }));
    expect(text('[role=alert]')).toBe('Reading your library did not work.');
    expect(button().textContent.trim()).toBe('Try again');

    await refresh(read({ state: 'queued' }));

    expect(root().querySelector('[role=alert]')).toBeNull();
    expect(button().getAttribute('aria-label')).toBe('Refresh');
  });

  it('shows a refresh that was refused with its request id', async () => {
    button().click();
    await render();
    http.expectOne('/api/commands/refresh-index').flush({ error: 'boom', requestId: 'r-2' }, { status: 500, statusText: 'Server Error' });
    await render();

    expect(text('[role=alert]')).toBe('Could not refresh the index. Request id: r-2');
    expect(button().getAttribute('aria-label')).toBe('Refresh');
  });
});
