import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { ActivatedRouteSnapshot, RouterStateSnapshot, UrlTree, provideRouter } from '@angular/router';
import { sessionGuard } from './session.guard';

describe('sessionGuard', () => {
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting()] });
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  const guard = (): Promise<unknown> =>
    TestBed.runInInjectionContext(
      () => sessionGuard({} as ActivatedRouteSnapshot, {} as RouterStateSnapshot) as Promise<unknown>,
    );

  const target = (result: unknown): string => (result instanceof UrlTree ? result.toString() : String(result));

  it('sends the DJ to /login when nobody is logged in', async () => {
    const result = guard();
    http.expectOne('/api/me').flush({ error: 'not_logged_in', requestId: 'r-1' }, { status: 401, statusText: 'Unauthorized' });

    expect(target(await result)).toBe('/login');
  });

  it('lets the DJ through once the DJ is known, while their first read runs too, and then without asking again', async () => {
    const first = guard();
    http.expectOne('/api/me').flush({ name: 'Test DJ', testData: true, demo: false });
    expect(await first).toBe(true);

    expect(await guard()).toBe(true);
    http.expectNone('/api/me');
  });

  it('lets the DJ through when /api/me fails otherwise, so the screen shows the failure', async () => {
    const result = guard();
    http.expectOne('/api/me').flush({ error: 'boom', requestId: 'r-2' }, { status: 500, statusText: 'Server Error' });

    expect(await result).toBe(true);
  });
});
