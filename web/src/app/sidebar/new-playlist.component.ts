import { ChangeDetectionStrategy, Component, ElementRef, inject, output, signal, viewChild } from '@angular/core';
import { Router } from '@angular/router';
import { FlowkeyApi } from '../api/flowkey-api';
import { errorCodeOf, requestIdOf } from '../api/request-id';
import { limitedText, retryAtOf } from '../api/source-busy';

interface CreateFailure {
  readonly message: string;
  readonly requestId: string | null;
}

/** The dialog stays at least this long after "Create": the second click of a double-click (500 ms by default) ends on it, not on the page. */
const DIALOG_STAYS_MS = 600;
const NO_NAME = 'A playlist name has 1 to 100 characters.';

/**
 * "New playlist" and its dialog: only a name. The playlist is made in Spotify at once and opens as the source playlist. The
 * id is made once per opened dialog, so a second try, also after an answer that never came, is the same command and
 * makes one playlist. The browser's own dialog keeps the focus inside, closes on Escape and gives the focus back. She can
 * close it while the playlist is being made: that cannot be stopped, so it comes in her list, but does not open.
 */
@Component({
  selector: 'app-new-playlist',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <button type="button" class="btn primary new" aria-haspopup="dialog" (click)="show()"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" aria-hidden="true"><path d="M12 4v16M4 12h16"/></svg>New playlist</button>
    <dialog #dialog aria-labelledby="new-playlist-title" aria-describedby="new-playlist-note">
      <form novalidate (submit)="create($event)">
        <h2 id="new-playlist-title">New playlist</h2>
        <label>
          Name
          <input #field type="text" autofocus maxlength="100" autocomplete="off" [value]="name()" (input)="name.set(field.value)" [readOnly]="busy()"
            [attr.aria-invalid]="failure()?.message === noName ? true : null" />
        </label>
        <p id="new-playlist-note" class="muted sub">Starts empty and is created in your Spotify right away. New playlists are public on Spotify; you can make them private there.</p>
        @if (failure(); as failure) {
          <p class="alert" role="alert">
            {{ failure.message }}
            @if (failure.requestId; as requestId) {
              Request id: {{ requestId }}
            }
          </p>
        }
        <div class="actions">
          <button type="button" class="btn ghost" (click)="dialog.close()">Cancel</button>
          <button type="submit" class="btn primary" [attr.aria-disabled]="busy() ? true : null">{{ busy() ? 'Creating…' : 'Create' }}</button>
        </div>
      </form>
    </dialog>
  `,
  styles: `
    :host { display: block; }
    .new { width: 100%; min-height: var(--touch-large); justify-content: center; }
    dialog { width: min(420px, 92vw); padding: 22px; border: 1px solid var(--border); border-radius: var(--radius-card); background: var(--surface); color: var(--text); box-shadow: var(--shadow); }
    dialog::backdrop { background: rgb(0 0 0 / 65%); }
    form { display: grid; gap: 14px; }
    label { display: grid; gap: var(--space-1); font-weight: 600; }
    input { width: 100%; font-weight: 400; }
    .alert { overflow-wrap: anywhere; }
    .actions { display: flex; justify-content: flex-end; gap: var(--space-2); }
    [aria-disabled] { opacity: 0.6; cursor: wait; }
  `,
})
export class NewPlaylistComponent {
  private readonly api = inject(FlowkeyApi);
  private readonly router = inject(Router);
  private readonly dialog = viewChild.required<ElementRef<HTMLDialogElement>>('dialog');

  /** Spotify has a new playlist of hers, also when she closed the dialog meanwhile. */
  readonly created = output();

  protected readonly noName = NO_NAME;
  protected readonly name = signal('');
  protected readonly busy = signal(false);
  protected readonly failure = signal<CreateFailure | null>(null);
  /** Of the playlist this dialog makes: another one each time it opens. */
  private id = '';

  protected show(): void {
    this.id = crypto.randomUUID();
    this.name.set('');
    this.busy.set(false);
    this.failure.set(null);
    this.dialog().nativeElement.showModal();
  }

  protected async create(event: Event): Promise<void> {
    event.preventDefault();
    if (this.busy()) {
      return;
    }
    const name = this.name().trim();
    if (name === '') {
      this.failure.set({ message: NO_NAME, requestId: null });
      return;
    }
    const id = this.id;
    const stays = new Promise((resolve) => setTimeout(resolve, DIALOG_STAYS_MS));
    this.busy.set(true);
    this.failure.set(null);
    try {
      await this.api.createPlaylist({ playlistId: id, name });
    } catch (failure: unknown) {
      if (this.id === id) {
        this.failure.set({ message: message(failure), requestId: requestIdOf(failure) });
        this.busy.set(false);
      }
      return;
    }
    this.created.emit();
    await stays;
    const dialog = this.dialog().nativeElement;
    if (this.id === id && dialog.open) {
      dialog.close();
      await this.router.navigate(['/set', id]);
    }
  }
}

/** Spotify limiting Flowkey until a named moment says so; otherwise the text of the code. */
function message(failure: unknown): string {
  const retryAt = retryAtOf(failure);
  if (retryAt !== null) {
    return limitedText(retryAt);
  }
  switch (errorCodeOf(failure)) {
    case 'invalid_playlist_name':
      return NO_NAME;
    case 'change_refused':
      return 'Spotify refused to create the playlist.';
    case 'source_unavailable':
      return 'Spotify is busy. Try again in a moment.';
    default:
      return 'Could not create the playlist. Try again.';
  }
}
