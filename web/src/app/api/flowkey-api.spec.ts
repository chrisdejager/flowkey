import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { FlowkeyApi } from './flowkey-api';

/** The calls no store makes; the others are covered in the specs of the stores that make them. */
describe('FlowkeyApi', () => {
  let api: FlowkeyApi;
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [provideHttpClient(), provideHttpClientTesting()] });
    api = TestBed.inject(FlowkeyApi);
    http = TestBed.inject(HttpTestingController);
  });

  it('asks for playlists by id in one request and gives the playlists in the answer', async () => {
    const asked = api.playlistsById(['p-1', 'p-2']);

    const request = http.expectOne((candidate) => candidate.url === '/api/playlists');
    expect(request.request.params.toString()).toBe('ids=p-1,p-2');
    request.flush({ items: [{ id: 'p-1' }, { id: 'p-2' }], total: 2 });

    expect((await asked).map((playlist) => playlist.id)).toEqual(['p-1', 'p-2']);
  });

  it('asks where the source of the running version is', async () => {
    const about = { sourceUrl: 'https://example.org/flowkey', commit: 'local' };
    const asked = api.about();

    http.expectOne('/api/about').flush(about);

    expect(await asked).toEqual(about);
  });
});
