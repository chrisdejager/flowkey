import { Injectable, inject, signal } from '@angular/core';
import { FlowkeyApi } from '../api/flowkey-api';
import { requestIdOf } from '../api/request-id';
import { IndexStatus } from '../api/types';

/**
 * The header's index: how many of her tracks have a key and BPM, and the Refresh button (sync 1, all her playlists
 * and Liked songs). `refreshes` counts the finished refreshes, so the set page can read again what it shows.
 */
@Injectable({ providedIn: 'root' })
export class IndexStore {
  private readonly api = inject(FlowkeyApi);
  private readonly statusState = signal<IndexStatus | null>(null);
  private readonly refreshingState = signal(false);
  private readonly errorState = signal<{ readonly requestId: string | null } | null>(null);
  private readonly refreshesState = signal(0);

  /** Null until the first answer; the header shows nothing for it then. */
  readonly status = this.statusState.asReadonly();
  readonly refreshing = this.refreshingState.asReadonly();
  readonly error = this.errorState.asReadonly();
  readonly refreshes = this.refreshesState.asReadonly();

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
      await this.load();
      this.refreshesState.update((count) => count + 1);
    } catch (failure: unknown) {
      this.errorState.set({ requestId: requestIdOf(failure) });
    } finally {
      this.refreshingState.set(false);
    }
  }
}
