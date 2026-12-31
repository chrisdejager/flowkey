import { Injectable, OnDestroy, inject, signal } from '@angular/core';
import { FlowkeyApi } from '../api/flowkey-api';
import { requestIdOf } from '../api/request-id';
import { FoundTracks } from '../api/types';
import { Failure } from './set.store';

/** How long after the DJ's last key a search asks the API. */
export const SEARCH_PAUSE_MS = 200;

/**
 * A search in the DJ's whole library for a playlist. What was found stays until the answer to a newer search is there,
 * and only the answer to the latest one counts. Provided per search (LibrarySearchComponent).
 */
@Injectable()
export class LibrarySearchStore implements OnDestroy {
  private readonly api = inject(FlowkeyApi);
  private readonly foundState = signal<FoundTracks | null>(null);
  private readonly failure = signal<Failure | null>(null);

  /** The query of the latest search; null before the first. */
  private wanted: string | null = null;
  private latest: symbol | null = null;
  private timer: ReturnType<typeof setTimeout> | undefined;

  /** Null before the first answer and after a failure. */
  readonly found = this.foundState.asReadonly();
  readonly error = this.failure.asReadonly();

  /**
   * Another query waits for the DJ's last key. The first search does not, nor does the same query again: then the
   * playlist changed, so the marks of what it holds do too, or the DJ tries again.
   */
  search(playlistId: string, query: string): void {
    const typing = this.wanted !== null && this.wanted !== query;
    const search = Symbol('search');
    this.wanted = query;
    this.latest = search;
    clearTimeout(this.timer);
    if (typing) {
      this.timer = setTimeout(() => void this.ask(search, playlistId, query), SEARCH_PAUSE_MS);
    } else {
      void this.ask(search, playlistId, query);
    }
  }

  ngOnDestroy(): void {
    clearTimeout(this.timer);
  }

  private async ask(search: symbol, playlistId: string, query: string): Promise<void> {
    let found: FoundTracks | null = null;
    let failed: Failure | null = null;
    try {
      found = await this.api.libraryTracks(playlistId, query);
    } catch (failure: unknown) {
      failed = { requestId: requestIdOf(failure) };
    }
    if (this.latest === search) {
      this.foundState.set(found);
      this.failure.set(failed);
    }
  }
}
