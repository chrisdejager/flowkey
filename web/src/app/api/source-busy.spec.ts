import { HttpErrorResponse } from '@angular/common/http';
import { LibraryReadStatus } from './types';
import { limitedText, lookupText, retryAtOf, waitingText } from './source-busy';

describe('retryAtOf', () => {
  it('is the moment a busy source named', () => {
    const failure = new HttpErrorResponse({ error: { error: 'source_unavailable', requestId: 'r-1', retryAt: '2026-12-19T13:30:00+00:00' }, status: 503 });

    expect(retryAtOf(failure)?.toISOString()).toBe('2026-12-19T13:30:00.000Z');
  });

  it('is null when the source named no moment, or for any other failure', () => {
    for (const failure of [
      new HttpErrorResponse({ error: { error: 'source_unavailable', requestId: 'r-1' }, status: 503 }),
      new HttpErrorResponse({ error: { error: 'source_unavailable', requestId: 'r-1', retryAt: 'soon' }, status: 503 }),
      new HttpErrorResponse({ error: { error: 'source_unavailable', requestId: 'r-1', retryAt: 1766151000 }, status: 503 }),
      new HttpErrorResponse({ error: { error: 'playlist_changed', requestId: 'r-1', retryAt: '2026-12-19T13:30:00+00:00' }, status: 409 }),
      new HttpErrorResponse({ error: 'Service Unavailable', status: 503 }),
      new HttpErrorResponse({ error: null, status: 0 }),
      new Error('offline'),
      { error: { error: 'source_unavailable', requestId: 'r-1', retryAt: '2026-12-19T13:30:00+00:00' }, status: 503 },
    ]) {
      expect(retryAtOf(failure)).toBeNull();
    }
  });
});

describe('limitedText', () => {
  // Built from the DJ's local time, so the expectations hold in every time zone.
  const now = new Date(2026, 11, 19, 12, 15, 0);

  it('names the time on their clock', () => {
    expect(limitedText(new Date(2026, 11, 19, 14, 30, 0), now)).toBe('Spotify is limiting Flowkey right now; try again after 14:30.');
    expect(limitedText(new Date(2026, 11, 19, 9, 5, 0), now)).toBe('Spotify is limiting Flowkey right now; try again after 09:05.');
  });

  it('rounds up to the next minute, so the time named is never early', () => {
    expect(limitedText(new Date(2026, 11, 19, 14, 30, 1), now)).toBe('Spotify is limiting Flowkey right now; try again after 14:31.');
  });

  it('adds the date when the moment is not today', () => {
    expect(limitedText(new Date(2026, 11, 20, 14, 30, 0), now)).toBe('Spotify is limiting Flowkey right now; try again after 14:30 on 20 Dec.');
    expect(limitedText(new Date(2026, 11, 19, 23, 59, 30), now)).toBe('Spotify is limiting Flowkey right now; try again after 00:00 on 20 Dec.');
    expect(limitedText(new Date(2027, 0, 2, 8, 0, 0), now)).toBe('Spotify is limiting Flowkey right now; try again after 08:00 on 2 Jan.');
  });

  it('compares with the time now unless told otherwise', () => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date(2026, 11, 20, 9, 0, 0));
    try {
      expect(limitedText(new Date(2026, 11, 20, 14, 30, 0))).toBe('Spotify is limiting Flowkey right now; try again after 14:30.');
    } finally {
      vi.useRealTimers();
    }
  });
});

describe('waitingText', () => {
  const now = new Date(2026, 11, 19, 12, 15, 0);
  const read = (state: LibraryReadStatus['state'], resumesAt: string | null, waitReason: LibraryReadStatus['waitReason'] = state === 'waiting' ? 'source_busy' : null): LibraryReadStatus => ({
    state,
    playlistsDone: 120,
    playlistsTotal: 10000,
    playlistsListed: 10000,
    likedSongs: false,
    finishedAt: null,
    error: null,
    resumesAt,
    waitReason,
  });

  it('says until when Spotify asks a read to wait, on their clock', () => {
    expect(waitingText(read('waiting', new Date(2026, 11, 19, 14, 30, 0).toISOString()), now)).toBe('Spotify asks Flowkey to wait; reading goes on at 14:30.');
    expect(waitingText(read('waiting', new Date(2026, 11, 19, 14, 30, 1).toISOString()), now)).toBe('Spotify asks Flowkey to wait; reading goes on at 14:31.');
  });

  it('says when a read that used its daily budget goes on', () => {
    expect(waitingText(read('waiting', new Date(2026, 11, 19, 14, 30, 1).toISOString(), 'budget'), now)).toBe('Daily Spotify budget used; reading goes on at 14:31.');
    expect(waitingText(read('waiting', new Date(2026, 11, 20, 12, 7, 49).toISOString(), 'budget'), now)).toBe('Daily Spotify budget used; reading goes on at 12:08 on 20 Dec.');
  });

  it('adds the date when the read goes on another day', () => {
    expect(waitingText(read('waiting', new Date(2026, 11, 20, 8, 0, 0).toISOString()), now)).toBe('Spotify asks Flowkey to wait; reading goes on at 08:00 on 20 Dec.');
  });

  it('is null for a read that does not wait, or names no moment, and before the first answer', () => {
    expect(waitingText(null, now)).toBeNull();
    expect(waitingText(read('running', null), now)).toBeNull();
    expect(waitingText(read('running', '2026-12-19T13:30:00Z'), now)).toBeNull();
    expect(waitingText(read('waiting', null), now)).toBeNull();
    expect(waitingText(read('waiting', 'soon'), now)).toBeNull();
  });

  it('compares with the time now unless told otherwise', () => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date(2026, 11, 20, 9, 0, 0));
    try {
      expect(waitingText(read('waiting', new Date(2026, 11, 20, 14, 30, 0).toISOString()))).toBe('Spotify asks Flowkey to wait; reading goes on at 14:30.');
    } finally {
      vi.useRealTimers();
    }
  });
});

describe('lookupText', () => {
  const now = new Date(2026, 11, 29, 12, 0);

  it('says nothing while nothing is looked up', () => {
    expect(lookupText({ state: 'idle', resumesAt: null }, now)).toBeNull();
  });

  it('says that key and BPM are looked up', () => {
    expect(lookupText({ state: 'looking_up', resumesAt: null }, now)).toBe('looking up');
    expect(lookupText({ state: 'looking_up', resumesAt: new Date(2026, 11, 29, 14, 30).toISOString() }, now)).toBe('looking up');
  });

  it('says when a lookup that waits goes on, with the date when not today', () => {
    expect(lookupText({ state: 'waiting', resumesAt: new Date(2026, 11, 29, 14, 30).toISOString() }, now)).toBe('goes on at 14:30');
    expect(lookupText({ state: 'waiting', resumesAt: new Date(2026, 11, 30, 2, 5).toISOString() }, now)).toBe('goes on at 02:05 on 30 Dec');
    expect(lookupText({ state: 'waiting', resumesAt: 'soon' }, now)).toBe('looking up');
  });
});
