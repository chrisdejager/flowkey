import { HttpErrorResponse, HttpHeaders } from '@angular/common/http';
import { requestIdOf } from './request-id';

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
