import { ChangeDetectionStrategy, Component, computed, inject, input, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { limitedText } from '../api/source-busy';
import { BpmComponent } from '../bpm/bpm.component';
import { KeyComponent } from '../key/key.component';
import { DeviceMenuComponent } from './device-menu.component';
import { formatTime } from './player-clock';
import { mainButtonLabel, stateText } from './player-labels';
import { PlayerStore } from './player.store';
import { VolumePopupComponent } from './volume-popup.component';

const SKIP_MS = 10_000;

/**
 * The player bar across the bottom: title and artist, −10 s, play/pause, +10 s, the progress the DJ can click or drag,
 * and the time. A track of the DJ's library shows their key and BPM; one that is not (Spotify's title and artists, also
 * an episode or a local file) says "Not in your library" instead, with a heart on the right that adds it to the DJ's Liked
 * songs (not for an episode or a local file), and a stopped episode or local file cannot be played
 * again (no reference). Under the artist line "from <playlist>" when Spotify said it plays from one of the DJ's playlists: a link
 * that opens it as the source playlist with the track selected (`?select=<source>:<reference>`). Grey and frozen while the app has no focus, and while it asks Spotify what plays after focus came back
 * ("Checking Spotify…"). Greyed out at the end of the track, which stays shown
 * while the main button offers to play it again from the start (the app no longer knows what Spotify plays then). A refused command shows here too; for no_active_device
 * with a link that opens the track in Spotify, while Spotify limits Flowkey with the time the DJ can try again. Elsewhere it appears once something was played or refused; pinned (the
 * set screen) it is always there, greyed out with every control disabled until a track is played, but for the device
 * button on the right (`app-device-menu`): the DJ can choose the device the first play goes to. Next to it the volume
 * button (`app-volume-popup`), enabled once Spotify named a device: the slider when that device takes a volume, else a
 * note that it sets its own.
 */
@Component({
  selector: 'app-player-bar',
  imports: [BpmComponent, DeviceMenuComponent, KeyComponent, RouterLink, VolumePopupComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @let track = player.track();
    @if (track || player.error() || pinned()) {
      <footer aria-label="Player" [class.frozen]="frozen()" [class.ended]="player.state() === 'ended'" [class.idle]="!track">
        @if (player.error(); as failure) {
          <p class="alert" role="alert">
            @if (failure.code === 'no_active_device') {
              No active Spotify device. Open Spotify on one of your devices, then play again.
              @if (failure.track?.reference; as reference) {
                <a [href]="spotifyUrl(reference)" target="_blank" rel="noopener">Open {{ failure.track?.title }} in Spotify</a>
              }
            } @else if (failure.code === 'unknown_device') {
              That device is no longer there. Open the device list and choose another one.
            } @else if (failure.code === 'volume_not_allowed') {
              This device sets its own volume. Change it on the device.
            } @else if (failure.code === 'permission_missing') {
              Flowkey may not add to your Liked songs yet. <a href="/api/auth/login">Log in with Spotify once more</a> to allow it.
            } @else if (failure.code === 'change_refused') {
              Spotify did not add {{ failure.track?.title }} to your Liked songs.
            } @else {
              @if (failure.retryAt; as retryAt) {
                {{ limited(retryAt) }}
              } @else {
                Could not control Spotify.
              }
              @if (failure.requestId; as requestId) {
                Request id: {{ requestId }}
              }
            }
          </p>
        }
        @if (track || pinned()) {
          <div class="controls">
            <button type="button" class="btn icon" aria-label="Back 10 seconds" [disabled]="!movable()" (click)="player.skip(-skip)">−10</button>
            <button type="button" class="btn icon main" [attr.aria-label]="mainLabel()" [attr.title]="player.state() === 'ended' ? mainLabel() : null"
              [disabled]="!player.canToggle() || player.busy()" (click)="player.toggle()">
              @if (player.state() === 'playing') {
                <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M6 4h4v16H6zM14 4h4v16h-4z" /></svg>
              } @else if (player.state() === 'ended') {
                <svg class="restart" width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 5V1L7 6l5 5V7c3.31 0 6 2.69 6 6s-2.69 6-6 6-6-2.69-6-6H4c0 4.42 3.58 8 8 8s8-3.58 8-8-3.58-8-8-8z" /></svg>
              } @else {
                <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7 4.5v15l13-7.5z" /></svg>
              }
            </button>
            <button type="button" class="btn icon" aria-label="Forward 10 seconds" [disabled]="!movable()" (click)="player.skip(skip)">+10</button>
          </div>
          <div class="now">
            @if (track) {
              <div class="title">{{ track.title }}</div>
              @if (track.inLibrary) {
                <div class="muted sub line"><span class="artists">{{ track.artists.join(', ') }}</span> · <app-key [code]="track.key" /> · <span><app-bpm [bpm]="track.bpm" [factor]="track.bpmFactor" /> BPM</span></div>
              } @else {
                <div class="muted sub">{{ track.artists.length > 0 ? track.artists.join(', ') + ' · ' : '' }}{{ player.liked() ? 'Added to your Liked songs' : 'Not in your library' }}</div>
              }
              @if (track.playlistId && track.playlistName) {
                <a class="from sub" [routerLink]="['/set', track.playlistId]" [queryParams]="track.reference === null ? {} : { select: track.source + ':' + track.reference }">from {{ track.playlistName }}</a>
              }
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
          @if (track && stateText(); as label) {
            <span class="state muted sub">{{ label }}</span>
          }
          <div class="tools">
            @if (track && !track.inLibrary && track.reference !== null) {
              <button type="button" class="btn icon like" [class.liked]="player.liked()" [attr.aria-label]="likeLabel()" [attr.title]="likeLabel()"
                [attr.aria-disabled]="player.liked()" [disabled]="frozen() || player.busy()" (click)="player.like()">
                <svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20s-7.5-4.6-9-9.2C1.9 7.3 4.2 4.5 7.3 4.500c2 0 3.7 1.1 4.7 2.8 1-1.7 2.7-2.8 4.7-2.8 3.1 0 5.4 2.8 4.3 6.300C19.5 15.4 12 20 12 20z" /></svg>
              </button>
            }
            <app-device-menu #devices [disabled]="frozen()" />
            <app-volume-popup [disabled]="frozen()" (focusLost)="devices.focus()" />
          </div>
        }
      </footer>
    }
  `,
  styles: `
    /* Above what a screen keeps in place while it scrolls (z-index 1), so the bar's menus are too. */
    :host { display: block; position: relative; z-index: 2; }
    footer { background: var(--surface-side); border-top: 1px solid var(--border); padding: var(--space-3) max(var(--gutter), var(--safe-right)) max(var(--space-3), var(--safe-bottom)) max(var(--gutter), var(--safe-left)); display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-4) var(--space-5); }
    footer.frozen > *, footer.idle > :not(.alert, .tools), footer.ended > .now, footer.ended > .prog, footer.ended > .state { filter: grayscale(1); opacity: 0.55; }
    .alert { flex: 1 0 100%; margin: 0; }
    .controls { display: flex; gap: var(--space-2); align-items: center; }
    .main { width: var(--touch-large); height: var(--touch-large); background: var(--accent); color: var(--on-accent); }
    .main:hover:not(:disabled) { background: var(--accent); filter: brightness(1.08); }
    .btn:disabled { opacity: 0.5; cursor: default; }
    .now { min-width: 160px; }
    .title { font-weight: 700; }
    .from { color: var(--accent); text-decoration: none; }
    .from:hover, .from:focus { text-decoration: underline; }
    .prog { flex: 1 1 320px; display: flex; align-items: center; gap: var(--space-3); min-width: 0; }
    .prog input { flex: 1; min-width: 0; accent-color: var(--accent); }
    .time { min-width: 3ch; text-align: center; }
    .tools { display: flex; align-items: center; gap: var(--space-3); margin-left: auto; }
    .like svg { fill: none; stroke: currentColor; stroke-width: 1.8; stroke-linejoin: round; }
    .like.liked { color: var(--accent); cursor: default; }
    .like.liked svg { fill: currentColor; }
    /* For a finger the link reaches over the line above it, which takes no tap. */
    @media (pointer: coarse) { .now .from { display: block; padding: 18px 0 4px; margin: -18px 0 -4px; } }
    /* A narrow screen: one low line, on a phone two, with each text on one line of its own, cut off with "…". */
    @media (max-width: 999.98px) {
      footer { padding-top: var(--space-2); padding-bottom: max(var(--space-2), var(--safe-bottom)); display: grid; grid-template-columns: auto minmax(0, 1fr) minmax(0, 1.2fr) auto auto; gap: var(--space-1) var(--space-4); }
      .alert { grid-column: 1 / -1; }
      .now { min-width: 0; line-height: 1.3; }
      .title, .now .sub { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
      .line { display: flex; align-items: center; gap: var(--space-1); }
      .line > * { flex: none; }
      .line > .artists { flex: 0 1 auto; min-width: 0; overflow: hidden; text-overflow: ellipsis; }
      .now .from { display: block; }
      .tools { gap: var(--space-2); }
    }
    @media (max-width: 639.98px) {
      footer { grid-template-columns: auto minmax(0, 1fr) auto auto; column-gap: var(--space-3); }
      .now { grid-area: auto / 1 / auto / 3; }
      .state { grid-column: 3; }
      .tools { grid-column: 4; }
      .controls { grid-row: 3; }
      .prog { grid-area: 3 / 2 / auto / -1; }
    }
  `,
})
export class PlayerBarComponent {
  protected readonly player = inject(PlayerStore);
  /** Always there, also before anything was played (the set screen). */
  readonly pinned = input(false);
  protected readonly skip = SKIP_MS;
  protected readonly time = formatTime;
  protected readonly limited = limitedText;
  /** The position of the thumb while the DJ drags it; null otherwise. */
  private readonly scrubbing = signal<number | null>(null);
  protected readonly shown = computed(() => this.scrubbing() ?? this.player.positionMs());
  /** The main button pauses what plays; after the end it plays the track again from 0:00, and says so. */
  protected readonly mainLabel = computed(() => mainButtonLabel(this.player.state()));
  protected readonly likeLabel = computed(() => (this.player.liked() ? 'Added to your Liked songs' : 'Add to your Liked songs'));
  protected readonly stateText = computed(() => stateText(this.player.state()));
  /** Frozen while the app has no focus and while it asks Spotify what plays: the look and the controls are the same. */
  protected readonly frozen = computed(() => this.player.state() === 'frozen' || this.player.state() === 'checking');
  /** The progress and ±10 s work while the track plays or is paused. */
  protected readonly movable = computed(() => (this.player.state() === 'playing' || this.player.state() === 'paused') && !this.player.busy());

  protected spotifyUrl(reference: string): string {
    return `https://open.spotify.com/track/${encodeURIComponent(reference)}`;
  }

  /** While dragging the thumb only follows the DJ's hand; the seek is sent once, when the DJ lets go. */
  protected scrub(event: Event): void {
    this.scrubbing.set(Number((event.target as HTMLInputElement).value));
  }

  protected seekTo(event: Event): void {
    this.scrubbing.set(null);
    void this.player.seek(Number((event.target as HTMLInputElement).value));
  }
}
