import { Injectable, inject, signal } from '@angular/core';
import { FlowkeyApi } from '../api/flowkey-api';
import { errorCodeOf, requestIdOf } from '../api/request-id';
import { PlaylistDetail, PlaylistItem, Suggestion, Suggestions } from '../api/types';

/** A failed load, with the request id she can pass on (docs/debugging.md). */
export interface Failure {
  readonly requestId: string | null;
}

/** A failed insert: the API's error code (playlist_changed, change_refused, …) and the request id. */
export interface InsertFailure extends Failure {
  readonly code: string | null;
}

/**
 * The state of the set page (program design, least confident decision 8): the source playlist, the selected
 * position, the candidate and the active mode's results. Mode Suggestions only so far (mode Playlists: slice 7).
 */
@Injectable()
export class SetStore {
  private readonly api = inject(FlowkeyApi);

  private readonly playlistState = signal<PlaylistDetail | null>(null);
  private readonly selectedState = signal<number | null>(null);
  private readonly suggestionsState = signal<Suggestions | null>(null);
  private readonly playlistFailure = signal<Failure | null>(null);
  private readonly suggestionsFailure = signal<Failure | null>(null);
  private readonly candidateState = signal<Suggestion | null>(null);
  private readonly insertingState = signal(false);
  private readonly insertFailure = signal<InsertFailure | null>(null);

  /** Null while loading. */
  readonly playlist = this.playlistState.asReadonly();
  /** The position of the selected track; null before she selects one. */
  readonly selected = this.selectedState.asReadonly();
  /** For the selected track; null while loading. */
  readonly suggestions = this.suggestionsState.asReadonly();
  readonly failure = this.playlistFailure.asReadonly();
  readonly suggestionsError = this.suggestionsFailure.asReadonly();
  /** The track she would insert: at most one, made by a click in the suggestions; the insert slots show only with one. */
  readonly candidate = this.candidateState.asReadonly();
  /** True while an insert is on its way: the slots wait, so a second click inserts nothing. */
  readonly inserting = this.insertingState.asReadonly();
  readonly insertError = this.insertFailure.asReadonly();

  setCandidate(track: Suggestion): void {
    this.candidateState.set(track);
  }

  /**
   * Inserts the candidate directly above or below the selected track. Then the inserted track is the selected one,
   * with its suggestions, and there is no candidate. A refusal shows its message and reloads the playlist, so the
   * page shows it as the source has it (US8); the candidate stays, to try again.
   */
  async insert(where: 'above' | 'below'): Promise<void> {
    const playlist = this.playlistState();
    const candidate = this.candidateState();
    if (playlist === null || candidate === null || this.insertingState()) {
      return;
    }
    const selected = playlist.items.find((item) => item.position === this.selectedState());
    if (selected === undefined) {
      return;
    }
    const position = where === 'below' ? selected.position + 1 : selected.position;
    this.insertingState.set(true);
    this.insertFailure.set(null);
    try {
      await this.api.insertTrack({
        playlistId: playlist.id,
        snapshotId: playlist.snapshotId,
        position,
        source: candidate.source,
        reference: candidate.reference,
      });
      await this.open(playlist.id);
      this.insertingState.set(false);
      await this.select(position); // also drops the candidate
    } catch (failure: unknown) {
      this.insertFailure.set({ code: errorCodeOf(failure), requestId: requestIdOf(failure) });
      await this.open(playlist.id);
      this.insertingState.set(false);
    }
  }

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
    this.candidateState.set(null);
    this.insertFailure.set(null);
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
