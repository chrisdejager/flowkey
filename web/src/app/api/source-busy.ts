import { HttpErrorResponse } from '@angular/common/http';
import { IndexStatus, LibraryReadStatus } from './types';

const MINUTE_MS = 60_000;
const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

/**
 * The moment a busy source named for asking again: `retryAt` of a 503 `source_unavailable` (Spotify blocks Flowkey
 * until then, Shared\UI\ApiExceptionSubscriber), or null when it named none.
 */
export function retryAtOf(failure: unknown): Date | null {
  if (!(failure instanceof HttpErrorResponse)) {
    return null;
  }
  const body: unknown = failure.error;
  if (typeof body !== 'object' || body === null || !('error' in body) || body.error !== 'source_unavailable' || !('retryAt' in body) || typeof body.retryAt !== 'string') {
    return null;
  }
  return momentOf(body.retryAt);
}

/**
 * What the DJ reads when Spotify limits Flowkey until a moment: the time on their clock, rounded up to the minute so it
 * is never early, with the date when it is not today.
 */
export function limitedText(retryAt: Date, now: Date = new Date()): string {
  return `Spotify is limiting Flowkey right now; try again after ${momentText(retryAt, now)}.`;
}

/**
 * What the sidebar says while a library read waits: why (Spotify asks Flowkey to wait, or the reads used their daily
 * budget) and when it goes on, on the DJ's clock as `limitedText` names it; null for a read that does not wait, or none
 * (no answer yet).
 */
export function waitingText(read: LibraryReadStatus | null, now: Date = new Date()): string | null {
  if (read?.state !== 'waiting' || read.resumesAt === null) {
    return null;
  }
  const resumesAt = momentOf(read.resumesAt);
  if (resumesAt === null) {
    return null;
  }
  const why = read.waitReason === 'budget' ? 'Daily Spotify budget used' : 'Spotify asks Flowkey to wait';
  return `${why}; reading goes on at ${momentText(resumesAt, now)}.`;
}

/** What stands after the count of tracks with a key and BPM while more are looked up, or until when that waits; null when it does neither. */
export function lookupText(lookup: IndexStatus['lookup'], now: Date = new Date()): string | null {
  if (lookup.state === 'idle') {
    return null;
  }
  const resumesAt = momentOf(String(lookup.resumesAt));
  return lookup.state === 'waiting' && resumesAt !== null ? `goes on at ${momentText(resumesAt, now)}` : 'looking up';
}

function momentOf(iso: string): Date | null {
  const moment = new Date(iso);
  return Number.isNaN(moment.getTime()) ? null : moment;
}

function momentText(at: Date, now: Date): string {
  const minute = new Date(Math.ceil(at.getTime() / MINUTE_MS) * MINUTE_MS);
  const time = `${twoDigits(minute.getHours())}:${twoDigits(minute.getMinutes())}`;
  return minute.toDateString() === now.toDateString() ? time : `${time} on ${minute.getDate()} ${MONTHS[minute.getMonth()]}`;
}

function twoDigits(value: number): string {
  return String(value).padStart(2, '0');
}
