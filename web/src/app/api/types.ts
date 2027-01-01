/** The response and command types of the Flowkey API (the controllers in api/src/<Context>/UI/Http). */

/** One playlist of GET /api/playlists. */
export interface PlaylistSummary {
  readonly id: string;
  readonly name: string;
  readonly trackCount: number;
  /** The DJ owns it or collaborates on it and it holds only tracks, so Flowkey may change it. */
  readonly editable: boolean;
}

/** GET /api/playlists: a page of the DJ's playlists (in their library's order, those that match `q`), and how many match in all. */
export interface PlaylistPage {
  readonly items: readonly PlaylistSummary[];
  readonly total: number;
}

/** GET /api/playlists/{id}: one playlist with every item. */
export interface PlaylistDetail {
  readonly id: string;
  readonly name: string;
  readonly snapshotId: string;
  /** Flowkey may insert, remove and move its tracks (as in PlaylistSummary). */
  readonly editable: boolean;
  /**
   * The DJ could change it, but it holds a local file, an episode or a track Spotify removed, so Flowkey does not: the
   * reason it is not editable. False for a followed playlist, which is read-only anyway.
   */
  readonly holdsOtherEntries: boolean;
  /** False when Spotify keeps the tracks of a playlist the DJ follows closed: then there are no items, but it need not be empty. */
  readonly itemsKnown: boolean;
  readonly items: readonly PlaylistItem[];
  /** Its entries that are no track (a local file, an episode, a track Spotify removed), shown greyed between the items. */
  readonly otherEntries: readonly OtherEntry[];
}

/**
 * An entry of a playlist that is no track: a local file, an episode, or a track Spotify removed (unavailable). Flowkey
 * cannot play, insert, remove, move or label it, so it shows as a greyed, inert row at its own position.
 */
export interface OtherEntry {
  /** Where it is in Spotify, 0-based (the row number the DJ sees there, minus one). */
  readonly sourcePosition: number;
  readonly kind: 'local_file' | 'episode' | 'unavailable';
  /** The name Spotify gives; null when it has none, and always for an unavailable one. */
  readonly name: string | null;
  /** A local file's artists or an episode's show; null when none. */
  readonly by: string | null;
}

/** The DJ's correction of a BPM that is half or double the real one: 1 when the DJ made none. */
export type BpmFactor = 0.5 | 1 | 2;

/** One item of a playlist, addressed by its position (a playlist can hold a track twice). */
export interface PlaylistItem {
  /** Its address (0, 1, 2, … over the tracks): what the item routes and commands take. */
  readonly position: number;
  /** Where it is in Spotify, other entries counted: the row number the DJ sees, minus one. */
  readonly sourcePosition: number;
  /** Our id of the recording, for the DJ's BPM correction. */
  readonly recordingId: string;
  readonly title: string;
  readonly artists: readonly string[];
  /** Camelot code, e.g. "8A"; null when unknown. */
  readonly key: string | null;
  /** Corrected by the DJ's factor; null when unknown. */
  readonly bpm: number | null;
  readonly bpmFactor: BpmFactor;
  /** Whether its key and BPM were looked up; pending: not yet. */
  readonly keyBpmStatus: 'found' | 'not_found' | 'pending';
  /** The year the DJ first added it anywhere; null when unknown. */
  readonly foundYear: number | null;
  /** The length of the track, for the player bar's end of track. */
  readonly durationMs: number;
  readonly source: string;
  readonly reference: string;
  /** The names of its labels, in the DJ's label order. */
  readonly labels: readonly string[];
}

/** GET /api/playlists/{id}/items/{position}/suggestions. */
/** The sort of the suggestions: newest added (`found`, default), newest release or closest BPM. */
export type SuggestionSort = 'found' | 'release' | 'bpm';

/** What the DJ chose for the suggestions: label ids (none: no filter, a track needs one of them) and the sort. */
export interface SuggestionsQuery {
  readonly labels: readonly string[];
  readonly sort: SuggestionSort;
}

export interface Suggestions {
  /** Why there are none at all: the selected track has no key or no BPM. */
  readonly reason: 'no_key_or_bpm' | null;
  /** The Camelot codes a match may have. */
  readonly keys: readonly string[];
  /** The BPM a match may have, limits included; null with a reason. */
  readonly bpm: { readonly low: number; readonly high: number } | null;
  /** Filtered and sorted as asked. */
  readonly suggestions: readonly Suggestion[];
}

export interface Suggestion {
  readonly recordingId: string;
  readonly title: string;
  readonly artists: readonly string[];
  readonly key: string;
  /** Corrected by the DJ's factor. */
  readonly bpm: number;
  readonly bpmFactor: BpmFactor;
  readonly foundYear: number | null;
  /** As precise as the source gives it: "2019", "2019-03" or "2019-03-15"; null when unknown. */
  readonly released: string | null;
  readonly durationMs: number;
  readonly source: string;
  readonly reference: string;
  /** The names of its labels, in the DJ's label order. */
  readonly labels: readonly string[];
}

/** A track that a search in the DJ's library found: as a suggestion, but its key and BPM can be unknown. */
export interface FoundTrack extends Omit<Suggestion, 'key' | 'bpm'> {
  readonly key: string | null;
  readonly bpm: number | null;
  /** The source playlist holds this recording already, under any of its references. */
  readonly inPlaylist: boolean;
}

/** GET /api/playlists/{id}/library-tracks: the first 50 tracks of the DJ's library that `q` finds, newest found first, and how many it finds in all. */
export interface FoundTracks {
  readonly tracks: readonly FoundTrack[];
  readonly total: number;
}

/** One line of GET /api/playlists/{id}/items/{position}/playlists: another playlist that holds the selected track. */
export interface PlaylistOfTrack {
  readonly id: string;
  readonly name: string;
  /** Where the track first is in that playlist, 0-based like every position of the API: the item's address there. */
  readonly position: number;
  /** The same place in Spotify, other entries counted: the "#n" the DJ sees, minus one. */
  readonly sourcePosition: number;
  readonly trackCount: number;
}

/** What is needed to insert a track and to show the insert slots: a suggestion, an item of an opened playlist or a found track. */
export type Candidate = Pick<Suggestion, 'title' | 'source' | 'reference'>;

/** A track of the DJ's library as a list shows it (an item of a playlist or a suggestion): what a row's play button plays. */
export type LibraryTrack = Pick<PlaylistItem, 'recordingId' | 'title' | 'artists' | 'key' | 'bpm' | 'bpmFactor' | 'durationMs' | 'source' | 'reference'>;

/**
 * A track that plays but is not in the DJ's library, as the source names it: no recording, key or BPM, so it is no
 * candidate and has no labels. An episode or a local file has no reference (source and reference null): Flowkey cannot
 * start it again.
 */
export type SourceTrack = Pick<PlaylistItem, 'title' | 'artists' | 'durationMs'> & { readonly inLibrary: false } & (
    | { readonly source: string; readonly reference: string }
    | { readonly source: null; readonly reference: null }
  );

/** The track that plays: one of the DJ's library as the DJ sees it in their lists, or one that is not (`inLibrary` says which). */
export type SyncedTrack = (LibraryTrack & { readonly inLibrary: true }) | SourceTrack;

/**
 * What the player bar plays and shows: a track of the DJ's library played from a list, or what Spotify said it plays.
 * `playlistId`: the playlist it was played from (the source playlist or an opened one), so it plays as part of it and
 * the DJ's transitions follow; a suggestion has none. `playlistName`: that playlist's name, when Spotify said it plays
 * from it (the bar's "from <playlist>" link).
 */
export type PlayTrack = SyncedTrack & {
  readonly playlistId?: string;
  readonly playlistName?: string;
};

/** A track the bar can start by its reference: anything but an episode or a local file. */
export type PlayableTrack = Extract<PlayTrack, { readonly reference: string }>;

/** What the BPM correction needs of a track: an item of a playlist or a suggestion. */
export type CorrectableTrack = Pick<PlaylistItem, 'recordingId' | 'title' | 'bpm' | 'bpmFactor'>;

/** POST /api/commands/correct-bpm: the DJ's BPM correction of a recording, as a factor; 1 takes it away. Idempotent. */
export interface CorrectBpm {
  readonly recordingId: string;
  readonly factor: BpmFactor;
}

/**
 * POST /api/commands/play: play a track from a position, with `playlistId` as part of that playlist of the DJ's (404
 * unknown_playlist when it is not); 409 no_active_device when Spotify has no device.
 */
export interface PlayCommand {
  readonly source: string;
  readonly reference: string;
  readonly positionMs: number;
  readonly playlistId?: string;
}

/** POST /api/commands/like-track: a track that plays but is not in the DJ's library goes into their Liked songs. */
export type LikeTrack = Pick<PlayCommand, 'source' | 'reference'>;

/** The DJ's moment that makes the player bar ask Spotify what plays: the window got focus back, or a track ran out. */
export type SyncReason = 'focus' | 'track_end';

/** The playlist of the DJ's that their player plays from: one Flowkey read. */
export interface PlayerPlaylist {
  readonly id: string;
  readonly name: string;
}

/** The kind of device the DJ's player plays on, as the bar shows it with an icon (Spotify's device types folded). */
export type DeviceKind = 'computer' | 'phone' | 'speaker' | 'tv' | 'other';

/**
 * The device the DJ's player plays on, as the bar shows it. `id` is Spotify's opaque handle, sent back unchanged to
 * play on it. `volumePercent` is null and `takesVolume` false when the device sets its own volume (many phones).
 */
export interface PlayerDevice {
  readonly id: string;
  readonly name: string;
  readonly kind: DeviceKind;
  readonly takesVolume: boolean;
  readonly volumePercent: number | null;
}

/**
 * GET /api/player/devices: one of the DJ's devices in the device menu, `active` when their player plays on it
 * (checked), and whether it takes commands (greyed "takes no commands" when not).
 */
export interface ListedDevice extends PlayerDevice {
  readonly active: boolean;
  readonly takesCommands: boolean;
}

/**
 * GET /api/player?reason=: what the DJ's player plays (a track of their library or not, an episode or a local file),
 * playing or paused at `positionMs`, and the playlist in the DJ's index it
 * plays from (null for Liked songs, an album, or a playlist not in the DJ's index: another Flowkey user's, or one Flowkey has
 * not read), or nothing (no track, no playlist). The device it plays on whenever Spotify said one (also with nothing at
 * the end of a track); null when nothing plays on any device.
 */
export interface PlayerSnapshot {
  readonly state: 'playing' | 'paused' | 'nothing';
  readonly positionMs: number;
  readonly track: SyncedTrack | null;
  readonly playlist: PlayerPlaylist | null;
  readonly device: PlayerDevice | null;
}

/**
 * POST /api/commands/play-on: move what plays to one of the DJ's devices, playing or paused as it was; 404
 * unknown_device when it went away, 409 no_active_device.
 */
export interface PlayOnCommand {
  readonly deviceId: string;
}

/**
 * POST /api/commands/set-volume: the volume of the device it plays on, 0 to 100; 409 volume_not_allowed when that
 * device sets its own volume, 409 no_active_device.
 */
export interface SetVolumeCommand {
  readonly percent: number;
}

/** POST /api/commands/seek: continue the current track from a position. */
export interface SeekCommand {
  readonly positionMs: number;
}

/** POST /api/commands/insert-track: insert one track at a position (0-based; below the item at p is p + 1). */
export interface InsertTrack {
  readonly playlistId: string;
  /** The snapshot the page shows: when the playlist changed meanwhile, the API answers 409 playlist_changed. */
  readonly snapshotId: string;
  readonly position: number;
  readonly source: string;
  readonly reference: string;
}

/** POST /api/commands/remove-track: remove the one item at a position; the track must be the one the page shows there. */
export type RemoveTrack = InsertTrack;

/** POST /api/commands/move-track: the one item at `from` goes so that it ends at `to`; the track must be the one the page shows at `from`. */
export interface MoveTrack extends Omit<InsertTrack, 'position'> {
  readonly from: number;
  readonly to: number;
}

/** One label of GET /api/labels, in the order the DJ made them, with the playlists that feed it (by name). */
export interface Label {
  readonly id: string;
  readonly name: string;
  readonly playlists: readonly LabelPlaylist[];
}

export interface LabelPlaylist {
  readonly id: string;
  readonly name: string;
}

/** POST /api/commands/create-playlist: an empty playlist in the source. The client makes the id, so a retry is a no-op. */
export interface CreatePlaylist {
  readonly playlistId: string;
  readonly name: string;
}

/** POST /api/commands/create-label. The client makes the id, so a retry is a no-op. */
export interface CreateLabel {
  readonly labelId: string;
  readonly name: string;
}

/** POST /api/commands/link-label-playlist and unlink-label-playlist; both are idempotent. */
export interface LabelPlaylistLink {
  readonly labelId: string;
  readonly playlistId: string;
}

/** The body of every API error (Shared\UI\ApiExceptionSubscriber). */
export interface ApiError {
  readonly error: string;
  readonly requestId: string;
  /** With `source_unavailable`, when the source named it: the moment Spotify limits Flowkey until (ISO 8601, UTC). */
  readonly retryAt?: string;
}

/** POST /api/commands/refresh-source-playlist. */
export interface RefreshSourcePlaylist {
  readonly playlistId: string;
}

/** GET /api/index: the sidebar's index status. */
export interface IndexStatus {
  readonly tracks: number;
  readonly withKeyAndBpm: number;
  /** The lookup of key and BPM of the tracks without them; `resumesAt` says when one that waits for its source goes on. */
  readonly lookup: { readonly state: 'idle' | 'looking_up' | 'waiting'; readonly resumesAt: string | null };
}

/** GET /api/about, without a login: where the source of the version that runs is (the footer's "Source code"). */
export interface About {
  /** The repository (FLOWKEY_SOURCE_URL), e.g. https://github.com/chrisdejager/flowkey. */
  readonly sourceUrl: string;
  /** The commit that runs (FLOWKEY_COMMIT): a deploy's commit or release tag, `local` for a local build. */
  readonly commit: string;
}

/** GET /api/me: who is logged in (else 401 not_logged_in), whether this runs on test data and whether it is the demo. */
export interface Me {
  readonly name: string;
  /** The app runs on the fake source: the test-data banner shows. */
  readonly testData: boolean;
  /** The public demo (FLOWKEY_DEMO): the demo banner shows instead, since everything goes back every night. */
  readonly demo: boolean;
}

/** GET /api/sync: the DJ's latest library read (404 before the first). */
export interface LibraryReadStatus {
  /**
   * A read that stalled (its worker died) comes as failed with error `stalled`: "Try again" takes it over. A read
   * Spotify asked to wait, or one whose daily budget is used, is `waiting` until `resumesAt`, then goes on by itself.
   */
  readonly state: 'queued' | 'running' | 'waiting' | 'done' | 'failed';
  /** How many of the DJ's playlists are read: the first n of the listing. */
  readonly playlistsDone: number;
  /** All the DJ's playlists; null until the read's listing of them is whole. */
  readonly playlistsTotal: number | null;
  /** How many of the DJ's playlists the read has listed so far: it lists them once, page by page, before it reads them. */
  readonly playlistsListed: number;
  /** Whether the DJ's Liked songs are read: the last part of a read. */
  readonly likedSongs: boolean;
  /** ISO 8601 in UTC, set once the read is done or failed. */
  readonly finishedAt: string | null;
  /** Why it failed: `source_error`, `source_busy`, `stalled` or `login_required` (waitsForLogin); null unless failed. */
  readonly error: string | null;
  /** ISO 8601 in UTC: when a waiting read goes on (Spotify's Retry-After, or room in the reads' budget); null unless waiting. */
  readonly resumesAt: string | null;
  /**
   * Why a waiting read waits: Spotify asked Flowkey to wait (`source_busy`), or the reads used their share of the day's
   * calls to Spotify (`budget`), which keeps the rest free for the DJ's own actions; null unless waiting.
   */
  readonly waitReason: 'source_busy' | 'budget' | null;
}
