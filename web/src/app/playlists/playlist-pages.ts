import { Injectable, OnDestroy, computed, inject, signal } from '@angular/core';
import { FlowkeyApi, PLAYLIST_PAGE_SIZE } from '../api/flowkey-api';
import { requestIdOf } from '../api/request-id';
import { PlaylistSummary } from '../api/types';

/** The least time between two loads of the first page while the DJ's library is read: the list must not jump under the DJ. */
export const REFILL_MS = 10_000;

/** How far the reads of the DJ's library are that the sidebar follows: how many have ended, and the playlists the one on its way has read. */
export interface ReadMark {
  readonly ended: number;
  readonly done: number;
}
const NO_READ: ReadMark = { ended: 0, done: 0 };

/**
 * The DJ's playlists a page at a time, as the server pages and searches them (GET /api/playlists): the first page for a
 * query, and "More" for the next. Only the answer to the latest request counts, so a slow answer to an older query
 * never replaces a newer one. Provided per list (the sidebar's, each label's link choice).
 *
 * While the DJ's library is read, the sidebar hands a mark of how far the read is with the query (`show`): when it
 * moved, the first page loads again, at most every REFILL_MS, but only while the DJ does not search and has not loaded
 * more than the first page. Once a read has ended every page the DJ has loaded comes again: the sidebar never closes,
 * so a playlist the read found would not show there otherwise.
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
  private mark = NO_READ;
  private markAtLoad = NO_READ;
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
  show(query: string, mark = NO_READ): void {
    this.mark = mark;
    const trimmed = query.trim();
    if (trimmed !== this.wanted) {
      this.wanted = trimmed;
      void this.first(trimmed, 1);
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
    await this.load(this.queryState()!, [this.itemsState().length], (playlists) => {
      this.itemsState.update((items) => distinct([...items, ...playlists]));
      this.pages++;
    });
  }

  /** Asks again, after a failure or when the DJ made a playlist: the query the DJ asked last, with as many pages as the DJ had loaded of it. */
  async retry(): Promise<void> {
    this.failureState.set(null);
    // Neither happens before the first query.
    await this.first(this.wanted!, this.loadedPages());
  }

  ngOnDestroy(): void {
    this.gone = true;
    clearTimeout(this.timer);
  }

  /** Of the query wanted now; one while what is shown is still for another query, or nothing. */
  private loadedPages(): number {
    return this.queryState() === this.wanted ? this.pages : 1;
  }

  /** The query from its start: one page, or as many as the DJ had loaded. */
  private async first(query: string, pages: number): Promise<void> {
    clearTimeout(this.timer);
    this.markAtLoad = this.mark;
    this.loadedAt = Date.now();
    this.loadingMoreState.set(false);
    const offsets = Array.from({ length: pages }, (_, page) => page * PLAYLIST_PAGE_SIZE);
    await this.load(query, offsets, (playlists) => {
      this.itemsState.set(distinct(playlists));
      this.queryState.set(query);
      this.pages = pages;
    });
  }

  private async load(query: string, offsets: readonly number[], apply: (playlists: readonly PlaylistSummary[]) => void): Promise<void> {
    const request = {};
    this.latest = request;
    try {
      const pages = await Promise.all(offsets.map((offset) => this.api.playlists(query, offset)));
      if (request !== this.latest) {
        return;
      }
      apply(pages.flatMap((page) => page.items));
      this.totalState.set(pages[0].total);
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

  /** The list again when a read moved or ended since it loaded: no sooner than REFILL_MS after that load. */
  private scheduleRefill(): void {
    clearTimeout(this.timer);
    if (this.gone || this.wanted !== '' || this.latest !== null) {
      return;
    }
    const ended = this.mark.ended !== this.markAtLoad.ended;
    const moved = this.mark.done !== this.markAtLoad.done && this.loadedPages() === 1;
    if (ended || moved) {
      this.timer = setTimeout(() => void this.first('', this.loadedPages()), this.loadedAt + REFILL_MS - Date.now());
    }
  }
}

/** A playlist read meanwhile moves the others one place on: a page can start with one the page before it ended with. */
function distinct(playlists: readonly PlaylistSummary[]): readonly PlaylistSummary[] {
  return [...new Map(playlists.map((playlist) => [playlist.id, playlist])).values()];
}
