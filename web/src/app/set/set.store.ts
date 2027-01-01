import { RecentPlaylists } from '../playlists/recent-playlists';
import { DestroyRef, Injectable, computed, effect, inject, signal, untracked } from '@angular/core';
import { FlowkeyApi } from '../api/flowkey-api';
import { errorCodeOf, requestIdOf } from '../api/request-id';
import { retryAtOf } from '../api/source-busy';
import { IndexStore } from '../index/index.store';
import { FocusService } from '../player/focus.service';
import { PlayerStore } from '../player/player.store';
import { Move, moved, positionAfter, positionBefore, withMove } from './moving';
import { RowKey, rowKeys, trackOf } from './playlist-rows';
import { BpmFactor, Candidate, PlaylistDetail, PlaylistItem, PlaylistOfTrack, SuggestionSort, Suggestions } from '../api/types';

/** A failed load, with the request id the DJ can pass on (docs/debugging.md). */
export interface Failure {
  readonly requestId: string | null;
}

/** A failed call that needed Spotify (a refresh, a change): `retryAt` when Spotify limits Flowkey until that moment. */
export interface SourceFailure extends Failure {
  readonly retryAt: Date | null;
}

/** A failed change (insert, remove or move): the API's error code (playlist_changed, change_refused, …) and the request id. */
export interface ChangeFailure extends SourceFailure {
  readonly code: string | null;
}

/** Which results are loaded or shown, by the track's place before a move the DJ is making. */
interface Load {
  readonly playlistId: string;
  readonly position: number;
  /** The API answered, or refused. */
  answered: boolean;
}

/** Reads of the source playlist: in line with Spotify first, or only again, for its labels, keys and BPM. */
type Sync = 'refresh' | 'reread';

/** What comes after a change that was made, with the playlist as it was on screen and as it was read again. */
type AfterChange = (shown: PlaylistDetail, now: PlaylistDetail) => Promise<void>;

/** The modes of the right column. */
export type Mode = 'suggestions' | 'playlists' | 'search';

/**
 * The state of the set page (program design, least confident decision 8): the source playlist, the selected
 * position, the candidate and the active mode's results: the suggestions, or the playlists of the track with the one
 * the DJ opened. What mode Search finds is LibrarySearchStore's. It keeps the source playlist as Spotify has it: on the way back to the app, on the list's refresh button and
 * after the sidebar's index refresh (US9).
 *
 * A track the DJ moves shows at its new place before Spotify has it. So there are two lists: the one Spotify has
 * (`playlistState`), which every position in here is about, and the one the DJ sees (`playlist`, `selected`), with the move
 * applied; a position that comes from the screen is of the second one.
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
  private readonly keysState = signal<readonly RowKey[]>([]);
  private readonly versionState = signal(0);
  private readonly selectedState = signal<number | null>(null);
  /** The move the DJ previews, or the one on its way to Spotify (then `changingState` too). */
  private readonly moveState = signal<Move | null>(null);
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
  private readonly keyFilterState = signal<readonly string[]>([]);
  private readonly sortState = signal<SuggestionSort>('found');
  private readonly refreshingState = signal(false);
  private readonly refreshFailure = signal<SourceFailure | null>(null);
  private readonly correctingState = signal(false);
  private readonly correctionFailure = signal<Failure | null>(null);
  /** The suggestions being loaded or shown: the latest load's answer counts, an older one is dropped; null when no track is selected. */
  private target: Load | null = null;
  /** The same for the playlists of the selected track. */
  private playlistsTarget: Load | null = null;
  /** The DJ is dragging a track. */
  private dragging = false;
  /** The list on screen when a read found another one that could not take its place yet: no change is sent on it (`tried`). */
  private outdated: PlaylistDetail | null = null;
  /** Reads asked for (on return to the app, the button, the index) while a correction or a change was on its way or a track was off its place: they run after it. */
  private readonly held = new Set<Sync>();
  /** Ends when the read on its way does, whatever came of it. */
  private syncDone: Promise<void> = Promise.resolve();
  /** The recording the key filter was chosen for: the last one selected. */
  private filteredFor: string | null = null;
  /** The selected track in the playlist it was selected in; null before a selection and after the last track is removed. */
  private current: { readonly playlistId: string; readonly position: number } | null = null;

  /** As the DJ sees it: with the move the DJ is making. Null while loading. */
  readonly playlist = computed(() => {
    const playlist = this.playlistState();
    const move = this.moveState();
    return playlist && move ? withMove(playlist, move) : playlist;
  });
  /** A key per item of `playlist`, which stays with its row when the track moves. */
  readonly rowKeys = computed(() => {
    const move = this.moveState();
    return move === null ? this.keysState() : moved(this.keysState(), move);
  });
  /** Another number each time the source playlist was read as another version; a move is none, as it holds the same tracks. */
  readonly version = this.versionState.asReadonly();
  /** The position of the selected track in `playlist`; null before the DJ selects one. */
  readonly selected = computed(() => {
    const position = this.selectedState();
    const move = this.moveState();
    return move && position !== null ? positionAfter(position, move) : position;
  });
  /** The move the DJ is making, in positions of before it; null when there is none. */
  readonly moving = this.moveState.asReadonly();
  /** For the selected track, in the keys the DJ chose; null while loading. */
  readonly suggestions = computed(() => {
    const all = this.suggestionsState();
    const keys = this.keyFilterState();
    return all === null || keys.length === 0 ? all : { ...all, suggestions: all.suggestions.filter((match) => keys.includes(match.key)) };
  });
  readonly failure = this.playlistFailure.asReadonly();
  readonly suggestionsError = this.suggestionsFailure.asReadonly();
  /** The track the DJ would insert: at most one, made by a click in the list of the active mode; the insert slots show only with one. */
  readonly candidate = this.candidateState.asReadonly();
  /** True while an insert, a removal or a move is on its way: the slots, handles and remove buttons wait, so a second click changes nothing. */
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
  /** The ids of the labels the DJ filters on, in the order the DJ picked them; none: no filter. Stays when the DJ selects another track. */
  readonly labelFilter = this.labelFilterState.asReadonly();
  /** The keys the DJ filters on; none: all that match. Empty again when another track is selected, as other keys match that one. */
  readonly keyFilter = this.keyFilterState.asReadonly();
  readonly sort = this.sortState.asReadonly();
  private readonly sourceTracks = computed(() => new Set(this.playlistState()?.items.map(trackOf)));
  /** The DJ picked a candidate (in mode Search) and could insert it, but the insert slots only show at a selected track. */
  readonly needsPlace = computed(() => this.candidateState() !== null && this.selectedState() === null && this.playlistState()?.editable === true);
  readonly mode = this.modeState.asReadonly();
  /** How many matches the active mode has for the selected track; null while loading, before a selection and in mode Search, which has none. */
  readonly matchCount = computed(() => {
    switch (this.modeState()) {
      case 'suggestions':
        return this.suggestions()?.suggestions.length ?? null;
      case 'playlists':
        return this.playlistsState()?.length ?? null;
      default:
        return null;
    }
  });
  /** The other playlists that hold the selected track, alphabetically; null while loading or before a selection. */
  readonly playlistsOfTrack = this.playlistsState.asReadonly();
  readonly playlistsError = this.playlistsFailure.asReadonly();
  /** The playlist the DJ opened in mode Playlists, at most one; it shows from the moment the DJ clicks, its items when they are there. */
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
          void this.sync('reread');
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
    this.labelFilterState.update((chosen) => toggled(chosen, labelId));
    await this.reloadSuggestions();
  }

  /** Adds the key to the filter, or takes it out when it is in. The matches in every key are here already, so nothing is loaded. */
  toggleKey(key: string): void {
    this.keyFilterState.update((chosen) => toggled(chosen, key));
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
      playlist,
      () =>
        this.api.insertTrack({
          playlistId: playlist.id,
          snapshotId: playlist.snapshotId,
          position,
          source: candidate.source,
          reference: candidate.reference,
        }),
      () => {
        // One the DJ picked meanwhile is for the next insert.
        if (this.candidateState() === candidate) {
          this.candidateState.set(null);
        }
        return this.selectAt(position, true); // an opened playlist stays open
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
      playlist,
      () => this.api.insertTrack({ playlistId: playlist.id, snapshotId: playlist.snapshotId, position: 0, source: track.source, reference: track.reference }),
      () => {
        this.modeState.set('suggestions');
        return this.selectAt(0);
      },
    );
  }

  /**
   * Removes the track at a position. When it was the selected one, the track before it becomes selected (the one that
   * is now first when it was first, nothing when the playlist is empty); another selected track stays selected. Its
   * suggestions are loaded again, since the removed track can be suggested now (US8). A refusal is handled as for insert.
   */
  async remove(shownAt: number): Promise<void> {
    const playlist = this.playlistState();
    if (playlist === null || this.changingState()) {
      return;
    }
    const position = this.placeOf(shownAt);
    const removed = playlist.items.find((item) => item.position === position);
    if (removed === undefined) {
      return;
    }
    const selected = this.selectedState();
    await this.change(
      playlist,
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

  /** The DJ drags a track: the list stays as it is until `move` or `cancelMove`. */
  startDrag(): void {
    this.dragging = true;
  }

  /** The arrow keys: shows the track at another place, on screen only. */
  previewMove(move: Move): void {
    if (this.playlistState() !== null && !this.changingState()) {
      this.moveState.set(move);
    }
  }

  /** Everything is where it was; a move on its way to Spotify goes on. */
  cancelMove(): void {
    this.dragging = false;
    if (!this.changingState()) {
      this.moveState.set(null);
      void this.runHeld();
    }
  }

  /**
   * Moves a track, after a drag or a preview. The new order shows at once. The selected track, its matches and the candidate stay: they
   * do not depend on where a track is. A refusal shows the order Spotify has, with its message. A refresh on its way goes first:
   * it can bring another snapshot id for the same tracks, and with the old one the API would refuse the move. True when it was made.
   */
  async move(move: Move): Promise<boolean> {
    const playlist = this.playlistState();
    const item = playlist?.items[move.from];
    if (!playlist || !item || move.from === move.to || this.changingState()) {
      this.cancelMove();
      return false;
    }
    return this.change(
      playlist,
      async () => {
        const { snapshotId } = this.playlistState() ?? playlist;
        await this.api.moveTrack({ playlistId: playlist.id, snapshotId, ...move, source: item.source, reference: item.reference });
      },
      (shown, now) => this.keepSelected(shown, now),
      move,
    );
  }

  /** Spotify has the move: the list it has is the one on screen now, and what is loaded for the selected track is about its new place. */
  private settle(move: Move): void {
    this.playlistState.update((playlist) => playlist && withMove(playlist, move));
    this.keysState.update((keys) => moved(keys, move));
    const selected = this.selectedState();
    if (selected !== null) {
      this.follow(positionAfter(selected, move));
    }
  }

  /** The selected track is at another place, its results stay; `answered` false: until they are loaded again. An answer still on its way for the old place is dropped. */
  private follow(position: number, answered?: false): void {
    this.selectedState.set(position);
    this.current &&= { ...this.current, position };
    this.target &&= { ...this.target, position, answered: answered ?? this.target.answered };
    this.playlistsTarget &&= { ...this.playlistsTarget, position, answered: answered ?? this.playlistsTarget.answered };
  }

  /** Where Spotify has the track the DJ sees at a position. */
  private placeOf(shownAt: number): number {
    const move = this.moveState();
    return move === null ? shownAt : positionBefore(shownAt, move);
  }

  /** A track is off its place: dragged, previewed, or on its way to its new one. Then the list stays as it is. */
  private offPlace(): boolean {
    return this.dragging || this.moveState() !== null;
  }

  /**
   * The DJ's BPM correction of a recording: ×2, ½, or 1 for the provider's BPM again. The corrected BPM shows
   * everywhere and changes the matches, so the source playlist, the suggestions (or, in mode Playlists, the opened
   * playlist) are read again, and the bar shows it at once. The selection, the candidate and an opened playlist stay.
   * Nothing is sent while a correction, a refresh or a change is on its way (`correctionWaits`); a refresh asked for
   * meanwhile runs after. A refused correction shows its request id; a list that cannot be read again says so as its
   * refresh or load would.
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
    await this.runHeld();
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
      // Hidden now: mode Suggestions loads them fresh when the DJ goes back.
      this.target = null;
      this.suggestionsState.set(null);
    }
    await Promise.all([
      shown === null ? null : this.rereadSource(shown),
      this.reloadSuggestions(),
      openedId === null ? null : this.rereadOpened(openedId),
    ]);
  }

  /** The same playlist with the corrected BPM. One that is another version than the one on screen is left to the read or the change that brings it. */
  private async rereadSource(shown: PlaylistDetail): Promise<void> {
    try {
      const fresh = await this.api.playlist(shown.id);
      const now = this.playlistState();
      if (now && sameVersion(fresh, now)) {
        this.showVersion(fresh);
      } else if (!sameList(fresh, shown)) {
        this.outdated = shown;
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
    await this.sync('refresh');
  }

  private async sync(sync: Sync): Promise<void> {
    const playlist = this.playlistState();
    if (playlist === null || (sync === 'refresh' && this.refreshingState())) {
      return;
    }
    if (this.refreshingState() || this.correctingState() || this.changingState() || this.offPlace()) {
      this.held.add(sync);
      return;
    }
    this.refreshingState.set(true);
    this.refreshFailure.set(null);
    this.syncDone = this.run(sync, playlist);
    await this.syncDone;
    await this.runHeld();
  }

  private async run(sync: Sync, playlist: PlaylistDetail): Promise<void> {
    try {
      if (sync === 'refresh') {
        await this.api.refreshSourcePlaylist({ playlistId: playlist.id });
      }
      await this.reload(playlist, sync);
    } catch (failure: unknown) {
      this.refreshFailure.set({ requestId: requestIdOf(failure), retryAt: retryAtOf(failure) });
    } finally {
      this.refreshingState.set(false);
    }
  }

  private async runHeld(): Promise<void> {
    const held = [...this.held];
    this.held.clear();
    for (const sync of held) {
      await this.sync(sync);
    }
  }

  /**
   * Reads the playlist again. After a refresh the same version changes nothing: the same snapshot id, tracks, other
   * entries and editable flags (`sameVersion`); another version with the same tracks leaves the selection and its results.
   * After a library read its labels, keys and BPM can be others under the same version, so the results are loaded again.
   * While a track is off its place or a change is on its way, the list on screen stays: then the read runs again after it, and
   * only a new snapshot id for the same list counts at once. Another list makes the one on screen `outdated`.
   */
  private async reload(before: PlaylistDetail, sync: Sync): Promise<void> {
    const fresh = await this.api.playlist(before.id);
    // A change that ran meanwhile has put a newer playlist on screen: this answer is older, and its selection mapping would be wrong.
    if (this.playlistState() !== before) {
      if (sync === 'reread') {
        this.held.add(sync);
      }
      return;
    }
    if (this.offPlace() || this.changingState()) {
      if (sameList(fresh, before)) {
        this.playlistState.set({ ...before, snapshotId: fresh.snapshotId });
      } else {
        this.outdated = before;
      }
      if (sync === 'reread' || !sameList(fresh, before)) {
        this.held.add(sync);
      }
      return;
    }
    this.outdated = null;
    if (sync === 'refresh' && sameVersion(fresh, before)) {
      return;
    }
    this.showVersion(fresh);
    if (sync === 'refresh') {
      void this.recent.load(); // its track count under "Recent" can be another one now; after a library read the sidebar reads them itself
      if (sameTracks(fresh, before)) {
        return;
      }
      if (this.modeState() !== 'search') {
        this.candidateState.set(null); // it matched in the list the DJ had
      }
    }
    await this.reselect(before, fresh);
    const openedId = this.openedIdState();
    if (sync === 'reread' && openedId !== null) {
      const detail = await this.api.playlist(openedId);
      if (this.openedIdState() === openedId) {
        this.openedState.set(detail);
      }
    }
  }

  /** Another reading of the source playlist: its rows stay the rows they were. */
  private show(fresh: PlaylistDetail): void {
    this.keysState.set(rowKeys(fresh.items, this.playlistState()?.items, this.keysState()));
    this.playlistState.set(fresh);
  }

  /** The same, and what depends on what the playlist holds is read again (`version`). */
  private showVersion(fresh: PlaylistDetail): void {
    this.show(fresh);
    this.versionState.update((version) => version + 1);
  }

  /**
   * Sends a change, then shows the playlist as the source has it, in the failure case too. Then `then`, or after a
   * failure the selected track stays selected (`keepSelected`), and then what was held back meanwhile; not a refresh when the
   * change compared the playlist with Spotify itself. True when the change was made.
   */
  private async change(playlist: PlaylistDetail, send: () => Promise<void>, then: AfterChange, move: Move | null = null): Promise<boolean> {
    this.dragging = false;
    this.moveState.set(move);
    this.changingState.set(true);
    this.changeFailure.set(null);
    if (move !== null && this.refreshingState()) {
      await this.syncDone;
    }
    const failure = await this.tried(send);
    this.changeFailure.set(failure);
    if (move !== null && failure === null) {
      this.settle(move);
    }
    this.moveState.set(null);
    const shown = this.playlistState() ?? playlist;
    await this.read(playlist.id);
    const now = this.playlistState() ?? shown;
    if (now !== shown && (move === null || !sameTracks(shown, now))) {
      this.versionState.update((version) => version + 1); // a move alone changes nothing about what the playlist holds
    }
    if (failure === null || failure.code === 'playlist_changed' || failure.code === 'change_refused') {
      this.held.delete('refresh');
    }
    this.changingState.set(false);
    await (failure === null ? then(shown, now) : this.keepSelected(shown, now));
    void this.runHeld();
    return failure === null;
  }

  /**
   * Sends it, unless the list on screen is `outdated`: its positions are not those of the API any more, and the snapshot id does not have to
   * tell, as Spotify hands out a cached one for up to a minute. Then it is refused as the API does it. Null when it was made.
   */
  private async tried(send: () => Promise<void>): Promise<ChangeFailure | null> {
    if (this.playlistState() === this.outdated) {
      return { code: 'playlist_changed', requestId: null, retryAt: null };
    }
    try {
      await send();
      return null;
    } catch (failure: unknown) {
      return { code: errorCodeOf(failure), requestId: requestIdOf(failure), retryAt: retryAtOf(failure) };
    }
  }

  /** After a change that was not made: with the same tracks everything stays as it is. */
  private async keepSelected(shown: PlaylistDetail, now: PlaylistDetail): Promise<void> {
    await (sameTracks(shown, now) ? this.loadUnanswered() : this.reselect(shown, now));
  }

  /**
   * The playlist was read again: the selected track is where it is now, and its results are loaded again, as they depend on what
   * the playlist holds. The candidate stays, and so does the message of a change that was refused, to try again.
   */
  private async reselect(shown: PlaylistDetail, now: PlaylistDetail): Promise<void> {
    const selected = this.selectedState();
    if (selected !== null) {
      const place = placeIn(now, shown, selected);
      if (place === null) {
        this.clearSelection();
        return;
      }
      this.follow(place, false);
    }
    await this.loadUnanswered();
  }

  /** Loads what has no answer for the place the selected track has now. In a mode the DJ does not see, it loads when the DJ goes there. */
  private async loadUnanswered(): Promise<void> {
    const load = { suggestions: this.target, playlists: this.playlistsTarget, search: null }[this.modeState()];
    this.target = this.target?.answered === true ? this.target : null;
    this.playlistsTarget = this.playlistsTarget?.answered === true ? this.playlistsTarget : null;
    if (load?.answered === false) {
      await this.loadMode(load.playlistId, load.position);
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
    await this.selectAt(removed < selected ? selected - 1 : removed === selected ? Math.max(selected - 1, 0) : selected);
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
    await this.read(playlistId);
    await this.selectReference(select);
  }

  private async read(playlistId: string): Promise<void> {
    this.playlistFailure.set(null);
    try {
      this.show(await this.api.playlist(playlistId));
      this.remember(playlistId);
    } catch (failure: unknown) {
      this.playlistFailure.set({ requestId: requestIdOf(failure) });
    }
  }

  /** For "Recent" in the sidebar. An answer that comes after the DJ went on to another playlist does not put this one first again. */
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
      await this.selectAt(item.position);
    }
  }

  /** Selects the track the DJ sees at a position (`selectAt`). A preview of a move ends; a move on its way goes on. */
  async select(shownAt: number): Promise<void> {
    const position = this.placeOf(shownAt);
    this.cancelMove();
    await this.selectAt(position);
  }

  /**
   * Selects the track at a position and loads the active mode's results; an answer for an earlier load is dropped. The
   * candidate came from the results for the earlier track, so it goes; not in mode Search, whose results do not depend on
   * the selected track: there the DJ can find a track first and then select the one it goes next to. An
   * opened playlist closes, unless `keepOpened` (after an insert) and it holds the track too.
   */
  private async selectAt(position: number, keepOpened = false): Promise<void> {
    const playlist = this.playlistState();
    if (playlist === null) {
      return;
    }
    this.selectedState.set(position);
    const recordingId = playlist.items.find((item) => item.position === position)?.recordingId ?? null;
    if (recordingId !== this.filteredFor) {
      this.filteredFor = recordingId;
      this.keyFilterState.set([]);
    }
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

  /** The active mode's results for the track at a position. Mode Search has none: it is about the DJ's whole library. */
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
    const target: Load = { playlistId, position, answered: false };
    this.playlistsTarget = target;
    this.playlistsFailure.set(null);
    if (this.placeUncertain()) {
      return;
    }
    try {
      const playlists = await this.api.playlistsOfTrack(playlistId, position);
      target.answered = true;
      if (this.playlistsTarget === target) {
        this.playlistsState.set(playlists);
        // A playlist that stayed open after an insert only stays when it holds the new track too.
        if (!playlists.some((playlist) => playlist.id === this.openedIdState())) {
          this.closeOpened();
        }
      }
    } catch (failure: unknown) {
      target.answered = true;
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
    const target: Load = { playlistId, position, answered: false };
    this.target = target;
    this.suggestionsFailure.set(null);
    if (this.index.noKeyOrBpm()) {
      // Nothing can match yet, so mode Suggestions shows its notice. The target stays: once a read brings key and BPM,
      // the index refresh selects the track again and this loads them.
      return;
    }
    if (this.placeUncertain()) {
      return;
    }
    try {
      const suggestions = await this.api.suggestions(playlistId, position, { labels: this.labelFilterState(), sort: this.sortState() });
      target.answered = true;
      if (this.target === target) {
        this.suggestionsState.set(suggestions);
      }
    } catch (failure: unknown) {
      target.answered = true;
      if (this.target === target) {
        this.suggestionsFailure.set({ requestId: requestIdOf(failure) });
      }
    }
  }

  /** While Spotify moves a track, the API can have it at either place: what is asked for the selected track waits (`loadUnanswered`). */
  private placeUncertain(): boolean {
    return this.changingState() && this.moveState() !== null;
  }

  /** Whether the source playlist holds this track (the same source and reference): mode Playlists marks it. */
  isInSource(track: Candidate): boolean {
    return this.sourceTracks().has(trackOf(track));
  }

  /** The selected item as the DJ sees it, or null. */
  selectedItem(): PlaylistItem | null {
    const position = this.selected();
    return this.playlist()?.items.find((item) => item.position === position) ?? null;
  }
}

/**
 * The same version of a playlist as far as a refresh goes: its snapshot id, its tracks in order and whether the DJ may change it. The snapshot id
 * alone does not tell: Spotify hands out a cached one for up to a minute after a change.
 */
function sameVersion(a: PlaylistDetail, b: PlaylistDetail): boolean {
  return a.snapshotId === b.snapshotId && sameList(a, b);
}

/** The same rows, which the DJ may change or not as before. */
function sameList(a: PlaylistDetail, b: PlaylistDetail): boolean {
  return (
    a.editable === b.editable &&
    a.holdsOtherEntries === b.holdsOtherEntries &&
    a.itemsKnown === b.itemsKnown &&
    sameTracks(a, b) &&
    JSON.stringify(a.otherEntries) === JSON.stringify(b.otherEntries)
  );
}

/** The same tracks in the same order. */
function sameTracks(a: PlaylistDetail, b: PlaylistDetail): boolean {
  return JSON.stringify(a.items.map(trackOf)) === JSON.stringify(b.items.map(trackOf));
}

/** Where the track at a position of one reading is in a later one: the nearest one when it is in there twice, null when it is gone. */
function placeIn(later: PlaylistDetail, before: PlaylistDetail, position: number): number | null {
  const track = before.items.filter((item) => item.position === position).map(trackOf);
  const places = later.items.filter((item) => track.includes(trackOf(item))).map((item) => item.position);
  return places.sort((a, b) => Math.abs(a - position) - Math.abs(b - position))[0] ?? null;
}

/** The list with the value added, or without it when it is in. */
function toggled(chosen: readonly string[], value: string): readonly string[] {
  return chosen.includes(value) ? chosen.filter((other) => other !== value) : [...chosen, value];
}
