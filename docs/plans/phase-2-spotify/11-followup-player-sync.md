# Follow-up P1– — player sync on focus, device and volume

An addition to phase 2, *Resume here* item 5: when the DJ comes back to Flowkey, the player bar shows what their Spotify
app plays, instead of a stopped bar. The maintainer, 2026-12-24: the four choices under *Product* (a track not in the
DJ's library, a known playlist, a paused track, the end of a track). Short plan, gate by gate; this changes the "one-way
remote control" rule in AGENTS.md, which Gate 2 rewrites. The maintainer, 2026-12-26: Gate 1 approved, then reopened to
add choosing the device Spotify plays on and a volume slider (items 8–10), in this plan because the one question on
focus also gives the device and its volume.

## Product

### The problem, in the DJ's words

"I switch to Spotify to hear a track through, skip one, or let the set play on. When I come back to Flowkey the bar
says *Stopped*, while the music is still playing. Then I don't know what the bar's play button will do, and I go back
to Spotify just to see which track it is."

### What the DJ gets

Mockup: [mockups/player-sync.html](mockups/player-sync.html) (six states of the player bar).

1. **Back in Flowkey, the bar shows what Spotify plays.** When the window gets focus back, Flowkey asks Spotify once
   what it plays, and the bar shows that track at Spotify's position and counts on by itself, as when the DJ started it
   in Flowkey. Between focus and the answer (usually well under a second) the bar stays grey with "Checking Spotify…".
   No polling: one question per focus.
2. **Paused in Spotify: paused in the bar**, at Spotify's position, "Paused" on the right; play goes on from there.
3. **The playlist it plays from.** When Spotify plays from one of the DJ's playlists that Flowkey knows, the bar shows
   "from <playlist name>" under the title. Clicking it opens that playlist as the source playlist with the track
   selected. Nothing moves on its own: the source playlist the DJ is working in stays open until the DJ clicks. Liked
   songs, an album, or a playlist Flowkey does not know: no "from" line.
4. **A track not in the DJ's library**: title and artist as Spotify gives them, "Not in your library" instead of key and
   BPM. Play, pause, ±10 and the progress bar work; it is no candidate and has no labels.
5. **Spotify plays nothing, is closed or does not answer**: as today, the bar keeps its last track, stopped; an ended
   bar stays ended.
6. **The end of a track**: when a track runs out on the bar's clock, Flowkey asks Spotify once what it plays now. If
   it plays on (the next track of the playlist), the bar shows that track as in 1. If it stopped, or does not answer:
   today's ended bar ("Played to its end", the restart button).
7. **Unchanged**: while the window has no focus the bar is grey and frozen, as today; every command the bar sends to
   Spotify is as today; the progress still counts on the bar's own clock between questions.
8. **The device it plays on**, in the bar: its kind (computer, phone, speaker) and name, from the same question as the
   track. Clicking it asks Spotify once for the DJ's devices and lists them, the one it plays on checked; a device that
   takes no commands (some TVs and speakers) is greyed, "takes no commands". Choosing one moves the music there,
   playing or paused as it was; with nothing playing it becomes the device the next play goes to. No device at all:
   "No Spotify app is open. Open Spotify on a device, then try again." Mockup:
   [mockups/player-devices.html](mockups/player-devices.html).
9. **Volume**: a slider at Spotify's volume for that device. Flowkey sends the new volume when the DJ lets go, not while
   the DJ drags. A device that sets its own volume (many phones): the slider is greyed and disabled, titled "This device
   sets its own volume".
10. **Changed in Spotify meanwhile** (another device, another volume): the bar shows it after the next question, on
    focus or at the end of a track; no polling. While the window has no focus, the device button and the slider are
    frozen with the rest of the bar.

### Success metric

The times per set-building session the DJ switches to Spotify only to see what plays. Baseline: the DJ's estimate now (the maintainer
asks the DJ). After: the DJ's estimate after the first Friday set the DJ builds with this. Target: 0. Checked against
the logs: one `player.synced` line per focus or track end, with what Spotify played (or nothing), so the number of
questions per session and how often the bar's track was out of date are counted.

### Announcement

> **Flowkey now knows what Spotify plays.** Switch to Spotify to skip a track or let your set play on; when you come
> back, the player bar shows the track that is playing, where it is, and which of your playlists it plays from. One
> click on that playlist opens it with the track selected. When a track ends, the bar moves on with Spotify. And you
> pick the device it plays on and set the volume right from the bar.

### Design (`docs/design.md`, added when this gate is approved)

The player bar gains: the "from <playlist>" link (`--accent`, `.sub`, under the artist line, underlined on hover and
focus); "Not in your library" in the artist line in place of key · BPM; the states "Paused" and "Checking Spotify…" on
the right, the latter with the frozen look (grey, controls disabled). The device button, its list and the volume
slider: option B of [mockups/player-devices.html](mockups/player-devices.html) (2026-12-26): two icon buttons
on the right of the bar, each a `.btn.icon`. The device button shows the kind of device it plays on, labelled and
titled "Play on: <name>", and opens the device list (as A2 in the mockup: "Play on", kind and name per device, the
active one checked in `--accent`, a device that takes no commands greyed). The speaker button, labelled "Volume <n>%",
opens a vertical slider with the number under it; greyed and disabled on a device that sets its own volume. Not
chosen: A, the device name and slider always in the bar (more room than a narrow window has).

## Architecture

From the code as it is (`api/src/Playback/`, `api/src/Spotify/SpotifyPlayer.php`, `web/src/app/player/`). No new table,
no migration, no new Spotify scope: `user-read-playback-state` and `user-modify-playback-state` are already asked at
login (`SpotifyIdentityProvider::SCOPES`), so nobody logs in again.

### The rule it changes

AGENTS.md, *Domain constraints*: "Playback is a one-way remote control of the DJ's Spotify app; the app never polls
player state" becomes: **Playback is a remote control of their Spotify app that reads Spotify's player only at their
moments**: once when the window gets focus back, once when a track runs out on the bar's clock, and their devices when
the DJ opens the device menu. Never on a timer, never in the background. Changed in the same commit as the code (slice
P1).

### Fit

- **Playback** (`App\Playback`) keeps the port `Player`, which gains reads and two commands. It stays ignorant of
  Library: everything it returns is in source terms (a `TrackReference`, a `PlaylistContext`, a device's opaque id),
  as `play` takes them today.
- **The UI layer composes**, as `PlayController` already does with Library's `PlaylistsQuery`: the player query
  controller asks `Player` what plays, then Library for the DJ's own view of that track (title, key, BPM with their
  correction) and for the playlist that matches the context. Two small Library query methods, below.
- **One adapter per source**: `SpotifyPlayer` (Spotify Web API) and `FakePlayer` (tests, previews, the demo).

### Endpoints

| Endpoint | What | Spotify |
| --- | --- | --- |
| `GET /api/player?reason=focus\|track_end` | what plays now: `{state: playing\|paused\|nothing, positionMs, track, playlist, device}` | `GET me/player` (204 when nothing) |
| `GET /api/player/devices` | the DJ's devices: `[{id, name, kind, active, takesCommands, takesVolume, volumePercent}]` | `GET me/player/devices` |
| `POST /api/commands/resume` | go on where Spotify is, in its own context (an album or a playlist Flowkey does not know included) | `PUT me/player/play`, no body |
| `POST /api/commands/play-on` `{deviceId}` | move playback to that device, playing or paused as it was | `PUT me/player` `{device_ids: [id]}` |
| `POST /api/commands/set-volume` `{percent}` | 0–100 on the device it plays on | `PUT me/player/volume?volume_percent=` |

- **`track`**: `{source, reference, title, artists, durationMs, inLibrary}`, and when `inLibrary`, the DJ's view as in a
  playlist item (`recordingId`, `key`, `bpm`, `bpmFactor`); otherwise title and artists as Spotify gives them. An
  episode or a local file counts as not in the DJ's library, with its name.
- **`playlist`**: `{id, name}` when Spotify's context is a playlist of the DJ's that Flowkey has read; `null` for Liked
  songs, an album, an artist, or a playlist Flowkey does not know.
- **`device`**: `{id, name, kind, takesVolume, volumePercent}`; `kind` is `computer | phone | speaker | tv | other`
  (Spotify's `type`, folded). The device id is the source's opaque handle, passed back unchanged to `play-on`.
- **Errors** (the Playback error map): `NoActiveDevice` stays 409 `no_active_device`; new `VolumeNotAllowed` 409
  `volume_not_allowed` (Spotify's `VOLUME_CONTROL_DISALLOW`), `UnknownDevice` 404 `unknown_device` (a device that
  went away). `SourceBusy` (503) applies as to every Spotify call. A failed `GET /api/player` is not shown as an
  error: the bar falls back to today's stopped (or ended) bar.
- **Resume** is what play does on a paused bar (pause, then play): it keeps Spotify's context and queue, also for a
  track Flowkey only knows from Spotify. Play on a stopped or ended bar stays `play` with the track and a position, as
  today.

### Library queries (read models, plain SQL)

- `LibraryTrackQuery::byReference(UserId, TrackReference): ?LibraryTrack` (new): the recording of that source
  reference, only if it is among the DJ's references (their Liked songs and playlist items: `PoolReferences::SUBQUERY`,
  as the audio feature store uses it), with their BPM correction. Outline: `select r.id, r.title, r.artists, … from
  <the DJ's references> mine join source_reference sr on (source, external_id) join recording r on r.id =
  sr.recording_id where mine.source = :s and mine.external_id = :id limit 1`.
- `PlaylistsQuery::byReference(UserId, PlaylistReference): ?PlaylistSummary` (new method next to `reference`):
  `select id, name from playlist where user_id = :user and source = :s and external_id = :id`.

### Main flow: focus comes back

```mermaid
sequenceDiagram
    participant Bar as Player bar (web)
    participant Api as GET /api/player
    participant Player as Player port (SpotifyPlayer)
    participant Spotify
    participant Lib as Library queries
    Bar->>Bar: focus back: "Checking Spotify…" (frozen look)
    Bar->>Api: GET /api/player?reason=focus
    Api->>Player: now()
    Player->>Spotify: GET me/player
    Spotify-->>Player: item, progress_ms, is_playing, context, device (or 204)
    Player-->>Api: NowPlaying (source terms)
    Api->>Lib: byReference(track), byReference(playlist)
    Lib-->>Api: the DJ's view of the track, the playlist's id and name
    Api-->>Bar: state, positionMs, track, playlist, device
    Bar->>Bar: playing or paused at positionMs, the local clock counts on
```

At the end of a track the same request goes with `reason=track_end`; meanwhile the bar keeps its ended look, so a
track that Spotify did not go on from does not flicker. The "from <playlist>" link opens
`/set/<playlistId>?select=<source>:<reference>`; the set screen selects the first position of that track (Spotify does
not say which occurrence plays).

### The fake player

`FakePlayer` keeps what it was told (the track and context of the last play, playing or paused, the position and when,
the device, the volume) per user in a cache pool (`cache.app`), because previews and the demo run it across requests.
`now()` answers from that: the position counts on with the clock; past the track's duration it answers "nothing
plays" (a fake does not know a playlist's next track). Fixed fake devices: "Fake laptop" (computer, active, takes
volume), "Fake phone" (phone, sets its own volume), "Fake TV" (takes no commands). `FAKE_PLAYER_ACTIVE_DEVICE=false`
keeps meaning no active device. The nightly demo reset clears the pool's fake player keys.

### Logs and the metric

`player.synced {reason, state, in_library, context: playlist|other|none, device_kind}` once per `GET /api/player`;
`player.devices`, `player.transferred`, `player.volume` per call. Every Spotify call is counted in the daily budget as
today and never refused by it (the DJ's own actions).

### External

Spotify Web API, as in Gate 2 of phase 2; no new environment variable.

### One-way doors

None: no stored data, no new scope, no contract outside the app. The device id is never stored.

## Program design

Signatures without bodies; names follow the code as it is. New files are marked *new*.

### Backend: Playback

```php
// Application/Port/Player.php — gains four methods; its docblock states the new rule
interface Player
{
    public function play(TrackReference $track, PositionMs $at, ?PlaylistContext $in = null): void; // as today
    public function pause(): void;                                                                    // as today
    public function seek(PositionMs $to): void;                                                       // as today
    public function resume(): void;                                  // @throws NoActiveDevice
    public function now(): ?NowPlaying;                              // null: nothing plays, or no device
    /** @return list<Device> */
    public function devices(): array;
    public function playOn(string $deviceId): void;                  // @throws UnknownDevice, NoActiveDevice
    public function setVolume(VolumePercent $to): void;              // @throws VolumeNotAllowed, NoActiveDevice
}

// Domain (new): value objects in source terms, no Library and no Spotify
final readonly class NowPlaying { public function __construct(public PlayingItem $item, public PositionMs $at,
    public bool $playing, public ?PlaylistContext $in, public ?Device $device) {} }
final readonly class PlayingItem { public function __construct(public ?TrackReference $track, // null: episode, local file
    public string $title, /** @var list<string> */ public array $artists, public int $durationMs) {} }
final readonly class Device { public function __construct(public string $id, public string $name,
    public DeviceKind $kind, public bool $active, public bool $takesCommands, public ?VolumePercent $volume) {} }
//   $volume null: the device sets its own volume (Spotify's supports_volume false)
enum DeviceKind: string { case Computer = 'computer'; case Phone = 'phone'; case Speaker = 'speaker';
    case Tv = 'tv'; case Other = 'other'; }
final readonly class VolumePercent { public function __construct(public int $value) {} } // 0..100, else InvalidValue

// Application/Port (new): UnknownDevice, VolumeNotAllowed extends \RuntimeException
// Application/Command (new): Resume + ResumeHandler; PlayOn(string $deviceId) + handler; SetVolume(int $percent) + handler
// Application/Query (new): GetPlayerHandler → ?NowPlaying, GetDevicesHandler → list<Device> (query handlers, no bus)
```

```php
// UI/Http (new): one invokable controller per endpoint
final class GetPlayerController   // GET /api/player?reason=focus|track_end → PlayerView JSON
{   public function __construct(Player $player, LibraryTrackQuery $tracks, PlaylistsQuery $playlists,
        CurrentUser $user, LoggerInterface $logger) {} }
final class GetDevicesController  // GET /api/player/devices → list<DeviceView>
final class ResumeController      // POST /api/commands/resume → 204
final class PlayOnController      // POST /api/commands/play-on {deviceId} → 204
final class SetVolumeController   // POST /api/commands/set-volume {percent} → 204
final readonly class PlayerView   // (new) the response: state, positionMs, track, playlist, device
// PlaybackErrorCodes: + UnknownDevice → 404 unknown_device, VolumeNotAllowed → 409 volume_not_allowed
```

`GetPlayerController` composes in the UI layer, like `PlayController`: `Player::now()`, then
`LibraryTrackQuery::byReference` for the DJ's view of the track and `PlaylistsQuery::byReference` for the context. The
reason only feeds the log line (an unknown reason is 400 `invalid_command`).

### Backend: Library (new read models)

```php
// Application/Query/LibraryTrackQuery.php (new) + Infrastructure/Dbal/DbalLibraryTrackQuery.php (new)
interface LibraryTrackQuery { public function byReference(UserId $user, string $source, string $externalId): ?LibraryTrack; }
final readonly class LibraryTrack { public function __construct(public string $recordingId, public string $title,
    /** @var list<string> */ public array $artists, public ?string $key, public ?float $bpm, public float $bpmFactor,
    public int $durationMs) {} }
// PlaylistsQuery: + byReference(UserId $user, PlaylistReference $reference): ?PlaylistSummary
```

### Backend: adapters

- `Spotify/SpotifyPlayer.php`: `resume()` → `PUT me/player/play` without a body; `now()` → `GET me/player`
  (`additional_types=episode`), a 204 or an empty body is `null`; `devices()` → `GET me/player/devices`;
  `playOn()` → `PUT me/player {device_ids: [id]}` (404 → `UnknownDevice`); `setVolume()` →
  `PUT me/player/volume?volume_percent=` (403 `VOLUME_CONTROL_DISALLOW` → `VolumeNotAllowed`). The JSON is read with
  `SpotifyJson`; a `context` of type `playlist` becomes a `PlaylistContext` (id from its uri), any other context
  `null`; Spotify's device `type` folds into `DeviceKind`.
- `Spotify/SpotifyApi.php`: `get()` answers `[]` for a 204 or an empty body (today it would fail decoding).
- `Playback/Infrastructure/Fake/FakePlayer.php`: its state in a `CacheItemPoolInterface` (`cache.app`) per user:
  `{track, context, title, artists, durationMs, positionMs, at, playing, deviceId, volume}`; the clock is Symfony's
  `ClockInterface`, so tests move time. Its three devices are constants. `play` gets only a reference, so the fake's
  `now()` answers the reference, an empty title and artists, duration 0, and a position that counts on with the clock;
  on fakes every played track is in the DJ's library, so the controller fills title, artists and duration from Library.
  The controller's rule "a position at or past the duration: nothing plays" (it never happens on Spotify) makes the
  fake stop at the end of the track. This replaces "past the track's duration it answers nothing" under
  *Architecture*, *The fake player*: same behaviour, decided in one place. Test hooks stay (`setActiveDevice`,
  `commands()`, `playedIn()`), plus `volume()` and `deviceId()`.
- `Account/UI/Console/ResetDemoCommand.php`: also clears the fake player's cache keys.

### Frontend (`web/src/app/player/`)

```ts
// api/types.ts
export type PlayerSnapshot = { state: 'playing' | 'paused' | 'nothing'; positionMs: number;
  track: SyncedTrack | null; playlist: { id: string; name: string } | null; device: PlayerDevice | null };
export type SyncedTrack = Pick<PlaylistItem, 'title' | 'artists' | 'durationMs' | 'source' | 'reference'> &
  ({ inLibrary: true } & Pick<PlaylistItem, 'recordingId' | 'key' | 'bpm' | 'bpmFactor'> | { inLibrary: false });
export type PlayerDevice = { id: string; name: string; kind: 'computer' | 'phone' | 'speaker' | 'tv' | 'other';
  active: boolean; takesCommands: boolean; takesVolume: boolean; volumePercent: number | null };
export type SyncReason = 'focus' | 'track_end';
// PlayTrack: recordingId, key, bpm, bpmFactor become optional for a track not in the DJ's library; + inLibrary, + playlist

// api/flowkey-api.ts: + player(reason: SyncReason): Observable<PlayerSnapshot>; + devices(): Observable<PlayerDevice[]>;
//   + resume(); + playOn({deviceId}); + setVolume({percent})

// player.store.ts
export type PlayerState = 'stopped' | 'playing' | 'paused' | 'frozen' | 'ended' | 'checking';
class PlayerStore {
  readonly device: Signal<PlayerDevice | null>;
  readonly devices: Signal<PlayerDevice[] | null>;   // the menu's list, loaded when it opens
  sync(reason: SyncReason): void;    // focus back (state 'checking') or the clock at the duration (stays 'ended')
  loadDevices(): void;               // GET /api/player/devices, once per opening
  playOn(device: PlayerDevice): void;
  setVolume(percent: number): void;  // on release (change event), not on input
  // toggle(): paused → resume(); stopped/ended → play(track, at) as today
}
// device-menu.component.ts (new), volume-popup.component.ts (new): inside player-bar.component
// player-labels.ts: + 'checking' → "Checking Spotify…", 'paused' → "Paused"
```

- `reset()` on focus becomes `sync('focus')`: the bar shows the frozen look with "Checking Spotify…"; the answer
  applies the snapshot (`playing`: the clock starts at `positionMs`; `paused`: still at `positionMs`; `nothing` or a
  failed request: today's `stopped`, an ended bar stays ended). A focus change while the request is out discards it
  (the `focusEpoch` as today).
- At the duration the clock sets `ended` and calls `sync('track_end')` once; a `playing` answer with another track
  replaces the bar's track; anything else leaves it ended.
- `set/set-page.component.ts` and `SetStore.open(id, select?)`: the query parameter `select=<source>:<reference>`
  selects the first position with that reference after the playlist loads; then the parameter is dropped from the URL.

### Test plan

| Level | What |
| --- | --- |
| Unit (PHPUnit) | `SpotifyPlayerTest`: `now()` maps a playing track in a playlist, a paused one, an album context, an episode, a 204; `devices()` folds the kinds and reads `supports_volume`/`is_restricted`; `playOn` and `setVolume` send the right request and map 404 / `VOLUME_CONTROL_DISALLOW`; `resume` sends no body. `FakePlayerTest`: the state survives a new instance on the same cache, the position counts with the clock, the fake devices. `VolumePercentTest`. |
| API (PHPUnit, real container, fakes) | `GetPlayerTest`: nothing plays; a position past the duration is nothing; a track of the DJ's library played in one of their playlists (their view, BPM correction, `playlist`); paused; a reference not in their library; another user's playlist is not theirs (`playlist: null`); a bad `reason` → 400; the log line. `GetDevicesTest`, `ResumeTest`, `PlayOnTest` (unknown device 404, no active device 409), `SetVolumeTest` (400 out of range, 409 not allowed). `PlaylistsQuery`/`LibraryTrackQuery` through the Dbal tests with fixtures. |
| Behat (`player.feature`, the DJ reads it) | "Back from Spotify, the bar shows what plays"; "Play on another device". |
| Frontend (Vitest, TestBed, `HttpTestingController`) | `player.store.spec.ts`: focus back → one `GET /api/player?reason=focus` and `checking`; each answer (playing, paused, nothing, error) → its state; a focus change while it is out; at the duration exactly one `?reason=track_end`, its answers; still **no request on a timer** (the "30 seconds later" test stays and gains: no `GET /api/player` either); paused → `resume`. `player-bar.component.spec.ts`: "from <playlist>" link and its URL, "Not in your library", "Paused", "Checking Spotify…". `device-menu` and `volume-popup` specs: the list after one request, greyed devices, choosing one, the no-device text, the slider on release, disabled without volume. `set-page` spec: `?select=` selects the first occurrence. |
| e2e (Playwright, preview build on fakes) | `set.spec.ts`: "play, lose focus, get it back" changes to: the bar shows the same track playing on (the fake keeps its state); a new flow: open the device menu, choose "Fake phone", the volume button is disabled. |

### Least confident

1. **Resume on a paused bar** instead of play-with-position: it changes what play does after pause (today a play with
   the track and position). It keeps Spotify's context and queue, which is the point, but a bar paused in Flowkey
   whose device went away now gets `no_active_device` without the wake-up `play` does (the wake-up could be added to
   `resume` the same way).
2. **The fake player in `cache.app`** (filesystem): fine for one preview and the demo; a second php container would
   need a shared pool. Previews run one.
3. **Episodes and local files** count as "not in your library", with their name; Flowkey's play on such a stopped bar
   cannot start them again (no track reference), so its play button is disabled once stopped.
4. **The first occurrence** of a track in the playlist is selected from the "from <playlist>" link; a set that holds a
   track twice selects the first.
5. **No wait at the end of a track**: `track_end` asks the moment the bar's clock reaches the duration; Spotify may
   still report the old track for a second. Proposal if it shows: ask once more 2 s later if the answer is the same
   track at its end (still at the DJ's moment, no polling).

## Slices

Every slice ends with its tests and quality gates green and something the DJ can try on a preview (fakes). P2–P7 all
touch `player.store.ts` and the player bar, so they are built one after another, in this order, even where they do not
depend on each other.

- **P1. Back in Flowkey, the bar shows what plays** (walking skeleton and happy path; depends on: none). `GET
  /api/player?reason=focus` end to end: `Player::now()` with `NowPlaying` and `PlayingItem` in both adapters
  (`SpotifyPlayer` on `GET me/player`, `SpotifyApi::get()` answering `[]` for a 204; `FakePlayer` keeping its state in
  `cache.app` with the clock), `LibraryTrackQuery::byReference`, `GetPlayerController` with the rule "at or past the
  duration: nothing plays", the `player.synced` log line, the demo reset clearing the fake player's keys. Web: focus
  back is `sync('focus')`, "Checking Spotify…", then playing or paused at Spotify's position, or today's stopped bar
  (nothing, an error, an ended bar stays ended). A track of the DJ's library only; `track` without `inLibrary: false`
  yet, `playlist` and `device` always `null`. AGENTS.md's rule rewritten (*Architecture*, *The rule it changes*);
  `docs/architecture.md` gets the flow. Behat "Back from Spotify, the bar shows what plays"; the e2e flow "play, lose
  focus, get it back" changes as in the test plan.
- **P2. Play goes on where Spotify paused** (depends on: P1). `POST /api/commands/resume` (`Player::resume()`, both
  adapters); play on a paused bar sends `resume`, on a stopped or ended bar `play` with the track and position as
  today.
- **P3. The playlist it plays from** (depends on: P1). `PlaylistsQuery::byReference`; `playlist` in the snapshot,
  `null` for another user's playlist, Liked songs, an album or an unknown playlist; "from <playlist>" under the title;
  the link `/set/<id>?select=<source>:<reference>` and `SetStore.open(id, select?)` selecting the first occurrence,
  then dropping the parameter.
- **P4. A track not in the DJ's library** (depends on: P1). `inLibrary: false` with Spotify's title, artists and
  duration, episodes and local files included (no reference); `PlayTrack` with optional recording fields; "Not in your
  library" instead of key and BPM; no candidate, no labels; play disabled on a stopped bar without a reference.
- **P5. The end of a track** (depends on: P1, P4 for a next track outside the DJ's library). At the duration the bar
  ends and calls `sync('track_end')` once; playing on with another track replaces the bar's track, anything else leaves
  it ended. Still no request on a timer (the store test says so).
- **P6. The device it plays on** (depends on: P1). `device` in the snapshot (`Device`, `DeviceKind`),
  `GET /api/player/devices`, `POST /api/commands/play-on` with `UnknownDevice` 404; the fake's three devices;
  `device-menu.component` (the list after one request, greyed "takes no commands", the no-device text, choosing one).
  Behat "Play on another device"; the e2e flow choosing "Fake phone" (without the volume check, which P7 adds).
- **P7. Volume** (depends on: P6). `VolumePercent`, `POST /api/commands/set-volume` with `VolumeNotAllowed` 409 and
  400 out of range; `volume-popup.component` sending on release, disabled with "This device sets its own volume"; the
  e2e flow checks the disabled volume button on "Fake phone".

Each slice's log goes in `slices/p<N>-<name>.md`; `00-status.md` gets the checklist on approval.
