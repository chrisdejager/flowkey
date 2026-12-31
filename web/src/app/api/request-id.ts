import { HttpErrorResponse } from '@angular/common/http';

/**
 * The request id of a failed API call, from the error body or else the X-Request-Id header (nginx sets it even
 * when PHP never answered), so the DJ can pass it on and the logs find the request (docs/debugging.md).
 */
export function requestIdOf(failure: unknown): string | null {
  if (!(failure instanceof HttpErrorResponse)) {
    return null;
  }
  const body: unknown = failure.error;
  if (typeof body === 'object' && body !== null && 'requestId' in body && typeof body.requestId === 'string') {
    return body.requestId;
  }
  return failure.headers.get('X-Request-Id');
}

/** The error code of a refused API call ({"error": …}), or null when the body has none. */
export function errorCodeOf(failure: unknown): string | null {
  if (!(failure instanceof HttpErrorResponse)) {
    return null;
  }
  const body: unknown = failure.error;
  return typeof body === 'object' && body !== null && 'error' in body && typeof body.error === 'string' ? body.error : null;
}
