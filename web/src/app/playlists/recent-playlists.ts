import { Injectable, inject, signal } from '@angular/core';
import { FlowkeyApi } from '../api/flowkey-api';
import { PlaylistSummary } from '../api/types';

const RECENT_KEY = 'flowkey.recent-playlists';
const RECENT_MAX = 10;

/**
 * The playlists the DJ opened last, most recent first: "Recent" in the sidebar, and where `/` goes on. Their ids are
 * kept in this browser only (a two-way door); what they are called and hold comes from the server each time one is
 * opened.
 */
@Injectable({ providedIn: 'root' })
export class RecentPlaylists {
  private readonly api = inject(FlowkeyApi);
  private readonly idsState = signal(storedIds());
  private readonly playlistsState = signal<readonly PlaylistSummary[]>([]);
  private readonly knownState = signal(this.idsState().length === 0);
  /** The latest request: only its answer counts. */
  private latest: object | null = null;

  readonly ids = this.idsState.asReadonly();
  /** Those of `ids` that are still the DJ's, as last read; one that is gone is left out. */
  readonly playlists = this.playlistsState.asReadonly();
  /** False until the first read of `playlists` has ended, also when it failed: an empty list says nothing before that. */
  readonly known = this.knownState.asReadonly();

  constructor() {
    void this.load();
  }

  /** The DJ opened this playlist, or it changed while open: it goes first, and all are read again for their track counts. */
  remember(id: string): void {
    // The stored ones first, for another tab's; then this tab's own, for a browser that keeps nothing.
    const ids = [...new Set([id, ...storedIds(), ...this.idsState()])].slice(0, RECENT_MAX);
    this.idsState.set(ids);
    try {
      localStorage.setItem(RECENT_KEY, JSON.stringify(ids));
    } catch {
      // Storage full or blocked: the recent list is a convenience, not state.
    }
    void this.load();
  }

  /** Reads the playlists again. A failure keeps what is shown: the sidebar has all the DJ's playlists as well. */
  async load(): Promise<void> {
    const ids = this.idsState();
    if (ids.length === 0) {
      return;
    }
    const request = {};
    this.latest = request;
    const playlists = await this.api.playlistsById(ids).catch(() => this.playlistsState());
    if (this.latest === request) {
      this.playlistsState.set(playlists);
      this.knownState.set(true);
    }
  }
}

function storedIds(): readonly string[] {
  try {
    // Nothing stored parses as null, which is not a list: the same as no recent playlists.
    const stored: unknown = JSON.parse(localStorage.getItem(RECENT_KEY)!);
    return Array.isArray(stored) ? stored.filter((id): id is string => typeof id === 'string') : [];
  } catch {
    return [];
  }
}
