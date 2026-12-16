import { Injectable, inject, signal } from '@angular/core';
import { FlowkeyApi } from '../api/flowkey-api';
import { requestIdOf } from '../api/request-id';
import { IndexStatus, LibraryReadStatus } from '../api/types';

/** How often a library read on its way is asked after: the reading screen asks as often. */
export const READ_POLL_MS = 2000;

/**
 * The header's index: how many of her tracks have a key and BPM, and the Refresh button (a read of her whole library,
 * all her playlists and Liked songs, by the worker). While a refresh follows its read, `read` is the latest answer, so
 * the header shows how far it is. `refreshes` counts the finished refreshes, so the set page can read again what it
 * shows.
 */
@Injectable({ providedIn: 'root' })
export class IndexStore {
  private readonly api = inject(FlowkeyApi);
  private readonly statusState = signal<IndexStatus | null>(null);
  private readonly refreshingState = signal(false);
  private readonly errorState = signal<{ readonly requestId: string | null } | null>(null);
  private readonly refreshesState = signal(0);
  private readonly readState = signal<LibraryReadStatus | null>(null);

  /** Null until the first answer; the header shows nothing for it then. */
  readonly status = this.statusState.asReadonly();
  readonly refreshing = this.refreshingState.asReadonly();
  readonly error = this.errorState.asReadonly();
  readonly refreshes = this.refreshesState.asReadonly();
  /** The read a refresh follows, as of its latest answer; null when no refresh is on its way. */
  readonly read = this.readState.asReadonly();

  async load(): Promise<void> {
    try {
      this.statusState.set(await this.api.indexStatus());
    } catch {
      // The status is information only: the header stays without it.
    }
  }

  async refresh(): Promise<void> {
    if (this.refreshingState()) {
      return;
    }
    this.refreshingState.set(true);
    this.errorState.set(null);
    try {
      await this.api.refreshIndex();
      if (!(await this.readDone())) {
        // The read failed in the worker: no request of hers failed, so there is no request id to show.
        this.errorState.set({ requestId: null });
        return;
      }
      await this.load();
      this.refreshesState.update((count) => count + 1);
    } catch (failure: unknown) {
      this.errorState.set({ requestId: requestIdOf(failure) });
    } finally {
      this.refreshingState.set(false);
      this.readState.set(null);
    }
  }

  /** Follows the queued read until it ends: true when it is done, false when it failed. */
  private async readDone(): Promise<boolean> {
    for (;;) {
      const read = await this.api.libraryRead();
      this.readState.set(read);
      if (read.state !== 'queued' && read.state !== 'running') {
        return read.state === 'done';
      }
      await new Promise((resolve) => setTimeout(resolve, READ_POLL_MS));
    }
  }
}
