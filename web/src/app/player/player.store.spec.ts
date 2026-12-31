import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, TestRequest, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { ListedDevice, PlayableTrack, PlayerDevice, PlayerSnapshot, SyncedTrack } from '../api/types';
import { PlayerStore } from './player.store';

/** The player bar's state on a fake clock: vi fake timers move Date.now and the 250 ms tick together. */
describe('PlayerStore', () => {
  let store: PlayerStore;
  let http: HttpTestingController;

  const trackD: PlayableTrack = { recordingId: 'rec-d', title: 'Track D', artists: ['Mika Holm'], key: '8A', bpm: 112, bpmFactor: 1, durationMs: 200_000, source: 'fake', reference: 'ref-d', inLibrary: true };
  const trackE: PlayableTrack = { ...trackD, title: 'Track E', reference: 'ref-e', durationMs: 100_000 };

  beforeEach(() => {
    vi.useFakeTimers();
    TestBed.configureTestingModule({ providers: [provideHttpClient(), provideHttpClientTesting()] });
    store = TestBed.inject(PlayerStore);
    http = TestBed.inject(HttpTestingController);
    TestBed.tick();
  });

  afterEach(() => {
    http.verify();
    vi.useRealTimers();
  });

  /** Plays with the API answering 204. */
  async function playing(track: PlayableTrack = trackD, atMs = 0): Promise<void> {
    const playing = store.play(track, atMs);
    http.expectOne({ method: 'POST', url: '/api/commands/play' }).flush(null, { status: 204, statusText: 'No Content' });
    await playing;
  }

  async function answered(call: Promise<void>, url: string, expectedBody: unknown): Promise<void> {
    const request = http.expectOne({ method: 'POST', url });
    expect(request.request.body).toEqual(expectedBody);
    request.flush(null, { status: 204, statusText: 'No Content' });
    await call;
  }

  async function refused(call: Promise<void>, url: string, code: string): Promise<void> {
    http.expectOne({ method: 'POST', url }).flush({ error: code, requestId: 'req-9' }, { status: 409, statusText: 'Conflict' });
    await call;
  }

  const copper: SyncedTrack = { ...trackD, recordingId: 'rec-c', title: 'Copper Wire', reference: 'ref-c', durationMs: 221_000, inLibrary: true };
  const nothing: PlayerSnapshot = { state: 'nothing', positionMs: 0, track: null, playlist: null, device: null };
  const snapshot = (state: 'playing' | 'paused', positionMs: number): PlayerSnapshot => ({ state, positionMs, track: copper, playlist: null, device: null });

  /** The one question the bar asks when focus is back. */
  const question = (): TestRequest => http.expectOne({ method: 'GET', url: '/api/player?reason=focus' });

  /** Spotify's answer to the question on its way, then the store has applied it. */
  async function spotifyAnswers(answer: PlayerSnapshot, request: TestRequest = question()): Promise<void> {
    request.flush(answer);
    await vi.advanceTimersByTimeAsync(0);
  }

  /** The one question the bar asks when the track ran out on its clock. */
  const endQuestion = (): TestRequest => http.expectOne({ method: 'GET', url: '/api/player?reason=track_end' });

  /** Plays a track to its end on the bar's clock; Spotify answers the end's question: it stopped. */
  async function playedToItsEnd(track: PlayableTrack = trackE): Promise<void> {
    await playing(track);
    await vi.advanceTimersByTimeAsync(track.durationMs);
    await spotifyAnswers(nothing, endQuestion());
  }

  const blur = (): void => {
    window.dispatchEvent(new Event('blur'));
    TestBed.tick();
  };
  const focus = (): void => {
    window.dispatchEvent(new Event('focus'));
    TestBed.tick();
  };

  it('starts stopped without a track', () => {
    TestBed.resetTestingModule();
    TestBed.configureTestingModule({ providers: [provideHttpClient(), provideHttpClientTesting()] });
    store = TestBed.inject(PlayerStore);
    expect(store.state()).toBe('stopped');
    expect(store.track()).toBeNull();
    expect(store.positionMs()).toBe(0);
    expect(store.busy()).toBe(false);
    expect(store.error()).toBeNull();
  });

  describe('play', () => {
    it('plays a track of a playlist in that playlist', async () => {
      const inPlaylist: PlayableTrack = { ...trackD, playlistId: 'p-1' };
      await answered(store.play(inPlaylist, 30_000), '/api/commands/play', { source: 'fake', reference: 'ref-d', positionMs: 30_000, playlistId: 'p-1' });
      expect(store.track()).toEqual(inPlaylist);
    });

    it('sends no playlist for a track played on its own', async () => {
      const call = store.play(trackD);
      const request = http.expectOne({ method: 'POST', url: '/api/commands/play' });
      expect(request.request.body).toStrictEqual({ source: 'fake', reference: 'ref-d', positionMs: 0 });
      request.flush(null, { status: 204, statusText: 'No Content' });
      await call;
    });

    it('sends the source, the reference and the position, then shows the track playing from there', async () => {
      const call = store.play(trackD, 30_000);
      expect(store.busy()).toBe(true);
      await answered(call, '/api/commands/play', { source: 'fake', reference: 'ref-d', positionMs: 30_000 });

      expect(store.busy()).toBe(false);
      expect(store.state()).toBe('playing');
      expect(store.track()).toEqual(trackD);
      expect(store.positionMs()).toBe(30_000);
      expect(vi.getTimerCount()).toBe(1);
    });

    it('runs one clock, however often it starts', async () => {
      await playing(trackD);
      await playing(trackE);
      await playing(trackD);
      expect(vi.getTimerCount()).toBe(1);
    });

    it('starts at 0 when no position is given', async () => {
      const call = store.play(trackD);
      await answered(call, '/api/commands/play', { source: 'fake', reference: 'ref-d', positionMs: 0 });
      expect(store.positionMs()).toBe(0);
    });

    it('counts the progress itself: 30 seconds later it shows 0:30 and sent nothing more, no question to Spotify either until the end, and at most one more after it', async () => {
      await playing();

      await vi.advanceTimersByTimeAsync(30_000);

      expect(store.positionMs()).toBe(30_000);
      http.verify();
      await vi.advanceTimersByTimeAsync(170_000);
      await spotifyAnswers({ ...snapshot('playing', 199_600), track: { ...trackD, inLibrary: true } }, endQuestion());
      await vi.advanceTimersByTimeAsync(3_400);
      await spotifyAnswers({ ...snapshot('playing', 199_900), track: { ...trackD, inLibrary: true } }, endQuestion());
      await vi.advanceTimersByTimeAsync(60_000);
      http.verify();
    });

    it('does not move before the first tick', async () => {
      await playing();
      await vi.advanceTimersByTimeAsync(249);
      expect(store.positionMs()).toBe(0);
      await vi.advanceTimersByTimeAsync(1);
      expect(store.positionMs()).toBe(250);
    });

    it('replaces the track that was playing and starts at its own position', async () => {
      await playing(trackD);
      await vi.advanceTimersByTimeAsync(50_000);

      await playing(trackE, 5_000);

      expect(store.track()).toEqual(trackE);
      expect(store.positionMs()).toBe(5_000);
      await vi.advanceTimersByTimeAsync(1_000);
      expect(store.positionMs()).toBe(6_000);
    });

    it('answers no_active_device with the track the DJ tried, and starts nothing', async () => {
      const call = store.play(trackD, 0);
      await refused(call, '/api/commands/play', 'no_active_device');

      expect(store.error()).toEqual({ code: 'no_active_device', requestId: 'req-9', retryAt: null, track: trackD });
      expect(store.state()).toBe('stopped');
      expect(store.track()).toBeNull();
      expect(store.busy()).toBe(false);
      await vi.advanceTimersByTimeAsync(5_000);
      expect(store.positionMs()).toBe(0);
    });

    it('keeps what was playing when the next play is refused', async () => {
      await playing(trackD);

      await refused(store.play(trackE), '/api/commands/play', 'no_active_device');

      expect(store.track()).toEqual(trackD);
      expect(store.state()).toBe('playing');
      expect(store.error()?.track).toEqual(trackE);
    });

    it('forgets an earlier error when it tries again', async () => {
      await refused(store.play(trackD), '/api/commands/play', 'no_active_device');

      const call = store.play(trackD);
      expect(store.error()).toBeNull();
      await answered(call, '/api/commands/play', { source: 'fake', reference: 'ref-d', positionMs: 0 });
    });

    it('keeps the moment Spotify limits Flowkey until', async () => {
      const call = store.play(trackD);
      http.expectOne('/api/commands/play').flush({ error: 'source_unavailable', requestId: 'req-3', retryAt: '2026-12-19T13:30:00+00:00' }, { status: 503, statusText: 'Service Unavailable' });
      await call;
      expect(store.error()).toEqual({ code: 'source_unavailable', requestId: 'req-3', retryAt: new Date('2026-12-19T13:30:00Z'), track: trackD });
    });

    it('has no code and no request id for a failure that is not the API', async () => {
      const call = store.play(trackD);
      http.expectOne('/api/commands/play').error(new ProgressEvent('error'));
      await call;
      expect(store.error()).toEqual({ code: null, requestId: null, retryAt: null, track: trackD });
    });

    it('ignores a second click while a command is on its way', async () => {
      const first = store.play(trackD);
      void store.play(trackE);
      void store.pause();
      void store.seek(5_000);

      await answered(first, '/api/commands/play', { source: 'fake', reference: 'ref-d', positionMs: 0 });
      expect(store.track()).toEqual(trackD);
    });
  });

  describe('end of track', () => {
    it('ends at the duration and asks Spotify once what plays now, keeping its ended look meanwhile: the track stays, at its end', async () => {
      await playing(trackE);

      await vi.advanceTimersByTimeAsync(99_750);
      expect(store.state()).toBe('playing');
      expect(store.positionMs()).toBe(99_750);
      http.verify();

      await vi.advanceTimersByTimeAsync(250);
      const question = endQuestion();
      expect(store.state()).toBe('ended');
      expect(store.track()).toEqual(trackE);
      expect(store.positionMs()).toBe(100_000);
      expect(store.canToggle()).toBe(true);
      expect(vi.getTimerCount()).toBe(0);

      await spotifyAnswers(nothing, question);
      expect(store.state()).toBe('ended');
      expect(store.track()).toEqual(trackE);
      expect(store.positionMs()).toBe(100_000);
      await vi.advanceTimersByTimeAsync(3_000);
      await spotifyAnswers(nothing, endQuestion());
      expect(store.state()).toBe('ended');
      await vi.advanceTimersByTimeAsync(10_000);
      expect(store.positionMs()).toBe(100_000);
      http.verify();
    });

    it('ends at the duration of a track that is started near its end', async () => {
      await playing(trackE, 99_900);
      await vi.advanceTimersByTimeAsync(250);
      expect(store.state()).toBe('ended');
      await spotifyAnswers(nothing, endQuestion());
    });

    it('shows the next track Spotify went on with, playing at its position in the playlist it plays from', async () => {
      await playing({ ...trackE, playlistId: 'p-1' });
      await vi.advanceTimersByTimeAsync(100_000);

      await spotifyAnswers({ ...snapshot('playing', 1_500), playlist: { id: 'p-1', name: 'Flowing 2025' } }, endQuestion());

      expect(store.state()).toBe('playing');
      expect(store.track()).toEqual({ ...copper, playlistId: 'p-1', playlistName: 'Flowing 2025' });
      expect(store.positionMs()).toBe(1_500);
      await vi.advanceTimersByTimeAsync(30_000);
      expect(store.positionMs()).toBe(31_500);
      http.verify();
    });

    it('shows the next track paused where Spotify paused it', async () => {
      await playing(trackE);
      await vi.advanceTimersByTimeAsync(100_000);

      await spotifyAnswers(snapshot('paused', 0), endQuestion());

      expect(store.state()).toBe('paused');
      expect(store.track()).toEqual(copper);
      expect(store.positionMs()).toBe(0);
    });

    describe('when Spotify still plays the track that ran out: its clock is behind the bar\'s', () => {
      const stillE = (state: 'playing' | 'paused', positionMs: number): PlayerSnapshot => ({ ...snapshot(state, positionMs), track: { ...trackE, inLibrary: true } });

      /** trackE ran out on the bar's clock; Spotify answers the end's question. */
      async function endedAndAnswered(answer: PlayerSnapshot): Promise<void> {
        await playing(trackE);
        await vi.advanceTimersByTimeAsync(100_000);
        await spotifyAnswers(answer, endQuestion());
      }

      it('stays ended and asks once more when that track has at most 5 s left, after that time and 3 s, then shows the next track', async () => {
        await endedAndAnswered(stillE('playing', 95_000));

        expect(store.state()).toBe('ended');
        expect(store.track()).toEqual(trackE);
        expect(store.positionMs()).toBe(100_000);
        await vi.advanceTimersByTimeAsync(7_999);
        http.verify();
        await vi.advanceTimersByTimeAsync(1);
        await spotifyAnswers(snapshot('playing', 500), endQuestion());

        expect(store.state()).toBe('playing');
        expect(store.track()).toEqual(copper);
        expect(store.positionMs()).toBe(500);
      });

      it('stays ended and asks no more when the follow-up still names it', async () => {
        await endedAndAnswered(stillE('playing', 99_600));
        await vi.advanceTimersByTimeAsync(3_400);

        await spotifyAnswers(stillE('playing', 99_900), endQuestion());

        expect(store.state()).toBe('ended');
        expect(store.positionMs()).toBe(100_000);
        expect(vi.getTimerCount()).toBe(0);
        await vi.advanceTimersByTimeAsync(60_000);
        http.verify();
      });

      it('plays it from the start when the follow-up finds it there: Spotify plays it again (repeat)', async () => {
        await endedAndAnswered(stillE('playing', 99_600));
        await vi.advanceTimersByTimeAsync(3_400);

        await spotifyAnswers(stillE('playing', 1_000), endQuestion());

        expect(store.state()).toBe('playing');
        expect(store.track()).toEqual(trackE);
        expect(store.positionMs()).toBe(1_000);
      });

      it('plays it on at Spotify\'s position when it has more than 5 s left: Spotify plays it again, or was restarted', async () => {
        await endedAndAnswered(stillE('playing', 94_999));

        expect(store.state()).toBe('playing');
        expect(store.track()).toEqual(trackE);
        expect(store.positionMs()).toBe(94_999);
      });

      it.each([
        ['nothing', nothing],
        ['it paused at its start', stillE('paused', 0)],
        ['it paused with a lot left', stillE('paused', 60_000)],
      ])('asks once more after 3 s when Spotify answers %s, as it does before it reports the next track, then shows that', async (_, answer) => {
        await endedAndAnswered(answer);
        expect(store.state()).toBe('ended');
        await vi.advanceTimersByTimeAsync(2_999);
        http.verify();
        await vi.advanceTimersByTimeAsync(1);
        await spotifyAnswers(snapshot('playing', 3_200), endQuestion());

        expect(store.state()).toBe('playing');
        expect(store.track()).toEqual(copper);
        expect(store.positionMs()).toBe(3_200);
      });

      it('stays ended and asks no more when Spotify still has it paused then', async () => {
        await endedAndAnswered(stillE('paused', 60_000));
        await vi.advanceTimersByTimeAsync(3_000);
        await spotifyAnswers(stillE('paused', 60_000), endQuestion());

        expect(store.state()).toBe('ended');
        expect(store.positionMs()).toBe(100_000);
        await vi.advanceTimersByTimeAsync(60_000);
        http.verify();
      });

      it('asks no more when focus goes before the follow-up, nor when focus comes back and asks itself', async () => {
        await endedAndAnswered(stillE('playing', 99_600));

        blur();
        await vi.advanceTimersByTimeAsync(3_400);
        http.verify();
        expect(store.state()).toBe('ended');

        await endedAndAnswered(stillE('playing', 99_600));
        blur();
        focus();
        await spotifyAnswers(nothing);
        await vi.advanceTimersByTimeAsync(3_400);
        http.verify();
        expect(store.state()).toBe('ended');
      });

      it('asks no more when the DJ plays the ended track again before the follow-up', async () => {
        await endedAndAnswered(stillE('playing', 99_600));

        await answered(store.toggle(), '/api/commands/play', { source: 'fake', reference: 'ref-e', positionMs: 0 });
        await vi.advanceTimersByTimeAsync(3_500);

        http.verify();
        expect(store.state()).toBe('playing');
        expect(store.positionMs()).toBe(3_500);
      });

      it('forgets the follow-up when it is destroyed', async () => {
        await endedAndAnswered(stillE('playing', 99_600));
        TestBed.resetTestingModule();
        expect(vi.getTimerCount()).toBe(0);
      });
    });

    it('tells the next track from the one that ran out by its reference, also when it has the same title', async () => {
      await playing(trackE);
      await vi.advanceTimersByTimeAsync(100_000);
      const otherRelease: SyncedTrack = { ...trackE, reference: 'ref-e2', inLibrary: true };

      // Near its end, where the same track would make the bar ask again: only the reference tells them apart.
      await spotifyAnswers({ ...snapshot('playing', trackE.durationMs - 2_000), track: otherRelease }, endQuestion());

      expect(store.state()).toBe('playing');
      expect(store.track()).toEqual(otherRelease);
      expect(store.positionMs()).toBe(trackE.durationMs - 2_000);
    });

    it('takes what Spotify plays when asked about an end with no track in the bar (sync is public; the bar asks so only after a track)', async () => {
      const asked = store.sync('track_end');
      await spotifyAnswers(snapshot('playing', 1_500), endQuestion());
      await asked;

      expect(store.state()).toBe('playing');
      expect(store.track()).toEqual(copper);
    });

    it('stays ended without an error and asks no more when Spotify does not answer at the end', async () => {
      await playing(trackE);
      await vi.advanceTimersByTimeAsync(100_000);

      endQuestion().flush({ error: 'source_busy' }, { status: 503, statusText: 'Service Unavailable' });
      await vi.advanceTimersByTimeAsync(10_000);

      expect(store.state()).toBe('ended');
      expect(store.positionMs()).toBe(100_000);
      expect(store.error()).toBeNull();
      http.verify();
    });

    it('ends the question about an end without a failure when Spotify does not answer', async () => {
      await playedToItsEnd();
      const asked = store.sync('track_end');

      endQuestion().flush({ error: 'source_busy' }, { status: 503, statusText: 'Service Unavailable' });

      await expect(asked).resolves.toBeUndefined();
      expect(store.state()).toBe('ended');
      expect(store.track()).toEqual(trackE);
    });

    it('forgets the error about the track that ran out when Spotify went on with another', async () => {
      await playing(trackE);
      await refused(store.pause(), '/api/commands/pause', 'no_active_device');
      await vi.advanceTimersByTimeAsync(100_000);

      await spotifyAnswers(snapshot('playing', 1_500), endQuestion());

      expect(store.track()).toEqual(copper);
      expect(store.error()).toBeNull();
    });

    it('plays on from a seek sent before the end and accepted after it, and drops the end\'s answer', async () => {
      await playing(trackE, 99_000);
      const seek = store.seek(50_000);
      await vi.advanceTimersByTimeAsync(1_000);
      expect(store.state()).toBe('ended');
      const atTheEnd = endQuestion();

      await answered(seek, '/api/commands/seek', { positionMs: 50_000 });
      await spotifyAnswers(snapshot('playing', 1_500), atTheEnd);

      expect(store.state()).toBe('playing');
      expect(store.track()).toEqual(trackE);
      expect(store.positionMs()).toBe(51_000);
      await vi.advanceTimersByTimeAsync(10_000);
      expect(store.positionMs()).toBe(61_000);
      http.verify();
    });

    it('keeps the error of their last command at the end: the end is not theirs, unlike focus coming back', async () => {
      await playing(trackE);
      await refused(store.pause(), '/api/commands/pause', 'no_active_device');
      await vi.advanceTimersByTimeAsync(100_000);

      await spotifyAnswers(nothing, endQuestion());

      expect(store.state()).toBe('ended');
      expect(store.error()?.code).toBe('no_active_device');
    });

    it('drops the end\'s answer when focus goes meanwhile, and asks again when focus is back', async () => {
      await playing(trackE);
      await vi.advanceTimersByTimeAsync(100_000);
      const atTheEnd = endQuestion();

      blur();
      expect(store.state()).toBe('ended');
      await spotifyAnswers(snapshot('playing', 1_500), atTheEnd);
      expect(store.state()).toBe('ended');
      expect(store.track()).toEqual(trackE);

      focus();
      expect(store.state()).toBe('checking');
      await spotifyAnswers(nothing);
      expect(store.state()).toBe('ended');
    });

    it('plays what the DJ clicks on the ended bar while the end\'s question is on its way: Spotify\'s older answer does not undo it', async () => {
      await answered(store.play({ ...trackE, playlistId: 'p-1' }, 0), '/api/commands/play', { source: 'fake', reference: 'ref-e', positionMs: 0, playlistId: 'p-1' });
      await vi.advanceTimersByTimeAsync(100_000);
      const atTheEnd = endQuestion();

      await answered(store.toggle(), '/api/commands/play', { source: 'fake', reference: 'ref-e', positionMs: 0, playlistId: 'p-1' });
      await spotifyAnswers(snapshot('playing', 1_500), atTheEnd);

      expect(store.state()).toBe('playing');
      expect(store.track()).toEqual({ ...trackE, playlistId: 'p-1' });
      expect(store.positionMs()).toBe(0);
    });

    it('plays an ended track again from the start, in the playlist it was played in', async () => {
      await answered(store.play({ ...trackE, playlistId: 'p-1' }, 0), '/api/commands/play', { source: 'fake', reference: 'ref-e', positionMs: 0, playlistId: 'p-1' });
      await vi.advanceTimersByTimeAsync(100_000);
      await spotifyAnswers(nothing, endQuestion());

      await answered(store.toggle(), '/api/commands/play', { source: 'fake', reference: 'ref-e', positionMs: 0, playlistId: 'p-1' });

      expect(store.state()).toBe('playing');
      expect(store.positionMs()).toBe(0);
    });

    it('stays ended when focus goes and comes back and Spotify plays nothing', async () => {
      await playedToItsEnd();

      blur();
      expect(store.state()).toBe('ended');
      focus();
      expect(store.state()).toBe('checking');
      await spotifyAnswers(nothing);

      expect(store.state()).toBe('ended');
      expect(store.positionMs()).toBe(100_000);
      expect(store.track()).toEqual(trackE);
    });

    it('stays ended when Spotify does not answer', async () => {
      await playedToItsEnd();
      blur();
      focus();

      question().flush({ error: 'source_busy' }, { status: 503, statusText: 'Service Unavailable' });
      await vi.advanceTimersByTimeAsync(0);

      expect(store.state()).toBe('ended');
      expect(store.error()).toBeNull();
    });

    it('shows what Spotify went on with after an ended track', async () => {
      await playedToItsEnd();
      blur();
      focus();

      await spotifyAnswers(snapshot('playing', 5_000));

      expect(store.state()).toBe('playing');
      expect(store.track()).toEqual(copper);
      expect(store.positionMs()).toBe(5_000);
    });

    it('forgets an error when focus comes back to an ended bar', async () => {
      await playedToItsEnd();
      await refused(store.toggle(), '/api/commands/play', 'no_active_device');

      blur();
      focus();

      expect(store.error()).toBeNull();
      await spotifyAnswers(nothing);
      expect(store.state()).toBe('ended');
    });
  });

  describe('pause and resume', () => {
    it('pauses with a request and holds the position', async () => {
      await playing();
      await vi.advanceTimersByTimeAsync(12_000);

      await answered(store.pause(), '/api/commands/pause', {});

      expect(store.state()).toBe('paused');
      await vi.advanceTimersByTimeAsync(20_000);
      expect(store.positionMs()).toBe(12_000);
      expect(vi.getTimerCount()).toBe(0);
    });

    it('holds the position of the click, not of the answer', async () => {
      await playing();
      await vi.advanceTimersByTimeAsync(12_000);

      const call = store.pause();
      await vi.advanceTimersByTimeAsync(500);
      await answered(call, '/api/commands/pause', {});

      expect(store.positionMs()).toBe(12_000);
    });

    it('does nothing when it is not playing', async () => {
      await store.pause();
      http.verify();
      expect(store.state()).toBe('stopped');
    });

    it('stays playing when the pause is refused', async () => {
      await playing();
      await refused(store.pause(), '/api/commands/pause', 'no_active_device');
      expect(store.state()).toBe('playing');
      expect(store.error()).toEqual({ code: 'no_active_device', requestId: 'req-9', retryAt: null, track: trackD });
    });

    it('toggle pauses what plays, resumes what is paused from where it was, and replays what ended from the start', async () => {
      await playing({ ...trackD, playlistId: 'p-1' });
      await vi.advanceTimersByTimeAsync(12_000);

      await answered(store.toggle(), '/api/commands/pause', {});
      expect(store.state()).toBe('paused');

      await answered(store.toggle(), '/api/commands/resume', {});
      expect(store.state()).toBe('playing');
      await vi.advanceTimersByTimeAsync(1_000);
      expect(store.positionMs()).toBe(13_000);

      await vi.advanceTimersByTimeAsync(200_000);
      expect(store.state()).toBe('ended');
      await spotifyAnswers(nothing, endQuestion());
      await answered(store.toggle(), '/api/commands/play', { source: 'fake', reference: 'ref-d', positionMs: 0, playlistId: 'p-1' });
      expect(store.state()).toBe('playing');
    });

    it('counts a resumed track on from the moment the resume was sent', async () => {
      await playing();
      await vi.advanceTimersByTimeAsync(12_000);
      await answered(store.pause(), '/api/commands/pause', {});

      const call = store.toggle();
      await vi.advanceTimersByTimeAsync(500);
      expect(store.state()).toBe('paused');
      await answered(call, '/api/commands/resume', {});

      expect(store.positionMs()).toBe(12_500);
      expect(vi.getTimerCount()).toBe(1);
    });

    it('stays paused where it was when the resume is refused', async () => {
      await playing();
      await vi.advanceTimersByTimeAsync(12_000);
      await answered(store.pause(), '/api/commands/pause', {});

      await refused(store.toggle(), '/api/commands/resume', 'no_active_device');

      expect(store.state()).toBe('paused');
      expect(store.positionMs()).toBe(12_000);
      expect(store.error()).toEqual({ code: 'no_active_device', requestId: 'req-9', retryAt: null, track: trackD });
      expect(vi.getTimerCount()).toBe(0);
    });

    it('toggle plays a stopped track with play, from the start', async () => {
      await playing({ ...trackD, playlistId: 'p-1' });
      blur();
      focus();
      await spotifyAnswers(nothing);
      expect(store.state()).toBe('stopped');
      expect(store.canToggle()).toBe(true);

      await answered(store.toggle(), '/api/commands/play', { source: 'fake', reference: 'ref-d', positionMs: 0, playlistId: 'p-1' });

      expect(store.state()).toBe('playing');
    });

    it('toggle does nothing without a track', async () => {
      expect(store.canToggle()).toBe(false);
      await store.toggle();
      http.verify();
      expect(store.error()).toBeNull();
      expect(store.track()).toBeNull();
    });

    it('toggle does nothing while frozen', async () => {
      await playing();
      blur();
      expect(store.canToggle()).toBe(false);
      await store.toggle();
      http.verify();
      expect(store.state()).toBe('frozen');
    });

    it('toggle does nothing while it checks what Spotify plays', async () => {
      await playing();
      blur();
      focus();
      const request = question();
      expect(store.canToggle()).toBe(false);

      await store.toggle();

      http.verify();
      expect(store.state()).toBe('checking');
      request.flush(nothing);
    });

    it('toggle resumes a track Spotify has paused: Spotify goes on in its own context, from its position', async () => {
      await playing();
      blur();
      focus();
      await spotifyAnswers(snapshot('paused', 84_000));
      expect(store.canToggle()).toBe(true);

      await answered(store.toggle(), '/api/commands/resume', {});

      expect(store.state()).toBe('playing');
      expect(store.track()).toEqual(copper);
      await vi.advanceTimersByTimeAsync(1_000);
      expect(store.positionMs()).toBe(85_000);
    });
  });

  describe('seek and ±10 s', () => {
    it('seeks while playing and counts on from there', async () => {
      await playing();
      await vi.advanceTimersByTimeAsync(80_000);

      await answered(store.seek(150_000), '/api/commands/seek', { positionMs: 150_000 });

      expect(store.state()).toBe('playing');
      expect(store.positionMs()).toBe(150_000);
      await vi.advanceTimersByTimeAsync(1_000);
      expect(store.positionMs()).toBe(151_000);
    });

    it('seeks while paused and stays paused', async () => {
      await playing();
      await answered(store.pause(), '/api/commands/pause', {});

      await answered(store.seek(60_000), '/api/commands/seek', { positionMs: 60_000 });

      expect(store.state()).toBe('paused');
      expect(store.positionMs()).toBe(60_000);
      await vi.advanceTimersByTimeAsync(5_000);
      expect(store.positionMs()).toBe(60_000);
    });

    it('keeps a seek inside the track', async () => {
      await playing();
      await answered(store.seek(-5), '/api/commands/seek', { positionMs: 0 });
      expect(store.positionMs()).toBe(0);
      await answered(store.seek(999_999), '/api/commands/seek', { positionMs: 200_000 });
      expect(store.positionMs()).toBe(200_000);
    });

    it('skips 10 seconds forward from where it is: 1:20 becomes 1:30', async () => {
      await playing();
      await vi.advanceTimersByTimeAsync(80_000);

      await answered(store.skip(10_000), '/api/commands/seek', { positionMs: 90_000 });

      expect(store.positionMs()).toBe(90_000);
    });

    it('skips 10 seconds back, and not before the start', async () => {
      await playing();
      await vi.advanceTimersByTimeAsync(25_000);
      await answered(store.skip(-10_000), '/api/commands/seek', { positionMs: 15_000 });
      await answered(store.skip(-10_000), '/api/commands/seek', { positionMs: 5_000 });
      await answered(store.skip(-10_000), '/api/commands/seek', { positionMs: 0 });
      expect(store.positionMs()).toBe(0);
    });

    it('does nothing while ended, frozen or without a track', async () => {
      await store.seek(5_000);
      await store.skip(10_000);
      await playedToItsEnd();
      expect(store.state()).toBe('ended');
      await store.seek(5_000);
      await store.skip(-10_000);
      await playing();
      blur();
      await store.seek(5_000);
      await store.skip(10_000);
      http.verify();
    });

    it('keeps the position when the seek is refused', async () => {
      await playing();
      await vi.advanceTimersByTimeAsync(20_000);
      await refused(store.seek(100_000), '/api/commands/seek', 'no_active_device');
      expect(store.positionMs()).toBe(20_000);
      expect(store.error()?.code).toBe('no_active_device');
    });
  });

  describe('focus', () => {
    it('freezes where it was when the app loses focus, and sends nothing', async () => {
      await playing();
      await vi.advanceTimersByTimeAsync(30_000);

      blur();

      expect(store.state()).toBe('frozen');
      expect(vi.getTimerCount()).toBe(0);
      await vi.advanceTimersByTimeAsync(60_000);
      expect(store.positionMs()).toBe(30_000);
      http.verify();
    });

    it('freezes when the app loses focus while the play request is on its way', async () => {
      const call = store.play(trackD);
      blur();
      http.expectOne({ method: 'POST', url: '/api/commands/play' }).flush(null, { status: 204, statusText: 'No Content' });
      await call;

      expect(store.state()).toBe('frozen');
      expect(store.track()).toEqual(trackD);
      expect(vi.getTimerCount()).toBe(0);
      await vi.advanceTimersByTimeAsync(60_000);
      expect(store.positionMs()).toBe(0);
    });

    it('checks on when focus comes back while the play request is on its way: Spotify\'s answer decides', async () => {
      blur();
      const call = store.play(trackD);
      focus();
      http.expectOne({ method: 'POST', url: '/api/commands/play' }).flush(null, { status: 204, statusText: 'No Content' });
      await call;

      expect(store.state()).toBe('checking');
      expect(vi.getTimerCount()).toBe(0);
      await spotifyAnswers(nothing);
      expect(store.state()).toBe('stopped');
      expect(store.positionMs()).toBe(0);
    });

    it('freezes with the track it played when focus goes again after the play request came back while it checks', async () => {
      blur();
      const call = store.play(trackD);
      focus();
      const request = question();
      http.expectOne({ method: 'POST', url: '/api/commands/play' }).flush(null, { status: 204, statusText: 'No Content' });
      await call;

      blur();

      expect(store.state()).toBe('frozen');
      expect(store.track()).toEqual(trackD);
      expect(vi.getTimerCount()).toBe(0);
      request.flush(nothing);
    });

    it('plays a track the DJ clicks while it checks: Spotify\'s older answer does not undo it', async () => {
      await playing();
      blur();
      focus();
      const request = question();
      const call = store.play(trackE);
      http.expectOne({ method: 'POST', url: '/api/commands/play' }).flush(null, { status: 204, statusText: 'No Content' });
      await call;
      expect(store.state()).toBe('playing');

      await spotifyAnswers(nothing, request);

      expect(store.state()).toBe('playing');
      expect(store.track()).toEqual(trackE);
      expect(vi.getTimerCount()).toBe(1);
    });

    it('freezes as it was when focus goes after the DJ clicked play while it checked', async () => {
      blur();
      focus();
      const request = question();
      const call = store.play(trackD);
      http.expectOne({ method: 'POST', url: '/api/commands/play' }).flush(null, { status: 204, statusText: 'No Content' });
      await call;

      blur();

      expect(store.state()).toBe('frozen');
      request.flush(nothing);
    });

    it('plays when the play request is answered after Spotify\'s answer came back', async () => {
      blur();
      const call = store.play(trackD);
      focus();
      await spotifyAnswers(nothing);
      http.expectOne({ method: 'POST', url: '/api/commands/play' }).flush(null, { status: 204, statusText: 'No Content' });
      await call;

      expect(store.state()).toBe('playing');
      expect(store.track()).toEqual(trackD);
      expect(store.error()).toBeNull();
    });

    it('freezes when the app loses focus while the pause request is on its way', async () => {
      await playing();
      await vi.advanceTimersByTimeAsync(30_000);
      const call = store.pause();
      blur();
      http.expectOne({ method: 'POST', url: '/api/commands/pause' }).flush(null, { status: 204, statusText: 'No Content' });
      await call;

      expect(store.state()).toBe('frozen');
      expect(store.positionMs()).toBe(30_000);
    });

    it('freezes a paused player too', async () => {
      await playing();
      await answered(store.pause(), '/api/commands/pause', {});
      blur();
      expect(store.state()).toBe('frozen');
      expect(store.positionMs()).toBe(0);
    });

    it('asks nothing when the app starts', () => {
      http.verify();
      expect(store.state()).toBe('stopped');
    });

    it('asks Spotify once when focus is back, frozen where it was with "checking" until the answer', async () => {
      await playing();
      await vi.advanceTimersByTimeAsync(30_000);
      blur();

      focus();

      const request = question();
      expect(store.state()).toBe('checking');
      expect(store.positionMs()).toBe(30_000);
      expect(vi.getTimerCount()).toBe(0);
      await vi.advanceTimersByTimeAsync(10_000);
      expect(store.positionMs()).toBe(30_000);
      request.flush(nothing);
    });

    it('plays what Spotify plays at its position, and counts on by itself without asking again until the end', async () => {
      await playing();
      blur();
      focus();

      await spotifyAnswers(snapshot('playing', 84_000));

      expect(store.state()).toBe('playing');
      expect(store.track()).toEqual(copper);
      expect(store.positionMs()).toBe(84_000);
      await vi.advanceTimersByTimeAsync(30_000);
      expect(store.positionMs()).toBe(114_000);
      http.verify();
      await vi.advanceTimersByTimeAsync(107_000);
      expect(store.state()).toBe('ended');
      expect(store.positionMs()).toBe(221_000);
      await spotifyAnswers(nothing, endQuestion());
    });

    it('plays on in the playlist of theirs Spotify plays it from, and knows its name', async () => {
      await playing();
      blur();
      focus();
      await spotifyAnswers({ ...snapshot('paused', 84_000), playlist: { id: 'p-2', name: 'Flowing 2025' } });

      expect(store.track()).toEqual({ ...copper, playlistId: 'p-2', playlistName: 'Flowing 2025' });
      await answered(store.toggle(), '/api/commands/resume', {});
      await vi.advanceTimersByTimeAsync(137_000);
      expect(store.state()).toBe('ended');
      await spotifyAnswers(nothing, endQuestion());
      await answered(store.toggle(), '/api/commands/play', { source: 'fake', reference: 'ref-c', positionMs: 0, playlistId: 'p-2' });
    });

    it('plays from no playlist when Spotify plays it from none of theirs, also when Flowkey played it in one', async () => {
      await answered(store.play({ ...copper, playlistId: 'p-1' }, 0), '/api/commands/play', { source: 'fake', reference: 'ref-c', positionMs: 0, playlistId: 'p-1' });
      blur();
      focus();
      await spotifyAnswers(snapshot('paused', 84_000));

      expect(store.track()).toEqual(copper);
    });

    it('is paused where Spotify has it paused', async () => {
      await playing();
      blur();
      focus();

      await spotifyAnswers(snapshot('paused', 84_000));

      expect(store.state()).toBe('paused');
      expect(store.track()).toEqual(copper);
      await vi.advanceTimersByTimeAsync(30_000);
      expect(store.positionMs()).toBe(84_000);
      expect(vi.getTimerCount()).toBe(0);
    });

    it('stops at 0:00 with its track when Spotify plays nothing', async () => {
      await playing();
      await vi.advanceTimersByTimeAsync(30_000);
      blur();
      focus();

      await spotifyAnswers(nothing);

      expect(store.state()).toBe('stopped');
      expect(store.positionMs()).toBe(0);
      expect(store.track()).toEqual(trackD);
    });

    it('stops at 0:00 without an error when Spotify does not answer', async () => {
      await playing();
      await vi.advanceTimersByTimeAsync(30_000);
      blur();
      focus();

      question().flush({ error: 'internal_error' }, { status: 500, statusText: 'Server Error' });
      await vi.advanceTimersByTimeAsync(0);

      expect(store.state()).toBe('stopped');
      expect(store.positionMs()).toBe(0);
      expect(store.error()).toBeNull();
    });

    it('shows what Spotify plays when nothing was played in Flowkey yet', async () => {
      blur();
      focus();
      expect(store.state()).toBe('checking');

      await spotifyAnswers(snapshot('playing', 1_000));

      expect(store.track()).toEqual(copper);
      expect(store.state()).toBe('playing');
    });

    it('stays stopped without a track when nothing was played and Spotify plays nothing', async () => {
      blur();
      focus();
      await spotifyAnswers(nothing);
      expect(store.state()).toBe('stopped');
      expect(store.track()).toBeNull();
    });

    it('drops the answer when focus goes while the question is on its way, and is frozen as before', async () => {
      await playing();
      await vi.advanceTimersByTimeAsync(30_000);
      blur();
      focus();
      const request = question();

      blur();
      expect(store.state()).toBe('frozen');
      await spotifyAnswers(snapshot('playing', 84_000), request);

      expect(store.state()).toBe('frozen');
      expect(store.track()).toEqual(trackD);
      expect(store.positionMs()).toBe(30_000);
    });

    it('goes back to stopped or ended when focus goes while it checks', async () => {
      blur();
      focus();
      const first = question();
      blur();
      expect(store.state()).toBe('stopped');
      first.flush(nothing);

      await playedToItsEnd();
      focus();
      const second = question();
      blur();
      expect(store.state()).toBe('ended');
      second.flush(nothing);
    });

    it('keeps what an ended bar goes back to when it asks again before the answer', async () => {
      await playedToItsEnd();
      const first = store.sync('focus');
      const second = store.sync('focus');
      const [firstRequest, secondRequest] = http.match({ method: 'GET', url: '/api/player?reason=focus' });

      secondRequest.flush(nothing);
      firstRequest.flush(nothing);
      await Promise.all([first, second]);

      expect(store.state()).toBe('ended');
      expect(store.positionMs()).toBe(100_000);
    });

    it('applies only the answer to the last focus', async () => {
      await playing();
      blur();
      focus();
      const first = question();
      blur();
      focus();
      const second = question();

      await spotifyAnswers(snapshot('paused', 84_000), second);
      expect(store.state()).toBe('paused');
      await spotifyAnswers(snapshot('playing', 1_000), first);

      expect(store.state()).toBe('paused');
      expect(store.positionMs()).toBe(84_000);
    });

    it('forgets the error when focus is back, so the DJ can try again after opening Spotify', async () => {
      await refused(store.play(trackD), '/api/commands/play', 'no_active_device');
      blur();
      focus();
      expect(store.error()).toBeNull();
      await spotifyAnswers(nothing);
    });

    it('has nothing to freeze while stopped', () => {
      blur();
      expect(store.state()).toBe('stopped');
    });

    it('a sync stops a clock that still runs, and holds the position', async () => {
      await playing();
      await vi.advanceTimersByTimeAsync(5_000);
      const syncing = store.sync('focus');
      expect(store.state()).toBe('checking');
      expect(store.positionMs()).toBe(5_000);
      expect(vi.getTimerCount()).toBe(0);
      question().flush(nothing);
      await syncing;
      expect(store.state()).toBe('stopped');
    });

    it('stops its clock when it is destroyed', async () => {
      await playing();
      TestBed.resetTestingModule();
      expect(vi.getTimerCount()).toBe(0);
    });

    it('can play again after focus is back', async () => {
      await playing();
      blur();
      focus();
      await spotifyAnswers(nothing);
      await playing(trackE);
      expect(store.state()).toBe('playing');
    });
  });

  describe('a track not in their library', () => {
    const sundayBells: SyncedTrack = { title: 'Sunday Bells', artists: ['Ama Lindqvist'], durationMs: 305_000, source: 'fake', reference: 'ref-s', inLibrary: false };
    const episode: SyncedTrack = { title: 'Morning talk', artists: ['Dance Radio'], durationMs: 1_800_000, source: null, reference: null, inLibrary: false };
    const plays = (track: SyncedTrack, state: 'playing' | 'paused' = 'playing'): PlayerSnapshot => ({ state, positionMs: 48_000, track, playlist: null, device: null });

    /** Focus goes and comes back, and Spotify answers. */
    async function synced(answer: PlayerSnapshot): Promise<void> {
      blur();
      focus();
      await spotifyAnswers(answer);
    }

    it('plays what Spotify plays as Spotify names it, at its position, counting on', async () => {
      await synced(plays(sundayBells));

      expect(store.track()).toEqual(sundayBells);
      expect(store.state()).toBe('playing');
      expect(store.canToggle()).toBe(true);
      await vi.advanceTimersByTimeAsync(1_000);
      expect(store.positionMs()).toBe(49_000);
    });

    it('plays it again by its reference once it stopped', async () => {
      await synced(plays(sundayBells));
      await synced(nothing);
      expect(store.state()).toBe('stopped');
      expect(store.canToggle()).toBe(true);

      await answered(store.toggle(), '/api/commands/play', { source: 'fake', reference: 'ref-s', positionMs: 0 });

      expect(store.state()).toBe('playing');
      expect(store.track()).toEqual(sundayBells);
    });

    it('shows the next track at the end of one when Spotify went on with a track not in their library', async () => {
      await playing(trackE);
      await vi.advanceTimersByTimeAsync(100_000);

      await spotifyAnswers(plays(sundayBells), endQuestion());

      expect(store.state()).toBe('playing');
      expect(store.track()).toEqual(sundayBells);
      expect(store.positionMs()).toBe(48_000);
    });

    it('tells the next episode from the one that ran out by its title: neither has a reference', async () => {
      const shortEpisode = { ...episode, durationMs: 50_000 };
      await synced(plays(shortEpisode));
      await vi.advanceTimersByTimeAsync(2_000);
      expect(store.state()).toBe('ended');

      const next: SyncedTrack = { ...shortEpisode, title: 'Evening talk' };
      await spotifyAnswers(plays(next), endQuestion());

      expect(store.state()).toBe('playing');
      expect(store.track()).toEqual(next);
    });

    it('stays ended when Spotify still names the episode that ran out, paused', async () => {
      const shortEpisode = { ...episode, durationMs: 50_000 };
      await synced(plays(shortEpisode));
      await vi.advanceTimersByTimeAsync(2_000);

      await spotifyAnswers(plays(shortEpisode, 'paused'), endQuestion());

      expect(store.state()).toBe('ended');
      expect(store.positionMs()).toBe(50_000);
    });

    it('pauses and resumes an episode or a local file', async () => {
      await synced(plays(episode));
      expect(store.canToggle()).toBe(true);

      await answered(store.toggle(), '/api/commands/pause', {});
      expect(store.state()).toBe('paused');
      expect(store.canToggle()).toBe(true);

      await answered(store.toggle(), '/api/commands/resume', {});
      expect(store.state()).toBe('playing');
    });

    it('cannot start an episode or a local file again once it stopped: it has no reference', async () => {
      await synced(plays(episode, 'paused'));
      await synced(nothing);
      expect(store.state()).toBe('stopped');
      expect(store.canToggle()).toBe(false);

      await store.toggle();

      http.verify();
      expect(store.state()).toBe('stopped');
    });

    it('cannot start an episode or a local file again once it ended', async () => {
      await synced(plays({ ...episode, durationMs: 50_000 }));
      await vi.advanceTimersByTimeAsync(2_000);
      expect(store.state()).toBe('ended');
      await spotifyAnswers(nothing, endQuestion());
      expect(store.canToggle()).toBe(false);

      await store.toggle();

      http.verify();
      expect(store.state()).toBe('ended');
    });

    it('leaves it as it is at a BPM correction (the inLibrary check is for the type checker: it has no recordingId)', async () => {
      await synced(plays(sundayBells));

      store.bpmCorrected('rec-c', 2);

      expect(store.track()).toEqual(sundayBells);
    });
  });

  describe('devices', () => {
    const laptop: PlayerDevice = { id: 'laptop-1', name: 'DJ laptop', kind: 'computer', takesVolume: true, volumePercent: 70 };
    const listed: readonly ListedDevice[] = [
      { ...laptop, active: true, takesCommands: true },
      { id: 'phone-2', name: 'DJ phone', kind: 'phone', takesVolume: false, volumePercent: null, active: false, takesCommands: true },
      { id: 'tv-3', name: 'Living room TV', kind: 'tv', takesVolume: false, volumePercent: null, active: false, takesCommands: false },
    ];
    const phone = listed[1];
    const devicesQuestion = (): TestRequest => http.expectOne({ method: 'GET', url: '/api/player/devices' });

    it('knows no device before Spotify named one, and no list before the menu asked', () => {
      expect(store.device()).toBeNull();
      expect(store.devices()).toBe('loading');
    });

    it('shows the device Spotify names with each answer, and keeps the last one when an answer names none or Spotify does not answer', async () => {
      blur();
      focus();
      await spotifyAnswers({ ...snapshot('playing', 1_000), device: laptop });
      expect(store.device()).toEqual(laptop);

      blur();
      focus();
      question().flush({ error: 'source_busy' }, { status: 503, statusText: 'Service Unavailable' });
      await vi.advanceTimersByTimeAsync(0);
      expect(store.device()).toEqual(laptop);

      blur();
      focus();
      await spotifyAnswers(nothing);
      expect(store.device()).toEqual(laptop);

      blur();
      focus();
      await spotifyAnswers({ ...nothing, device: phone });
      expect(store.device()).toMatchObject({ id: 'phone-2' });
    });

    it('keeps the device the DJ chose with nothing playing when the next answer names none', async () => {
      await answered(store.playOn(phone), '/api/commands/play-on', { deviceId: 'phone-2' });

      blur();
      focus();
      await spotifyAnswers(nothing);

      expect(store.device()).toMatchObject({ id: 'phone-2' });
    });

    it('shows the device Spotify names at the end of a track, also when Spotify stopped there', async () => {
      await playing(trackE);
      await vi.advanceTimersByTimeAsync(100_000);

      await spotifyAnswers({ ...nothing, device: laptop }, endQuestion());

      expect(store.state()).toBe('ended');
      expect(store.device()).toEqual(laptop);
    });

    it('asks Spotify for their devices once when asked, loading until the answer', async () => {
      const loading = store.loadDevices();
      expect(store.devices()).toBe('loading');

      devicesQuestion().flush(listed);
      await loading;

      expect(store.devices()).toEqual(listed);
    });

    it('asks again at the next opening, loading meanwhile', async () => {
      const first = store.loadDevices();
      devicesQuestion().flush(listed);
      await first;

      const second = store.loadDevices();
      expect(store.devices()).toBe('loading');
      devicesQuestion().flush([]);
      await second;

      expect(store.devices()).toEqual([]);
    });

    it('shows only the list of the last opening', async () => {
      const first = store.loadDevices();
      const firstQuestion = devicesQuestion();
      const second = store.loadDevices();
      const secondQuestion = devicesQuestion();

      secondQuestion.flush([]);
      await second;
      firstQuestion.flush(listed);
      await first;

      expect(store.devices()).toEqual([]);
    });

    it('says when their devices could not be asked', async () => {
      const loading = store.loadDevices();
      devicesQuestion().flush({ error: 'source_busy' }, { status: 503, statusText: 'Service Unavailable' });
      await loading;

      expect(store.devices()).toBe('failed');
    });

    it('moves what plays to the device the DJ chose, then shows it; the track plays on as it was', async () => {
      await playing(trackD, 30_000);
      await vi.advanceTimersByTimeAsync(10_000);

      const call = store.playOn(phone);
      expect(store.busy()).toBe(true);
      await answered(call, '/api/commands/play-on', { deviceId: 'phone-2' });

      expect(store.device()).toStrictEqual({ id: 'phone-2', name: 'DJ phone', kind: 'phone', takesVolume: false, volumePercent: null });
      expect(store.busy()).toBe(false);
      expect(store.state()).toBe('playing');
      expect(store.track()).toEqual(trackD);
      expect(store.positionMs()).toBe(40_000);
    });

    it('with nothing in the bar, shows the device the next play goes to', async () => {
      await answered(store.playOn(phone), '/api/commands/play-on', { deviceId: 'phone-2' });

      expect(store.device()).toMatchObject({ id: 'phone-2' });
      expect(store.track()).toBeNull();
      expect(store.state()).toBe('stopped');
    });

    it('keeps its device and says why when the device went away, with or without a track', async () => {
      const refusedWithout = store.playOn(phone);
      http.expectOne({ method: 'POST', url: '/api/commands/play-on' }).flush({ error: 'unknown_device', requestId: 'req-9' }, { status: 404, statusText: 'Not Found' });
      await refusedWithout;
      expect(store.error()).toEqual({ code: 'unknown_device', requestId: 'req-9', retryAt: null, track: null });
      expect(store.device()).toBeNull();

      await playing();
      expect(store.error()).toBeNull();
      await refused(store.playOn(phone), '/api/commands/play-on', 'no_active_device');
      expect(store.error()).toMatchObject({ code: 'no_active_device', track: trackD });
      expect(store.state()).toBe('playing');
    });

    it('sends nothing while another command is on its way', async () => {
      const play = store.play(trackD);
      await store.playOn(phone);
      http.expectOne({ method: 'POST', url: '/api/commands/play' }).flush(null, { status: 204, statusText: 'No Content' });
      await play;

      http.expectNone({ method: 'POST', url: '/api/commands/play-on' });
      expect(store.device()).toBeNull();
    });

    it('keeps the end\'s question when the DJ chooses a device meanwhile: Spotify\'s answer still shows the next track', async () => {
      await playing(trackE);
      await vi.advanceTimersByTimeAsync(100_000);
      const end = endQuestion();

      await answered(store.playOn(phone), '/api/commands/play-on', { deviceId: 'phone-2' });
      await spotifyAnswers({ ...snapshot('playing', 1_000), device: laptop }, end);

      expect(store.track()).toMatchObject({ title: 'Copper Wire' });
      expect(store.state()).toBe('playing');
      // The answer was asked before the DJ chose: its device is older news.
      expect(store.device()).toMatchObject({ id: 'phone-2' });
    });

    it('keeps the device the DJ chose while the end\'s follow-up waited, and takes the device of a follow-up asked after it', async () => {
      await playing(trackE);
      await vi.advanceTimersByTimeAsync(100_000);
      const end = endQuestion();
      await answered(store.playOn(phone), '/api/commands/play-on', { deviceId: 'phone-2' });
      const stillEnding: PlayerSnapshot = { state: 'playing', positionMs: 98_000, track: trackE, playlist: null, device: laptop };
      await spotifyAnswers(stillEnding, end);
      expect(store.device()).toMatchObject({ id: 'phone-2' });

      await vi.advanceTimersByTimeAsync(5_000);
      await spotifyAnswers({ ...snapshot('playing', 1_000), device: laptop }, endQuestion());

      expect(store.track()).toMatchObject({ title: 'Copper Wire' });
      expect(store.device()).toEqual(laptop);
    });
  });

  describe('volume', () => {
    const laptop: PlayerDevice = { id: 'laptop-1', name: 'DJ laptop', kind: 'computer', takesVolume: true, volumePercent: 70 };
    const phone: PlayerDevice = { id: 'phone-2', name: 'DJ phone', kind: 'phone', takesVolume: false, volumePercent: null };
    const setVolume = '/api/commands/set-volume';

    /** Spotify names the device it plays on in its answer to a focus question. */
    async function playsOn(device: PlayerDevice): Promise<void> {
      void store.sync('focus');
      await spotifyAnswers({ ...snapshot('playing', 1_000), device });
    }

    it('sets the volume of the device it plays on, then shows it; the track plays on as it was', async () => {
      await playsOn(laptop);

      const call = store.setVolume(40);
      expect(store.busy()).toBe(true);
      await answered(call, setVolume, { percent: 40 });

      expect(store.device()).toStrictEqual({ ...laptop, volumePercent: 40 });
      expect(store.busy()).toBe(false);
      expect(store.state()).toBe('playing');
      expect(store.track()).toEqual(copper);
    });

    it('sends nothing without a device, or on one that sets its own volume', async () => {
      await store.setVolume(40);
      await playsOn(phone);
      await store.setVolume(40);

      http.expectNone({ method: 'POST', url: setVolume });
      expect(store.device()).toEqual(phone);
    });

    it('learns that the device sets its own volume when Spotify refuses it so, and says why', async () => {
      await playsOn(laptop);

      await refused(store.setVolume(40), setVolume, 'volume_not_allowed');

      expect(store.device()).toEqual({ ...laptop, takesVolume: false, volumePercent: null });
      expect(store.error()).toEqual({ code: 'volume_not_allowed', requestId: 'req-9', retryAt: null, track: copper });
      expect(store.state()).toBe('playing');
    });

    it('keeps its volume when Spotify refuses it for another reason', async () => {
      await playsOn(laptop);

      await refused(store.setVolume(40), setVolume, 'no_active_device');

      expect(store.device()).toEqual(laptop);
      expect(store.error()).toMatchObject({ code: 'no_active_device' });
    });

    it('leaves a device Spotify named while the refused volume was on its way as it is', async () => {
      await playsOn(laptop);
      const call = store.setVolume(40);
      await playsOn({ ...laptop, id: 'laptop-9' });

      await refused(call, setVolume, 'volume_not_allowed');

      expect(store.device()).toEqual({ ...laptop, id: 'laptop-9' });
    });

    it('sends only the newest of the volumes the DJ set while one was on its way, once it is answered', async () => {
      await playsOn(laptop);
      const calls = [71, 72, 73, 74, 75].map((percent) => store.setVolume(percent));
      const first = http.expectOne({ method: 'POST', url: setVolume });
      expect(first.request.body).toEqual({ percent: 71 });

      first.flush(null, { status: 204, statusText: 'No Content' });
      await vi.advanceTimersByTimeAsync(0);
      expect(store.device()).toMatchObject({ volumePercent: 71 });
      expect(store.busy()).toBe(true);
      await answered(Promise.all(calls).then(() => undefined), setVolume, { percent: 75 });

      expect(store.device()).toEqual({ ...laptop, volumePercent: 75 });
      expect(store.busy()).toBe(false);
      http.expectNone({ method: 'POST', url: setVolume });
    });

    it('sends nothing more once the volume on its way was refused', async () => {
      await playsOn(laptop);
      const first = store.setVolume(71);
      const second = store.setVolume(75);

      await refused(Promise.all([first, second]).then(() => undefined), setVolume, 'source_unavailable');

      http.expectNone({ method: 'POST', url: setVolume });
      expect(store.device()).toEqual(laptop);
    });

    it('starts again with the next volume the DJ sets after the last one was answered', async () => {
      await playsOn(laptop);
      await answered(store.setVolume(40), setVolume, { percent: 40 });

      await answered(store.setVolume(50), setVolume, { percent: 50 });

      expect(store.device()).toMatchObject({ volumePercent: 50 });
    });

    it('sends the newest volume the DJ set while another command was on its way once that one is done', async () => {
      await playsOn(laptop);
      const pause = store.pause();
      const first = store.setVolume(40);
      const second = store.setVolume(45);
      http.expectNone({ method: 'POST', url: setVolume });
      http.expectOne({ method: 'POST', url: '/api/commands/pause' }).flush(null, { status: 204, statusText: 'No Content' });
      await pause;

      await answered(Promise.all([first, second]).then(() => undefined), setVolume, { percent: 45 });

      expect(store.device()).toEqual({ ...laptop, volumePercent: 45 });
      expect(store.state()).toBe('paused');
    });

    it('sends nothing waiting when the device came to set its own volume meanwhile', async () => {
      await playsOn(laptop);
      const pause = store.pause();
      const call = store.setVolume(40);
      await playsOn(phone);
      http.expectOne({ method: 'POST', url: '/api/commands/pause' }).flush(null, { status: 204, statusText: 'No Content' });
      await pause;
      await call;

      http.expectNone({ method: 'POST', url: setVolume });
      expect(store.device()).toEqual(phone);
    });

    it('applies the accepted volume to the same device when Spotify named it again meanwhile', async () => {
      await playsOn(laptop);
      const call = store.setVolume(40);
      await playsOn({ ...laptop, name: 'DJ laptop (renamed)' });

      await answered(call, setVolume, { percent: 40 });

      expect(store.device()).toEqual({ ...laptop, name: 'DJ laptop (renamed)', volumePercent: 40 });
    });

    it('keeps the volume the DJ set when an answer asked before it comes after, and shows a newer answer\'s volume', async () => {
      await playsOn(laptop);
      await vi.advanceTimersByTimeAsync(220_000);
      const end = endQuestion();
      await answered(store.setVolume(40), setVolume, { percent: 40 });

      await spotifyAnswers({ state: 'playing', positionMs: 1_000, track: trackE, playlist: null, device: laptop }, end);
      expect(store.track()).toMatchObject({ title: 'Track E' });
      expect(store.device()).toEqual({ ...laptop, volumePercent: 40 });

      await playsOn({ ...laptop, volumePercent: 55 });
      expect(store.device()).toEqual({ ...laptop, volumePercent: 55 });
    });

    it('leaves a device Spotify named while the volume was on its way at its own volume', async () => {
      await playsOn(laptop);
      const call = store.setVolume(40);
      await playsOn({ ...laptop, id: 'laptop-9', name: 'Their other laptop', volumePercent: 20 });

      await answered(call, setVolume, { percent: 40 });

      expect(store.device()).toEqual({ ...laptop, id: 'laptop-9', name: 'Their other laptop', volumePercent: 20 });
    });
  });

  describe('bpmCorrected', () => {
    it('shows the corrected BPM of the track in the bar, from the provider BPM', async () => {
      await playing();

      store.bpmCorrected('rec-d', 0.5);
      expect(store.track()).toMatchObject({ title: 'Track D', bpm: 56, bpmFactor: 0.5 });

      store.bpmCorrected('rec-d', 2);
      expect(store.track()).toMatchObject({ bpm: 224, bpmFactor: 2 });

      store.bpmCorrected('rec-d', 1);
      expect(store.track()).toMatchObject({ bpm: 112, bpmFactor: 1 });
      expect(store.state()).toBe('playing');
    });

    it('leaves another recording, a track without BPM and an empty bar alone', async () => {
      store.bpmCorrected('rec-d', 2);
      expect(store.track()).toBeNull();

      await playing();
      store.bpmCorrected('rec-e', 2);
      expect(store.track()).toBe(trackD);

      await playing({ ...trackD, bpm: null });
      store.bpmCorrected('rec-d', 2);
      expect(store.track()).toMatchObject({ bpm: null, bpmFactor: 1 });
    });
  });
});
