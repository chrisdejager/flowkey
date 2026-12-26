# Follow-up P1– — player sync on focus, device and volume

An addition to phase 2, *Resume here* item 5: when she comes back to Flowkey, the player bar shows what her Spotify app
plays, instead of a stopped bar. Chris, 2026-12-24: the four choices under *Product* (a track not in her library, a
known playlist, a paused track, the end of a track). Short plan, gate by gate; this changes the "one-way remote
control" rule in AGENTS.md, which Gate 2 rewrites. Chris, 2026-12-26: Gate 1 approved, then reopened to add choosing
the device Spotify plays on and a volume slider (items 8–10), in this plan because the one question on focus also
gives the device and its volume.

## Product

### The problem, in her words

"I switch to Spotify to hear a track through, skip one, or let the set play on. When I come back to Flowkey the bar
says *Stopped*, while the music is still playing. Then I don't know what the bar's play button will do, and I go back
to Spotify just to see which track it is."

### What she gets

Mockup: [mockups/player-sync.html](mockups/player-sync.html) (six states of the player bar).

1. **Back in Flowkey, the bar shows what Spotify plays.** When the window gets focus back, Flowkey asks Spotify once
   what it plays, and the bar shows that track at Spotify's position and counts on by itself, as when she started it
   in Flowkey. Between focus and the answer (usually well under a second) the bar stays grey with "Checking Spotify…".
   No polling: one question per focus.
2. **Paused in Spotify: paused in the bar**, at Spotify's position, "Paused" on the right; play goes on from there.
3. **The playlist it plays from.** When Spotify plays from one of her playlists that Flowkey knows, the bar shows
   "from <playlist name>" under the title. Clicking it opens that playlist as the source playlist with the track
   selected. Nothing moves on its own: the source playlist she is working in stays open until she clicks. Liked songs,
   an album, or a playlist Flowkey does not know: no "from" line.
4. **A track not in her library**: title and artist as Spotify gives them, "Not in your library" instead of key and
   BPM. Play, pause, ±10 and the progress bar work; it is no candidate and has no labels.
5. **Spotify plays nothing, is closed or does not answer**: as today, the bar keeps its last track, stopped; an ended
   bar stays ended.
6. **The end of a track**: when a track runs out on the bar's clock, Flowkey asks Spotify once what it plays now. If
   it plays on (the next track of the playlist), the bar shows that track as in 1. If it stopped, or does not answer:
   today's ended bar ("Played to its end", the restart button).
7. **Unchanged**: while the window has no focus the bar is grey and frozen, as today; every command the bar sends to
   Spotify is as today; the progress still counts on the bar's own clock between questions.
8. **The device it plays on**, in the bar: its kind (computer, phone, speaker) and name, from the same question as the
   track. Clicking it asks Spotify once for her devices and lists them, the one it plays on checked; a device that
   takes no commands (some TVs and speakers) is greyed, "takes no commands". Choosing one moves the music there,
   playing or paused as it was; with nothing playing it becomes the device the next play goes to. No device at all:
   "No Spotify app is open. Open Spotify on a device, then try again." Mockup:
   [mockups/player-devices.html](mockups/player-devices.html).
9. **Volume**: a slider at Spotify's volume for that device. Flowkey sends the new volume when she lets go, not while
   she drags. A device that sets its own volume (many phones): the slider is greyed and disabled, titled "This device
   sets its own volume".
10. **Changed in Spotify meanwhile** (another device, another volume): the bar shows it after the next question, on
    focus or at the end of a track; no polling. While the window has no focus, the device button and the slider are
    frozen with the rest of the bar.

### Success metric

The times per set-building session she switches to Spotify only to see what plays. Baseline: her estimate now (Chris
asks her). After: her estimate after the first Friday set she builds with this. Target: 0. Checked against the logs: one
`player.synced` line per focus or track end, with what Spotify played (or nothing), so the number of questions per
session and how often the bar's track was out of date are counted.

### Announcement

> **Flowkey now knows what Spotify plays.** Switch to Spotify to skip a track or let your set play on; when you come
> back, the player bar shows the track that is playing, where it is, and which of your playlists it plays from. One
> click on that playlist opens it with the track selected. When a track ends, the bar moves on with Spotify. And you
> pick the device it plays on and set the volume right from the bar.

### Design (`docs/design.md`, added when this gate is approved)

The player bar gains: the "from <playlist>" link (`--accent`, `.sub`, under the artist line, underlined on hover and
focus); "Not in your library" in the artist line in place of key · BPM; the states "Paused" and "Checking Spotify…" on
the right, the latter with the frozen look (grey, controls disabled). The device button, its list and the volume
slider: option B of [mockups/player-devices.html](mockups/player-devices.html) (Chris, 2026-12-26): two icon buttons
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

AGENTS.md, *Domain constraints*: "Playback is a one-way remote control of her Spotify app; the app never polls player
state" becomes: **Playback is a remote control of her Spotify app that reads Spotify's player only at her moments**:
once when the window gets focus back, once when a track runs out on the bar's clock, and her devices when she opens
the device menu. Never on a timer, never in the background. Changed in the same commit as the code (slice P1).

### Fit

- **Playback** (`App\Playback`) keeps the port `Player`, which gains reads and two commands. It stays ignorant of
  Library: everything it returns is in source terms (a `TrackReference`, a `PlaylistContext`, a device's opaque id),
  as `play` takes them today.
- **The UI layer composes**, as `PlayController` already does with Library's `PlaylistsQuery`: the player query
  controller asks `Player` what plays, then Library for her own view of that track (title, key, BPM with her
  correction) and for the playlist that matches the context. Two small Library query methods, below.
- **One adapter per source**: `SpotifyPlayer` (Spotify Web API) and `FakePlayer` (tests, previews, the demo).

### Endpoints

| Endpoint | What | Spotify |
| --- | --- | --- |
| `GET /api/player?reason=focus\|track_end` | what plays now: `{state: playing\|paused\|nothing, positionMs, track, playlist, device}` | `GET me/player` (204 when nothing) |
| `GET /api/player/devices` | her devices: `[{id, name, kind, active, takesCommands, takesVolume, volumePercent}]` | `GET me/player/devices` |
| `POST /api/commands/resume` | go on where Spotify is, in its own context (an album or a playlist Flowkey does not know included) | `PUT me/player/play`, no body |
| `POST /api/commands/play-on` `{deviceId}` | move playback to that device, playing or paused as it was | `PUT me/player` `{device_ids: [id]}` |
| `POST /api/commands/set-volume` `{percent}` | 0–100 on the device it plays on | `PUT me/player/volume?volume_percent=` |

- **`track`**: `{source, reference, title, artists, durationMs, inLibrary}`, and when `inLibrary`, her view as in a
  playlist item (`recordingId`, `key`, `bpm`, `bpmFactor`); otherwise title and artists as Spotify gives them. An
  episode or a local file counts as not in her library, with its name.
- **`playlist`**: `{id, name}` when Spotify's context is a playlist of hers that Flowkey has read; `null` for Liked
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
  reference, only if it is among her references (her Liked songs and playlist items: `PoolReferences::SUBQUERY`, as
  the audio feature store uses it), with her BPM correction. Outline: `select r.id, r.title, r.artists, … from
  <her references> mine join source_reference sr on (source, external_id) join recording r on r.id =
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
    Lib-->>Api: her view of the track, the playlist's id and name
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
today and never refused by it (her own actions).

### External

Spotify Web API, as in Gate 2 of phase 2; no new environment variable.

### One-way doors

None: no stored data, no new scope, no contract outside the app. The device id is never stored.
