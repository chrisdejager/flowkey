import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { PlayableTrack, PlayerSnapshot, SyncedTrack } from '../api/types';
import { IDLE } from '../index/index.testing';
import { PlayerBarComponent } from './player-bar.component';
import { PlayerStore } from './player.store';

/** The player bar on a fake clock: what the DJ sees and which requests their clicks send. */
describe('PlayerBarComponent', () => {
  let fixture: ComponentFixture<PlayerBarComponent>;
  let store: PlayerStore;
  let http: HttpTestingController;

  const trackD: PlayableTrack = { recordingId: 'rec-d', title: 'Track D', artists: ['Mika Holm', 'Lune'], key: '8A', bpm: 111.6, bpmFactor: 1, durationMs: 221_000, source: 'fake', reference: 'ref d/1', inLibrary: true };

  beforeEach(async () => {
    vi.useFakeTimers();
    TestBed.configureTestingModule({ providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting()] });
    fixture = TestBed.createComponent(PlayerBarComponent);
    store = TestBed.inject(PlayerStore);
    http = TestBed.inject(HttpTestingController);
    await settle();
  });

  afterEach(() => {
    http.verify();
    vi.useRealTimers();
  });

  const root = (): HTMLElement => fixture.nativeElement as HTMLElement;
  const text = (selector: string): string => (root().querySelector(selector)?.textContent ?? '').replace(/\s+/g, ' ').trim();
  const button = (label: string): HTMLButtonElement => root().querySelector<HTMLButtonElement>(`button[aria-label="${label}"]`)!;
  const range = (): HTMLInputElement => root().querySelector<HTMLInputElement>('input[type=range]')!;

  /** Lets the answers and their continuations run (no clock moves), then renders. */
  async function settle(): Promise<void> {
    await vi.advanceTimersByTimeAsync(0);
    TestBed.tick();
    await fixture.whenStable();
  }

  async function answer(url: string, expectedBody: unknown): Promise<void> {
    const request = http.expectOne({ method: 'POST', url });
    expect(request.request.body).toEqual(expectedBody);
    request.flush(null, { status: 204, statusText: 'No Content' });
    await settle();
  }

  async function startTrack(atMs = 0): Promise<void> {
    void store.play(trackD, atMs);
    await answer('/api/commands/play', { source: 'fake', reference: 'ref d/1', positionMs: atMs });
  }

  async function tickFor(ms: number): Promise<void> {
    await vi.advanceTimersByTimeAsync(ms);
    await settle();
  }

  const nothing: PlayerSnapshot = { state: 'nothing', positionMs: 0, track: null, playlist: null, device: null };
  const snapshot = (state: 'playing' | 'paused'): PlayerSnapshot => ({
    state,
    positionMs: 84_000,
    track: { recordingId: 'rec-c', title: 'Copper Wire', artists: ['Nordvik Collective'], key: '9A', bpm: 104, bpmFactor: 1, durationMs: 221_000, source: 'fake', reference: 'ref-c', inLibrary: true },
    playlist: null,
    device: null,
  });

  /** Spotify's answer to the bar's one question after focus came back. */
  async function spotifyAnswers(answer: PlayerSnapshot): Promise<void> {
    http.expectOne({ method: 'GET', url: '/api/player?reason=focus' }).flush(answer);
    await settle();
  }

  const blur = async (): Promise<void> => {
    window.dispatchEvent(new Event('blur'));
    await settle();
  };
  const focus = async (): Promise<void> => {
    window.dispatchEvent(new Event('focus'));
    await settle();
  };

  it('is not there before anything was played', () => {
    expect(root().querySelector('footer')).toBeNull();
  });

  it('pinned (the set screen), it is there before anything was played: greyed out, every control disabled', async () => {
    fixture.componentRef.setInput('pinned', true);
    await settle();

    expect(root().querySelector('footer')?.classList.contains('idle')).toBe(true);
    expect(text('.now .title')).toBe('Nothing playing');
    expect(text('.now .sub')).toBe('Play a track from a list.');
    expect(button('Back 10 seconds').disabled).toBe(true);
    expect(button('Play').disabled).toBe(true);
    expect(button('Forward 10 seconds').disabled).toBe(true);
    expect(range().disabled).toBe(true);
    expect(range().max).toBe('0');
    expect(Array.from(root().querySelectorAll('.time'), (time) => time.textContent)).toEqual(['0:00', '0:00']);
    expect(root().querySelector('.state')).toBeNull();
  });

  it('pinned before anything was played, the device button works and is not greyed: the DJ can choose where the first play goes', async () => {
    fixture.componentRef.setInput('pinned', true);
    await settle();

    expect(button('Choose a device to play on').disabled).toBe(false);
    expect(getComputedStyle(root().querySelector('.tools')!).opacity).toBe('1');
  });

  it('pinned, a played track lights the bar up and its controls work', async () => {
    fixture.componentRef.setInput('pinned', true);
    await startTrack();

    expect(root().querySelector('footer')?.classList.contains('idle')).toBe(false);
    expect(text('.title')).toBe('Track D');
    expect(button('Pause').disabled).toBe(false);
    expect(button('Back 10 seconds').disabled).toBe(false);
    expect(range().disabled).toBe(false);
  });

  it('pinned, a refused first play shows the message above the disabled controls', async () => {
    fixture.componentRef.setInput('pinned', true);
    void store.play(trackD, 0);
    http.expectOne('/api/commands/play').flush({ error: 'no_active_device', requestId: 'r-1' }, { status: 409, statusText: 'Conflict' });
    await settle();

    expect(text('.alert')).toContain('No active Spotify device.');
    expect(button('Play').disabled).toBe(true);
    expect(text('.now .title')).toBe('Nothing playing');
    expect(text('.now .sub')).toBe('Play a track from a list.');
  });

  it('shows title, artists, key and BPM, the elapsed time and the duration of the track that plays', async () => {
    await startTrack(30_000);

    expect(text('.title')).toBe('Track D');
    expect(text('.now .sub')).toBe('Mika Holm, Lune · 8A · 112 BPM');
    expect(root().querySelectorAll('.time').length).toBe(2);
    expect(text('.prog .time:first-child')).toBe('0:30');
    expect(text('.prog .time:last-child')).toBe('3:41');
    expect(range().max).toBe('221000');
    expect(range().value).toBe('30000');
    expect(button('Pause')).toBeTruthy();
  });

  it('marks a BPM the DJ corrected, as every list does', async () => {
    void store.play({ ...trackD, bpm: 223.2, bpmFactor: 2 }, 0);
    await answer('/api/commands/play', { source: 'fake', reference: 'ref d/1', positionMs: 0 });

    expect(text('.now .sub')).toBe('Mika Holm, Lune · 8A · 223 BPM');
    expect(root().querySelector('.now app-bpm .marker')?.getAttribute('aria-label')).toBe('corrected ×2 from 112');
  });

  it('shows "–" for the key and the BPM it does not know, as every list does', async () => {
    void store.play({ ...trackD, key: null, bpm: null }, 0);
    await answer('/api/commands/play', { source: 'fake', reference: 'ref d/1', positionMs: 0 });
    expect(text('.now .sub')).toBe('Mika Holm, Lune · – · – BPM');
  });

  it('counts the progress locally: 30 seconds after the start it shows 0:30 and sent nothing', async () => {
    await startTrack();
    await tickFor(30_000);

    expect(text('.prog .time:first-child')).toBe('0:30');
    expect(range().value).toBe('30000');
    http.verify();
  });

  it('pauses with the pause button and resumes from there with the same button', async () => {
    await startTrack();
    await tickFor(12_000);

    button('Pause').click();
    await answer('/api/commands/pause', {});
    expect(button('Play')).toBeTruthy();
    expect(button('Back 10 seconds').disabled).toBe(false);
    expect(button('Forward 10 seconds').disabled).toBe(false);
    expect(range().disabled).toBe(false);
    await tickFor(5_000);
    expect(text('.prog .time:first-child')).toBe('0:12');

    button('Play').click();
    await answer('/api/commands/resume', {});
    await tickFor(1_000);
    expect(text('.prog .time:first-child')).toBe('0:13');
  });

  it('skips 10 seconds forward: 1:20 becomes 1:30', async () => {
    await startTrack();
    await tickFor(80_000);
    expect(text('.prog .time:first-child')).toBe('1:20');

    button('Forward 10 seconds').click();
    await answer('/api/commands/seek', { positionMs: 90_000 });

    expect(text('.prog .time:first-child')).toBe('1:30');
  });

  it('skips 10 seconds back', async () => {
    await startTrack();
    await tickFor(80_000);

    button('Back 10 seconds').click();
    await answer('/api/commands/seek', { positionMs: 70_000 });

    expect(text('.prog .time:first-child')).toBe('1:10');
  });

  it('seeks when the DJ lets go of the progress bar, and only then', async () => {
    await startTrack();
    await tickFor(1_000);

    range().value = '165000';
    range().dispatchEvent(new Event('input'));
    await settle();
    expect(text('.prog .time:first-child')).toBe('2:45');
    await tickFor(2_000);
    expect(range().value).toBe('165000');
    http.verify();

    range().dispatchEvent(new Event('change'));
    await answer('/api/commands/seek', { positionMs: 165_000 });

    expect(range().value).toBe('165000');
    await tickFor(1_000);
    expect(text('.prog .time:first-child')).toBe('2:46');
  });

  it('greys out at the end of the track, still showing it, also while it asks Spotify what plays now, and offers to play it again from the start', async () => {
    await startTrack();
    await tickFor(221_000);

    const atTheEnd = http.expectOne({ method: 'GET', url: '/api/player?reason=track_end' });
    expect(root().querySelector('footer')!.classList.contains('ended')).toBe(true);
    expect(root().querySelector('footer')!.classList.contains('frozen')).toBe(false);
    expect(text('.state')).toBe('Played to its end');
    atTheEnd.flush(nothing);
    await settle();

    expect(root().querySelector('footer')!.classList.contains('ended')).toBe(true);
    expect(text('.title')).toBe('Track D');
    expect(text('.state')).toBe('Played to its end');
    expect(text('.prog .time:first-child')).toBe('3:41');
    expect(range().disabled).toBe(true);
    expect(button('Back 10 seconds').disabled).toBe(true);
    expect(button('Forward 10 seconds').disabled).toBe(true);
    expect(root().querySelector('button[aria-label="Play"]')).toBeNull();
    const again = button('Play again from the start');
    expect(again.disabled).toBe(false);
    expect(again.querySelector('svg.restart')).not.toBeNull();
    http.verify();

    again.click();
    await answer('/api/commands/play', { source: 'fake', reference: 'ref d/1', positionMs: 0 });
    expect(root().querySelector('footer')!.classList.contains('ended')).toBe(false);
    expect(text('.state')).toBe('');
    expect(button('Pause')).not.toBeNull();
  });

  it('shows the plain play icon, not the restart one, while paused', async () => {
    await startTrack();
    button('Pause').click();
    await answer('/api/commands/pause', {});

    expect(button('Play').querySelector('svg.restart')).toBeNull();
    expect(root().querySelector('footer')!.classList.contains('ended')).toBe(false);
  });

  it('turns grey and freezes when the app loses focus, with its controls off and no request', async () => {
    await startTrack();
    await tickFor(30_000);

    await blur();
    await tickFor(60_000);

    expect(root().querySelector('footer')?.classList.contains('frozen')).toBe(true);
    expect(text('.prog .time:first-child')).toBe('0:30');
    expect(text('.state')).toBe('Frozen');
    expect(button('Play').disabled).toBe(true);
    expect(button('Back 10 seconds').disabled).toBe(true);
    expect(button('Forward 10 seconds').disabled).toBe(true);
    expect(range().disabled).toBe(true);
    expect(button('Choose a device to play on').disabled).toBe(true);
    http.verify();
  });

  it('says "Checking Spotify…" in the frozen look when focus is back, until Spotify answers', async () => {
    await startTrack();
    await tickFor(30_000);
    await blur();

    await focus();

    expect(root().querySelector('footer')?.classList.contains('frozen')).toBe(true);
    expect(text('.state')).toBe('Checking Spotify…');
    expect(text('.prog .time:first-child')).toBe('0:30');
    expect(button('Play').disabled).toBe(true);
    expect(button('Forward 10 seconds').disabled).toBe(true);
    expect(range().disabled).toBe(true);
    await spotifyAnswers(nothing);
  });

  it('shows the track Spotify plays at its position, counting on', async () => {
    await startTrack();
    await blur();
    await focus();

    await spotifyAnswers(snapshot('playing'));
    await tickFor(1_000);

    expect(root().querySelector('footer')?.classList.contains('frozen')).toBe(false);
    expect(text('.title')).toBe('Copper Wire');
    expect(text('.now .sub')).toBe('Nordvik Collective · 9A · 104 BPM');
    expect(text('.prog .time:first-child')).toBe('1:25');
    expect(text('.prog .time:last-child')).toBe('3:41');
    expect(text('.state')).toBe('');
    expect(button('Pause').disabled).toBe(false);
    expect(root().querySelector('.from')).toBeNull();
  });

  it('says which playlist of theirs Spotify plays it from, under the artist line, linking to it with the track to select', async () => {
    await startTrack();
    await blur();
    await focus();

    await spotifyAnswers({ ...snapshot('playing'), playlist: { id: 'p-2', name: 'Perjantaitanssit 12.12.2025' } });

    const from = root().querySelector<HTMLAnchorElement>('.now a.from');
    expect(from?.textContent.trim()).toBe('from Perjantaitanssit 12.12.2025');
    expect(from?.getAttribute('href')).toBe('/set/p-2?select=fake:ref-c');
  });

  it('says no playlist for a track Flowkey played in one until Spotify says it plays from it', async () => {
    void store.play({ ...trackD, playlistId: 'p-1' });
    await answer('/api/commands/play', { source: 'fake', reference: 'ref d/1', positionMs: 0, playlistId: 'p-1' });

    expect(root().querySelector('.from')).toBeNull();
  });

  it('shows the device Spotify plays on by its kind, labelled and titled with its name', async () => {
    await startTrack();
    await blur();
    await focus();

    await spotifyAnswers({ ...snapshot('playing'), device: { id: 'phone-2', name: 'DJ phone', kind: 'phone', takesVolume: false, volumePercent: null } });

    expect(button('Play on: DJ phone').title).toBe('Play on: DJ phone');
    expect(button('Play on: DJ phone').disabled).toBe(false);
    expect(root().querySelector('.tools svg')?.getAttribute('data-kind')).toBe('phone');
    expect(button('This device sets its own volume').classList).toContain('own');
  });

  it('has the volume button of the device it plays on next to the device button, frozen with the bar', async () => {
    fixture.componentRef.setInput('pinned', true);
    await settle();
    expect(button('Volume').disabled).toBe(true);
    await blur();
    await focus();
    await spotifyAnswers({ ...snapshot('playing'), device: { id: 'laptop-1', name: 'DJ laptop', kind: 'computer', takesVolume: true, volumePercent: 70 } });

    expect(button('Volume 70%').disabled).toBe(false);
    expect(Array.from(root().querySelectorAll('.tools button'), (tool) => tool.getAttribute('aria-label'))).toEqual(['Play on: DJ laptop', 'Volume 70%']);

    await blur();
    expect(button('Volume 70%').disabled).toBe(true);
  });

  it('says "Paused" when Spotify has it paused', async () => {
    await startTrack();
    await blur();
    await focus();

    await spotifyAnswers(snapshot('paused'));

    expect(text('.state')).toBe('Paused');
    expect(text('.prog .time:first-child')).toBe('1:24');
    expect(button('Play').disabled).toBe(false);
  });

  describe('a track not in their library', () => {
    const sundayBells: SyncedTrack = { title: 'Sunday Bells', artists: ['Ama Lindqvist', 'Oro'], durationMs: 305_000, source: 'fake', reference: 'ref-s', inLibrary: false };
    const localFile: SyncedTrack = { title: 'mix-intro.mp3', artists: [], durationMs: 60_000, source: null, reference: null, inLibrary: false };
    const plays = (track: SyncedTrack): PlayerSnapshot => ({ state: 'playing', positionMs: 48_000, track, playlist: null, device: null });

    /** Focus goes and comes back, and Spotify answers. */
    async function synced(answer: PlayerSnapshot): Promise<void> {
      await blur();
      await focus();
      await spotifyAnswers(answer);
    }

    it('says "Not in your library" instead of key and BPM, and its controls work', async () => {
      await synced(plays(sundayBells));

      expect(text('.title')).toBe('Sunday Bells');
      expect(text('.now .sub')).toBe('Ama Lindqvist, Oro · Not in your library');
      expect(root().querySelector('.now app-bpm')).toBeNull();
      expect(text('.prog .time:first-child')).toBe('0:48');
      expect(text('.prog .time:last-child')).toBe('5:05');
      expect(button('Pause').disabled).toBe(false);
      expect(button('Back 10 seconds').disabled).toBe(false);
      expect(range().disabled).toBe(false);
      button('Forward 10 seconds').click();
      await answer('/api/commands/seek', { positionMs: 58_000 });
      expect(text('.prog .time:first-child')).toBe('0:58');
    });

    it('adds it to the Liked songs with the heart, once, and asks the count again', async () => {
      await synced(plays(sundayBells));

      button('Add to your Liked songs').click();
      await answer('/api/commands/like-track', { source: 'fake', reference: 'ref-s' });
      http.expectOne('/api/index').flush({ tracks: 2, withKeyAndBpm: 1, lookup: IDLE });
      await settle();

      expect(text('.now .sub')).toBe('Ama Lindqvist, Oro · Added to your Liked songs');
      expect(button('Added to your Liked songs').getAttribute('aria-disabled')).toBe('true');
      button('Added to your Liked songs').click();
      await settle();

      await synced(plays({ ...sundayBells, title: 'Monday Bells', reference: 'ref-m' } as SyncedTrack));
      expect(text('.now .sub')).toBe('Ama Lindqvist, Oro · Not in your library');
    });

    it('asks to log in once more when the login does not allow it yet, and says so when Spotify refuses', async () => {
      await synced(plays(sundayBells));
      const refuse = async (error: string): Promise<void> => {
        button('Add to your Liked songs').click();
        http.expectOne('/api/commands/like-track').flush({ error }, { status: 409, statusText: 'Conflict' });
        await settle();
      };

      await refuse('permission_missing');
      expect(text('.alert')).toBe('Flowkey may not add to your Liked songs yet. Log in with Spotify once more to allow it.');
      expect(root().querySelector('.alert a')?.getAttribute('href')).toBe('/api/auth/login');
      await refuse('change_refused');
      expect(text('.alert')).toBe('Spotify did not add Sunday Bells to your Liked songs.');
      expect(text('.now .sub')).toBe('Ama Lindqvist, Oro · Not in your library');
    });

    it('has no heart for a local file, nor for a track of the library', async () => {
      await synced(plays(localFile));
      expect(root().querySelector('.like')).toBeNull();
      await store.like();

      await synced(snapshot('playing'));
      expect(root().querySelector('.like')).toBeNull();
      await store.like();
    });

    it('says only "Not in your library" for a local file without artists', async () => {
      await synced(plays(localFile));

      expect(text('.title')).toBe('mix-intro.mp3');
      expect(text('.now .sub')).toBe('Not in your library');
    });

    it('plays a stopped track that is not theirs again, by its reference', async () => {
      await synced(plays(sundayBells));
      await synced(nothing);

      expect(button('Play').disabled).toBe(false);
      button('Play').click();
      await answer('/api/commands/play', { source: 'fake', reference: 'ref-s', positionMs: 0 });
    });

    it('cannot play an episode or a local file again once it stopped: it has no reference', async () => {
      await synced(plays(localFile));
      await synced(nothing);

      expect(text('.state')).toBe('Stopped');
      expect(button('Play').disabled).toBe(true);
    });

    it('opens the playlist of theirs an episode or a local file plays from, with no track to select', async () => {
      await synced({ ...plays(localFile), playlist: { id: 'p-2', name: 'Intro mixes' } });

      const from = root().querySelector<HTMLAnchorElement>('.now a.from');
      expect(from?.textContent.trim()).toBe('from Intro mixes');
      expect(from?.getAttribute('href')).toBe('/set/p-2');
    });

    it('says there is no active device without a link to Spotify for an episode or a local file', async () => {
      await synced(plays(localFile));

      button('Pause').click();
      http.expectOne('/api/commands/pause').flush({ error: 'no_active_device', requestId: 'req-1' }, { status: 409, statusText: 'Conflict' });
      await settle();

      expect(text('.alert')).toBe('No active Spotify device. Open Spotify on one of your devices, then play again.');
      expect(root().querySelector('.alert a')).toBeNull();
    });
  });

  it('is stopped at 0:00 with its track when Spotify plays nothing', async () => {
    await startTrack();
    await tickFor(30_000);
    await blur();
    await focus();

    await spotifyAnswers(nothing);

    expect(root().querySelector('footer')?.classList.contains('frozen')).toBe(false);
    expect(text('.state')).toBe('Stopped');
    expect(text('.prog .time:first-child')).toBe('0:00');
    expect(text('.title')).toBe('Track D');
  });

  it('waits for the answer of a command: no second click', async () => {
    await startTrack();

    button('Pause').click();
    await settle();
    expect(button('Pause').disabled).toBe(true);
    expect(button('Forward 10 seconds').disabled).toBe(true);
    expect(range().disabled).toBe(true);
    await answer('/api/commands/pause', {});
  });

  it('says there is no active device, with a link that opens the track in Spotify, and plays nothing', async () => {
    void store.play(trackD);
    http.expectOne('/api/commands/play').flush({ error: 'no_active_device', requestId: 'req-1' }, { status: 409, statusText: 'Conflict' });
    await settle();

    expect(text('.alert')).toContain('No active Spotify device');
    const link = root().querySelector<HTMLAnchorElement>('.alert a');
    expect(link?.textContent?.trim()).toBe('Open Track D in Spotify');
    expect(link?.getAttribute('href')).toBe('https://open.spotify.com/track/ref%20d%2F1');
    expect(link?.target).toBe('_blank');
    expect(link?.rel).toBe('noopener');
    expect(root().querySelector('.controls')).toBeNull();
    expect(store.state()).toBe('stopped');
  });

  it('says when the chosen device is no longer there', async () => {
    await startTrack();
    void store.playOn({ id: 'gone', name: 'Old phone', kind: 'phone', takesVolume: false, volumePercent: null, active: false, takesCommands: true });
    http.expectOne('/api/commands/play-on').flush({ error: 'unknown_device', requestId: 'req-3' }, { status: 404, statusText: 'Not Found' });
    await settle();

    expect(text('.alert')).toBe('That device is no longer there. Open the device list and choose another one.');
    expect(text('.title')).toBe('Track D');
  });

  it('says when the device it plays on sets its own volume after all', async () => {
    await startTrack();
    await blur();
    await focus();
    await spotifyAnswers({ ...snapshot('playing'), device: { id: 'laptop-1', name: 'DJ laptop', kind: 'computer', takesVolume: true, volumePercent: 70 } });
    void store.setVolume(40);
    http.expectOne('/api/commands/set-volume').flush({ error: 'volume_not_allowed', requestId: 'req-6' }, { status: 409, statusText: 'Conflict' });
    await settle();

    expect(text('.alert')).toBe('This device sets its own volume. Change it on the device.');
    expect(button('This device sets its own volume').classList).toContain('own');
  });

  it('moves the focus from the volume slider to the device button when the device comes to set its own volume', async () => {
    document.body.appendChild(root());
    await startTrack();
    await blur();
    await focus();
    await spotifyAnswers({ ...snapshot('playing'), device: { id: 'laptop-1', name: 'DJ laptop', kind: 'computer', takesVolume: true, volumePercent: 70 } });
    button('Volume 70%').click();
    await settle();
    expect(document.activeElement).toBe(root().querySelector('.pop input[type=range]'));

    void store.sync('track_end');
    http.expectOne({ method: 'GET', url: '/api/player?reason=track_end' }).flush({ ...snapshot('playing'), device: { id: 'phone-2', name: 'DJ phone', kind: 'phone', takesVolume: false, volumePercent: null } });
    await settle();

    expect(root().querySelector('.pop')).toBeNull();
    expect(document.activeElement).toBe(button('Play on: DJ phone'));
    root().remove();
  });

  it('leaves the focus alone when the volume slider closes because the window lost it', async () => {
    document.body.appendChild(root());
    await startTrack();
    await blur();
    await focus();
    await spotifyAnswers({ ...snapshot('playing'), device: { id: 'laptop-1', name: 'DJ laptop', kind: 'computer', takesVolume: true, volumePercent: 70 } });
    button('Volume 70%').click();
    await settle();

    await blur();

    expect(root().querySelector('.pop')).toBeNull();
    expect(document.activeElement).not.toBe(button('Play on: DJ laptop'));
    root().remove();
  });

  it('says there is no active device without a link when the DJ chose a device before anything played', async () => {
    fixture.componentRef.setInput('pinned', true);
    void store.playOn({ id: 'phone-2', name: 'DJ phone', kind: 'phone', takesVolume: false, volumePercent: null, active: false, takesCommands: true });
    http.expectOne('/api/commands/play-on').flush({ error: 'no_active_device', requestId: 'req-4' }, { status: 409, statusText: 'Conflict' });
    await settle();

    expect(text('.alert')).toBe('No active Spotify device. Open Spotify on one of your devices, then play again.');
    expect(root().querySelector('.alert a')).toBeNull();
  });

  it('shows any other failure with its request id', async () => {
    void store.play(trackD);
    http.expectOne('/api/commands/play').flush({ error: 'boom', requestId: 'req-7' }, { status: 500, statusText: 'Server Error' });
    await settle();

    expect(text('.alert')).toBe('Could not control Spotify. Request id: req-7');
    expect(root().querySelector('.alert a')).toBeNull();
  });

  it('says until when Spotify limits Flowkey, with the request id', async () => {
    const retryAt = new Date();
    retryAt.setHours(23, 59, 0, 0);
    void store.play(trackD);
    http.expectOne('/api/commands/play').flush({ error: 'source_unavailable', requestId: 'req-8', retryAt: retryAt.toISOString() }, { status: 503, statusText: 'Service Unavailable' });
    await settle();

    expect(text('.alert')).toBe('Spotify is limiting Flowkey right now; try again after 23:59. Request id: req-8');
  });

  it('shows a failure without a request id', async () => {
    void store.play(trackD);
    http.expectOne('/api/commands/play').error(new ProgressEvent('error'));
    await settle();

    expect(text('.alert')).toBe('Could not control Spotify.');
  });

  it('keeps showing what plays when a later command fails', async () => {
    await startTrack();
    button('Pause').click();
    http.expectOne('/api/commands/pause').flush({ error: 'no_active_device', requestId: 'r' }, { status: 409, statusText: 'Conflict' });
    await settle();

    expect(text('.alert')).toContain('No active Spotify device');
    expect(text('.title')).toBe('Track D');
    expect(button('Pause')).toBeTruthy();
  });
});
