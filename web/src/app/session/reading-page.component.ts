import { DecimalPipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, DestroyRef, computed, inject, signal } from '@angular/core';
import { Router } from '@angular/router';
import { FlowkeyApi } from '../api/flowkey-api';
import { requestIdOf } from '../api/request-id';
import { waitingText } from '../api/source-busy';
import { LibraryReadStatus } from '../api/types';
import { READ_POLL_MS } from '../index/index.store';
import { waitsForLogin } from './login-required';
import { SessionStore } from './session.store';

interface Problem {
  readonly text: string;
  readonly requestId: string | null;
}

/**
 * Route /reading: the waiting screen of her first library read (sessionGuard sends her here). It asks how the read is
 * doing every READ_POLL_MS while it is open and shows how many of her playlists are read, with a progress bar (one
 * without a value until they are listed), and while Spotify asks the read to wait, when it goes on; once it is done it
 * loads her session anew and opens the picker. A read stopped because Spotify no longer accepts her login sends her to
 * the login screen. Another failed read, or a failed question, shows "Try again", which queues a read (none when one is
 * on its way) and asks again.
 */
@Component({
  imports: [DecimalPipe],
  selector: 'app-reading-page',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <section class="card box" aria-labelledby="reading-title" [attr.aria-busy]="problem() === null">
      <h1 id="reading-title">Reading your Spotify library</h1>
      <p class="note">Flowkey reads all your playlists and Liked songs once, to know which sets each track was in and when you first found it. This takes a while; you can close this page, it carries on.</p>
      @if (problem(); as problem) {
        <p class="alert" role="alert">
          {{ problem.text }}
          @if (problem.requestId; as requestId) {
            Request id: {{ requestId }}
          }
        </p>
        <button type="button" class="btn" (click)="tryAgain()">Try again</button>
      } @else {
        @let total = read()?.playlistsTotal ?? null;
        @if (total !== null) {
          <!-- No playlists at all: all of them are read, a full bar (a progress max of 0 does not exist). -->
          <progress [max]="total || 1" [value]="total === 0 ? 1 : read()?.playlistsDone" aria-label="Playlists read"></progress>
          <div class="counts" aria-live="polite">
            <span>{{ read()?.playlistsDone | number }} of {{ total | number }} playlists</span>
            <span class="muted">Liked songs: {{ read()?.likedSongs ? 'done' : 'to do' }}</span>
          </div>
          @if (waiting(); as waiting) {
            <p class="note waiting" aria-live="polite">{{ waiting }}</p>
          }
        } @else {
          <progress aria-label="Playlists read"></progress>
          <div class="counts" aria-live="polite"><span>Listing your playlists…</span></div>
        }
      }
      <p class="note sub">When it is done, you choose a playlist to work on.</p>
    </section>
  `,
  styles: `
    :host { display: flex; justify-content: center; align-items: center; min-height: 80vh; }
    .box { width: 100%; max-width: 440px; padding: 32px; display: flex; flex-direction: column; gap: var(--space-4); }
    h1 { font-size: var(--text-lg); }
    .btn { align-self: flex-start; }
    progress { width: 100%; height: 8px; accent-color: var(--accent); }
    .counts { display: flex; justify-content: space-between; gap: var(--space-4); font-size: var(--text-md); font-variant-numeric: tabular-nums; }
  `,
})
export class ReadingPageComponent {
  private readonly api = inject(FlowkeyApi);
  private readonly session = inject(SessionStore);
  private readonly router = inject(Router);
  private timer: ReturnType<typeof setTimeout> | undefined;
  private left = false;

  protected readonly problem = signal<Problem | null>(null);
  /** The latest answer: how far the read is. */
  protected readonly read = signal<LibraryReadStatus | null>(null);
  /** While Spotify asks the read to wait: until when. */
  protected readonly waiting = computed(() => waitingText(this.read()));

  constructor() {
    inject(DestroyRef).onDestroy(() => {
      this.left = true;
      clearTimeout(this.timer);
    });
    void this.check();
  }

  protected async tryAgain(): Promise<void> {
    this.problem.set(null);
    try {
      await this.api.refreshIndex();
    } catch (failure: unknown) {
      this.problem.set({ text: 'Could not start reading your library.', requestId: requestIdOf(failure) });
      return;
    }
    await this.check();
  }

  private async check(): Promise<void> {
    let read: LibraryReadStatus;
    try {
      read = await this.api.libraryRead();
    } catch (failure: unknown) {
      this.problem.set({ text: 'Could not check how the reading is doing.', requestId: requestIdOf(failure) });
      return;
    }
    if (this.left) {
      return;
    }
    this.read.set(read);
    const state = read.state;
    if (state === 'done') {
      // A failed load is asked again by sessionGuard on the way to the picker.
      await this.session.load().catch(() => null);
      await this.router.navigateByUrl('/');
    } else if (waitsForLogin(read)) {
      await this.router.navigateByUrl('/login');
    } else if (state === 'failed') {
      this.problem.set({ text: 'Reading your library did not work.', requestId: null });
    } else {
      this.timer = setTimeout(() => void this.check(), READ_POLL_MS);
    }
  }
}
