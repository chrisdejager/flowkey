import { ChangeDetectionStrategy, Component, Injectable, inject, output, signal } from '@angular/core';

export interface CreateFailure {
  readonly message: string;
  readonly requestId: string | null;
}

/** One that came after the DJ closed its dialog: of which playlist, as the DJ can be making another one by then. */
export interface MissedFailure extends CreateFailure {
  readonly name: string;
}

/** The playlist that could not be made after the DJ closed its dialog, until the DJ dismisses the message or opens the dialog again. */
@Injectable({ providedIn: 'root' })
export class MissedPlaylist {
  readonly failure = signal<MissedFailure | null>(null);
}

/** Its message: in the sidebar under "New playlist" (NewPlaylistComponent), or above the player bar (App) while the sidebar does not show all of it. */
@Component({
  selector: 'app-missed-playlist',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (missed.failure(); as failure) {
      <div class="alert" role="alert">
        <p>
          “{{ failure.name }}”: {{ failure.message }}
          @if (failure.requestId; as requestId) {
            Request id: {{ requestId }}
          }
        </p>
        <button type="button" class="btn ghost icon" aria-label="Dismiss" (click)="missed.failure.set(null); dismissed.emit()">×</button>
      </div>
    }
  `,
  styles: `
    :host { display: block; }
    .alert { display: flex; align-items: flex-start; gap: var(--space-1); overflow-wrap: anywhere; }
    p { flex: 1; min-width: 0; padding-top: var(--space-2); }
    .btn { flex: none; font-size: 18px; }
  `,
})
export class MissedPlaylistComponent {
  protected readonly missed = inject(MissedPlaylist);
  readonly dismissed = output();
}
