import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { LibraryTrack } from '../api/types';
import { PlayButtonComponent } from './play-button.component';
import { PlayerStore } from './player.store';

describe('PlayButtonComponent', () => {
  let fixture: ComponentFixture<PlayButtonComponent>;
  let http: HttpTestingController;

  const track: LibraryTrack = { recordingId: 'rec-d', title: 'Track D', artists: ['Mika Holm'], key: '8A', bpm: 112, bpmFactor: 1, durationMs: 200_000, source: 'fake', reference: 'ref-d' };

  beforeEach(async () => {
    TestBed.configureTestingModule({ providers: [provideHttpClient(), provideHttpClientTesting()] });
    fixture = TestBed.createComponent(PlayButtonComponent);
    fixture.componentRef.setInput('track', track);
    http = TestBed.inject(HttpTestingController);
    await fixture.whenStable();
  });

  afterEach(() => {
    http.verify();
    TestBed.inject(PlayerStore).freeze();
  });

  const button = (): HTMLButtonElement => (fixture.nativeElement as HTMLElement).querySelector('button')!;

  it('is named after its track', () => {
    expect(button().getAttribute('aria-label')).toBe('Play Track D');
  });

  it('plays the track from the start', async () => {
    button().click();

    const request = http.expectOne({ method: 'POST', url: '/api/commands/play' });
    expect(request.request.body).toStrictEqual({ source: 'fake', reference: 'ref-d', positionMs: 0 });
    await fixture.whenStable();
    expect(button().disabled).toBe(true);
    request.flush(null, { status: 204, statusText: 'No Content' });
    await new Promise((resolve) => setTimeout(resolve));
    await fixture.whenStable();
    expect(TestBed.inject(PlayerStore).track()).toEqual({ ...track, inLibrary: true });
    expect(button().disabled).toBe(false);
  });

  it('plays a track of a playlist in that playlist', async () => {
    fixture.componentRef.setInput('playlistId', 'p-1');
    await fixture.whenStable();

    button().click();

    const request = http.expectOne({ method: 'POST', url: '/api/commands/play' });
    expect(request.request.body).toStrictEqual({ source: 'fake', reference: 'ref-d', positionMs: 0, playlistId: 'p-1' });
    request.flush(null, { status: 204, statusText: 'No Content' });
    await new Promise((resolve) => setTimeout(resolve));
    expect(TestBed.inject(PlayerStore).track()).toEqual({ ...track, inLibrary: true, playlistId: 'p-1' });
  });
});
