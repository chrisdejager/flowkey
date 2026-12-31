import { HttpErrorResponse } from '@angular/common/http';
import { ChangeDetectionStrategy, Component, ElementRef, inject, input, output, signal, viewChild } from '@angular/core';
import { Router } from '@angular/router';
import { FlowkeyApi } from '../api/flowkey-api';
import { errorCodeOf, requestIdOf } from '../api/request-id';
import { limitedText, retryAtOf } from '../api/source-busy';
import { CreateFailure, MissedPlaylist, MissedPlaylistComponent } from './missed-playlist.component';
import { SidebarState } from './sidebar-state';

/** The dialog stays at least this long after "Create": the second click of a double-click (500 ms by default) ends on it, not on the page. */
const DIALOG_STAYS_MS = 600;
/** A pasted tab, for one: the API refuses them in a name. */
const CONTROL_CHARACTERS = /\p{Cc}/gu;
const NO_NAME = 'A playlist name has 1 to 100 characters.';

/**
 * "New playlist" and its dialog: only a name. The playlist is made in Spotify at once and opens as the source playlist. The
 * id is made once per opened dialog, so a second try is the same command: it makes no second playlist when the first one
 * is in Flowkey's index, also when its answer never came here. When Spotify's answer never came to Flowkey the index does not have it, and
 * a second try can make a second one: then the dialog says to look in Spotify first. The browser's own dialog keeps the focus
 * inside, closes on Escape and gives the focus back. The DJ can close it while the playlist is being made: that cannot
 * be stopped, so it comes in the DJ's list, but does not open. When it then fails, the sidebar says so under the
 * button, with its name, until the DJ dismisses it or opens the dialog again (`MissedPlaylistComponent`; App says it
 * while the sidebar is collapsed or closed); a dialog that is open by then says it too, as nothing behind it is
 * announced.
 */
@Component({
  selector: 'app-new-playlist',
  imports: [MissedPlaylistComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <button #opener type="button" class="btn primary new" [class.icon]="iconOnly()" aria-haspopup="dialog" [attr.aria-label]="iconOnly() ? 'New playlist' : null" [title]="iconOnly() ? 'New playlist' : ''" (click)="show()"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" aria-hidden="true"><path d="M12 4v16M4 12h16"/></svg>{{ iconOnly() ? '' : 'New playlist' }}</button>
    @if (sidebar.whole()) {
      <app-missed-playlist (dismissed)="opener.focus()" />
    }
    <dialog #dialog aria-labelledby="new-playlist-title" aria-describedby="new-playlist-note">
      <form novalidate (submit)="create($event)">
        <h2 id="new-playlist-title">New playlist</h2>
        <label>
          Name
          <input #field type="text" autofocus maxlength="100" autocomplete="off" [value]="name()" (input)="name.set(field.value)" [readOnly]="busy()"
            [attr.aria-invalid]="failure()?.message === noName ? true : null" />
        </label>
        <p id="new-playlist-note" class="muted sub">Starts empty and is created in your Spotify right away. New playlists are public on Spotify; you can make them private there.</p>
        @if (missed(); as failure) {
          <p class="alert" role="alert">
            “{{ failure.name }}”: {{ failure.message }}
            @if (failure.requestId; as requestId) {
              Request id: {{ requestId }}
            }
          </p>
        }
        @if (failure(); as failure) {
          <p class="alert" role="alert">
            {{ failure.message }}
            @if (failure.requestId; as requestId) {
              Request id: {{ requestId }}
            }
          </p>
        }
        <p class="making muted sub" role="status">{{ busy() ? 'The playlist is still being made. You can close this: it will show in your list.' : '' }}</p>
        <div class="actions">
          <button type="button" class="btn ghost" (click)="dialog.close()">{{ busy() ? 'Close' : 'Cancel' }}</button>
          <button type="submit" class="btn primary" [attr.aria-disabled]="busy() ? true : null">{{ busy() ? 'Creating…' : 'Create' }}</button>
        </div>
      </form>
    </dialog>
  `,
  styles: `
    :host { display: block; }
    .new { width: 100%; min-height: var(--touch-large); justify-content: center; }
    .new.icon { width: var(--touch); min-height: var(--touch); }
    /* An open one stays in sight when the sidebar around it closes (a tablet that is turned). */
    dialog { visibility: visible; width: min(420px, 92vw); padding: 22px; border: 1px solid var(--border); border-radius: var(--radius-card); background: var(--surface); color: var(--text); box-shadow: var(--shadow); }
    dialog::backdrop { background: rgb(0 0 0 / 65%); }
    form { display: grid; gap: 14px; }
    label { display: grid; gap: var(--space-1); font-weight: 600; }
    input { width: 100%; font-weight: 400; }
    .alert { overflow-wrap: anywhere; }
    app-missed-playlist { padding-left: 10px; }
    .making:empty { display: none; }
    .actions { display: flex; justify-content: flex-end; gap: var(--space-2); }
    [aria-disabled] { opacity: 0.6; cursor: wait; }
  `,
})
export class NewPlaylistComponent {
  private readonly api = inject(FlowkeyApi);
  private readonly router = inject(Router);
  private readonly dialog = viewChild.required<ElementRef<HTMLDialogElement>>('dialog');

  /** The button shows its icon only (the collapsed sidebar). */
  readonly iconOnly = input(false);
  /** Spotify has a new playlist of the DJ's, also when the DJ closed the dialog meanwhile. */
  readonly created = output();
  /** The new playlist opens. */
  readonly opened = output();

  protected readonly noName = NO_NAME;
  protected readonly name = signal('');
  protected readonly busy = signal(false);
  protected readonly failure = signal<CreateFailure | null>(null);
  protected readonly missed = inject(MissedPlaylist).failure;
  protected readonly sidebar = inject(SidebarState);
  /** Of the playlist this dialog makes: another one each time it opens. */
  private id = '';

  protected show(): void {
    this.id = crypto.randomUUID();
    this.name.set('');
    this.busy.set(false);
    this.failure.set(null);
    this.missed.set(null);
    this.dialog().nativeElement.showModal();
  }

  protected async create(event: Event): Promise<void> {
    event.preventDefault();
    if (this.busy()) {
      return;
    }
    const name = this.name().replace(CONTROL_CHARACTERS, ' ').trim();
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
    } catch (error: unknown) {
      const failure = { message: message(error), requestId: requestIdOf(error) };
      if (this.id === id && this.dialog().nativeElement.open) {
        this.failure.set(failure);
        this.busy.set(false);
      } else {
        this.missed.set({ ...failure, name });
      }
      return;
    }
    this.created.emit();
    await stays;
    const dialog = this.dialog().nativeElement;
    if (this.id === id && dialog.open) {
      dialog.close();
      this.opened.emit();
      await this.router.navigate(['/set', id]);
    }
  }
}

/** Spotify limiting Flowkey until a named moment made nothing and says so; otherwise the text of the code. */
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
      return 'Spotify is busy. The playlist may already be there: look in Spotify before you try again.';
    default:
      return refused(failure) ? 'Could not create the playlist. Try again.' : 'Something went wrong. The playlist may already be in Spotify: look there before you try again.';
  }
}

/** A 4xx: Spotify was not asked, or made nothing. Without an answer, or on a 5xx, it may have made the playlist. */
function refused(failure: unknown): boolean {
  return failure instanceof HttpErrorResponse && failure.status >= 400 && failure.status < 500;
}
