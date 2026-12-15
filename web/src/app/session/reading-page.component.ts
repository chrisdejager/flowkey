import { ChangeDetectionStrategy, Component, DestroyRef, inject, signal } from '@angular/core';
import { Router } from '@angular/router';
import { FlowkeyApi } from '../api/flowkey-api';
import { requestIdOf } from '../api/request-id';
import { READ_POLL_MS } from '../index/index.store';
import { SessionStore } from './session.store';

interface Problem {
  readonly text: string;
  readonly requestId: string | null;
}

/**
 * Route /reading: the waiting screen of her first library read (sessionGuard sends her here). It asks how the read is
 * doing every READ_POLL_MS while it is open; once it is done it loads her session anew and opens the picker. A failed
 * read, or a failed question, shows "Try again", which queues a read (none when one is on its way) and asks again.
 */
@Component({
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
        <div class="spinner" role="status" aria-label="Reading your library"></div>
      }
      <p class="note sub">When it is done, you choose a playlist to work on.</p>
    </section>
  `,
  styles: `
    :host { display: flex; justify-content: center; align-items: center; min-height: 80vh; }
    .box { width: 100%; max-width: 440px; padding: 32px; display: flex; flex-direction: column; gap: var(--space-4); }
    h1 { font-size: var(--text-lg); }
    .btn { align-self: flex-start; }
    .spinner { width: 28px; height: 28px; border: 3px solid var(--border-control); border-top-color: var(--accent); border-radius: 50%; animation: spin 0.9s linear infinite; }
    @keyframes spin { to { transform: rotate(360deg); } }
    @media (prefers-reduced-motion: reduce) { .spinner { animation-duration: 3s; } }
  `,
})
export class ReadingPageComponent {
  private readonly api = inject(FlowkeyApi);
  private readonly session = inject(SessionStore);
  private readonly router = inject(Router);
  private timer: ReturnType<typeof setTimeout> | undefined;
  private left = false;

  protected readonly problem = signal<Problem | null>(null);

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
    let state: string;
    try {
      state = (await this.api.libraryRead()).state;
    } catch (failure: unknown) {
      this.problem.set({ text: 'Could not check how the reading is doing.', requestId: requestIdOf(failure) });
      return;
    }
    if (this.left) {
      return;
    }
    if (state === 'done') {
      // A failed load is asked again by sessionGuard on the way to the picker.
      await this.session.load().catch(() => null);
      await this.router.navigateByUrl('/');
    } else if (state === 'failed') {
      this.problem.set({ text: 'Reading your library did not work.', requestId: null });
    } else {
      this.timer = setTimeout(() => void this.check(), READ_POLL_MS);
    }
  }
}
