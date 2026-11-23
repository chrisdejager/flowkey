import { Injectable, inject, signal } from '@angular/core';
import { FlowkeyApi } from '../api/flowkey-api';
import { requestIdOf } from '../api/request-id';
import { PlaylistDetail, PlaylistItem, Suggestions } from '../api/types';

/** A failed load, with the request id she can pass on (docs/debugging.md). */
export interface Failure {
  readonly requestId: string | null;
}

/**
 * The state of the set page (program design, least confident decision 8): the source playlist, the selected
 * position and the active mode's results. Slice 2 has mode Suggestions only.
 */
@Injectable()
export class SetStore {
  private readonly api = inject(FlowkeyApi);

  private readonly playlistState = signal<PlaylistDetail | null>(null);
  private readonly selectedState = signal<number | null>(null);
  private readonly suggestionsState = signal<Suggestions | null>(null);
  private readonly playlistFailure = signal<Failure | null>(null);
  private readonly suggestionsFailure = signal<Failure | null>(null);

  /** Null while loading. */
  readonly playlist = this.playlistState.asReadonly();
  /** The position of the selected track; null before she selects one. */
  readonly selected = this.selectedState.asReadonly();
  /** For the selected track; null while loading. */
  readonly suggestions = this.suggestionsState.asReadonly();
  readonly failure = this.playlistFailure.asReadonly();
  readonly suggestionsError = this.suggestionsFailure.asReadonly();

  async open(playlistId: string): Promise<void> {
    try {
      this.playlistState.set(await this.api.playlist(playlistId));
    } catch (failure: unknown) {
      this.playlistFailure.set({ requestId: requestIdOf(failure) });
    }
  }

  /** Selects the track at a position and loads its suggestions; an answer for an earlier selection is dropped. */
  async select(position: number): Promise<void> {
    const playlist = this.playlistState();
    if (playlist === null) {
      return;
    }
    this.selectedState.set(position);
    this.suggestionsState.set(null);
    this.suggestionsFailure.set(null);
    try {
      const suggestions = await this.api.suggestions(playlist.id, position);
      if (this.selectedState() === position) {
        this.suggestionsState.set(suggestions);
      }
    } catch (failure: unknown) {
      if (this.selectedState() === position) {
        this.suggestionsFailure.set({ requestId: requestIdOf(failure) });
      }
    }
  }

  /** The selected item, or null. */
  selectedItem(): PlaylistItem | null {
    const position = this.selectedState();
    return this.playlistState()?.items.find((item) => item.position === position) ?? null;
  }
}
