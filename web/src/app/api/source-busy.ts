import { HttpErrorResponse } from '@angular/common/http';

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
  const retryAt = new Date(body.retryAt);
  return Number.isNaN(retryAt.getTime()) ? null : retryAt;
}

/**
 * What she reads when Spotify limits Flowkey until a moment: the time on her clock, rounded up to the minute so it is
 * never early, with the date when it is not today.
 */
export function limitedText(retryAt: Date, now: Date = new Date()): string {
  return `Spotify is limiting Flowkey right now; try again after ${momentText(retryAt, now)}.`;
}

function momentText(at: Date, now: Date): string {
  const minute = new Date(Math.ceil(at.getTime() / MINUTE_MS) * MINUTE_MS);
  const time = `${twoDigits(minute.getHours())}:${twoDigits(minute.getMinutes())}`;
  return minute.toDateString() === now.toDateString() ? time : `${time} on ${minute.getDate()} ${MONTHS[minute.getMonth()]}`;
}

function twoDigits(value: number): string {
  return String(value).padStart(2, '0');
}
