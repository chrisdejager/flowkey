import { HttpErrorResponse, HttpHeaders } from '@angular/common/http';
import { errorCodeOf, requestIdOf } from './request-id';

describe('requestIdOf', () => {
  it('is null for anything but an HTTP error', () => {
    expect(requestIdOf(new Error('offline'))).toBeNull();
    expect(requestIdOf({ requestId: 'abc-123' })).toBeNull();
  });

  it('prefers the body over the header', () => {
    const failure = new HttpErrorResponse({
      error: { error: 'not_found', requestId: 'body-1' },
      headers: new HttpHeaders({ 'X-Request-Id': 'header-1' }),
      status: 404,
    });

    expect(requestIdOf(failure)).toBe('body-1');
  });

  it('uses the header when the body is not an API error', () => {
    for (const error of [null, 'Bad Gateway', { error: 'x' }, { requestId: 7 }]) {
      const failure = new HttpErrorResponse({ error, headers: new HttpHeaders({ 'X-Request-Id': 'header-1' }), status: 502 });

      expect(requestIdOf(failure)).toBe('header-1');
    }
  });

  it('is null when neither has one', () => {
    expect(requestIdOf(new HttpErrorResponse({ error: null, status: 0 }))).toBeNull();
  });
});

describe('errorCodeOf', () => {
  it('is the code of an API error body', () => {
    expect(errorCodeOf(new HttpErrorResponse({ error: { error: 'change_refused', requestId: 'r-1' }, status: 409 }))).toBe('change_refused');
  });

  it('is null for anything but an HTTP error with a string code', () => {
    expect(errorCodeOf({ error: { error: 'change_refused' } })).toBeNull();
    for (const error of [null, 'change_refused', { error: 7 }, { requestId: 'r-1' }]) {
      expect(errorCodeOf(new HttpErrorResponse({ error, status: 409 }))).toBeNull();
    }
  });
});
