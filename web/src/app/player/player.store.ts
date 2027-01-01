import { DestroyRef, Injectable, computed, effect, inject, signal, untracked } from '@angular/core';
import { FlowkeyApi } from '../api/flowkey-api';
import { errorCodeOf, requestIdOf } from '../api/request-id';
import { retryAtOf } from '../api/source-busy';
import { BpmFactor, ListedDevice, PlayTrack, PlayableTrack, PlayerDevice, PlayerSnapshot, SyncReason, SyncedTrack } from '../api/types';
import { IndexStore } from '../index/index.store';
import { FocusService } from './focus.service';
import { clampMs, elapsedMs } from './player-clock';

/**
 * `frozen`: the app lost focus; it stays so until focus comes back. `checking`: focus is back and the bar asks Spotify
 * what plays; it looks frozen until the answer. `ended`: the track ran to its duration on the bar's clock; the bar asks
 * Spotify once what plays now and shows the next track when Spotify went on with one (a track played in a playlist goes
 * on with the DJ's next track, one on its own stops). Until then, and when Spotify stopped or does not answer, it says
 * neither playing nor stopped (2026-12-16).
 */
export type PlayerState = 'stopped' | 'playing' | 'paused' | 'frozen' | 'ended' | 'checking';

/** What a bar that was checking goes back to when Spotify plays nothing, does not answer, or focus goes again. */
type CheckedFrom = 'stopped' | 'frozen' | 'ended';

/**
 * A question to Spotify on its way: why the bar asked, what it goes back to without an answer, and whether it is the
 * one follow-up of an end (`again`).
 */
interface Question {
  readonly reason: SyncReason;
  from: CheckedFrom;
  readonly again: boolean;
}

/**
 * A refused or failed command: the API's error code (no_active_device, unknown_device, …), the request id, the track
 * in the bar it was about (none when the DJ chose a device before anything played), and `retryAt` when Spotify limits
 * Flowkey until that moment.
 */
export interface PlayerFailure {
  readonly code: string | null;
  readonly requestId: string | null;
  readonly retryAt: Date | null;
  readonly track: PlayTrack | null;
}

/** The device menu's list: asked when it opens, then the DJ's devices (empty: no Spotify app is open), or failed. */
export type DeviceList = readonly ListedDevice[] | 'loading' | 'failed';

/** How often the shown position follows the clock. */
const TICK_MS = 250;

/**
 * At the end of a track, Spotify still playing the track that ran out with at most this much left is behind the bar's
 * clock (the round trip of the play and Spotify's start-up), not playing it again.
 */
const BEHIND_MS = 5_000;

/**
 * How long after Spotify's own end of the track the follow-up asks, so Spotify has gone on by then: a phone can take a
 * few seconds to report the next track, and Spotify answers nothing, or the old track paused, until it does.
 */
const AFTER_ITS_END_MS = 3_000;

/**
 * The player bar's state (program design, *Player*). Every command is a request, and the progress is counted here from
 * the moment the play request was sent (`startedAt` and `offsetMs`). At the end of the track the bar ends by itself:
 * the track stays, at its end, and play starts it again from 0:00; it asks Spotify once what plays now (`sync`), and
 * shows the next track when Spotify went on with one. Losing focus freezes the bar without a request. Getting it back
 * asks Spotify once what plays: the bar then plays or pauses at Spotify's position and counts on by itself; when nothing
 * plays or Spotify does not answer it stops at 0:00, an ended bar stays ended. One question per focus and per end of a
 * track, never a request on a timer (follow-up player sync). The device it plays on comes with each answer; the DJ's
 * devices are asked only when the DJ opens the device menu, and choosing one moves what plays there. Its volume is sent
 * when the DJ lets go of the slider.
 */
@Injectable({ providedIn: 'root' })
export class PlayerStore {
  private readonly api = inject(FlowkeyApi);
  private readonly focus = inject(FocusService);
  private readonly index = inject(IndexStore);

  private readonly trackState = signal<PlayTrack | null>(null);
  private readonly stateState = signal<PlayerState>('stopped');
  private readonly busyState = signal(false);
  private readonly errorState = signal<PlayerFailure | null>(null);
  private readonly deviceState = signal<PlayerDevice | null>(null);
  private readonly devicesState = signal<DeviceList>('loading');
  /**
   * Replaced at every play-on and volume Spotify accepted: an answer to a question asked before the last one names an
   * older device, or the device at its older volume.
   */
  private deviceChoice: object = {};
  /** The newest volume the DJ set that waits to be sent; null when none waits. */
  private volumeWanted: number | null = null;
  /** True while volumes go one after another (`sendVolumes`); `volumesSent` resolves when they stop. */
  private sendingVolume = false;
  private volumesSent = Promise.resolve();
  /** Called once no command is on its way any more. */
  private idle: (() => void)[] = [];
  /** Replaced at every opening of the device menu, so only the last opening's list is shown. */
  private devicesAsked: symbol | null = null;
  /** Where the track was at `startedAt`; also the position while it does not play (0 when stopped). */
  private readonly offsetMs = signal(0);
  private readonly startedAt = signal(0);
  private readonly now = signal(0);
  /** Replaced at every freeze and sync, so a request on its way can tell that focus changed while it was. */
  private focusEpoch = Symbol('focus');
  /** The question to Spotify on its way, whose answer the bar still waits for. A new question replaces it. */
  private checking: Question | null = null;
  private timer: ReturnType<typeof setInterval> | undefined;
  /** The one follow-up of an end, waiting for Spotify's own end of the track. */
  private followUp: ReturnType<typeof setTimeout> | undefined;

  /** The track in the bar; stays after the end of the track and when Spotify plays nothing, so the DJ can play it again. */
  readonly track = this.trackState.asReadonly();
  readonly state = this.stateState.asReadonly();
  /** True while a command is on its way: the controls wait, so a second click sends nothing. */
  readonly busy = this.busyState.asReadonly();
  readonly error = this.errorState.asReadonly();
  /**
   * The device it plays on, as Spotify named it in the last answer that named one, or as the DJ chose it since; null before
   * either. An answer that names none (nothing plays, or no answer) keeps it: the menu asks Spotify afresh anyway.
   */
  readonly device = this.deviceState.asReadonly();
  /** The device menu's list, from the question asked when it opened last. */
  readonly devices = this.devicesState.asReadonly();
  /** The track the DJ liked last from the bar; what plays is told as in the library by Spotify's next answer. */
  private readonly likedState = signal<PlayTrack | null>(null);
  /** Whether the track in the bar was just added to the DJ's Liked songs. */
  readonly liked = computed(() => {
    const track = this.trackState();
    const liked = this.likedState();
    return track !== null && liked !== null && isSameTrack(track, liked);
  });
  /** The length of the track in the bar; what the clock stops at. */
  private readonly durationMs = signal(0);
  /**
   * Whether the main button can act: pause what plays, resume what is paused, start a stopped or ended track again by
   * its reference. Not while frozen or checking, and not for a stopped or ended episode or local file (no reference).
   */
  readonly canToggle = computed(() => {
    const track = this.trackState();
    const state = this.stateState();
    if (track === null || state === 'frozen' || state === 'checking') {
      return false;
    }
    return state === 'playing' || state === 'paused' || track.reference !== null;
  });
  readonly positionMs = computed(() =>
    this.stateState() === 'playing' ? elapsedMs(this.offsetMs(), this.startedAt(), this.now(), this.durationMs()) : this.offsetMs(),
  );

  constructor() {
    inject(DestroyRef).onDestroy(() => {
      this.stopTimer();
      clearTimeout(this.followUp);
    });
    let started = false;
    effect(() => {
      const focused = this.focus.focused();
      // Only a change of focus counts: when the app starts, the bar has nothing to freeze and nothing to check.
      if (started) {
        untracked(() => {
          if (focused) {
            void this.sync('focus');
          } else {
            this.freeze();
          }
        });
      }
      started = true;
    });
  }

  /**
   * Plays a track from a position (0 when it starts), as part of its playlist when it has one. A refused command leaves
   * the bar as it was.
   */
  async play(track: PlayableTrack, atMs = 0): Promise<void> {
    const startedAt = Date.now();
    const inPlaylist = track.playlistId === undefined ? {} : { playlistId: track.playlistId };
    await this.command(track, () => this.api.play({ source: track.source, reference: track.reference, positionMs: atMs, ...inPlaylist }), () => {
      this.trackState.set(track);
      this.durationMs.set(track.durationMs);
      this.begin(atMs, startedAt);
    });
  }

  /**
   * The DJ's BPM correction of a recording: when the bar shows that recording, it shows the corrected BPM at once (the
   * provider's BPM is the one shown divided by its old factor). A track not in the DJ's library has no recording of
   * theirs.
   */
  bpmCorrected(recordingId: string, factor: BpmFactor): void {
    const track = this.trackState();
    if (track?.inLibrary === true && track.recordingId === recordingId && track.bpm !== null) {
      this.trackState.set({ ...track, bpm: (track.bpm / track.bpmFactor) * factor, bpmFactor: factor });
    }
  }

  /**
   * Adds the track in the bar to the DJ's Liked songs, so it is in their library and its key and BPM are looked up; then
   * the sidebar's count is asked again. Nothing for a track that is there already, an episode or a local file.
   */
  async like(): Promise<void> {
    const track = this.trackState();
    if (track === null || track.inLibrary || track.reference === null || this.liked()) {
      return;
    }
    await this.attempt(track, () => this.api.likeTrack({ source: track.source, reference: track.reference }), () => {
      this.likedState.set(track);
      void this.index.loadStatus();
    });
  }

  /** Pauses and holds the position of the click. */
  async pause(): Promise<void> {
    const track = this.current('playing');
    if (track === null) {
      return;
    }
    const at = this.positionMs();
    await this.command(track, () => this.api.pause(), () => {
      this.stopTimer();
      this.offsetMs.set(at);
      this.stateState.set('paused');
    });
  }

  /** Plays on from where the bar paused, counted from the moment the request was sent. Refused, it stays paused. */
  private async resume(track: PlayTrack): Promise<void> {
    const at = this.positionMs();
    const startedAt = Date.now();
    await this.command(track, () => this.api.resume(), () => this.begin(at, startedAt));
  }

  /** Asks Spotify for the DJ's devices: once each time the device menu opens. A failed question shows as `failed`. */
  async loadDevices(): Promise<void> {
    const asked = Symbol('devices');
    this.devicesAsked = asked;
    this.devicesState.set('loading');
    let list: DeviceList = 'failed';
    try {
      list = await this.api.devices();
    } catch {
      // Shown in the menu: the list could not be asked.
    }
    if (this.devicesAsked === asked) {
      this.devicesState.set(list);
    }
  }

  /**
   * Moves what plays to that device, playing or paused as it was (with nothing playing, the next play goes there); once
   * Spotify accepted, the bar shows it. The track and its clock stay as they are. Refused, the bar keeps its device.
   */
  async playOn(device: ListedDevice): Promise<void> {
    const { id, name, kind, takesVolume, volumePercent } = device;
    await this.attempt(this.trackState(), () => this.api.playOn({ deviceId: id }), () => {
      this.deviceState.set({ id, name, kind, takesVolume, volumePercent });
      this.deviceChoice = {};
    });
  }

  /**
   * Sets the volume of the device it plays on, sent once the DJ lets go of the slider. The newest wins: while a volume
   * or another command is on its way, only the last volume the DJ sets waits, and goes once that one is answered (the
   * keyboard's arrows let go at every press). Resolves once no volume waits any more. Nothing is sent without a device
   * or on one that sets its own volume.
   */
  setVolume(percent: number): Promise<void> {
    this.volumeWanted = percent;
    if (!this.sendingVolume) {
      this.sendingVolume = true;
      this.volumesSent = this.sendVolumes();
    }
    return this.volumesSent;
  }

  /** Sends the waiting volume, after any command on its way, until none waits; a refusal drops what waits. */
  private async sendVolumes(): Promise<void> {
    while (this.volumeWanted !== null) {
      if (this.busyState()) {
        await new Promise<void>((done) => this.idle.push(done));
        continue;
      }
      const percent = this.volumeWanted;
      this.volumeWanted = null;
      const device = this.deviceState();
      if (device?.takesVolume) {
        const failure = await this.attempt(this.trackState(), () => this.api.setVolume({ percent }), () => this.deviceVolume(device, percent));
        if (failure !== null) {
          this.volumeWanted = null;
          if (failure.code === 'volume_not_allowed') {
            this.deviceVolume(device, null);
          }
        }
      }
    }
    this.sendingVolume = false;
  }

  /**
   * The volume Spotify accepted for that device (null: it sets its own), when the bar still shows that device; an answer
   * to a question asked before is older news from then on.
   */
  private deviceVolume(device: PlayerDevice, percent: number | null): void {
    // Once the bar knows a device it always knows one: answers and choices replace it, nothing clears it.
    const shown = this.deviceState()!;
    if (shown.id === device.id) {
      this.deviceState.set({ ...shown, takesVolume: percent !== null, volumePercent: percent });
    }
    this.deviceChoice = {};
  }

  /** Continues the current track from a position inside it, playing or paused. */
  async seek(toMs: number): Promise<void> {
    const track = this.current('playing', 'paused');
    if (track === null) {
      return;
    }
    const to = clampMs(toMs, track.durationMs);
    const startedAt = Date.now();
    await this.command(track, () => this.api.seek({ positionMs: to }), () => {
      // Sent while it played, accepted after the bar's clock reached the end: it plays on from there.
      if (this.stateState() === 'ended') {
        this.begin(to, startedAt);
        return;
      }
      this.offsetMs.set(to);
      this.startedAt.set(startedAt);
    });
  }

  /** ±10 s: a seek relative to where the bar is now. */
  skip(deltaMs: number): Promise<void> {
    return this.seek(this.positionMs() + deltaMs);
  }

  /**
   * The play/pause button: pause what plays; resume what is paused, so Spotify goes on in its own context and queue
   * (also an album, or a playlist Flowkey does not know); play the current track from the start when it is stopped
   * (a stopped bar is always at 0:00) or ended, unless it has no reference to play it by (an episode, a local file).
   */
  async toggle(): Promise<void> {
    const track = this.trackState();
    const state = this.stateState();
    if (track === null || state === 'frozen' || state === 'checking') {
      return;
    }
    if (state === 'playing') {
      await this.pause();
    } else if (state === 'paused') {
      await this.resume(track);
    } else if (track.reference !== null) {
      await this.play(track);
    }
  }

  /**
   * The app lost focus: the bar stops counting where it is. No request. A bar that was checking goes back to how
   * focus left it before, and the answer on its way is dropped.
   */
  freeze(): void {
    this.focusEpoch = Symbol('focus');
    if (this.checking !== null) {
      this.stateState.set(this.checking.from);
      this.checking = null;
      return;
    }
    const state = this.stateState();
    if (state !== 'playing' && state !== 'paused') {
      return;
    }
    this.offsetMs.set(this.positionMs());
    this.stopTimer();
    this.stateState.set('frozen');
  }

  /**
   * Asks Spotify once what plays; its answer is applied by `answered`. `focus`: focus is back, the message goes, and
   * the bar is frozen with "Checking Spotify…" until the answer. `track_end`: the track ran out on the bar's clock; the
   * bar keeps its ended look meanwhile, so it does not flicker when Spotify did not go on. A focus change while the
   * question is on its way drops its answer; so does a command Spotify accepts meanwhile (the later news). The same holds
   * for an end's follow-up that still waits.
   */
  sync(reason: SyncReason): Promise<void> {
    return this.ask({ reason, from: this.checking?.from ?? this.goesBackTo(), again: false });
  }

  private async ask(question: Question): Promise<void> {
    this.checking = question;
    if (question.reason === 'focus') {
      this.focusEpoch = Symbol('focus');
      this.errorState.set(null);
      this.check();
    }
    const deviceChoice = this.deviceChoice;
    let snapshot: PlayerSnapshot | null = null;
    try {
      snapshot = await this.api.player(question.reason);
    } catch {
      // Not shown as an error: the bar is as it was before Flowkey could ask (follow-up player sync, *Endpoints*).
    }
    if (this.checking === question) {
      // A device the DJ chose while the question was on its way is the later news; the answer's track still applies.
      if (snapshot?.device && deviceChoice === this.deviceChoice) {
        this.deviceState.set(snapshot.device);
      }
      this.answered(snapshot, question);
    }
  }

  /**
   * Sends one command about what plays; only when Spotify accepted it does `applied` change the bar, and it is the later
   * news than a question on its way.
   */
  private async command(track: PlayTrack, send: () => Promise<void>, applied: () => void): Promise<void> {
    const focusEpoch = this.focusEpoch;
    await this.attempt(track, send, () => {
      applied();
      // Sent while the bar asked Spotify what plays (focus unchanged): the command is the later news, the answer on its
      // way is dropped. Focus moved while the request was on its way: the bar ends as the focus change left it, not as
      // the command says: frozen, or checking while Spotify's answer is still on its way (that answer decides then).
      if (this.focusEpoch === focusEpoch) {
        this.checking = null;
      } else if (!this.focus.focused()) {
        this.freeze();
      } else if (this.checking !== null) {
        this.checking.from = this.goesBackTo();
        this.check();
      }
    });
  }

  /**
   * Sends one command; only when Spotify accepted it does `applied` change the bar. One at a time: while one is on its
   * way another sends nothing. Answers the failure, null when accepted (or not sent).
   */
  private async attempt(track: PlayTrack | null, send: () => Promise<void>, applied: () => void): Promise<PlayerFailure | null> {
    if (this.busyState()) {
      return null;
    }
    let failure: PlayerFailure | null = null;
    this.busyState.set(true);
    this.errorState.set(null);
    try {
      await send();
      applied();
    } catch (refusal) {
      failure = { code: errorCodeOf(refusal), requestId: requestIdOf(refusal), retryAt: retryAtOf(refusal), track };
      this.errorState.set(failure);
    } finally {
      this.busyState.set(false);
      for (const done of this.idle.splice(0)) {
        done();
      }
    }
    return failure;
  }

  /** What the bar goes back to when it stops checking without an answer: stopped and ended stay, anything else froze. */
  private goesBackTo(): CheckedFrom {
    const state = this.stateState();
    return state === 'ended' || state === 'stopped' ? state : 'frozen';
  }

  /** The frozen look while the bar asks: it holds where it is. */
  private check(): void {
    this.offsetMs.set(this.positionMs());
    this.stopTimer();
    this.stateState.set('checking');
  }

  /**
   * Spotify's answer to the question on its way. At the end of a track Spotify may not have gone on yet: the bar's
   * clock runs ahead of Spotify by the round trip of the play and Spotify's start-up, and Spotify itself reports the next
   * track late. While it names the track that ran out (paused, or playing with at most 5 s left) or nothing, the bar stays
   * ended and asks once more when the time left and 3 s have passed, once per end: the same answer to the follow-up
   * leaves the bar ended. Playing it with more left is news (repeat, or a restart).
   */
  private answered(snapshot: PlayerSnapshot | null, question: Question): void {
    const leftMs = question.reason === 'track_end' && snapshot !== null ? this.leftBeforeNextTrack(snapshot) : null;
    if (leftMs !== null && !question.again) {
      this.askAgainIn(leftMs + AFTER_ITS_END_MS, question);
      return;
    }
    this.checking = null;
    this.synced(leftMs === null ? snapshot : null, question.from);
  }

  /** At the end of a track: what Spotify has left of it when it did not go on (yet), 0 when it plays nothing; null when its answer is news. */
  private leftBeforeNextTrack({ state, track, positionMs }: PlayerSnapshot): number | null {
    if (track === null) {
      return 0;
    }
    const shown = this.trackState();
    if (shown === null || !isSameTrack(track, shown)) {
      return null;
    }
    if (state === 'paused') {
      return 0;
    }
    const leftMs = track.durationMs - positionMs;
    return leftMs <= BEHIND_MS ? leftMs : null;
  }

  /**
   * The end's follow-up: the question stays on its way meanwhile, so a blur, a focus question or an accepted command
   * replaces or forgets it, and the follow-up then asks nothing.
   */
  private askAgainIn(ms: number, question: Question): void {
    this.followUp = setTimeout(() => {
      if (this.checking === question) {
        void this.ask({ ...question, again: true });
      }
    }, ms);
  }

  /**
   * What the bar takes from Spotify's answer: its track playing or paused at its position, in the playlist of the DJ's
   * it plays from, the bar's clock counting on from the answer; an error about the track it showed before goes. Nothing
   * (or no answer): stopped at 0:00, the track and an error kept; an ended bar stays ended.
   */
  private synced(snapshot: PlayerSnapshot | null, from: CheckedFrom): void {
    if (snapshot?.track) {
      const { track, playlist } = snapshot;
      this.errorState.set(null);
      // It plays on in the playlist of the DJ's Spotify plays it from, whoever started it there; from none of theirs, in none.
      this.trackState.set(playlist === null ? track : { ...track, playlistId: playlist.id, playlistName: playlist.name });
      this.durationMs.set(track.durationMs);
      if (snapshot.state === 'playing') {
        this.begin(snapshot.positionMs, Date.now());
      } else {
        this.offsetMs.set(snapshot.positionMs);
        this.stateState.set('paused');
      }
      return;
    }
    if (from === 'ended') {
      this.stateState.set('ended');
    } else {
      this.offsetMs.set(0);
      this.stateState.set('stopped');
    }
  }

  private begin(offsetMs: number, startedAt: number): void {
    this.stopTimer();
    this.offsetMs.set(offsetMs);
    this.startedAt.set(startedAt);
    this.now.set(Date.now());
    this.stateState.set('playing');
    this.timer = setInterval(() => this.tick(), TICK_MS);
  }

  private tick(): void {
    this.now.set(Date.now());
    if (this.positionMs() >= this.durationMs()) {
      this.stopTimer();
      this.offsetMs.set(this.durationMs());
      this.stateState.set('ended');
      void this.sync('track_end');
    }
  }

  private stopTimer(): void {
    clearInterval(this.timer);
    this.timer = undefined;
  }

  /** The track in the bar, when the bar is in one of these states. */
  private current(...states: readonly PlayerState[]): PlayTrack | null {
    return states.includes(this.stateState()) ? this.trackState() : null;
  }
}

/** The same item: by its reference, and by its title for an episode or a local file (they have none). */
function isSameTrack(a: SyncedTrack, b: SyncedTrack): boolean {
  return a.reference === b.reference && a.title === b.title;
}
