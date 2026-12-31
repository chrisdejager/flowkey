import { HttpClient, provideHttpClient, withInterceptors } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { Router, provideRouter } from '@angular/router';
import { firstValueFrom } from 'rxjs';
import { notLoggedInInterceptor } from './not-logged-in.interceptor';

describe('notLoggedInInterceptor', () => {
  let http: HttpTestingController;
  let navigate: ReturnType<typeof vi.spyOn>;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [provideRouter([]), provideHttpClient(withInterceptors([notLoggedInInterceptor])), provideHttpClientTesting()],
    });
    http = TestBed.inject(HttpTestingController);
    navigate = vi.spyOn(TestBed.inject(Router), 'navigateByUrl').mockResolvedValue(true);
  });

  afterEach(() => http.verify());

  const call = (): Promise<unknown> => firstValueFrom(TestBed.inject(HttpClient).get('/api/playlists'));

  it('sends the DJ to /login on a 401 not_logged_in, and the caller still gets the failure', async () => {
    const answer = call();
    http.expectOne('/api/playlists').flush({ error: 'not_logged_in', requestId: 'r-1' }, { status: 401, statusText: 'Unauthorized' });

    await expect(answer).rejects.toMatchObject({ status: 401 });
    expect(navigate).toHaveBeenCalledExactlyOnceWith('/login');
  });

  it('lets another 401 through', async () => {
    const answer = call();
    http.expectOne('/api/playlists').flush({ error: 'other', requestId: 'r-2' }, { status: 401, statusText: 'Unauthorized' });

    await expect(answer).rejects.toMatchObject({ status: 401 });
    expect(navigate).not.toHaveBeenCalled();
  });

  it('lets not_logged_in with another status through', async () => {
    const answer = call();
    http.expectOne('/api/playlists').flush({ error: 'not_logged_in', requestId: 'r-3' }, { status: 403, statusText: 'Forbidden' });

    await expect(answer).rejects.toMatchObject({ status: 403 });
    expect(navigate).not.toHaveBeenCalled();
  });

  it('lets an answer through untouched', async () => {
    const answer = call();
    http.expectOne('/api/playlists').flush([]);

    expect(await answer).toEqual([]);
    expect(navigate).not.toHaveBeenCalled();
  });
});
