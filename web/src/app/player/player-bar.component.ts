import { ChangeDetectionStrategy, Component, computed, inject, input, signal } from '@angular/core';
import { PlayTrack } from '../api/types';
import { BpmComponent } from '../bpm/bpm.component';
import { formatTime } from './player-clock';
import { PlayerStore } from './player.store';

const SKIP_MS = 10_000;

/**
 * The player bar across the bottom: title and artist, −10 s, play/pause, +10 s, the progress she can click or drag,
 * and the time. Grey and frozen while the app has no focus. A refused command shows here too; for no_active_device
 * with a link that opens the track in Spotify. Elsewhere it appears once something was played or refused; pinned (the
 * set screen) it is always there, greyed out with every control disabled until a track is played.
 */
@Component({
  selector: 'app-player-bar',
  imports: [BpmComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @let track = player.track();
    @if (track || player.error() || pinned()) {
      <footer aria-label="Player" [class.frozen]="player.state() === 'frozen'" [class.idle]="!track">
        @if (player.error(); as failure) {
          <p class="alert" role="alert">
            @if (failure.code === 'no_active_device') {
              No active Spotify device. Open Spotify on one of your devices, then play again.
              <a [href]="spotifyUrl(failure.track)" target="_blank" rel="noopener">Open {{ failure.track.title }} in Spotify</a>
            } @else {
              Could not control Spotify.
              @if (failure.requestId; as requestId) {
                Request id: {{ requestId }}
              }
            }
          </p>
        }
        @if (track || pinned()) {
          <div class="controls">
            <button type="button" class="btn icon" aria-label="Back 10 seconds" [disabled]="!movable()" (click)="player.skip(-skip)">−10</button>
            <button type="button" class="btn icon main" [attr.aria-label]="player.state() === 'playing' ? 'Pause' : 'Play'"
              [disabled]="!track || player.state() === 'frozen' || player.busy()" (click)="player.toggle()">
              @if (player.state() === 'playing') {
                <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M6 4h4v16H6zM14 4h4v16h-4z" /></svg>
              } @else {
                <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7 4.5v15l13-7.5z" /></svg>
              }
            </button>
            <button type="button" class="btn icon" aria-label="Forward 10 seconds" [disabled]="!movable()" (click)="player.skip(skip)">+10</button>
          </div>
          <div class="now">
            @if (track) {
              <div class="title">{{ track.title }}</div>
              <div class="muted sub">{{ info(track) }}@if (track.bpm !== null) { · <app-bpm [bpm]="track.bpm" [factor]="track.bpmFactor" /> BPM}</div>
            } @else {
              <div class="title">Nothing playing</div>
              <div class="muted sub">Play a track from a list.</div>
            }
          </div>
          <div class="prog">
            <span class="time muted sub">{{ time(shown()) }}</span>
            <input type="range" min="0" step="1000" aria-label="Position in track" [max]="track?.durationMs ?? 0" [value]="shown()"
              [disabled]="!movable()" (input)="scrub($event)" (change)="seekTo($event)" />
            <span class="time muted sub">{{ time(track?.durationMs ?? 0) }}</span>
          </div>
          @if (track && (player.state() === 'stopped' || player.state() === 'frozen')) {
            <span class="state muted sub">{{ player.state() === 'stopped' ? 'Stopped' : 'Frozen' }}</span>
          }
        }
      </footer>
    }
  `,
  styles: `
    :host { display: block; position: sticky; bottom: 0; }
    footer { background: var(--surface); border-top: 1px solid var(--border); padding: var(--space-3) var(--gutter); display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-4) var(--space-5); }
    footer.frozen, footer.idle > :not(.alert) { filter: grayscale(1); opacity: 0.55; }
    .alert { flex: 1 0 100%; margin: 0; }
    .controls { display: flex; gap: var(--space-2); align-items: center; }
    .main { width: var(--touch-large); height: var(--touch-large); background: var(--text); color: var(--bg); }
    .btn:disabled { opacity: 0.5; cursor: default; }
    .now { min-width: 160px; }
    .title { font-size: var(--text-base); font-weight: 500; }
    .prog { flex: 1 1 320px; display: flex; align-items: center; gap: var(--space-3); min-width: 0; }
    .prog input { flex: 1; min-width: 0; accent-color: var(--accent); }
    .time { min-width: 3ch; text-align: center; }
  `,
})
export class PlayerBarComponent {
  protected readonly player = inject(PlayerStore);
  /** Always there, also before anything was played (the set screen). */
  readonly pinned = input(false);
  protected readonly skip = SKIP_MS;
  protected readonly time = formatTime;
  /** The position of the thumb while she drags it; null otherwise. */
  private readonly scrubbing = signal<number | null>(null);
  protected readonly shown = computed(() => this.scrubbing() ?? this.player.positionMs());
  /** The progress and ±10 s work while the track plays or is paused. */
  protected readonly movable = computed(() => (this.player.state() === 'playing' || this.player.state() === 'paused') && !this.player.busy());

  /** Artists and key; the BPM follows in the template, with its marker when she corrected it. */
  protected info(track: PlayTrack): string {
    return [track.artists.join(', '), track.key].filter((part) => part !== null).join(' · ');
  }

  protected spotifyUrl(track: PlayTrack): string {
    return `https://open.spotify.com/track/${encodeURIComponent(track.reference)}`;
  }

  /** While dragging the thumb only follows her hand; the seek is sent once, when she lets go. */
  protected scrub(event: Event): void {
    this.scrubbing.set(Number((event.target as HTMLInputElement).value));
  }

  protected seekTo(event: Event): void {
    this.scrubbing.set(null);
    void this.player.seek(Number((event.target as HTMLInputElement).value));
  }
}
