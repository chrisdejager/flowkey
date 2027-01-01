# P1 — Back in Flowkey, the bar shows what plays

Log of slice P1 of the follow-up player sync (`../11-followup-player-sync.md`, Gates 1–4 approved), built in autopilot
in the git worktree `../flowkey-slice` on `slice/player-sync`, from `79fb4e0`.

## What was built

1. **Spotify adapter** (test first, `SpotifyPlayerTest`, `SpotifyApiTest`). `Player::now(): ?NowPlaying` with the
   domain values `NowPlaying` (item, position, playing, `?PlaylistContext`) and `PlayingItem` (`?TrackReference`,
   title, artists, duration). `SpotifyPlayer::now()` is one `GET me/player?additional_types=episode`: a `204` or an
   answer without `item` (an ad, a private session) is null; a track by its id; an episode (its show as artist) and a
   local file (no id) without a reference; a `context` of type `playlist` (also the old `spotify:user:…:playlist:` uri)
   becomes the `PlaylistContext`, any other none; a missing `progress_ms` is 0. `SpotifyApi::get()` answers `[]` for an
   answer without a body.
2. **Fake player** (`FakePlayerTest`). `FakePlayer` keeps what it was told per user (`FakePlayerState`: track,
   playlist, position, when, playing) in a cache pool, with Psr's clock (Symfony's `clock`, so tests move time); play,
   pause and seek update it, `now()` counts the position on while playing, answers null without an active device or
   before anything was played, and knows only the reference (title, artists, duration empty). The test hooks stay.
   `forgetAll()` clears the pool; `DemoReset` calls it after the seed (`DemoResetCommandTest`).
3. **Library read model** (`DbalLibraryTrackQueryTest`). `LibraryTrackQuery::byReference(user, source, externalId):
   ?LibraryTrack` +
   `DbalLibraryTrackQuery`: the recording of that reference with the DJ's key and corrected BPM, only when the reference
   is among their Liked songs or playlist items (`PoolReferences::placesOf`, the per-reference form of the pool, in an
   `EXISTS`).
4. **The endpoint** (`GetPlayerTest`). `GET /api/player?reason=focus|track_end` → `GetPlayerController`: Playback's
   `GetPlayerHandler` (`now()`), then Library's `LibraryTrackQuery` for the DJ's view; `PlayerView::of` answers
   `nothing` for no item, an item that is no track of their library, or a position at or past the track's duration (the
   fake's end of track). `{state, positionMs, track, playlist: null, device: null}`; `track` = `PlayerTrackView`
   (`source`, `reference`, `title`, `artists`, `durationMs`, `inLibrary: true`, `recordingId`, `key`, `bpm`,
   `bpmFactor`). One `player.synced` line per question (`reason`, `state`, `in_library`, `context`, `device_kind`).
5. **Behat** (`player.feature`): "Back from Spotify, the bar shows what plays" on a mocked clock.
6. **Web** (`player.store.spec.ts`, `player-bar.component.spec.ts`, `player-labels.spec.ts`). `FlowkeyApi.player(reason)`,
   types `PlayerSnapshot`, `SyncedTrack`, `SyncReason`. In `PlayerStore`, focus back is `sync('focus')`: state
   `checking` (frozen look, position held, controls off, "Checking Spotify…"), then `playing` at `positionMs` (the
   clock counts on from the answer), `paused` ("Paused"), or for nothing / a failed request (no error shown) stopped at
   0:00 with the track kept; an ended bar stays ended. A blur while checking drops the answer and the bar goes back to
   how focus left it. `reset()` is gone; the specs that called it to stop the clock call `freeze()`. The set page's
   refresh specs answer the player's question (`NOTHING_PLAYS` in `set.testing.ts`).
7. **e2e** (`web/e2e/set.spec.ts`): "play, lose focus, get it back" now waits for the question and sees "Copper Wire"
   still playing (the fake keeps its state).
8. **Docs**: AGENTS.md's playback rule rewritten (*Architecture*, *The rule it changes*); `docs/architecture.md`
   (diagram node, domain map, `SpotifyPlayer`, the endpoint row, the focus-back flow with its sequence diagram, the
   fake player's pool, `player.synced`); `docs/debugging.md` (the log line, the pool and how to clear it);
   `docs/spec.md` (the player bar paragraph, scenario "Focus back", the Playback row: they said the app never asks).
   `docs/design.md` already had the states from Gate 1.

## Decisions and deviations from Gate 3

- **The fake player's pool is `fake_player.cache` on `cache.adapter.doctrine_dbal`, in every environment** (plan: "a
  cache pool (`cache.app`)"; changed after the review, see *Review fixes*): like `spotify.block_cache`, php and the
  worker share it, so the demo's nightly reset (in the worker) clears what php-fpm answers from; `clear()` empties
  only this pool, the user id alone is the key, and tests start empty (`cache_items` is truncated per test). This also
  settles Gate 3 *Least confident* 2 (a second php container would share it too).
- **Whose player**: `FakePlayer` reads the user from `Shared\Application\ActingUser`, as the other ports that act for
  the DJ's do.
- **`400 invalid_query`, not `invalid_command`**, for a bad `reason`: the project's code for a bad query string
  (`InvalidQuery`, as suggestions and playlists answer).
- **`GetPlayerController` takes `GetPlayerHandler`, not `Player`**: the plan lists both; AGENTS.md says a `GET` goes to
  a query handler, so the controller follows it.
- **Shape kept for later slices**: `NowPlaying` has no `device` yet (P6 adds the argument); `PlayerView::$playlist` and
  `$device` are typed `null`, the web's `PlayerSnapshot.playlist` / `.device` likewise. `SpotifyPlayer` already maps
  episodes, local files and the playlist context (the plan's `SpotifyPlayerTest` rows), so P3 and P4 do not touch it.
- **A track not in the DJ's library answers `nothing` for now** (log: `in_library: false`): P1 is "a track of their
  library only", and the web has no `inLibrary: false` yet. P4 changes that one branch in `PlayerView::of`.
- **The log says what Spotify played** (Gate 2, *Logs and the metric*): `state` as Spotify reports it (a track not in
  the DJ's library or past its end logs `playing` while the bar is answered `nothing`), `context` from `NowPlaying`:
  `playlist`, `other` (another context: `NowPlaying::$inAnotherContext`, set by `SpotifyPlayer` for an album, an
  artist, their Liked songs; the fake knows only playlists) or `none`. `NowPlaying` gained that flag (default false).
- **Only a change of focus asks**: the store skips the focus effect's first run, so the app's start sends no question
  (the product speaks of focus coming *back*). Cost to change: one `if`.
- **An ended bar asks too, and looks `checking` meanwhile**; nothing or no answer leaves it ended. (Item 5: "an ended
  bar stays ended"; the "keeps its ended look" in the plan is for `reason=track_end`, P5.)
- **A command on its way when focus comes back**: if the question is still out, the bar stays `checking` and the answer
  decides; if the answer came first, the command's result applies (it is the later news). **A command sent while the
  bar checks** (a row's play button) drops the check when it is accepted: it is the later news.
- **The synced track keeps the bar's `playlistId` when it is the same track** (same source and reference), so pause →
  play after a focus plays on in the DJ's playlist; another track has none until P3 fills the snapshot's `playlist`.
- **`FlowkeyApi.player()` returns a Promise**, like every other call of the client (the plan wrote `Observable`).
- **"Paused" shows for any paused bar**, also one paused in Flowkey (design: "Paused" on the right).
- **The Behat step says "a minute in"**, not "at 1:00": Behat's turnip patterns read `:00` as a placeholder.

## Review fixes (second commit)

1. A play accepted while the bar checks drops the check, so Spotify's older answer no longer overwrites the clicked
   track (specs: play while checking, then the answer `nothing`; a blur after it freezes as it was).
2. `fake_player.cache` on `doctrine_dbal` everywhere (the filesystem pool was per container: the worker's reset never
   reached php-fpm). `FakePlayerState` is stored as a plain array with a `version`; another version, an object, text
   or nothing read as nothing played (`FakePlayerTest`).
3. A synced track that is the bar's own keeps its `playlistId` (specs: the same track, another track, the same
   reference of another source).
4. `player.synced` logs Spotify's `state` and `context` (`GetPlayerControllerTest`, a unit test with stubs for each
   context; `GetPlayerTest` for the line through the kernel).

## Proof so far (fast checks)

- PHPUnit: the narrow suites while building, then all of it: 1090 tests, OK. PHPStan max: no errors. Behat: 16
  scenarios, 16 passed.
- Infection per file, on its own tests: `SpotifyPlayer` 62/62, `FakePlayer` + `FakePlayerState`, `PlayerView`,
  `PlayerTrackView`, `GetPlayerController`, `GetPlayerHandler`, `DbalLibraryTrackQuery`, `DemoReset`: every mutant
  killed (a `'fake_player.'` key prefix that survived was dropped: the pool is the fake player's own).
- Web: 492 tests pass; `ng lint`, strict `ng build`, the spec and e2e type checks clean. Stryker on `player.store.ts`,
  `player-labels.ts`, `flowkey-api.ts`: 100% (the first run left 9 survivors: equivalent conditions removed, two tests
  added: a second `sync` before the answer, a blur after a play answered while checking).
- Mermaid: every diagram in `docs/` parses.

## Full run (2026-12-26, on `0655c3b`, the review fixes; only this log changed after it)

- `make quality INFECTION_BASE=79fb4e0`: green. PHPStan max no errors; PHPUnit 1101 tests OK; CRAP all 830 methods
  below 10; Infection on the 16 changed files 256 mutants, 255 killed and 1 timed out, MSI 100%; Behat 16/16; strict
  build, typed lint, 496 Vitest tests; Stryker logic (`player.store.ts`, `player-labels.ts`, `focus.service.ts`,
  `flowkey-api.ts`, `types.ts`) 330 mutants, 100%; Mermaid 23 diagrams parse.
- `make test`: green (PHPUnit 1101, Behat 16 scenarios, Vitest 496).
- `make e2e`: green, 3 passed, "play, lose focus, get it back" among them.
- Reported, not failing: `player-bar.component.ts` (screen component, changed lines): 10 mutants, 0 survived.
