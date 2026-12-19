import { DestroyRef, Injectable, computed, effect, inject, signal, untracked } from '@angular/core';
import { FlowkeyApi } from '../api/flowkey-api';
import { errorCodeOf, requestIdOf } from '../api/request-id';
import { retryAtOf } from '../api/source-busy';
import { BpmFactor, PlayTrack } from '../api/types';
import { FocusService } from './focus.service';
import { clampMs, elapsedMs } from './player-clock';

/**
 * `frozen`: the app lost focus; it stays so until focus comes back and resets the bar. `ended`: the track ran to its
 * duration on the bar's clock; from then on the app does not know what Spotify does (a track played in a playlist goes
 * on with her next track, one on its own stops), so the bar says neither playing nor stopped (Chris, 2026-12-16).
 */
export type PlayerState = 'stopped' | 'playing' | 'paused' | 'frozen' | 'ended';

/**
 * A refused or failed command: the API's error code (no_active_device, …), the request id, the track it was about, and
 * `retryAt` when Spotify limits Flowkey until that moment.
 */
export interface PlayerFailure {
  readonly code: string | null;
  readonly requestId: string | null;
  readonly retryAt: Date | null;
  readonly track: PlayTrack;
}

/** How often the shown position follows the clock. */
const TICK_MS = 250;

/**
 * The player bar's state (program design, *Player*). The bar is a one-way remote control: every command is a request,
 * and the progress is counted here from the moment the play request was sent (`startedAt` and `offsetMs`), never asked
 * from Spotify. At the end of the track the bar ends by itself, without a request: the track stays, at its end, and
 * play starts it again from 0:00. Losing focus freezes the bar, getting it back resets it, both without a request; an
 * ended bar stays ended through both.
 */
@Injectable({ providedIn: 'root' })
export class PlayerStore {
  private readonly api = inject(FlowkeyApi);
  private readonly focus = inject(FocusService);

  private readonly trackState = signal<PlayTrack | null>(null);
  private readonly stateState = signal<PlayerState>('stopped');
  private readonly busyState = signal(false);
  private readonly errorState = signal<PlayerFailure | null>(null);
  /** Where the track was at `startedAt`; also the position while it does not play (0 when stopped). */
  private readonly offsetMs = signal(0);
  private readonly startedAt = signal(0);
  private readonly now = signal(0);
  /** Replaced at every freeze and reset, so a command on its way can tell that focus changed while it was. */
  private focusEpoch = Symbol('focus');
  private timer: ReturnType<typeof setInterval> | undefined;

  /** The track in the bar; stays after the end of the track and after a reset, so she can play it again. */
  readonly track = this.trackState.asReadonly();
  readonly state = this.stateState.asReadonly();
  /** True while a command is on its way: the controls wait, so a second click sends nothing. */
  readonly busy = this.busyState.asReadonly();
  readonly error = this.errorState.asReadonly();
  /** The length of the track in the bar; what the clock stops at. */
  private readonly durationMs = signal(0);
  readonly positionMs = computed(() =>
    this.stateState() === 'playing' ? elapsedMs(this.offsetMs(), this.startedAt(), this.now(), this.durationMs()) : this.offsetMs(),
  );

  constructor() {
    inject(DestroyRef).onDestroy(() => this.stopTimer());
    effect(() => {
      const focused = this.focus.focused();
      untracked(() => (focused ? this.reset() : this.freeze()));
    });
  }

  /**
   * Plays a track from a position (0 when it starts), as part of its playlist when it has one. A refused command leaves
   * the bar as it was.
   */
  async play(track: PlayTrack, atMs = 0): Promise<void> {
    const startedAt = Date.now();
    const inPlaylist = track.playlistId === undefined ? {} : { playlistId: track.playlistId };
    await this.command(track, () => this.api.play({ source: track.source, reference: track.reference, positionMs: atMs, ...inPlaylist }), () => {
      this.trackState.set(track);
      this.durationMs.set(track.durationMs);
      this.begin(atMs, startedAt);
    });
  }

  /**
   * Her BPM correction of a recording: when the bar shows that recording, it shows the corrected BPM at once (the
   * provider's BPM is the one shown divided by its old factor).
   */
  bpmCorrected(recordingId: string, factor: BpmFactor): void {
    const track = this.trackState();
    if (track?.recordingId === recordingId && track.bpm !== null) {
      this.trackState.set({ ...track, bpm: (track.bpm / track.bpmFactor) * factor, bpmFactor: factor });
    }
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

  /** Continues the current track from a position inside it, playing or paused. */
  async seek(toMs: number): Promise<void> {
    const track = this.current('playing', 'paused');
    if (track === null) {
      return;
    }
    const to = clampMs(toMs, track.durationMs);
    const startedAt = Date.now();
    await this.command(track, () => this.api.seek({ positionMs: to }), () => {
      this.offsetMs.set(to);
      this.startedAt.set(startedAt);
    });
  }

  /** ±10 s: a seek relative to where the bar is now. */
  skip(deltaMs: number): Promise<void> {
    return this.seek(this.positionMs() + deltaMs);
  }

  /**
   * The play/pause button: pause what plays, play the current track from where the bar is when it is paused or stopped,
   * and from the start when it ended.
   */
  async toggle(): Promise<void> {
    const track = this.trackState();
    const state = this.stateState();
    if (track === null || state === 'frozen') {
      return;
    }
    await (state === 'playing' ? this.pause() : this.play(track, state === 'ended' ? 0 : this.positionMs()));
  }

  /** The app lost focus: the bar stops counting where it is. No request. */
  freeze(): void {
    this.focusEpoch = Symbol('focus');
    const state = this.stateState();
    if (state !== 'playing' && state !== 'paused') {
      return;
    }
    this.offsetMs.set(this.positionMs());
    this.stopTimer();
    this.stateState.set('frozen');
  }

  /**
   * The app has focus again: stopped at 0:00, the message gone; an ended bar stays ended. No request: the app never asks
   * what Spotify plays.
   */
  reset(): void {
    this.focusEpoch = Symbol('focus');
    this.errorState.set(null);
    if (this.stateState() === 'ended') {
      return;
    }
    this.stopTimer();
    this.offsetMs.set(0);
    this.stateState.set('stopped');
  }

  /** Sends one command; only when Spotify accepted it does `applied` change the bar. One at a time. */
  private async command(track: PlayTrack, send: () => Promise<void>, applied: () => void): Promise<void> {
    if (this.busyState()) {
      return;
    }
    this.busyState.set(true);
    this.errorState.set(null);
    const focusEpoch = this.focusEpoch;
    try {
      await send();
      applied();
      if (this.focusEpoch !== focusEpoch) {
        // Focus moved while the request was on its way: the bar ends as the focus change left it, not as the command says.
        if (this.focus.focused()) {
          this.reset();
        } else {
          this.freeze();
        }
      }
    } catch (failure) {
      this.errorState.set({ code: errorCodeOf(failure), requestId: requestIdOf(failure), retryAt: retryAtOf(failure), track });
    } finally {
      this.busyState.set(false);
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
