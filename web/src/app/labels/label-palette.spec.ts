import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { LabelPalette } from './label-palette';

describe('LabelPalette', () => {
  let palette: LabelPalette;
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [provideHttpClient(), provideHttpClientTesting()] });
    palette = TestBed.inject(LabelPalette);
    http = TestBed.inject(HttpTestingController);
  });

  it('knows no label before it has loaded', () => {
    expect(palette.indexOf('Flowing')).toBe(-1);
    expect(palette.labels()).toEqual([]);
  });

  it('gives each label its place in their order once loaded', async () => {
    const loading = palette.load();
    http.expectOne('/api/labels').flush([
      { id: 'l-1', name: 'Lyrisch', playlists: [] },
      { id: 'l-2', name: 'Flowing', playlists: [] },
    ]);
    await loading;

    expect([palette.indexOf('Lyrisch'), palette.indexOf('Flowing'), palette.indexOf('Chaos')]).toEqual([0, 1, -1]);
    expect(palette.labels()).toEqual([
      { id: 'l-1', name: 'Lyrisch' },
      { id: 'l-2', name: 'Flowing' },
    ]);
  });

  it('stays quiet and neutral when the labels cannot be loaded', async () => {
    const loading = palette.load();
    http.expectOne('/api/labels').flush(null, { status: 502, statusText: 'Bad Gateway' });
    await loading;

    expect(palette.indexOf('Flowing')).toBe(-1);
    expect(palette.labels()).toEqual([]);
  });
});
