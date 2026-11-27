import { Injectable, inject, signal } from '@angular/core';
import { FlowkeyApi } from '../api/flowkey-api';
import { errorCodeOf, requestIdOf } from '../api/request-id';
import { PlaylistDetail, PlaylistItem, Suggestion, SuggestionSort, Suggestions } from '../api/types';

/** A failed load, with the request id she can pass on (docs/debugging.md). */
export interface Failure {
  readonly requestId: string | null;
}

/** A failed change (insert or remove): the API's error code (playlist_changed, change_refused, …) and the request id. */
export interface ChangeFailure extends Failure {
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
  private readonly changingState = signal(false);
  private readonly changeFailure = signal<ChangeFailure | null>(null);
  private readonly labelFilterState = signal<readonly string[]>([]);
  private readonly sortState = signal<SuggestionSort>('found');
  /** The suggestions being loaded or shown: the latest load's answer counts, an older one is dropped; null when no track is selected. */
  private target: { readonly playlistId: string; readonly position: number } | null = null;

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
  /** True while an insert or remove is on its way: the slots and remove buttons wait, so a second click changes nothing. */
  readonly changing = this.changingState.asReadonly();
  readonly changeError = this.changeFailure.asReadonly();
  /** The ids of the labels she filters on, in the order she picked them; none: no filter. Stays when she selects another track. */
  readonly labelFilter = this.labelFilterState.asReadonly();
  readonly sort = this.sortState.asReadonly();

  /** Adds the label to the filter, or takes it out when it is in; the suggestions are loaded again. */
  async toggleLabel(labelId: string): Promise<void> {
    const chosen = this.labelFilterState();
    this.labelFilterState.set(chosen.includes(labelId) ? chosen.filter((id) => id !== labelId) : [...chosen, labelId]);
    await this.reloadSuggestions();
  }

  async setSort(sort: SuggestionSort): Promise<void> {
    this.sortState.set(sort);
    await this.reloadSuggestions();
  }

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
    if (playlist === null || candidate === null || this.changingState()) {
      return;
    }
    const selected = playlist.items.find((item) => item.position === this.selectedState());
    if (selected === undefined) {
      return;
    }
    const position = where === 'below' ? selected.position + 1 : selected.position;
    await this.change(
      playlist.id,
      () =>
        this.api.insertTrack({
          playlistId: playlist.id,
          snapshotId: playlist.snapshotId,
          position,
          source: candidate.source,
          reference: candidate.reference,
        }),
      () => this.select(position), // also drops the candidate
    );
  }

  /**
   * Removes the track at a position. When it was the selected one, the track before it becomes selected (the one that
   * is now first when it was first, nothing when the playlist is empty); another selected track stays selected. Its
   * suggestions are loaded again, since the removed track can be suggested now (US8). A refusal is handled as for insert.
   */
  async remove(position: number): Promise<void> {
    const playlist = this.playlistState();
    if (playlist === null || this.changingState()) {
      return;
    }
    const removed = playlist.items.find((item) => item.position === position);
    if (removed === undefined) {
      return;
    }
    const selected = this.selectedState();
    await this.change(
      playlist.id,
      () =>
        this.api.removeTrack({
          playlistId: playlist.id,
          snapshotId: playlist.snapshotId,
          position,
          source: removed.source,
          reference: removed.reference,
        }),
      () => this.selectAfterRemoving(position, selected, playlist.items.length === 1),
    );
  }

  /** Sends a change, then shows the playlist as the source has it, in the failure case too, and goes on with `then`. */
  private async change(playlistId: string, send: () => Promise<void>, then: () => Promise<void>): Promise<void> {
    this.changingState.set(true);
    this.changeFailure.set(null);
    try {
      await send();
      await this.open(playlistId);
      this.changingState.set(false);
      await then();
    } catch (failure: unknown) {
      this.changeFailure.set({ code: errorCodeOf(failure), requestId: requestIdOf(failure) });
      await this.open(playlistId);
      this.changingState.set(false);
    }
  }

  private async selectAfterRemoving(removed: number, selected: number | null, wasLast: boolean): Promise<void> {
    if (selected === null) {
      return;
    }
    if (wasLast) {
      this.target = null;
      this.selectedState.set(null);
      this.suggestionsState.set(null);
      return;
    }
    await this.select(removed < selected ? selected - 1 : removed === selected ? Math.max(selected - 1, 0) : selected);
  }

  async open(playlistId: string): Promise<void> {
    try {
      this.playlistState.set(await this.api.playlist(playlistId));
    } catch (failure: unknown) {
      this.playlistFailure.set({ requestId: requestIdOf(failure) });
    }
  }

  /** Selects the track at a position and loads its suggestions; an answer for an earlier load is dropped. */
  async select(position: number): Promise<void> {
    const playlist = this.playlistState();
    if (playlist === null) {
      return;
    }
    this.selectedState.set(position);
    this.candidateState.set(null);
    this.changeFailure.set(null);
    this.suggestionsState.set(null);
    await this.loadSuggestions(playlist.id, position);
  }

  /** A new filter or sort: the list stays until the new one arrives. The candidate stays, it can still be inserted. */
  private async reloadSuggestions(): Promise<void> {
    const current = this.target;
    if (current === null) {
      return;
    }
    await this.loadSuggestions(current.playlistId, current.position);
  }

  private async loadSuggestions(playlistId: string, position: number): Promise<void> {
    const target = { playlistId, position };
    this.target = target;
    this.suggestionsFailure.set(null);
    try {
      const suggestions = await this.api.suggestions(playlistId, position, { labels: this.labelFilterState(), sort: this.sortState() });
      if (this.target === target) {
        this.suggestionsState.set(suggestions);
      }
    } catch (failure: unknown) {
      if (this.target === target) {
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
