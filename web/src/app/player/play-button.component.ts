import { ChangeDetectionStrategy, Component, inject, input, output } from '@angular/core';
import { LibraryTrack } from '../api/types';
import { PlayerStore } from './player.store';

/**
 * The round play button of a track of the DJ's library in a list: starts it from 0:00 in their Spotify, as part of the row's playlist when the
 * list is one (`playlistId`). Sits beside the row's own button, never inside it.
 */
@Component({
  selector: 'app-play-button',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <button type="button" class="btn icon" [attr.aria-label]="'Play ' + track().title" [disabled]="player.busy()" (click)="played.emit(); play()">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7 4.5v15l13-7.5z" /></svg>
    </button>
  `,
  styles: `
    :host { display: inline-flex; flex: none; }
  `,
})
export class PlayButtonComponent {
  protected readonly player = inject(PlayerStore);

  readonly track = input.required<LibraryTrack>();
  /** The playlist the row belongs to (the source playlist or an opened one); none for a suggestion. */
  readonly playlistId = input<string>();
  /** Emits when the DJ presses the button, so a list can do more than play (make the track the candidate). */
  readonly played = output<void>();

  protected play(): void {
    void this.player.play({ ...this.track(), inLibrary: true, playlistId: this.playlistId() });
  }
}
