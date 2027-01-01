import { Injectable, computed, inject, signal } from '@angular/core';
import { Router } from '@angular/router';
import { FlowkeyApi } from '../api/flowkey-api';
import { requestIdOf } from '../api/request-id';
import { IndexStatus, LibraryReadStatus } from '../api/types';
import { waitsForLogin } from '../session/login-required';

/** How often a library read on its way is asked after while it is queued or runs, so the sidebar moves with it. */
export const READ_POLL_MS = 2000;
/** How often a read that waits for Spotify is asked after, at most: such a wait can last hours. */
export const WAITING_POLL_MS = 60_000;

/** How often the status is asked again while key and BPM are looked up, so the count moves with it. */
export const LOOKUP_POLL_MS = 60_000;

/** What the sidebar says went wrong: the DJ's library read failed (in the worker), or a request of theirs did. */
export type IndexFailure = { readonly kind: 'read' } | { readonly kind: 'request'; readonly requestId: string | null };

/**
 * The sidebar's index: how many of the DJ's tracks have a key and BPM, and the Refresh button (a read of their whole
 * library, all the DJ's playlists and Liked songs, by the worker). While a refresh follows its read, `read` is the
 * latest answer, so the sidebar shows how far it is; a read already on its way when the app loads (the DJ's first read
 * after their first login, or a refresh the DJ started before the DJ reloaded) is followed the same way, and one that
 * failed shows as failed, so the DJ can try again. `refreshes` counts the finished reads it followed, so the set page
 * and the sidebar can read again what they show. A read stopped because Spotify no longer accepts the DJ's login sends
 * the DJ to the login screen, as any other screen goes there then.
 */
@Injectable({ providedIn: 'root' })
export class IndexStore {
  private readonly api = inject(FlowkeyApi);
  private readonly router = inject(Router);
  private readonly statusState = signal<IndexStatus | null>(null);
  private readonly refreshingState = signal(false);
  private readonly errorState = signal<IndexFailure | null>(null);
  private readonly refreshesState = signal(0);
  /** The next question for the status while a lookup is on its way. */
  private nextStatus: ReturnType<typeof setTimeout> | undefined;
  private readonly readState = signal<LibraryReadStatus | null>(null);

  /** Null until the first answer; the sidebar shows nothing for it then. */
  readonly status = this.statusState.asReadonly();
  /** Whether key and BPM are being looked up, now or after a wait for their source. */
  readonly lookingUp = computed(() => this.status() !== null && this.status()?.lookup.state !== 'idle');
  /**
   * True once the status says none of the DJ's tracks has a key and BPM (none looked up yet, or no source turned on):
   * nothing can match, so mode Suggestions shows a notice instead (`SuggestionsComponent`, `SetStore`). A
   * single track without them, or a status not loaded yet, keeps the suggestions as they are.
   */
  readonly noKeyOrBpm = computed(() => this.statusState()?.withKeyAndBpm === 0);
  readonly refreshing = this.refreshingState.asReadonly();
  readonly error = this.errorState.asReadonly();
  readonly refreshes = this.refreshesState.asReadonly();
  /** The read a refresh follows, as of its latest answer; null when no refresh is on its way. */
  readonly read = this.readState.asReadonly();

  /**
   * Loads the status, then asks how the DJ's latest read is: one that is on its way is followed as a refresh is, so the
   * sidebar shows how far it is; one that failed shows as failed ("Try again"); one that waits for the DJ's login sends
   * the DJ to the login screen. App calls this once the DJ is known, never on the login screen.
   */
  async load(): Promise<void> {
    await this.loadStatus();
    let latest: LibraryReadStatus;
    try {
      latest = await this.api.libraryRead();
    } catch {
      // None before the DJ's first read (404); either way information only.
      return;
    }
    if (waitsForLogin(latest)) {
      // The DJ's Refresh stopped for their login while the app was closed: as when it stops while the DJ watches.
      void this.router.navigateByUrl('/login');
      return;
    }
    if (this.refreshingState()) {
      return;
    }
    if (latest.state === 'failed') {
      this.errorState.set({ kind: 'read' });
      return;
    }
    if (!onItsWay(latest)) {
      return;
    }
    await this.follow(async () => {
      this.readState.set(latest);
      await pause(latest);
    });
  }

  async refresh(): Promise<void> {
    if (this.refreshingState()) {
      return;
    }
    await this.follow(() => this.api.refreshIndex());
  }

  /** Loads the status, and again every LOOKUP_POLL_MS while a lookup of key and BPM is on its way. */
  private async loadStatus(): Promise<void> {
    try {
      this.statusState.set(await this.api.indexStatus());
    } catch {
      // The status is information only: the sidebar stays as it is.
    }
    clearTimeout(this.nextStatus);
    if (this.lookingUp()) {
      this.nextStatus = setTimeout(() => void this.loadStatus(), LOOKUP_POLL_MS);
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
        // The read failed in the worker: no request of the DJ's failed, so there is no request id to show.
        this.errorState.set({ kind: 'read' });
        return;
      }
      await this.loadStatus();
      this.refreshesState.update((count) => count + 1);
    } catch (failure: unknown) {
      this.errorState.set({ kind: 'request', requestId: requestIdOf(failure) });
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
      await pause(read);
    }
  }
}

/** Queued, running, or waiting until the moment Spotify named: it goes on by itself. */
function onItsWay(read: LibraryReadStatus): boolean {
  return read.state === 'queued' || read.state === 'running' || read.state === 'waiting';
}

/**
 * How long until a read on its way is asked after again: READ_POLL_MS while it is queued or runs; while it waits for
 * Spotify, until the moment it goes on, but at least READ_POLL_MS and at most WAITING_POLL_MS (a later "Refresh" or a
 * stall still shows within a minute).
 */
export function readPollMs(read: LibraryReadStatus, now: number = Date.now()): number {
  if (read.state !== 'waiting') {
    return READ_POLL_MS;
  }
  // String(null) parses as no date, like any moment it cannot read.
  const untilItGoesOn = Date.parse(String(read.resumesAt)) - now;
  return Number.isNaN(untilItGoesOn) ? WAITING_POLL_MS : Math.min(WAITING_POLL_MS, Math.max(READ_POLL_MS, untilItGoesOn));
}

function pause(read: LibraryReadStatus): Promise<void> {
  return new Promise((resolve) => setTimeout(resolve, readPollMs(read)));
}
