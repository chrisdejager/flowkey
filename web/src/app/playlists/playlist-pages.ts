import { Injectable, OnDestroy, computed, inject, signal } from '@angular/core';
import { FlowkeyApi } from '../api/flowkey-api';
import { requestIdOf } from '../api/request-id';
import { PlaylistPage, PlaylistSummary } from '../api/types';

/** The least time between two loads of the first page while her library is read: the list must not jump under her. */
export const REFILL_MS = 10_000;

/**
 * Her playlists a page at a time, as the server pages and searches them (GET /api/playlists): the first page for a
 * query, and "More" for the next. Only the answer to the latest request counts, so a slow answer to an older query
 * never replaces a newer one. Provided per screen (the picker, each label's link choice).
 *
 * While her library is read, the picker hands a mark of how far the read is with the query (`show`): when it moved,
 * the first page loads again, at most every REFILL_MS, but only while she does not search and has not loaded more
 * than the first page.
 */
@Injectable()
export class PlaylistPages implements OnDestroy {
  private readonly api = inject(FlowkeyApi);
  private readonly itemsState = signal<readonly PlaylistSummary[]>([]);
  private readonly totalState = signal(0);
  private readonly queryState = signal<string | null>(null);
  private readonly loadingMoreState = signal(false);
  private readonly failureState = signal<{ readonly requestId: string | null } | null>(null);

  /** The query asked last (trimmed); null before the first. */
  private wanted: string | null = null;
  private pages = 0;
  /** The latest request while it is on its way: only its answer counts, and More waits for it. */
  private latest: object | null = null;
  private mark: string | undefined;
  private markAtLoad: string | undefined;
  private loadedAt = 0;
  private timer: ReturnType<typeof setTimeout> | undefined;
  private gone = false;

  /** The playlists shown: the first page of `query`, and the pages More added. */
  readonly items = this.itemsState.asReadonly();
  /** How many playlists match `query` in all. */
  readonly total = this.totalState.asReadonly();
  /** The query the items are for; null until the first page is in. */
  readonly query = this.queryState.asReadonly();
  readonly hasMore = computed(() => this.itemsState().length < this.totalState());
  readonly loadingMore = this.loadingMoreState.asReadonly();
  /** The last request failed; what is shown stays. */
  readonly failure = this.failureState.asReadonly();

  /** Shows the first page for the query (trimmed); for the same query again only the read's `mark` counts. */
  show(query: string, mark?: string): void {
    this.mark = mark;
    const trimmed = query.trim();
    if (trimmed !== this.wanted) {
      this.wanted = trimmed;
      void this.first(trimmed);
      return;
    }
    this.scheduleRefill();
  }

  /** The next page of the query shown, once at a time and not while its first page is on its way. */
  async more(): Promise<void> {
    if (this.latest !== null || !this.hasMore()) {
      return;
    }
    clearTimeout(this.timer);
    this.loadingMoreState.set(true);
    // More shows only with a first page in, so the query is known.
    await this.load(this.queryState()!, this.itemsState().length, (page) => {
      // A playlist read meanwhile moves the others one place on: the next page can start with one shown already.
      const shown = new Set(this.itemsState().map((playlist) => playlist.id));
      this.itemsState.update((items) => [...items, ...page.items.filter((playlist) => !shown.has(playlist.id))]);
      this.pages++;
    });
  }

  ngOnDestroy(): void {
    this.gone = true;
    clearTimeout(this.timer);
  }

  private async first(query: string): Promise<void> {
    clearTimeout(this.timer);
    this.markAtLoad = this.mark;
    this.loadedAt = Date.now();
    this.loadingMoreState.set(false);
    await this.load(query, 0, (page) => {
      this.itemsState.set(page.items);
      this.queryState.set(query);
      this.pages = 1;
    });
  }

  private async load(query: string, offset: number, apply: (page: PlaylistPage) => void): Promise<void> {
    const request = {};
    this.latest = request;
    try {
      const page = await this.api.playlists(query, offset);
      if (request !== this.latest) {
        return;
      }
      apply(page);
      this.totalState.set(page.total);
      this.failureState.set(null);
    } catch (failure: unknown) {
      if (request !== this.latest) {
        return;
      }
      this.failureState.set({ requestId: requestIdOf(failure) });
    }
    this.latest = null;
    this.loadingMoreState.set(false);
    this.scheduleRefill();
  }

  /** The first page again when the read moved since it loaded: no sooner than REFILL_MS after that load. */
  private scheduleRefill(): void {
    clearTimeout(this.timer);
    if (this.gone || this.mark === this.markAtLoad || this.wanted !== '' || this.pages > 1 || this.latest !== null) {
      return;
    }
    this.timer = setTimeout(() => void this.first(''), this.loadedAt + REFILL_MS - Date.now());
  }
}
