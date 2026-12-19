import { Injectable, computed, inject, signal } from '@angular/core';
import { Router } from '@angular/router';
import { FlowkeyApi } from '../api/flowkey-api';
import { requestIdOf } from '../api/request-id';
import { IndexStatus, LibraryReadStatus } from '../api/types';
import { waitsForLogin } from '../session/login-required';

/** How often a library read on its way is asked after: the reading screen asks as often. */
export const READ_POLL_MS = 2000;

/**
 * The header's index: how many of her tracks have a key and BPM, and the Refresh button (a read of her whole library,
 * all her playlists and Liked songs, by the worker). While a refresh follows its read, `read` is the latest answer, so
 * the header shows how far it is; a read already on its way when the app loads is followed the same way. `refreshes`
 * counts the finished refreshes, so the set page can read again what it shows. A read stopped because Spotify no
 * longer accepts her login sends her to the login screen, as any other screen goes there then.
 */
@Injectable({ providedIn: 'root' })
export class IndexStore {
  private readonly api = inject(FlowkeyApi);
  private readonly router = inject(Router);
  private readonly statusState = signal<IndexStatus | null>(null);
  private readonly refreshingState = signal(false);
  private readonly errorState = signal<{ readonly requestId: string | null } | null>(null);
  private readonly refreshesState = signal(0);
  private readonly readState = signal<LibraryReadStatus | null>(null);

  /** Null until the first answer; the header shows nothing for it then. */
  readonly status = this.statusState.asReadonly();
  /**
   * True once the status says none of her tracks has a key and BPM (her real library until phase 3 adds a provider):
   * nothing can match, so mode Suggestions shows a notice instead (`SuggestionsComponent`, `SetStore`). A single
   * track without them, or a status not loaded yet, keeps the suggestions as they are.
   */
  readonly noKeyOrBpm = computed(() => this.statusState()?.withKeyAndBpm === 0);
  readonly refreshing = this.refreshingState.asReadonly();
  readonly error = this.errorState.asReadonly();
  readonly refreshes = this.refreshesState.asReadonly();
  /** The read a refresh follows, as of its latest answer; null when no refresh is on its way. */
  readonly read = this.readState.asReadonly();

  /**
   * Loads the status, then asks how her latest read is: one that is on its way (a refresh she started before she
   * reloaded the app) is followed as a refresh is, so the header shows how far it is; one that waits for her login
   * sends her to the login screen. App calls this once she is known with a ready library, never on the login screen.
   */
  async load(): Promise<void> {
    await this.loadStatus();
    let latest: LibraryReadStatus;
    try {
      latest = await this.api.libraryRead();
    } catch {
      // None before her first read (404); either way information only.
      return;
    }
    if (waitsForLogin(latest)) {
      // Her Refresh stopped for her login while the app was closed: as when it stops while she watches.
      void this.router.navigateByUrl('/login');
      return;
    }
    if (this.refreshingState() || !onItsWay(latest)) {
      return;
    }
    await this.follow(async () => {
      this.readState.set(latest);
      await pause();
    });
  }

  async refresh(): Promise<void> {
    if (this.refreshingState()) {
      return;
    }
    await this.follow(() => this.api.refreshIndex());
  }

  private async loadStatus(): Promise<void> {
    try {
      this.statusState.set(await this.api.indexStatus());
    } catch {
      // The status is information only: the header stays without it.
    }
  }

  /** Starts (queues a read, or waits for the next question), then follows the read until it ends. */
  private async follow(start: () => Promise<void>): Promise<void> {
    this.refreshingState.set(true);
    this.errorState.set(null);
    try {
      await start();
      const read = await this.readEnded();
      if (waitsForLogin(read)) {
        void this.router.navigateByUrl('/login');
        return;
      }
      if (read.state !== 'done') {
        // The read failed in the worker: no request of hers failed, so there is no request id to show.
        this.errorState.set({ requestId: null });
        return;
      }
      await this.loadStatus();
      this.refreshesState.update((count) => count + 1);
    } catch (failure: unknown) {
      this.errorState.set({ requestId: requestIdOf(failure) });
    } finally {
      this.refreshingState.set(false);
      this.readState.set(null);
    }
  }

  /** Follows the queued read until it ends: done or failed. */
  private async readEnded(): Promise<LibraryReadStatus> {
    for (;;) {
      const read = await this.api.libraryRead();
      this.readState.set(read);
      if (!onItsWay(read)) {
        return read;
      }
      await pause();
    }
  }
}

/** Queued, running, or waiting until the moment Spotify named: it goes on by itself. */
function onItsWay(read: LibraryReadStatus): boolean {
  return read.state === 'queued' || read.state === 'running' || read.state === 'waiting';
}

function pause(): Promise<void> {
  return new Promise((resolve) => setTimeout(resolve, READ_POLL_MS));
}
