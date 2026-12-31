import { RecentPlaylists } from '../playlists/recent-playlists';
import { DestroyRef, Injectable, computed, effect, inject, signal, untracked } from '@angular/core';
import { FlowkeyApi } from '../api/flowkey-api';
import { errorCodeOf, requestIdOf } from '../api/request-id';
import { retryAtOf } from '../api/source-busy';
import { IndexStore } from '../index/index.store';
import { FocusService } from '../player/focus.service';
import { PlayerStore } from '../player/player.store';
import { BpmFactor, Candidate, PlaylistDetail, PlaylistItem, PlaylistOfTrack, SuggestionSort, Suggestions } from '../api/types';

/** A failed load, with the request id she can pass on (docs/debugging.md). */
export interface Failure {
  readonly requestId: string | null;
}

/** A failed call that needed Spotify (a refresh, a change): `retryAt` when Spotify limits Flowkey until that moment. */
export interface SourceFailure extends Failure {
  readonly retryAt: Date | null;
}

/** A failed change (insert or remove): the API's error code (playlist_changed, change_refused, …) and the request id. */
export interface ChangeFailure extends SourceFailure {
  readonly code: string | null;
}

/** The modes of the right column. */
export type Mode = 'suggestions' | 'playlists' | 'search';

/**
 * The state of the set page (program design, least confident decision 8): the source playlist, the selected
 * position, the candidate and the active mode's results: the suggestions, or the playlists of the track with the one
 * she opened. What mode Search finds is LibrarySearchStore's. It keeps the source playlist as Spotify has it: on the way back to the app, on the list's refresh button and
 * after the sidebar's index refresh (US9).
 */
@Injectable()
export class SetStore {
  private readonly api = inject(FlowkeyApi);
  private readonly focus = inject(FocusService);
  private readonly index = inject(IndexStore);
  private readonly player = inject(PlayerStore);
  private readonly recent = inject(RecentPlaylists);
  private readonly destroyRef = inject(DestroyRef);

  private readonly playlistState = signal<PlaylistDetail | null>(null);
  private readonly selectedState = signal<number | null>(null);
  private readonly suggestionsState = signal<Suggestions | null>(null);
  private readonly playlistFailure = signal<Failure | null>(null);
  private readonly suggestionsFailure = signal<Failure | null>(null);
  private readonly candidateState = signal<Candidate | null>(null);
  private readonly modeState = signal<Mode>('suggestions');
  private readonly playlistsState = signal<readonly PlaylistOfTrack[] | null>(null);
  private readonly playlistsFailure = signal<Failure | null>(null);
  private readonly openedIdState = signal<string | null>(null);
  private readonly openedState = signal<PlaylistDetail | null>(null);
  private readonly openedFailure = signal<Failure | null>(null);
  private readonly showAllState = signal(false);
  private readonly changingState = signal(false);
  private readonly changeFailure = signal<ChangeFailure | null>(null);
  private readonly labelFilterState = signal<readonly string[]>([]);
  private readonly sortState = signal<SuggestionSort>('found');
  private readonly refreshingState = signal(false);
  private readonly refreshFailure = signal<SourceFailure | null>(null);
  private readonly correctingState = signal(false);
  private readonly correctionFailure = signal<Failure | null>(null);
  /** The suggestions being loaded or shown: the latest load's answer counts, an older one is dropped; null when no track is selected. */
  private target: { readonly playlistId: string; readonly position: number } | null = null;
  /** Refreshes asked for while a correction was on its way (on return to the app, the button, the index): they run after it. */
  private readonly heldSyncs: ((shown: PlaylistDetail) => Promise<void>)[] = [];
  /** The same for the playlists of the selected track: which load counts (only its identity matters). */
  private playlistsTarget: symbol | null = null;
  /** The selected track in the playlist it was selected in; null before a selection and after the last track is removed. */
  private current: { readonly playlistId: string; readonly position: number } | null = null;

  /** Null while loading. */
  readonly playlist = this.playlistState.asReadonly();
  /** The position of the selected track; null before she selects one. */
  readonly selected = this.selectedState.asReadonly();
  /** For the selected track; null while loading. */
  readonly suggestions = this.suggestionsState.asReadonly();
  readonly failure = this.playlistFailure.asReadonly();
  readonly suggestionsError = this.suggestionsFailure.asReadonly();
  /** The track she would insert: at most one, made by a click in the list of the active mode; the insert slots show only with one. */
  readonly candidate = this.candidateState.asReadonly();
  /** True while an insert or remove is on its way: the slots and remove buttons wait, so a second click changes nothing. */
  readonly changing = this.changingState.asReadonly();
  /** The source playlist holds nothing at all; one whose tracks Spotify keeps closed is not known to be empty. */
  readonly empty = computed(() => {
    const playlist = this.playlistState();
    return playlist !== null && playlist.itemsKnown && playlist.items.length === 0 && playlist.otherEntries.length === 0;
  });
  readonly changeError = this.changeFailure.asReadonly();
  /** True while the source playlist is being refreshed (focus, the list's button or the sidebar's refresh). */
  readonly refreshing = this.refreshingState.asReadonly();
  readonly refreshError = this.refreshFailure.asReadonly();
  /** True while a BPM correction is on its way. */
  readonly correcting = this.correctingState.asReadonly();
  /**
   * The correction menu items wait while a correction, a refresh or a change is on its way: each reads the source playlist
   * again, and a correction's read would hide the refresh's newer one (and the other way round).
   */
  readonly correctionWaits = computed(() => this.correctingState() || this.refreshingState() || this.changingState());
  readonly correctionError = this.correctionFailure.asReadonly();
  /** The ids of the labels she filters on, in the order she picked them; none: no filter. Stays when she selects another track. */
  readonly labelFilter = this.labelFilterState.asReadonly();
  readonly sort = this.sortState.asReadonly();
  private readonly sourceTracks = computed(() => new Set(this.playlistState()?.items.map((item) => `${item.source}\n${item.reference}`)));
  readonly mode = this.modeState.asReadonly();
  /** The other playlists that hold the selected track, alphabetically; null while loading or before a selection. */
  readonly playlistsOfTrack = this.playlistsState.asReadonly();
  readonly playlistsError = this.playlistsFailure.asReadonly();
  /** The playlist she opened in mode Playlists, at most one; it shows from the moment she clicks, its items when they are there. */
  readonly openedId = this.openedIdState.asReadonly();
  /** The opened playlist with every item; null while loading. */
  readonly opened = this.openedState.asReadonly();
  readonly openedError = this.openedFailure.asReadonly();
  /** True after "Show all": the whole opened playlist instead of the window around the selected track. */
  readonly showAll = this.showAllState.asReadonly();
  /** Where the selected track is in the opened playlist; null when none is open or its playlists are not there yet. */
  readonly openedPosition = computed(() => this.playlistsState()?.find((playlist) => playlist.id === this.openedIdState())?.position ?? null);

  constructor() {
    // Only the way back counts: the first run of an effect sees the state the page started in.
    let wasFocused = this.focus.focused();
    effect(() => {
      const focused = this.focus.focused();
      untracked(() => {
        if (focused && !wasFocused) {
          void this.refresh();
        }
        wasFocused = focused;
      });
    });
    let refreshes = this.index.refreshes();
    effect(() => {
      const count = this.index.refreshes();
      untracked(() => {
        if (count !== refreshes) {
          refreshes = count;
          void this.syncing((shown) => this.reload(shown, true));
        }
      });
    });
  }

  /** Another mode shows its results for the selected track, loaded when they are not there yet. The candidate was made in the other list, so it goes. */
  async setMode(mode: Mode): Promise<void> {
    if (mode === this.modeState()) {
      return;
    }
    this.modeState.set(mode);
    this.candidateState.set(null);
    const current = this.current;
    if (current === null) {
      return;
    }
    const loaded = { suggestions: this.target, playlists: this.playlistsTarget, search: null }[mode];
    if (loaded === null) {
      await this.loadMode(current.playlistId, current.position);
    }
  }

  /** Opens a playlist of the selected track, or closes it when it is the open one. The window starts around the selected track again. */
  async togglePlaylist(id: string): Promise<void> {
    if (this.openedIdState() === id) {
      this.closeOpened();
      return;
    }
    this.openedIdState.set(id);
    this.openedState.set(null);
    this.openedFailure.set(null);
    this.showAllState.set(false);
    try {
      const detail = await this.api.playlist(id);
      if (this.openedIdState() === id) {
        this.openedState.set(detail);
      }
    } catch (failure: unknown) {
      if (this.openedIdState() === id) {
        this.openedFailure.set({ requestId: requestIdOf(failure) });
      }
    }
  }

  showAllTracks(): void {
    this.showAllState.set(true);
  }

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

  setCandidate(track: Candidate): void {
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
      () => {
        // One she picked meanwhile is for the next insert.
        if (this.candidateState() === candidate) {
          this.candidateState.set(null);
        }
        return this.select(position, true); // an opened playlist stays open
      },
    );
  }

  /**
   * Inserts a track into the empty source playlist: it is the selected one then, and mode Suggestions shows its matches,
   * whatever mode was on before the playlist was empty. Nothing happens while a change is on its way, so a double-click
   * inserts once. A refusal is handled as for insert.
   */
  async insertFirst(track: Candidate): Promise<void> {
    const playlist = this.playlistState();
    if (playlist === null || playlist.items.length > 0 || this.changingState()) {
      return;
    }
    await this.change(
      playlist.id,
      () => this.api.insertTrack({ playlistId: playlist.id, snapshotId: playlist.snapshotId, position: 0, source: track.source, reference: track.reference }),
      () => {
        this.modeState.set('suggestions');
        return this.select(0);
      },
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

  /**
   * Her BPM correction of a recording: ×2, ½, or 1 for the provider's BPM again. The corrected BPM shows everywhere and
   * changes the matches, so the source playlist, the suggestions (or, in mode Playlists, the opened playlist) are read
   * again, and the bar shows it at once. The selection, the candidate and an opened playlist stay. Nothing is sent
   * while a correction, a refresh or a change is on its way (`correctionWaits`); a refresh asked for meanwhile runs after.
   * A refused correction shows its request id; a list that cannot be read again says so as its refresh or load would.
   */
  async correctBpm(recordingId: string, factor: BpmFactor): Promise<void> {
    if (this.correctionWaits()) {
      return;
    }
    this.correctingState.set(true);
    this.correctionFailure.set(null);
    if (await this.sent(recordingId, factor)) {
      this.player.bpmCorrected(recordingId, factor);
      await this.showCorrected();
    }
    this.correctingState.set(false);
    for (const work of this.heldSyncs.splice(0)) {
      await this.syncing(work);
    }
  }

  private async sent(recordingId: string, factor: BpmFactor): Promise<boolean> {
    try {
      await this.api.correctBpm({ recordingId, factor });
      return true;
    } catch (failure: unknown) {
      this.correctionFailure.set({ requestId: requestIdOf(failure) });
      return false;
    }
  }

  private async showCorrected(): Promise<void> {
    const shown = this.playlistState();
    const openedId = this.openedIdState();
    if (this.modeState() !== 'suggestions') {
      // Hidden now: mode Suggestions loads them fresh when she goes back.
      this.target = null;
      this.suggestionsState.set(null);
    }
    await Promise.all([
      shown === null ? null : this.rereadSource(shown),
      this.reloadSuggestions(),
      openedId === null ? null : this.rereadOpened(openedId),
    ]);
  }

  /** The same playlist with the corrected BPM. One that changed meanwhile (another snapshot) is left to the refresh that changed it. */
  private async rereadSource(shown: PlaylistDetail): Promise<void> {
    try {
      const fresh = await this.api.playlist(shown.id);
      if (this.playlistState() === shown && fresh.snapshotId === shown.snapshotId) {
        this.playlistState.set(fresh);
      }
    } catch (failure: unknown) {
      this.refreshFailure.set({ requestId: requestIdOf(failure), retryAt: null }); // the list stays, as after a failed refresh
    }
  }

  private async rereadOpened(id: string): Promise<void> {
    try {
      const detail = await this.api.playlist(id);
      if (this.openedIdState() === id) {
        this.openedState.set(detail);
      }
    } catch (failure: unknown) {
      if (this.openedIdState() === id) {
        this.openedFailure.set({ requestId: requestIdOf(failure) });
      }
    }
  }

  /**
   * Asks the API to bring the source playlist in line with Spotify, then reads it. The API reloads from Spotify only
   * when the snapshot id or the entries changed; here nothing on screen changes either when the playlist we read is the
   * version we show (sameVersion). Otherwise the selected track stays selected at its new position, or the selection goes with the track.
   */
  async refresh(): Promise<void> {
    await this.syncing(async (shown) => {
      await this.api.refreshSourcePlaylist({ playlistId: shown.id });
      await this.reload(shown, false);
    });
  }

  private async syncing(work: (shown: PlaylistDetail) => Promise<void>): Promise<void> {
    const playlist = this.playlistState();
    if (playlist === null || this.changingState() || this.refreshingState()) {
      return;
    }
    if (this.correctingState()) {
      this.heldSyncs.push(work);
      return;
    }
    this.refreshingState.set(true);
    this.refreshFailure.set(null);
    try {
      await work(playlist);
    } catch (failure: unknown) {
      this.refreshFailure.set({ requestId: requestIdOf(failure), retryAt: retryAtOf(failure) });
    } finally {
      this.refreshingState.set(false);
    }
  }

  /**
   * Reads the playlist again. Unless `force` (labels can change under the same version), the same version changes
   * nothing: the same snapshot id, tracks, other entries and editable flags (`sameVersion`).
   */
  private async reload(before: PlaylistDetail, force: boolean): Promise<void> {
    const fresh = await this.api.playlist(before.id);
    // A change that ran meanwhile has put a newer playlist on screen (or is about to): this answer is older, and its selection mapping would be wrong.
    if (this.changingState() || this.playlistState() !== before) {
      return;
    }
    if (!force && sameVersion(fresh, before)) {
      return;
    }
    const was = before.items.find((item) => item.position === this.selectedState());
    this.playlistState.set(fresh);
    if (!force) {
      void this.recent.load(); // its track count under "Recent" is another one now; after a library read (force) the sidebar reads them itself
    }
    if (was !== undefined) {
      const now = fresh.items
        .filter((item) => item.source === was.source && item.reference === was.reference)
        .sort((a, b) => Math.abs(a.position - was.position) - Math.abs(b.position - was.position))[0];
      if (now === undefined) {
        this.clearSelection();
      } else {
        await this.select(now.position, true);
      }
    }
    const openedId = this.openedIdState();
    if (force && openedId !== null) {
      const detail = await this.api.playlist(openedId);
      if (this.openedIdState() === openedId) {
        this.openedState.set(detail);
      }
    }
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
      this.changeFailure.set({ code: errorCodeOf(failure), requestId: requestIdOf(failure), retryAt: retryAtOf(failure) });
      await this.open(playlistId);
      this.changingState.set(false);
    }
  }

  private async selectAfterRemoving(removed: number, selected: number | null, wasLast: boolean): Promise<void> {
    if (selected === null) {
      return;
    }
    if (wasLast) {
      this.clearSelection();
      return;
    }
    await this.select(removed < selected ? selected - 1 : removed === selected ? Math.max(selected - 1, 0) : selected);
  }

  private clearSelection(): void {
    this.target = this.playlistsTarget = this.current = null;
    this.selectedState.set(null);
    this.candidateState.set(null);
    this.suggestionsState.set(null);
    this.playlistsState.set(null);
    this.closeOpened();
  }

  /** Opens the source playlist; with `select` (`<source>:<reference>`) it then selects that track, as `selectReference`. */
  async open(playlistId: string, select?: string): Promise<void> {
    this.playlistFailure.set(null);
    try {
      this.playlistState.set(await this.api.playlist(playlistId));
      this.remember(playlistId);
    } catch (failure: unknown) {
      this.playlistFailure.set({ requestId: requestIdOf(failure) });
    }
    await this.selectReference(select);
  }

  /** For "Recent" in the sidebar. An answer that comes after she went on to another playlist does not put this one first again. */
  private remember(playlistId: string): void {
    if (this.destroyRef.destroyed) {
      void this.recent.load();
    } else {
      this.recent.remember(playlistId);
    }
  }

  /**
   * Selects the first position of the track that its source knows as `<source>:<reference>` (the player bar's "from
   * <playlist>": Spotify does not say which occurrence plays). Nothing changes when the playlist is not there or does
   * not hold it, or without a track to select.
   */
  async selectReference(select: string | undefined): Promise<void> {
    const item = this.playlistState()?.items.find((candidate) => `${candidate.source}:${candidate.reference}` === select);
    if (item !== undefined) {
      await this.select(item.position);
    }
  }

  /**
   * Selects the track at a position and loads the active mode's results; an answer for an earlier load is dropped. The
   * candidate came from the results for the earlier track, so it goes; not in mode Search, whose results do not depend on
   * the selected track: there she can find a track first and then select the one it goes next to. An
   * opened playlist closes, unless `keepOpened` (after an insert) and it holds the track too.
   */
  async select(position: number, keepOpened = false): Promise<void> {
    const playlist = this.playlistState();
    if (playlist === null) {
      return;
    }
    this.selectedState.set(position);
    if (this.modeState() !== 'search') {
      this.candidateState.set(null);
    }
    this.changeFailure.set(null);
    this.suggestionsState.set(null);
    this.playlistsState.set(null);
    this.target = this.playlistsTarget = null;
    this.current = { playlistId: playlist.id, position };
    if (!keepOpened) {
      this.closeOpened();
    }
    await this.loadMode(playlist.id, position);
  }

  /** The active mode's results for the track at a position. Mode Search has none: it is about her whole library. */
  private async loadMode(playlistId: string, position: number): Promise<void> {
    const mode = this.modeState();
    if (mode === 'suggestions') {
      await this.loadSuggestions(playlistId, position);
    } else if (mode === 'playlists') {
      await this.loadPlaylistsOfTrack(playlistId, position);
    }
  }

  private closeOpened(): void {
    this.openedIdState.set(null);
    this.openedState.set(null);
    this.openedFailure.set(null);
    this.showAllState.set(false);
  }

  private async loadPlaylistsOfTrack(playlistId: string, position: number): Promise<void> {
    const target = Symbol('playlists of the track');
    this.playlistsTarget = target;
    this.playlistsFailure.set(null);
    try {
      const playlists = await this.api.playlistsOfTrack(playlistId, position);
      if (this.playlistsTarget === target) {
        this.playlistsState.set(playlists);
        // A playlist that stayed open after an insert only stays when it holds the new track too.
        if (!playlists.some((playlist) => playlist.id === this.openedIdState())) {
          this.closeOpened();
        }
      }
    } catch (failure: unknown) {
      if (this.playlistsTarget === target) {
        this.playlistsFailure.set({ requestId: requestIdOf(failure) });
      }
    }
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
    if (this.index.noKeyOrBpm()) {
      // Nothing can match yet, so mode Suggestions shows its notice. The target stays: once a read brings key and BPM,
      // the index refresh selects the track again and this loads them.
      return;
    }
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

  /** Whether the source playlist holds this track (the same source and reference): mode Playlists marks it. */
  isInSource(track: Candidate): boolean {
    return this.sourceTracks().has(`${track.source}\n${track.reference}`);
  }

  /** The selected item, or null. */
  selectedItem(): PlaylistItem | null {
    const position = this.selectedState();
    return this.playlistState()?.items.find((item) => item.position === position) ?? null;
  }
}

/**
 * The same version of a playlist as far as a refresh goes: its snapshot id, its tracks in order and whether she may change it. The snapshot id
 * alone does not tell: Spotify hands out a cached one for up to a minute after a change.
 */
function sameVersion(a: PlaylistDetail, b: PlaylistDetail): boolean {
  const tracks = (playlist: PlaylistDetail): string => JSON.stringify(playlist.items.map((item) => [item.source, item.reference]));
  return (
    a.snapshotId === b.snapshotId &&
    a.editable === b.editable &&
    a.holdsOtherEntries === b.holdsOtherEntries &&
    a.itemsKnown === b.itemsKnown &&
    tracks(a) === tracks(b) &&
    JSON.stringify(a.otherEntries) === JSON.stringify(b.otherEntries)
  );
}
