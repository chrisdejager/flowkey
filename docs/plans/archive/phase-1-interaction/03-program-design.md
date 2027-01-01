# Program Design: phase 1 — interaction (offline)

Built on Gate 2 (`02-architecture.md`). Positions are 0-based in code and in the API, like Spotify's; the UI shows
them 1-based. "Insert above the item at `p`" is an insert at `p`, "below" an insert at `p + 1`.

## Files

Repo root: the stack and its interface.

| File | Why there |
| --- | --- |
| `compose.yaml` | `php` (FPM), `nginx`, `db`, `web` (Angular dev server); dev defaults |
| `compose.preview.yml` | The preview build (branch-previews): nginx with the built web app, php (prod), db, named volumes for the database and the fake source; images by commit |
| `compose.e2e.yml` | Playwright, added to the preview build locally and in CI (`make e2e`), never sent to the server |
| `Makefile` | The only interface: `up`, `down`, `setup`, `test`, `quality`, `fe-quality`, `docs-check`, `fixtures`, `php-image`, `audit`, `preview`, `e2e` |
| `docker/php/Dockerfile`, `docker/nginx/default.conf` | Dev image (built in CI, GHCR) and the local stack's nginx |
| `docker/nginx/request-id.conf` | The request id map and log format, shared by `default.conf` and `prod.conf` (`00-request-id.conf` in `conf.d`) |
| `docker/php/Dockerfile` target `prod`, `docker/php/prod-entrypoint.sh`, `docker/nginx/Dockerfile`, `docker/nginx/prod.conf`, `.dockerignore` | The preview images and the php start (migrate, seed once, sync); `.dockerignore` keeps `vendor/`, `node_modules/` and the like out of the `app` build context |
| `.github/workflows/prod-images.yml` | Builds the preview images per commit and calls branch-previews' deploy workflow; `docs/deploy.md` |
| `web/e2e/`, `web/playwright.config.ts` | The two Playwright flows (`make e2e`), against the preview build |
| `docs/deploy.md` | The preview deploy: what runs, server and repository setup, commands on the server |
| `fixtures/exportify-sample/` | Fictional Exportify export in the real format; replaced by a subset of the DJ's later |
| `tools/docs-check/` | Node script: parses every Mermaid block in `docs/` with Mermaid itself (mermaid + jsdom) |
| `spike/` | Throwaway scripts against the real Spotify API, outside `make quality`; removed at the end of the phase |
| `docs/debugging.md` | Request ids, logs, Xdebug, reproducing with fixtures |

`api/src/` — one folder per context, layers inside (`php-ddd-stack`).

```text
Shared/                          technical only
  Application/CommandBus.php                 interface
  Infrastructure/MessengerCommandBus.php     Messenger sync transport behind it
  Infrastructure/Messenger/CommandLoggingMiddleware.php
  Infrastructure/RequestId/RequestIdSubscriber.php, RequestIdProcessor.php
  UI/ErrorCodeMap.php, UI/ApiExceptionSubscriber.php   exception → status + code, tagged per context
  UI/CommandBody.php, UI/InvalidCommand.php, UI/SharedErrorCodes.php   a command's JSON body, read at the boundary (400 invalid_command)
Library/
  Domain/
    UserId.php, RecordingId.php, PlaylistId.php, LabelId.php
    Source.php (enum), TrackReference.php, PlaylistReference.php, SnapshotId.php, Position.php
    CamelotKey.php, Bpm.php, BpmWindow.php, ReleaseDate.php, ReleasePrecision.php (enum)
    Playlist/Playlist.php, PlaylistItem.php, PlaylistRepository.php, exceptions (UnknownPlaylist, NoItemAtPosition, …)
    Label/Label.php, LabelLink.php, LabelName.php, LabelTag.php, LabelRepository.php, exceptions (UnknownLabel, LabelNameTaken, InvalidLabelName)
    Matching/Candidate.php, LabelFilter.php, SuggestionSort.php (enum), Matcher.php
  Application/
    Port/MusicSource.php, AudioFeatureProvider.php, CurrentUser.php, SourceTrack.php, SourcePlaylist.php, ChangeRefused.php
    Command/  InsertTrack(+Handler), RemoveTrack, RefreshSourcePlaylist, RefreshIndex, CreateLabel, LinkLabelPlaylist, UnlinkLabelPlaylist
    Sync/PlaylistIndexSync.php, RecordingResolver.php, AudioFeatureFill.php, EarliestAddedAt.php, SyncReport.php, Transaction.php, UnitOfWork.php,
         the stores it writes through: RecordingStore, LikedSongStore, FoundOnStore, AudioFeatureStore (interfaces)
    Query/ GetSuggestions.php (handler) + read-side interfaces: SuggestionCandidates, PlaylistsQuery, PlaylistDetailQuery,
           PlaylistsOfTrackQuery, LabelsQuery, IndexStatusQuery, and their view classes
  Infrastructure/
    Doctrine/ DoctrinePlaylistRepository, DoctrineLabelRepository, Mapping/*.orm.xml (XML, outside the domain), Types/ for the value objects
    Dbal/ DbalRecordingStore, DbalLikedSongStore, DbalFoundOnStore, DbalAudioFeatureStore, DbalTransaction (multi-row upserts of the sync, one transaction per playlist)
    Dbal/Query/ one class per query interface (plain SQL)
    Fake/ FakeMusicSource, FakeAudioFeatureProvider, FakeSourceState (FakePlaylist, FakeItem, FakeTrack), FakeSourceStore (interface),
          JsonFileFakeSourceStore, InMemoryFakeSourceStore, ExportifyImporter
    SeededCurrentUser.php
    Console/ SeedFakeSourceCommand (flowkey:fake-source:seed), RefreshIndexCommand (flowkey:index:refresh),
             RemoveFakeSourceItemCommand (flowkey:fake-source:remove-item, a change "in Spotify" behind the app's back, for the click-through)
  UI/Http/ one invokable controller per endpoint (RefreshSourcePlaylistController, RefreshIndexController, IndexStatusController, …), LibraryErrorCodes.php
Playback/
  Domain/TrackReference.php (source name + id, its own: Playback does not know Library), PositionMs.php, InvalidValue.php
  Application/Port/Player.php, NoActiveDevice.php; Command/ Play, Pause, Seek (+Handlers)
  Infrastructure/Fake/FakePlayer.php
  UI/Http/ PlayController, PauseController, SeekController, PlaybackErrorCodes.php
```

`api/migrations/` holds one migration per slice that changes tables. `api/tests/` mirrors `src/` (`Unit`,
`Integration` for Doctrine and DBAL against the real database, `Api` through the container) plus `api/features/` for Behat.

`web/src/app/`:

```text
api/flowkey-api.ts, api/types.ts        HttpClient wrapper and the response/command types
playlists/playlist-picker.component.ts  open a source playlist (route /): search, else the recent ones
playlists/playlist-search.ts, playlist-search.component.ts  the shared name search (substring, Enter, Escape), the recent ids in localStorage
labels/link-playlists.component.ts      search, checkbox per hit, select all, "Link N playlists" (LabelsStore.linkMany)
set/set-page.component.ts               the two columns (route /set/:playlistId)
set/set.store.ts                        signals: playlist, selected position, mode, candidate, label filter, sort, playlists of the track, opened playlist
set/source-playlist.component.ts (with the insert slots), selected-track.component.ts
set/suggestions.component.ts, playlists-mode.component.ts (the list, the opened window, "Show all", markers)
set/matching.ts                         pure: key relation (=, +1, −1, A↔B) and BPM difference shown per suggestion
set/playlist-window.ts                  pure: the 2-before/2-after window of an opened playlist
player/player-bar.component.ts, play-button.component.ts, player.store.ts
player/player-clock.ts                  pure: elapsed time from start instant, offset and now
player/focus.service.ts                 window blur / focus / visibilitychange as a signal
index/index.store.ts                    the header's index status and Refresh (refresh-index)
labels/labels-page.component.ts, labels.store.ts   (route /labels)
```

```mermaid
flowchart LR
    subgraph web[web]
        pages[pages and components] --> stores[stores]
        stores --> client[flowkey-api]
    end
    client -- HTTP --> ui
    subgraph api[api]
        ui[Library UI / Playback UI] --> bus[CommandBus]
        ui --> queries[query handlers]
        bus --> handlers[command handlers]
        handlers --> domain[Library Domain]
        handlers --> ports[ports: MusicSource, AudioFeatureProvider, Player]
        handlers --> repos[DBAL repositories]
        queries --> domain
        queries --> sql[DBAL queries]
        fakes[Fake adapters] -. implement .-> ports
        repos --> db[(PostgreSQL)]
        sql --> db
    end
```

## Types & signatures

Library domain — value objects reject illegal values in their constructor or named constructor.

```php
final readonly class CamelotKey {
    public static function fromString(string $code): self;           // "8A"; throws InvalidCamelotKey
    public function number(): int;                                    // 1..12
    public function isMinor(): bool;                                  // A
    /** @return list<CamelotKey> same, ±1 (12 borders 1), other letter */
    public function neighbours(): array;
    public function toString(): string;
}
final readonly class Bpm {
    public function __construct(float $value);                        // > 0, else InvalidBpm
    public function window(): BpmWindow;                              // value −10 … +10, inclusive
    public function distanceTo(Bpm $other): float;
}
final readonly class BpmWindow { public function __construct(float $low, float $high); }
enum ReleasePrecision: string { case Year = 'year'; case Month = 'month'; case Day = 'day'; }
final readonly class ReleaseDate {
    public static function fromSourceString(string $raw): self;      // "2019", "2019-03", "2019-03-15"
    public function compareTo(ReleaseDate $other): int;              // a year sorts as its first day
}
enum Source: string { case Fake = 'fake'; case Spotify = 'spotify'; }
final readonly class TrackReference { public function __construct(Source $source, string $externalId); }
final readonly class PlaylistReference { public function __construct(Source $source, string $externalId); }
final readonly class Position { public function __construct(int $value); }   // >= 0
final readonly class SnapshotId { public function __construct(string $value); }

final class PlaylistItem {           // entity with its own id (an identity column); position shifts on insert and remove
    public function __construct(Position $position, TrackReference $track, ?DateTimeImmutable $addedAt);
}
final class Playlist {
    /** @param list<PlaylistItem> $items; $trackCount from the source, also when the items are not known */
    public static function fromSource(PlaylistId $id, UserId $user, PlaylistReference $ref, string $name,
        SnapshotId $snapshot, bool $editable, bool $itemsKnown, int $trackCount, array $items): self;
    /** Guards only; the source applies the change. Throws PlaylistChanged, PlaylistNotEditable (also when the items are
     *  not known), ForeignTrack, PositionOutOfRange (0 … item count is allowed) */
    public function assertCanInsert(Position $at, TrackReference $track, SnapshotId $expected): void;
    /** Throws as above, plus ItemMismatch when the item at $at is not $track */
    public function assertCanRemove(Position $at, TrackReference $track, SnapshotId $expected): void;
    public function inserted(Position $at, TrackReference $track, DateTimeImmutable $addedAt, SnapshotId $new): void;
    // shifts the items from $at one down in the collection Doctrine loaded (appends, never replaces it: a replaced
    // collection is deleted whole); items() sorts by position
    public function removed(Position $at, SnapshotId $new): void;
    /** @param list<PlaylistItem> $items */
    public function replacedBySource(string $name, SnapshotId $snapshot, bool $editable, bool $itemsKnown, int $trackCount,
        array $items): void;
}
interface PlaylistRepository {
    public function nextId(): PlaylistId;                                              // UUIDv7, for a newly indexed playlist
    public function get(UserId $user, PlaylistId $id): Playlist;                       // throws UnknownPlaylist (also someone else's)
    public function byReference(UserId $user, PlaylistReference $ref): ?Playlist;
    public function save(Playlist $playlist): void;    // ORM flush; optimistic lock on version
}

final readonly class LabelName { public function __construct(string $value); }    // trimmed, 1..40 chars, else InvalidLabelName
final class Label {          // aggregate; its links are LabelLink entities with their own id, like a playlist's items
    public static function create(LabelId $id, UserId $user, LabelName $name, int $sortOrder): self;
    public function link(PlaylistId $playlist): void;      // idempotent
    public function unlink(PlaylistId $playlist): void;    // idempotent
    /** @return list<PlaylistId> */ public function playlists(): array;
}
final readonly class LabelTag { public function __construct(LabelId $id, string $name); }   // a label a recording has
interface LabelRepository {
    public function find(UserId $user, LabelId $id): ?Label;
    public function nameTaken(UserId $user, LabelName $name, LabelId $except): bool;   // regardless of case
    public function nextSortOrder(UserId $user): int;
    public function save(Label $label): void;
}

final readonly class Candidate {     // the reference is the one picked from the pool (liked last, else added last); labels: list<LabelTag>, none by default
    /** @param list<string> $artists */
    public function __construct(RecordingId $recording, TrackReference $reference, string $title, array $artists, CamelotKey $key,
        Bpm $bpm, ?DateTimeImmutable $foundOn, ?ReleaseDate $released, int $durationMs, array $labels = []);   // durationMs: slice 8, the player bar's end of track
}
final readonly class LabelFilter { private function __construct(array $labels); public static function none(): self; public static function of(LabelId ...$labels): self; }  // none: no filter
enum SuggestionSort: string { case NewestFound = 'found'; case NewestRelease = 'release'; case ClosestBpm = 'bpm'; }
final class Matcher {
    /** Key and BPM are already applied by the SQL pre-filter, from CamelotKey::neighbours() and Bpm::window().
     *  @param list<Candidate> $candidates @return list<Candidate> filtered by label, sorted with the tie-breaks */
    public function rank(Bpm $selected, array $candidates, LabelFilter $filter, SuggestionSort $sort): array;
    // slice 6: LabelFilter::of(...) keeps a candidate with any chosen label; SuggestionSort tryFrom('found'|'release'|'bpm')
    // closest BPM breaks ties on newest found, then artist, then title; the other two on BPM distance, artist, title
}
```

Library application — ports and the sync.

```php
interface MusicSource {
    /** @return list<SourcePlaylist> name, reference, snapshot, editable, itemsKnown, trackCount */
    public function playlists(): array;
    /** @return list<SourceTrack> in order, with addedAt; empty when items are not known */
    public function items(PlaylistReference $playlist): array;
    /** @return list<SourceTrack> */
    public function likedSongs(): array;
    public function snapshotOf(PlaylistReference $playlist): SnapshotId;
    public function insert(PlaylistReference $playlist, Position $at, TrackReference $track): SnapshotId;          // throws ChangeRefused (Application/Port)
    public function remove(PlaylistReference $playlist, Position $at, TrackReference $track, SnapshotId $expected): SnapshotId; // throws ChangeRefused
}
final readonly class SourceTrack {
    /** @param list<string> $artists */
    public function __construct(TrackReference $ref, string $title, array $artists, int $durationMs, ?string $isrc,
        ?ReleaseDate $released, ?DateTimeImmutable $addedAt);
}
interface AudioFeatureProvider {
    public function name(): string;                                          // stored as origin
    /** @param list<RecordingLookup> $recordings @return array<string, AudioFeatures> by recording id; missing = not found */
    public function lookup(array $recordings): array;
}
interface CurrentUser { public function id(): UserId; }

final class RecordingResolver {      // one-way door 1: by source reference, else by ISRC, else new; a whole playlist at once
    /** @param list<SourceTrack> $tracks @return list<RecordingId> same order */
    public function resolveAll(array $tracks): array;
}
interface Transaction { public function run(\Closure $work): mixed; }   // DbalTransaction; nested use joins the outer one
interface UnitOfWork { public function clear(): void; }                  // DoctrineUnitOfWork: forgets every loaded entity, labels too
final class PlaylistIndexSync {
    public function syncAll(UserId $user): SyncReport;                       // per playlist one transaction (recordings, items, found on), Liked songs, then AudioFeatureFill;
                                                                             // logs index.playlist_synced per playlist
    public function syncOne(UserId $user, PlaylistReference $ref): void;     // sync 2 and the reload after a refused change:
                                                                             // snapshotOf first, the rest only when it changed; no Liked songs
}
final readonly class RecordingLookup { /* RecordingId, one TrackReference, ?isrc, title, artists */ }
final readonly class AudioFeatures { public function __construct(?CamelotKey $key, ?Bpm $bpm); }   // one may be unknown
final class AudioFeatureFill {                                  // Liked songs first; stores not-found too
    public function __construct(AudioFeatureProvider $provider, AudioFeatureStore $store, int $batchSize);   // 50, services.yaml
    public function fillMissing(UserId $user): int;
}
// The sync's stores (Application/Sync, DBAL in Infrastructure/Dbal):
interface RecordingStore { nextId(); byReference(TrackReference); byReferences(list<TrackReference>); byIsrcs(list<string>); addAll(array $tracks); addReferences(list<pair>); }   // batch: a few statements per playlist
interface LikedSongStore { public function replace(UserId $user, array $likedSongs): void; }       // v1: one source, so all of the DJ's
interface FoundOnStore { public function recordEarliest(UserId $user, array $earliest): void; }    // least(): only moves earlier
interface AudioFeatureStore { missing(UserId, int $limit): list<RecordingLookup>; save(string $origin, array $lookedUp, array $found); }

final readonly class InsertTrack { public function __construct(string $playlistId, string $snapshotId, int $position, string $source, string $reference); }
final readonly class RemoveTrack { public function __construct(string $playlistId, string $snapshotId, int $position, string $source, string $reference); }
final readonly class RefreshSourcePlaylist { public function __construct(string $playlistId); }   // handler: syncOne(user, playlist->reference()); 404 unknown_playlist
final readonly class RefreshIndex {}
final readonly class CreateLabel { public function __construct(string $labelId, string $name); }   // client id: a retry is a no-op
final readonly class LinkLabelPlaylist { public function __construct(string $labelId, string $playlistId); }
final readonly class UnlinkLabelPlaylist { public function __construct(string $labelId, string $playlistId); }

final class GetSuggestions {
    public function __invoke(UserId $user, PlaylistId $source, Position $selected, LabelFilter $filter, SuggestionSort $sort): SuggestionsView;
    // slice 2: __invoke(UserId, PlaylistId, Position); SuggestionsView {reason, keys, bpm {low, high}, suggestions}
}
interface SuggestionCandidates {
    /** The pool (Liked songs and all the DJ's playlists' items) in the source playlist's source, key in $keys, BPM in $window, not in $source, with labels and found on */
    public function find(UserId $user, PlaylistId $source, array $keys, BpmWindow $window): array;
}
interface PlaylistsQuery { public function forUser(UserId $user): array; }
interface PlaylistDetailQuery { public function get(UserId $user, PlaylistId $id): PlaylistDetailView; }
interface PlaylistsOfTrackQuery {
    /** @return list<PlaylistOfTrackView {id, name, position (first, 0-based), trackCount}> the user's other playlists with the recording of that item, by name; @throws UnknownPlaylist|NoItemAtPosition */
    public function at(UserId $user, PlaylistId $playlist, Position $position): array;
}
interface LabelsQuery { public function forUser(UserId $user): array; }
interface IndexStatusQuery { public function forUser(UserId $user): IndexStatusView; }   // IndexStatusView {tracks, withKeyAndBpm}: recordings in the DJ's playlists and Liked songs, each once
```

Fakes and fixtures.

```php
final class ExportifyImporter {
    /** Reads playlists.csv + one CSV per playlist (liked_songs.csv = Liked songs); Key/Mode/Tempo become fake key/BPM */
    public function import(string $directory): FakeSourceState;
}
interface FakeSourceStore {
    public function load(): FakeSourceState;
    public function save(FakeSourceState $state): void;   // JsonFileFakeSourceStore: one file, atomic rename
    /** @param Closure(FakeSourceState): FakeSourceState $change  load, change, save under an exclusive flock on <file>.lock */
    public function change(Closure $change): FakeSourceState;
}
final class FakeMusicSource implements MusicSource {
    public function __construct(FakeSourceStore $store, LoggerInterface $logger);
    public function refuseNextChange(): void;              // tests and the "refused change" scenario
    // insert also refuses what Spotify would: a playlist the DJ cannot edit, a position past the end, an unknown track;
    // the new snapshot follows the import's rule (FakePlaylist::snapshotOf: a hash of the track ids)
}
final class FakeAudioFeatureProvider implements AudioFeatureProvider { public function __construct(FakeSourceStore $store); }
```

Playback.

```php
interface Player {
    public function play(TrackReference $track, PositionMs $at): void;    // throws NoActiveDevice
    public function pause(): void;
    public function seek(PositionMs $to): void;
}
final readonly class Play { public function __construct(string $source, string $reference, int $positionMs); }
final readonly class Seek { public function __construct(int $positionMs); }
final readonly class Pause {}
final class FakePlayer implements Player { public function __construct(LoggerInterface $logger, bool $activeDevice); } // FAKE_PLAYER_ACTIVE_DEVICE
```

Web — the pure parts and the stores.

```ts
export function playlistWindow<T extends { position: number }>(items: readonly T[], selected: number, radius = 2, all = false): readonly T[];
export function elapsedMs(offsetMs: number, startedAt: number, now: number, durationMs: number): number;
export function clampMs(positionMs: number, durationMs: number): number;   // 0 … durationMs, for seeks
export function formatTime(ms: number): string;                              // m:ss

export class SetStore {
  readonly playlist: Signal<PlaylistDetail | null>;
  readonly selected: Signal<number | null>;           // position
  readonly mode: Signal<'suggestions' | 'playlists'>;
  readonly candidate: Signal<Candidate | null>;       // {title, source, reference}: a suggestion or an item of an opened playlist
  readonly labelFilter: Signal<readonly string[]>;
  readonly sort: Signal<'found' | 'release' | 'bpm'>;
  readonly playlistsOfTrack: Signal<readonly PlaylistOfTrack[] | null>;   // mode Playlists: the alphabetical list, null while loading
  readonly openedId: Signal<string | null>;             // the opened playlist; `opened` holds its items, `showAll` the "Show all" state
  readonly openedPosition: Signal<number | null>;       // where the selected track is in it, from the list above
  open(playlistId: string): Promise<void>;
  select(position: number, keepOpened = false): Promise<void>; // clears the candidate and closes the opened playlist; loads the
                                                        // active mode's results, dropping an answer for an earlier selection
  setMode(mode): Promise<void>;                         // clears the candidate; loads that mode's results when they are not there
  togglePlaylist(id: string): Promise<void>;            // opens (loads GET /api/playlists/{id}) or closes; showAllTracks() widens the window
  setCandidate(track: Candidate): void;
  insert(where: 'above' | 'below'): Promise<void>;      // selects the inserted track, keeps the opened playlist (select(…, true)):
                                                        // it stays open when its playlists include it, else it closes
  remove(position: number): Promise<void>;              // selects the track before when the selected one goes
  readonly refreshing: Signal<boolean>; readonly refreshError: Signal<Failure | null>;
  refresh(): Promise<void>;                             // refresh-source-playlist, then read the playlist; nothing on screen changes when its
                                                        // snapshot id is the one shown. Runs on the way back to focus (effect on
                                                        // FocusService.focused, not at the start) and on the list's button. A changed playlist keeps the
                                                        // selected track selected at its nearest new position (suggestions loaded again, candidate
                                                        // dropped), or clears the selection when the track is gone. Another effect reads the playlist
                                                        // again (force, same snapshot too: labels) and the opened playlist after IndexStore.refreshes() counts up.
}
export class IndexStore {                               // providedIn root, used by App's header
  readonly status: Signal<IndexStatus | null>;          // GET /api/index: "Index: 7,412 of 10,083 tracks with key/BPM"; null until loaded or when it failed
  readonly refreshing: Signal<boolean>; readonly error: Signal<{ requestId: string | null } | null>;
  readonly refreshes: Signal<number>;                   // finished refreshes, which SetStore reads
  load(): Promise<void>;
  refresh(): Promise<void>;                             // POST refresh-index (synchronous), then load(); one at a time
}
export class PlayerStore {                              // providedIn root: the bar lives in App, under every page
  readonly state: Signal<'stopped' | 'playing' | 'paused' | 'frozen'>;
  readonly track: Signal<PlayTrack | null>;             // PlayTrack: title, artists, key, bpm, durationMs, source, reference
  readonly positionMs: Signal<number>;                  // counted here from startedAt + offset, ticked every 250 ms
  readonly busy: Signal<boolean>;                       // a command is on its way: one at a time
  readonly error: Signal<{ code, requestId, track } | null>;   // no_active_device → message + link to the track
  play(track: PlayTrack, atMs?: number): Promise<void>;
  pause(): Promise<void>;
  seek(toMs: number): Promise<void>;                    // kept inside the track; playing or paused only
  skip(deltaMs: number): Promise<void>;                 // −10 / +10 s: a seek relative to the position
  toggle(): Promise<void>;                              // pause what plays; play from the position when paused or stopped
  freeze(): void;                                       // on blur: playing or paused → frozen at the position
  reset(): void;                                        // on focus: stopped at 0:00, error gone, no request
}
```

## Call stack

**Open the set and get suggestions** (the selected track has key and BPM):

```mermaid
sequenceDiagram
    autonumber
    participant Store as SetStore
    participant C as SuggestionsController
    participant H as GetSuggestions
    participant D as PlaylistDetailQuery
    participant Q as SuggestionCandidates (DBAL)
    participant M as Matcher

    Store->>C: GET /api/playlists/{id}/items/{position}/suggestions?labels=&sort=found
    C->>H: (user, playlist, position, LabelFilter, SuggestionSort)
    H->>D: get(user, playlist)
    D-->>H: item at position with CamelotKey and Bpm
    alt no key or no BPM
        H-->>C: SuggestionsView(reason: no_key_or_bpm, [])
    else both known
        H->>Q: find(user, playlist, key.neighbours(), bpm.window())
        Q-->>H: list of Candidate
        H->>M: rank(bpm, candidates, filter, sort)
        M-->>H: filtered and sorted
        H-->>C: SuggestionsView
    end
    C-->>Store: 200 JSON
```

Slice 6 adds `labels` (comma-separated label ids, none: no filter) and `sort` (default `found`); anything else answers
`400 invalid_query`. The filter and sort run in the Matcher, so choosing them never changes the SQL pre-filter. An unknown
playlist answers `404 unknown_playlist`, a position past the end `404 no_item_at_position`.

**Insert**: as in Gate 2, *Flow*: `InsertTrackController` → `CommandBus` → `InsertTrackHandler` →
`PlaylistRepository::get` → `Playlist::assertCanInsert` → `MusicSource::insert` → `Playlist::inserted` →
`PlaylistRepository::save` + `FoundOnStore::recordEarliest`. On `ChangeRefused`: `PlaylistIndexSync::syncOne`, then
rethrow `ChangeRefused` → `409 change_refused` (slice 3: no second exception class). The handler looks up the track's
recording before the source sees the change: a track outside the index is a client bug (500), refused before Spotify.
`InsertTrackController` reads the body with `Shared\UI\CommandBody` (`400 invalid_command`). Remove is the same with
`assertCanRemove` / `removed`.

**Refresh index** (header button and `make fixtures`):

```mermaid
sequenceDiagram
    autonumber
    participant H as RefreshIndexHandler
    participant S as PlaylistIndexSync
    participant Src as MusicSource
    participant R as RecordingResolver
    participant P as PlaylistRepository
    participant F as FoundOnStore
    participant U as UnitOfWork
    participant A as AudioFeatureFill

    H->>S: syncAll(user)
    S->>Src: playlists()
    loop each playlist
        opt snapshot changed or new (one transaction)
            S->>Src: items(ref)
            S->>R: resolveAll(tracks of the playlist)
            S->>F: recordEarliest(user, earliest added at per recording)
            S->>P: save(playlist replaced by source)
        end
        S->>U: clear() (every loaded entity, so the flush stays small)
        S->>S: log index.playlist_synced (n, total, ms)
    end
    S->>Src: likedSongs()
    S->>R: resolveAll(Liked songs)
    S->>S: LikedSongStore.replace(user, Liked songs), recordEarliest (one transaction)
    S->>A: fillMissing(user)
    A->>A: missing() per page of 20 batches, lookup per batch, store found and not found
    S-->>H: SyncReport
```

Every step is idempotent: an unchanged snapshot is skipped, found on only moves earlier, and a recording with a key/BPM
status is not looked up again. A playlist's new recordings, its items and its found on commit together, so a run that
stops halfway leaves whole playlists, and the next run skips them (their snapshot matches) and continues. Measured on
the full library (1,451 playlists, 35.8k items, 14.9k recordings): about 75 s from empty, linear in the items.

**Player bar** (web only, no API calls except the commands): `PlayerBarComponent` → `PlayerStore.play` →
`POST play` → state `playing`, `startedAt` = the moment the request was sent; a 250 ms timer reads `elapsedMs(...)`; at
the duration the state becomes `stopped` (Spotify stops by itself, no request). `FocusService.focused` (a signal) →
`PlayerStore` effect: blur → `freeze()`; focus → `reset()`, no request. `SetStore` reads the same signal and sends
`refresh-source-playlist` on the way back:

```mermaid
sequenceDiagram
    autonumber
    participant DJ
    participant F as FocusService
    participant S as SetStore
    participant Api as API
    participant Sync as PlaylistIndexSync
    participant Src as MusicSource

    DJ->>F: window focus
    F-->>S: focused false to true (effect)
    DJ->>S: the list's Refresh button (refresh())
    S->>Api: POST /api/commands/refresh-source-playlist {playlistId}
    Api->>Sync: syncOne(user, reference)
    Sync->>Src: snapshotOf(reference)
    alt snapshot id equals the indexed one
        Sync-->>Api: nothing else (no items, no write)
    else changed
        Sync->>Src: playlists() and items(reference)
        Sync->>Sync: save(playlist replaced by source), found on, key/BPM fill
    end
    Api-->>S: 204
    S->>Api: GET /api/playlists/{id}
    Api-->>S: playlist
    alt snapshot id equals the one shown
        S->>S: nothing changes on screen
    else changed
        S->>S: show it, keep the selected track selected (or clear), reload its results
    end
```

The header's Refresh is `IndexStore.refresh()`: `POST /api/commands/refresh-index` (the flow above), then `GET /api/index`.

## Test plan

PHPUnit unless marked. Names are the test methods; each line says what it asserts.

`tests/Unit/Library/Domain/CamelotKeyTest`
- `neighbours_of_8A_are_8A_7A_9A_8B` — exact set
- `twelve_borders_one` — 12A gives 11A and 1A; 1B gives 12B and 2B
- `rejects_codes_outside_1_to_12_or_A_B` — "0A", "13B", "8C", "" throw

`tests/Unit/Library/Domain/BpmTest`
- `window_is_ten_below_and_above_inclusive` — 110 gives 100..120, both limits contained
- `rejects_zero_and_negative`

`tests/Unit/Library/Domain/ReleaseDateTest`
- `parses_year_month_and_day_with_precision`, `year_sorts_before_a_later_day_of_that_year`, `rejects_other_formats`

`tests/Unit/Library/Domain/Playlist/PlaylistTest`
- `insert_allowed_at_any_position_from_0_to_count`
- `insert_refused_when_snapshot_differs` — PlaylistChanged
- `insert_refused_when_not_editable`, `insert_refused_for_a_track_from_another_source`
- `inserted_shifts_later_items_down` — positions renumbered, new snapshot
- `remove_refused_when_the_item_at_position_is_another_track` — ItemMismatch
- `removed_shifts_later_items_up`
- `duplicate_track_keeps_both_positions`

`tests/Unit/Library/Domain/Label/LabelTest`
- `link_twice_links_once`, `unlink_of_unlinked_playlist_is_a_no_op`, `name_is_trimmed_and_limited_to_40`

`tests/Unit/Library/Domain/Matching/MatcherTest`
- `newest_found_first_by_default`
- `unknown_found_on_goes_last`
- `newest_release_compares_by_precision`
- `closest_bpm_then_newest_found`
- `ties_break_on_bpm_distance_then_artist_then_title`
- `label_filter_keeps_tracks_with_any_chosen_label_and_drops_unlabelled`
- `no_filter_keeps_unlabelled_tracks`

`tests/Unit/Library/Infrastructure/Fake/ExportifyImporterTest` (on `fixtures/exportify-sample`)
- `reads_every_playlist_from_the_manifest_in_row_order`
- `liked_songs_file_becomes_liked_songs`
- `splits_artists_on_comma_but_not_on_escaped_comma`
- `maps_spotify_key_and_mode_to_camelot` — key 2, mode 0 → 7A
- `empty_tempo_or_key_means_unknown`
- `release_date_keeps_its_precision`

`tests/Unit/Library/Infrastructure/Fake/FakeMusicSourceTest`
- `insert_changes_the_snapshot_and_the_order`, `refused_change_leaves_state_untouched`,
  `remove_takes_only_the_item_at_position`

`tests/Integration/Library/Sync/PlaylistIndexSyncTest` (real PostgreSQL, fake source in memory)
- `first_sync_indexes_playlists_items_and_liked_songs`
- `unchanged_snapshot_is_not_fetched_again` — counts `items()` calls
- `same_isrc_under_two_ids_is_one_recording`
- `found_on_is_the_earliest_added_at_and_never_moves_later` — remove the early item, sync, year stays
- `audio_features_are_looked_up_once_and_not_found_is_stored`, `the_key_and_bpm_of_many_recordings_are_looked_up_in_pages`
- `each_playlist_logs_its_progress`, `a_run_that_fails_halfway_keeps_the_finished_playlists_and_the_next_run_completes_it`,
  `the_sync_does_not_keep_the_playlists_it_loaded`, `a_track_twice_or_two_ids_with_one_isrc_in_one_playlist_are_one_recording`,
  `more_liked_songs_than_one_statement_holds_are_all_stored`; `DbalFoundOnStoreTest` (more rows than one statement, only earlier)
- `second_sync_changes_nothing` — row counts and found on equal
- also: `a_new_snapshot_replaces_the_items`, `liked_songs_are_looked_up_first_in_batches`,
  `an_artist_name_with_a_comma_or_quote_stays_one_artist` (slice 2)

`tests/Integration/Library/Dbal/SuggestionCandidatesTest`
- `only_the_pool_in_the_key_set_and_bpm_window`
- `a_track_in_none_of_the_djs_playlists_nor_liked_is_not_in_the_pool_but_one_in_any_playlist_is`
- `a_recording_in_the_pool_under_several_references_comes_once_liked_first_then_the_latest_added`
- `excludes_recordings_already_in_the_source_playlist_also_under_another_id`
- `excludes_recordings_without_key_or_bpm`
- `collects_labels_over_all_linked_playlists`

`tests/Integration/Library/Doctrine/DoctrinePlaylistRepositoryTest`
- `insert_in_the_middle_shifts_later_positions_in_one_flush` — the deferred unique constraint holds
- `replaced_by_source_removes_items_that_are_gone`
- `concurrent_save_with_an_old_version_fails`

`tests/Integration/Library/Dbal/DbalPlaylistsOfTrackQueryTest`
- `alphabetical_with_first_position_and_track_count` (also: source left out, first of two positions), `the_same_recording_under_another_id_counts`, `empty_when_only_in_source`, `not_the_playlists_of_someone_else`, `an_unknown_playlist_or_position_is_refused`; `tests/Api/Library/PlaylistsOfTrackTest` through the container

`tests/Api/Library/InsertTrackTest` (through the container)
- `insert_below_answers_204_and_the_fake_source_has_the_track_there`
- `stale_snapshot_answers_409_playlist_changed`
- `refused_change_answers_409_and_the_index_equals_the_source`
- `double_submit_inserts_once`

`tests/Api/Library/RemoveTrackTest`, `RefreshSourcePlaylistTest` (`a_change_made_in_the_source_shows_after_the_refresh`, `unchanged_snapshot_does_not_reload`: the fake source's items change under the same snapshot id and the index keeps the old ones),
`RefreshIndexTest` (`GET /api/index` and `POST refresh-index`), `tests/Integration/Library/Dbal/DbalIndexStatusQueryTest`,
`LabelsTest` (`create_is_idempotent_with_the_same_id`, `taken_name_answers_409`), `SuggestionsTest`
(`no_key_or_bpm_answers_reason`), `ErrorBodyTest` (`error_body_and_header_carry_the_request_id`).

`tests/Api/Playback/PlayTest`
- `play_answers_204_and_logs_the_command`, `no_active_device_answers_409_no_active_device`

`tests/Unit/Architecture/DomainIsPlainPhpTest`
- `domain_uses_no_symfony_or_doctrine`, `library_and_playback_do_not_depend_on_each_other`

**Behat** (`api/features/`, readable by the DJ; the spec's wording, on the fixture sample):
1. US4 Only matches within the limits
2. US4 Newest finds first
3. US4 A classic keeps the year it was found
4. US5 Filter on multiple labels
5. US2 Several playlists feed one label
6. US6 Playlists of a track, alphabetically
7. US6 Take over a sequence from an earlier set
8. US8 Insert below the selected track
9. US8 Spotify refuses a change
10. US9 Refresh the source playlist on return (`features/sync.feature`, `SyncContext`)
11. US7 Play a track from the source playlist (`features/player.feature`)
12. US7 No active Spotify device (`features/player.feature`)

The other spec scenarios are covered by the PHPUnit tests above or by the web tests below.

**Web** (Vitest; components through the DOM with `HttpTestingController`):
- `playlist-window.spec.ts` — two before and after, clipped at both ends, `all` returns everything
  (slice 7: also `set.store.playlists-mode.spec.ts` and `set-page.playlists-mode.spec.ts`, mode Playlists in the store and through the DOM)
- `player-clock.spec.ts` — elapsed from start and offset, capped at the duration; `formatTime`
- `set.store.refresh.spec.ts` (refresh on focus and not at the start, same snapshot changes nothing, selection kept or cleared, one at a time, the index refresh reloads), `set-page.refresh.spec.ts` (the list's button and focus through the DOM), `index.store.spec.ts`, `app.spec.ts` (header status and Refresh)
- `focus.service.spec.ts`, `player.store.spec.ts` (on `vi` fake timers: Date.now and the 250 ms tick move together), `play-button.component.spec.ts`, `set-page.player.spec.ts` (play buttons of the three lists)
- `set.store.spec.ts` — `select` clears the candidate; `insert('below')` posts position + 1 and selects it;
  removing the selected track selects the one before; `set.store.refresh.spec.ts` — `refresh` reloads only on a new snapshot, and an insert that runs meanwhile wins
- `set-page.component.spec.ts` — insert slots only with a candidate, directly above and below the selection
  (the page through the DOM)
- `set-page.component.spec.ts` — label filter and sort send the right query; "–" for unknown found year
- `player-bar.component.spec.ts` — `+10` seeks to elapsed + 10 s; blur greys and freezes; focus resets and sends no
  request; `409 no_active_device` shows the message with the link
- `labels-page.component.spec.ts` — create, unlink; the link search (hits, linked ones not selectable, "no match"),
  Select all / Deselect all, the chips of picks kept across queries, "Link N playlists"; `labels.store.spec.ts` —
  `linkMany` (one call per playlist, labels reloaded once; a failure halfway shows which got linked)
- `playlist-search.spec.ts` — `matchPlaylists` (substring, case, spaces, empty), the recent ids (order, max ten, rubbish)
- `playlist-picker.component.spec.ts` — the search filters while typing, Enter opens the first hit, Escape clears,
  the recent list, the first ten with a hint, "No playlists match"

**Playwright** (two flows on the preview build, `web/e2e/`): select → candidate → insert below → the inserted track is
selected; play → blur → focus resets the bar. Both open their playlist through the search field.

## Least confident decisions

1. **Doctrine ORM for the aggregates `Playlist` and `Label`** (2026-11-23), XML mapping outside the domain.
   An item is an entity with its own id; its position is a column that shifts. Inserts and removes only happen in
   a set (about 20 tracks), so shifting a few rows is cheap; the big playlists are only replaced by the sync. The
   sync's bulk tables (recordings, Liked songs, found on, key/BPM) use DBAL upserts, and the read side stays plain
   SQL. Risk: replacing a playlist of several hundred items through the ORM is slow on a full sync; if it is, that
   one path moves to DBAL.
2. **Commands carry the track's source reference, not a recording id** (`insert-track` and `remove-track` take
   `source` + `reference`; Gate 2's endpoint table is updated). A recording can have several Spotify ids; the UI
   already holds the exact one it shows. Cost: Spotify ids pass through the HTTP API, never into the domain model.
3. **The key/BPM rules live once in PHP**: `CamelotKey::neighbours()` and `Bpm::window()` feed the SQL as
   parameters, and `Matcher` only filters labels and sorts. Alternative: re-check key and BPM in PHP as well.
4. **Recordings merge by ISRC at sync time**, never split. A wrong ISRC from a source would join two songs; we see
   it only when a duplicate shows up.
5. **The fake source is one JSON file**, rewritten whole on every change under a lock — fine for one DJ and a few
   thousand tracks, wrong for anything concurrent.
6. **`playlists.csv` is a hand-kept manifest** next to the export, because Exportify's file names lose the real
   playlist names and the editable flag.
7. **`create-label` takes a client-generated id**, so a retry is a no-op (code-quality: idempotent operations).
8. **One `SetStore`** for the whole set screen instead of a store per column — the columns share selection,
   candidate and the opened playlist.
9. **Packages** (each justified): `symfony/framework-bundle`, `console`, `messenger`, `monolog-bundle`, `uid`
   (UUIDv7), `doctrine/orm` + `doctrine/doctrine-bundle` (aggregates), `doctrine/doctrine-migrations-bundle`; dev: `phpunit`, `phpstan`,
   `infection`, `behat` + `friends-of-behat/symfony-extension`, `symfony/browser-kit` (API tests). No CSV library:
   `fgetcsv` plus our escaped-comma split. Web: Angular, Vitest + `@analogjs/vite-plugin-angular`, Stryker,
   `angular-eslint`, Playwright; `tools/docs-check`: `mermaid` + `jsdom`.
