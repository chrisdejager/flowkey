# Program Design: UI refresh

## Files

**API**, all under `api/src/Library` unless named otherwise.

| File | New / changed | Why there |
| --- | --- | --- |
| `Domain/Playlist/PlaylistName.php`, `InvalidPlaylistName.php` | new | What a playlist the DJ makes may be called, as `LabelName` |
| `Domain/Playlist/Playlist.php` | changed | `createdEmpty`, `assertCanMove`, `moved`: the rules of a move beside those of insert and remove |
| `Application/Port/MusicSource.php`, `CreatedPlaylist.php` | changed, new | `create` and `move`; what the source answers after a create |
| `Application/Command/CreatePlaylist.php` + `Handler` | new | One use case, one command |
| `Application/Command/MoveTrack.php` + `Handler` | new | The same shape as `RemoveTrackHandler`: lock, check, source, index |
| `Application/Query/LibrarySearchQuery.php`, `FoundTracksView.php`, `FoundTrackView.php` | new | The search as a read model |
| `Infrastructure/Dbal/Query/DbalLibrarySearchQuery.php` | new | Plain SQL, reuses `PoolReferences`, `CorrectedBpm`, `RecordingLabels` |
| `Infrastructure/Fake/FakeMusicSource.php`, `FakePlaylist.php`, `FakeSourceState.php` | changed | The fake learns to create and move, with the same refusals |
| `UI/Http/CreatePlaylistController.php`, `MoveTrackController.php`, `LibraryTracksController.php` | new | One controller per endpoint |
| `UI/Http/LibraryErrorCodes.php` | changed | `InvalidPlaylistName` → 400 `invalid_playlist_name`, `PositionOutOfRange` → 400 `invalid_command` |
| `../Spotify/SpotifyMusicSource.php`, `SpotifyApi.php` | changed | The two Spotify calls; `PUT` with a JSON answer |
| `../Shared/Application/NotLogged.php`, `../Shared/Infrastructure/Messenger/CommandLoggingMiddleware.php` | new, changed | A command property marked `#[NotLogged]` is logged as `(not logged)`: the DJ's playlist's name |

**Web**, all under `web/src/app`.

| File | New / changed | Why there |
| --- | --- | --- |
| `../styles.css`, `../../public/fonts/` | changed, new | Dusk values for the tokens; Figtree served by Flowkey, with its licence |
| `key/key-colour.ts`, `key/key.component.ts` | new | A key and its colour, one way on every screen (as `bpm/`) |
| `app.ts` | changed | The shell: banner, sidebar, screen, player bar in one fixed-height grid |
| `sidebar/sidebar.component.ts` | new | The frame: collapse, slide in, its parts in order |
| `sidebar/playlist-nav.component.ts` | new | Search, recent, all, "More"; takes over from `playlists/playlist-picker.component.ts`, which goes |
| `sidebar/library-status.component.ts` | new | Key/BPM count, read progress, Refresh, errors; taken out of the header of `app.ts` |
| `sidebar/new-playlist.component.ts` | new | The dialog and its errors |
| `playlists/recent-playlists.ts` | new | The recently opened playlists as a signal, so the sidebar follows; takes over from the functions in `playlist-search.ts` |
| `home/home-page.component.ts` | new | `/`: goes on to the last opened playlist, else says what to do |
| `set/set-page.component.ts` | changed | Two columns that scroll, Playlist/Matches on a narrow screen, the third tab |
| `set/moving.ts` | new | Pure: a list and a position after a move |
| `set/set.store.ts` | changed | `previewMove`, `move`, `cancelMove`, `insertFirst`; mode `search` |
| `set/source-playlist.component.ts` | changed | Handles, dragging, the empty state |
| `set/library-search.store.ts`, `set/library-search.component.ts` | new | Searching the DJ's library: the tab, and "Pick a first track" |
| `set/suggestions.component.ts` | changed | Tabs, filters and the sort line as in the mockup |
| `api/flowkey-api.ts`, `api/types.ts` | changed | The three new calls |

```mermaid
flowchart TB
    App --> Sidebar[SidebarComponent]
    Sidebar --> Nav[PlaylistNavComponent]
    Sidebar --> Status[LibraryStatusComponent]
    Sidebar --> New[NewPlaylistComponent]
    Nav --> Pages[PlaylistPages, exists]
    Nav --> Recent[RecentPlaylists]
    App --> SetPage[SetPageComponent]
    SetPage --> Source[SourcePlaylistComponent]
    SetPage --> Suggestions[SuggestionsComponent]
    SetPage --> Playlists[PlaylistsModeComponent]
    SetPage --> Search[LibrarySearchComponent]
    Source --> Store[SetStore]
    Suggestions --> Store
    Playlists --> Store
    Search --> Store
    Search --> SearchStore[LibrarySearchStore]
    Store --> Recent
    Store --> Moving[moving.ts]
```

## Types & signatures

```php
// Domain
final readonly class PlaylistName { public string $value; /** trimmed, 1 to 100 characters @throws InvalidPlaylistName */ public function __construct(string $value); }

final class Playlist {
    public static function createdEmpty(PlaylistId $id, UserId $user, PlaylistReference $reference, PlaylistName $name, SnapshotId $snapshot): self;
    /** @throws PlaylistNotEditable|PlaylistHoldsOtherEntries|PlaylistChanged|NoItemAtPosition|ItemMismatch|PositionOutOfRange */
    public function assertCanMove(Position $from, Position $to, TrackReference $track, SnapshotId $expected): void;
    /** The item at $from is at $to now, those in between moved one place; it keeps its added at. */
    public function moved(Position $from, Position $to, SnapshotId $new): void;
}

// Application
interface MusicSource {
    /** Creates an empty playlist of the DJ's. @throws ChangeRefused */
    public function create(PlaylistName $name): CreatedPlaylist;
    /** Moves the one entry at $from so that it ends at $to. @throws ChangeRefused */
    public function move(PlaylistReference $playlist, Position $from, Position $to): SnapshotId;
}
final readonly class CreatedPlaylist { public function __construct(public PlaylistReference $reference, public SnapshotId $snapshot); }

final readonly class CreatePlaylist { public function __construct(public string $playlistId, #[NotLogged] public string $name); }
final readonly class MoveTrack { public function __construct(public string $playlistId, public string $snapshotId, public int $from, public int $to, public string $source, public string $reference); }

interface LibrarySearchQuery {
    public const int LIMIT = 50;
    /** @throws UnknownPlaylist */
    public function find(UserId $user, PlaylistId $for, string $search): FoundTracksView;
}
final readonly class FoundTracksView { /** @param list<FoundTrackView> $tracks */ public function __construct(public array $tracks, public int $total); }
/** As SuggestionView, but key and bpm are null when unknown, plus $inPlaylist. */
final readonly class FoundTrackView { /* … */ }
```

```ts
// key/key-colour.ts: null for a code that is no Camelot key
export function keyColour(code: string | null): string | null;

// set/moving.ts
export interface Move { readonly from: number; readonly to: number }
export function moved<T>(list: readonly T[], move: Move): readonly T[];
export function positionAfter(position: number, move: Move): number;

// set/set.store.ts
type Mode = 'suggestions' | 'playlists' | 'search';
readonly playlist: Signal<PlaylistDetail | null>;      // as today, with the move the DJ is making applied
readonly selected: Signal<number | null>;              // the same
previewMove(move: Move): void;                         // arrow keys: only on screen
cancelMove(): void;
move(move: Move): Promise<void>;                       // drop, or Enter after the arrow keys
insertFirst(track: Candidate): Promise<void>;          // into an empty playlist

// set/library-search.store.ts
readonly found: Signal<FoundTracks | null>;
search(playlistId: string, query: string): void;       // waits 200 ms after the DJ's last key; only the latest answer counts

// playlists/recent-playlists.ts
readonly ids: Signal<readonly string[]>;
readonly playlists: Signal<readonly PlaylistSummary[]>;
remember(id: string): void;                            // also reads them again, so the track counts are right
```

`Candidate` in `api/types.ts` allows a key and BPM of `null`, as a found track can lack them.

## Call stack

- **Move.** `SourcePlaylistComponent` (`cdkDropListDropped`, or Enter on the handle) → `SetStore.move` → `playlist()` shows
  the new order → `FlowkeyApi.moveTrack` → `MoveTrackController` → `MoveTrackHandler`: `PlaylistLock.holding` →
  `Playlist.assertCanMove` → `PlaylistIndexSync.ensureCurrent` → `MusicSource.move` → `Playlist.moved` →
  `PlaylistRepository.save`. The store then reads the playlist and keeps the selected track, the candidate and the list on
  the right; matches do not depend on a track's place. On a refusal the preview goes and the playlist is read again. The
  handler does nothing when `from` equals `to`.
- **Spotify's position.** `insert_before` is `to` when moving up and `to + 1` when moving down: Spotify counts before the
  track is taken out. Only the adapter knows this.
- **Create.** `NewPlaylistComponent` makes the id → `create-playlist` → `CreatePlaylistHandler`: lock on the id → there
  already: done → `MusicSource.create` → `Playlist.createdEmpty` → save. Then the router opens `/set/<id>`.
- **First track.** `SetPageComponent` sees a changeable playlist without tracks → `LibrarySearchComponent` with "Pick a first track" → a
  click → `SetStore.insertFirst` → `insert-track` at 0 → select 0.
- **Search tab.** The same component; a click → `SetStore.setCandidate`, then the insert slots as today.

## Test plan

| Test | Asserts |
| --- | --- |
| `Unit/…/PlaylistNameTest` | trims; refuses empty and 101 characters; takes 100 |
| `Unit/…/PlaylistTest` (more) | a move up, down, to the first and to the last place gives the right order without gaps; the moved item keeps its added at; each refusal, also another track at `from` |
| `Unit/…/FakeMusicSourceTest` (more) | create gives an empty playlist the DJ may change; move gives the same order as the domain; both refuse as asked |
| `Unit/Spotify/SpotifyMusicSourceTest` (more) | the **exact** body of a move up and a move down, without `uris`; create sends only the name; 400, 403 and 404 become `ChangeRefused` |
| `Unit/Shared/CommandLoggingMiddlewareTest` (more) | a `#[NotLogged]` property does not reach the log |
| `Api/Library/CreatePlaylistTest` | 204 and it is in the DJ's list; the same id again makes no second one in the source; bad name 400; refused 409 and nothing indexed |
| `Api/Library/MoveTrackTest` | 204, source and index in the same order; changed in the source: 409 and reloaded; read-only, other entries, `to` outside; found year unchanged |
| `Api/Library/LibraryTracksTest` | every word must occur, over title and artist, ignoring case; `%` and `_` are plain text; one row per recording; newest found first; `inPlaylist`; tracks without a key; `total` above 50; nothing of another user; bad `q` 400 |
| `features/new-playlist.feature`, `features/move.feature`, `features/search.feature` | the scenarios of US11–US13 in `docs/spec.md` |
| `key-colour.spec` | 24 different colours; neighbours are 30° apart, also 12 and 1; not a key: null |
| `moving.spec` | both functions against the same cases as the domain test |
| `set.store.move.spec` | the new order shows before the answer; selection and candidate stay; no reload of the matches; a refusal shows the source's order and the message; the arrow keys send one command at Enter, none at Escape; a second move waits |
| `library-search.store.spec` | waits for the DJ's last key; an old answer never replaces a newer one; a failure keeps the request id |
| `recent-playlists.spec` | remembers ten, most recent first; works without storage |
| component specs | sidebar: search, open, "More", collapse, progress and errors (the picker's and header's tests move along); dialog: says that the playlist is public; a refused name, a double click; home: goes on or explains; source playlist: no handles when read-only; narrow screen: Playlist/Matches |
| `e2e/set.spec.ts` (changed) + `e2e/new-playlist.spec.ts` | in a real browser: from track 40 of a 60-track playlist, one click opens a recent playlist and the page has not scrolled (the success metric); create, pick a first track, insert a match, drag it to the top |

## Least confident decisions

1. **Arrow keys preview, Enter moves, Escape cancels.** In the mockup every key press moves at once. For real, each press
   would be a change in Spotify of about a second, so ten places would take ten seconds.
2. **The page after login is the DJ's last playlist**, not a list of playlists. Quicker for one set over several days;
   on a shared computer it is less neutral.
3. **`SetStore` grows** (558 lines today). Searching gets its own store; moving stays in, because it shares the lock, the
   refusal and the reload with insert and remove.
4. **`playlist()` with the preview applied**, instead of a second signal. Every list then follows by itself, but the store
   itself must read the untouched one.
5. **"All playlists" can show an old track count** until it loads again; the open playlist is under "Recent", where the count
   is right.
6. **Suggestions as rows, not a table.** The mockup drops the columns "Released" and the key and BPM difference (`+1`, `+5`).
   The plan keeps both as small text in the row, as the DJ uses them to choose.
