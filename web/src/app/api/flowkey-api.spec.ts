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

  it('searches her library for a playlist, the query as she typed it', async () => {
    const found = { tracks: [], total: 0 };
    const asked = api.libraryTracks('p 1', '100% nomad');

    const request = http.expectOne((candidate) => candidate.url === '/api/playlists/p%201/library-tracks');
    expect(request.request.method).toBe('GET');
    expect(request.request.params.get('q')).toBe('100% nomad');
    request.flush(found);

    expect(await asked).toEqual(found);
  });

  it('asks where the source of the running version is', async () => {
    const about = { sourceUrl: 'https://example.org/flowkey', commit: 'local' };
    const asked = api.about();

    http.expectOne('/api/about').flush(about);

    expect(await asked).toEqual(about);
  });
});
