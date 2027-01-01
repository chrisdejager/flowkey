import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { Router, provideRouter } from '@angular/router';
import { IndexStore, LOOKUP_POLL_MS, READ_POLL_MS, WAITING_POLL_MS, readPollMs } from './index.store';
import { IDLE } from './index.testing';

describe('IndexStore', () => {
  let store: IndexStore;
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting()] });
    store = TestBed.inject(IndexStore);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  const tick = (): Promise<unknown> => new Promise((resolve) => setTimeout(resolve));
  const read = (state: string, error: string | null = null, playlistsDone = 0, playlistsTotal: number | null = null): object => ({
    state,
    playlistsDone,
    playlistsTotal,
    likedSongs: false,
    finishedAt: null,
    error,
  });

  it('has no status before it is loaded', () => {
    expect(store.status()).toBeNull();
    expect(store.read()).toBeNull();
    expect(store.refreshing()).toBe(false);
    expect(store.refreshes()).toBe(0);
    expect(store.noKeyOrBpm()).toBe(false);
  });

  it('loads the status, and finds no read on its way', async () => {
    const loading = store.load();
    http.expectOne({ method: 'GET', url: '/api/index' }).flush({ tracks: 10083, withKeyAndBpm: 7412, lookup: IDLE });
    await tick();
    http.expectOne({ method: 'GET', url: '/api/sync' }).flush(read('done'));
    await loading;

    expect(store.status()).toEqual({ tracks: 10083, withKeyAndBpm: 7412, lookup: IDLE });
    expect(store.noKeyOrBpm()).toBe(false);
    expect(store.refreshing()).toBe(false);
    expect(store.read()).toBeNull();
  });

  it('knows when none of their tracks has a key and BPM yet', async () => {
    const loading = store.load();
    http.expectOne('/api/index').flush({ tracks: 10083, withKeyAndBpm: 0, lookup: IDLE });
    await tick();
    http.expectOne('/api/sync').flush(read('done'));
    await loading;

    expect(store.noKeyOrBpm()).toBe(true);
  });

  it('asks for the status every minute while key and BPM are looked up or wait, also after a failed answer, and stops when idle', async () => {
    const answer = (withKeyAndBpm: number, state: string): object => ({ tracks: 10, withKeyAndBpm, lookup: { state, resumesAt: null } });
    vi.useFakeTimers();
    try {
      expect(LOOKUP_POLL_MS).toBe(60_000);
      expect(store.lookingUp()).toBe(false);
      const loading = store.load();
      http.expectOne('/api/index').flush(answer(1, 'looking_up'));
      await vi.advanceTimersByTimeAsync(0);
      http.expectOne('/api/sync').flush(read('done'));
      await loading;
      expect(store.lookingUp()).toBe(true);

      await vi.advanceTimersByTimeAsync(LOOKUP_POLL_MS - 1);
      http.expectNone('/api/index');
      await vi.advanceTimersByTimeAsync(1);
      http.expectOne('/api/index').flush(null, { status: 502, statusText: 'Bad Gateway' });
      await vi.advanceTimersByTimeAsync(LOOKUP_POLL_MS);
      http.expectOne('/api/index').flush(answer(5, 'waiting'));
      await vi.advanceTimersByTimeAsync(0);
      expect(store.status()).toEqual(answer(5, 'waiting'));
      expect(store.lookingUp()).toBe(true);

      await vi.advanceTimersByTimeAsync(LOOKUP_POLL_MS);
      http.expectOne('/api/index').flush(answer(9, 'idle'));
      await vi.advanceTimersByTimeAsync(LOOKUP_POLL_MS * 2);
      http.expectNone('/api/index');
      expect(store.lookingUp()).toBe(false);
    } finally {
      vi.useRealTimers();
    }
  });

  it('asks once a minute, also when a read ends while key and BPM are looked up', async () => {
    const answer = { tracks: 10, withKeyAndBpm: 1, lookup: { state: 'looking_up', resumesAt: null } };
    vi.useFakeTimers();
    try {
      void store.load();
      http.expectOne('/api/index').flush(answer);
      await vi.advanceTimersByTimeAsync(0);
      http.expectOne('/api/sync').flush(read('running'));
      await vi.advanceTimersByTimeAsync(READ_POLL_MS);
      http.expectOne('/api/sync').flush(read('done'));
      await vi.advanceTimersByTimeAsync(0);
      http.expectOne('/api/index').flush(answer);

      await vi.advanceTimersByTimeAsync(LOOKUP_POLL_MS);
      http.expectOne('/api/index').flush({ ...answer, lookup: IDLE });
      await vi.advanceTimersByTimeAsync(0);
    } finally {
      vi.useRealTimers();
    }
  });

  it('keeps the status null when it cannot be loaded, and asks for a read before their first one in vain', async () => {
    const loading = store.load();
    http.expectOne('/api/index').flush({ error: 'boom', requestId: 'r-1' }, { status: 500, statusText: 'Server Error' });
    await tick();
    http.expectOne('/api/sync').flush({ error: 'not_found', requestId: 'r-2' }, { status: 404, statusText: 'Not Found' });
    await loading;

    expect(store.status()).toBeNull();
    expect(store.noKeyOrBpm()).toBe(false);
    expect(store.refreshing()).toBe(false);
    expect(store.error()).toBeNull();
  });

  it('sends the DJ to the login screen when their latest read, ended before the DJ came, waits for their login', async () => {
    const navigate = vi.spyOn(TestBed.inject(Router), 'navigateByUrl').mockResolvedValue(true);
    const loading = store.load();
    http.expectOne('/api/index').flush({ tracks: 1, withKeyAndBpm: 1, lookup: IDLE });
    await tick();
    http.expectOne('/api/sync').flush(read('failed', 'login_required'));
    await loading;

    expect(navigate).toHaveBeenCalledExactlyOnceWith('/login');
    expect(store.error()).toBeNull();
    expect(store.refreshing()).toBe(false);
  });

  it('shows a read that failed before the DJ came, so the DJ can try again (their first read too)', async () => {
    const navigate = vi.spyOn(TestBed.inject(Router), 'navigateByUrl');
    const loading = store.load();
    http.expectOne('/api/index').flush({ tracks: 1, withKeyAndBpm: 1, lookup: IDLE });
    await tick();
    http.expectOne('/api/sync').flush(read('failed', 'stalled'));
    await loading;

    expect(store.error()).toEqual({ kind: 'read' });
    expect(store.refreshing()).toBe(false);
    expect(navigate).not.toHaveBeenCalled();
  });

  it('follows a read that is on its way when it loads, as a refresh, without asking for another', async () => {
    vi.useFakeTimers();
    try {
      const loading = store.load();
      http.expectOne('/api/index').flush({ tracks: 1, withKeyAndBpm: 1, lookup: IDLE });
      await vi.advanceTimersByTimeAsync(0);
      http.expectOne('/api/sync').flush(read('running', null, 612, 1503));
      await vi.advanceTimersByTimeAsync(0);

      expect(store.refreshing()).toBe(true);
      expect(store.read()).toEqual(read('running', null, 612, 1503));
      void store.refresh();
      http.expectNone('/api/commands/refresh-index');
      await vi.advanceTimersByTimeAsync(READ_POLL_MS - 1);
      http.expectNone('/api/sync');
      await vi.advanceTimersByTimeAsync(1);
      http.expectOne('/api/sync').flush(read('done', null, 1503, 1503));
      await vi.advanceTimersByTimeAsync(0);
      http.expectOne('/api/index').flush({ tracks: 5, withKeyAndBpm: 5, lookup: IDLE });
      await loading;
    } finally {
      vi.useRealTimers();
    }

    expect(store.status()).toEqual({ tracks: 5, withKeyAndBpm: 5, lookup: IDLE });
    expect(store.refreshing()).toBe(false);
    expect(store.read()).toBeNull();
    expect(store.refreshes()).toBe(1);
  });

  it('follows a read that waits for Spotify as one on its way', async () => {
    const waiting = { ...read('waiting', null, 120, 10000), resumesAt: '2026-12-19T14:30:00Z' };
    vi.useFakeTimers();
    try {
      const loading = store.load();
      http.expectOne('/api/index').flush({ tracks: 1, withKeyAndBpm: 1, lookup: IDLE });
      await vi.advanceTimersByTimeAsync(0);
      http.expectOne('/api/sync').flush(waiting);
      await vi.advanceTimersByTimeAsync(0);

      expect(store.refreshing()).toBe(true);
      expect(store.read()).toEqual(waiting);
      await vi.advanceTimersByTimeAsync(READ_POLL_MS);
      http.expectOne('/api/sync').flush(waiting);
      await vi.advanceTimersByTimeAsync(READ_POLL_MS);
      http.expectOne('/api/sync').flush(read('done', null, 10000, 10000));
      await vi.advanceTimersByTimeAsync(0);
      http.expectOne('/api/index').flush({ tracks: 5, withKeyAndBpm: 5, lookup: IDLE });
      await loading;
    } finally {
      vi.useRealTimers();
    }

    expect(store.refreshing()).toBe(false);
    expect(store.error()).toBeNull();
    expect(store.refreshes()).toBe(1);
  });

  it('asks after a read that waits for Spotify rarely: once a minute, or at the moment it goes on', async () => {
    vi.useFakeTimers({ now: new Date('2026-12-19T12:00:00Z') });
    const waiting = { ...read('waiting', null, 120, 10000), resumesAt: '2026-12-19T14:30:00Z' };
    try {
      const loading = store.load();
      http.expectOne('/api/index').flush({ tracks: 1, withKeyAndBpm: 1, lookup: IDLE });
      await vi.advanceTimersByTimeAsync(0);
      http.expectOne('/api/sync').flush(waiting);
      await vi.advanceTimersByTimeAsync(WAITING_POLL_MS - 1);
      http.expectNone('/api/sync');
      await vi.advanceTimersByTimeAsync(1);
      http.expectOne('/api/sync').flush({ ...waiting, resumesAt: '2026-12-19T12:01:20Z' });
      await vi.advanceTimersByTimeAsync(20_000 - 1);
      http.expectNone('/api/sync');
      await vi.advanceTimersByTimeAsync(1);
      http.expectOne('/api/sync').flush(read('running', null, 121, 10000));
      await vi.advanceTimersByTimeAsync(READ_POLL_MS);
      http.expectOne('/api/sync').flush(read('done', null, 10000, 10000));
      await vi.advanceTimersByTimeAsync(0);
      http.expectOne('/api/index').flush({ tracks: 5, withKeyAndBpm: 5, lookup: IDLE });
      await loading;
    } finally {
      vi.useRealTimers();
    }
  });

  it('does not follow a read twice when a refresh started while it loaded', async () => {
    const loading = store.load();
    http.expectOne('/api/index').flush({ tracks: 1, withKeyAndBpm: 1, lookup: IDLE });
    await tick();
    const sync = http.expectOne('/api/sync');
    const refreshing = store.refresh();
    http.expectOne('/api/commands/refresh-index').flush(null, { status: 204, statusText: 'No Content' });
    sync.flush(read('queued'));
    await loading;
    await tick();
    http.expectOne('/api/sync').flush(read('done'));
    await tick();
    http.expectOne('/api/index').flush({ tracks: 1, withKeyAndBpm: 1, lookup: IDLE });
    await refreshing;

    expect(store.refreshes()).toBe(1);
  });

  it('queues a read of their library, follows it until done, then reads the new status and counts the refresh', async () => {
    vi.useFakeTimers();
    try {
      const refreshing = store.refresh();
      expect(store.refreshing()).toBe(true);
      http.expectOne({ method: 'POST', url: '/api/commands/refresh-index' }).flush(null, { status: 204, statusText: 'No Content' });
      await vi.advanceTimersByTimeAsync(0);
      expect(store.read()).toBeNull();
      http.expectOne({ method: 'GET', url: '/api/sync' }).flush(read('queued'));
      await vi.advanceTimersByTimeAsync(READ_POLL_MS - 1);
      expect(store.read()).toEqual(read('queued'));
      http.expectNone('/api/sync');
      await vi.advanceTimersByTimeAsync(1);
      http.expectOne('/api/sync').flush(read('running', null, 612, 1503));
      await vi.advanceTimersByTimeAsync(0);
      expect(store.read()).toEqual(read('running', null, 612, 1503));
      await vi.advanceTimersByTimeAsync(READ_POLL_MS);
      http.expectNone('/api/index');
      http.expectOne('/api/sync').flush(read('done'));
      await vi.advanceTimersByTimeAsync(0);
      expect(store.refreshes()).toBe(0);
      http.expectOne({ method: 'GET', url: '/api/index' }).flush({ tracks: 5, withKeyAndBpm: 5, lookup: IDLE });
      await refreshing;
    } finally {
      vi.useRealTimers();
    }

    expect(READ_POLL_MS).toBe(2000);
    expect(store.status()).toEqual({ tracks: 5, withKeyAndBpm: 5, lookup: IDLE });
    expect(store.refreshing()).toBe(false);
    expect(store.refreshes()).toBe(1);
    expect(store.error()).toBeNull();
    expect(store.read()).toBeNull();
  });

  it('sends one refresh at a time', async () => {
    const first = store.refresh();
    void store.refresh();
    http.expectOne('/api/commands/refresh-index').flush(null, { status: 204, statusText: 'No Content' });
    await tick();
    http.expectOne('/api/sync').flush(read('done'));
    await tick();
    http.expectOne('/api/index').flush({ tracks: 1, withKeyAndBpm: 1, lookup: IDLE });
    await first;
  });

  it('shows a failed read without a request id and does not count it', async () => {
    const refreshing = store.refresh();
    http.expectOne('/api/commands/refresh-index').flush(null, { status: 204, statusText: 'No Content' });
    await tick();
    http.expectOne('/api/sync').flush(read('failed', 'source_error'));
    await refreshing;

    expect(store.error()).toEqual({ kind: 'read' });
    expect(store.refreshing()).toBe(false);
    expect(store.refreshes()).toBe(0);
    expect(store.read()).toBeNull();
  });

  it('sends the DJ to the login screen when Spotify no longer accepts their login during a read, without an error', async () => {
    const navigate = vi.spyOn(TestBed.inject(Router), 'navigateByUrl').mockResolvedValue(true);
    const refreshing = store.refresh();
    http.expectOne('/api/commands/refresh-index').flush(null, { status: 204, statusText: 'No Content' });
    await tick();
    http.expectOne('/api/sync').flush(read('failed', 'login_required'));
    await refreshing;

    expect(navigate).toHaveBeenCalledExactlyOnceWith('/login');
    expect(store.error()).toBeNull();
    expect(store.refreshing()).toBe(false);
    expect(store.refreshes()).toBe(0);
  });

  it('shows a failed refresh with its request id and does not count it', async () => {
    const refreshing = store.refresh();
    http.expectOne('/api/commands/refresh-index').flush({ error: 'boom', requestId: 'r-7' }, { status: 500, statusText: 'Server Error' });
    await refreshing;

    expect(store.error()).toEqual({ kind: 'request', requestId: 'r-7' });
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

  describe('readPollMs', () => {
    const now = Date.parse('2026-12-19T12:00:00Z');
    const waitingUntil = (resumesAt: string | null): Parameters<typeof readPollMs>[0] => ({
      state: 'waiting',
      playlistsDone: 0,
      playlistsTotal: null,
      playlistsListed: 0,
      likedSongs: false,
      finishedAt: null,
      error: null,
      resumesAt,
      waitReason: 'source_busy',
    });

    it('asks every 2 s while a read is queued or runs', () => {
      expect(readPollMs({ ...waitingUntil(null), state: 'running' }, now)).toBe(2000);
      expect(readPollMs({ ...waitingUntil('2026-12-19T15:00:00Z'), state: 'queued' }, now)).toBe(2000);
    });

    it('asks once a minute while a read waits long', () => {
      expect(WAITING_POLL_MS).toBe(60_000);
      expect(readPollMs(waitingUntil('2026-12-19T15:00:00Z'), now)).toBe(60_000);
      expect(readPollMs(waitingUntil('2026-12-19T12:01:00Z'), now)).toBe(60_000);
    });

    it('asks at the moment a read goes on when that comes sooner, and every 2 s once it is past', () => {
      expect(readPollMs(waitingUntil('2026-12-19T12:00:59.999Z'), now)).toBe(59_999);
      expect(readPollMs(waitingUntil('2026-12-19T12:00:02.001Z'), now)).toBe(2001);
      expect(readPollMs(waitingUntil('2026-12-19T12:00:01Z'), now)).toBe(2000);
      expect(readPollMs(waitingUntil('2026-12-19T11:59:00Z'), now)).toBe(2000);
    });

    it('asks once a minute while a read waits without a moment it can read', () => {
      expect(readPollMs(waitingUntil(null), now)).toBe(60_000);
      expect(readPollMs(waitingUntil('soon'), now)).toBe(60_000);
    });
  });
});
