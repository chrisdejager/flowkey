# P4 — A track not in the DJ's library

Log of slice P4 of the follow-up player sync (`../11-followup-player-sync.md`, Gates 1–4 approved), built in autopilot
in the git worktree `../flowkey-slice` on `slice/player-sync`, from `6eabd8d`.

## What was built

1. **The endpoint** (test first: `GetPlayerControllerTest`, `GetPlayerTest`). `PlayerView::of` no longer answers
   `nothing` for an item that is not a track of the DJ's (P1's placeholder). A track not in the DJ's library, an episode
   and a local file get `PlayerSourceTrackView`: `{source, reference, title, artists, durationMs, inLibrary: false}` as
   the source names it, `source` and `reference` `null` when the item has no reference. A track of the DJ's keeps
   `PlayerTrackView` (`inLibrary: true` with recording, key, BPM). The end rule ("at or past the duration: nothing")
   uses the duration of the track shown, also a duration of 0. `PlayerView::of($now, $own)` builds the view, `plays()` says whether
   something plays for the bar, `from($playlist)` adds the playlist; `GetPlayerController` asks Library for the
   playlist only when something plays for the bar (and Spotify plays from a playlist).
2. **Web types** (`api/types.ts`). `LibraryTrack` (a list's track of the DJ's library: what a row's play button takes),
   `SourceTrack` (not in their library: title, artists, duration, `inLibrary: false`, a reference or none),
   `SyncedTrack = LibraryTrack & {inLibrary: true} | SourceTrack`, `PlayTrack = SyncedTrack & {playlistId?,
   playlistName?}`, `PlayableTrack` (the members with a reference).
3. **Store** (`player.store.spec.ts`). `play()` takes a `PlayableTrack`; `toggle()` on a stopped or ended bar plays
   only a track with a reference; `canToggle` (new computed) says when the main button can act; `bpmCorrected` touches
   only a track of the DJ's library. The play button adds `inLibrary: true` to the row's track.
4. **Bar** (`player-bar.component.spec.ts`). "Not in your library" in place of key · BPM (alone when Spotify gives no
   artist); ±10, the progress and pause/resume work; the main button is disabled through `canToggle` (a stopped or
   ended episode or local file); the "from" link opens the playlist without `select` when the track has no reference;
   a `no_active_device` refusal for an item without reference has no "Open … in Spotify" link.
5. **Docs**: `docs/architecture.md` (the endpoint row, the focus-back paragraph, a note in the sequence diagram, the
   fake player), `docs/spec.md` (the player bar paragraph, scenario "A track not in the DJ's library"), `docs/design.md`
   (no artist, the disabled button).

## Decisions and deviations from Gate 3

- **`source` and `reference` are `null` for an episode or a local file** (Gate 3: `SyncedTrack` picks them from
  `PlaylistItem` as strings). The web type keeps the two together: either both strings or both `null`. Cost to change:
  a sentinel source would leak a fake reference into `play`; none chosen.
- **`PlayTrack` is a union on `inLibrary`**, not one type with optional recording fields (Gate 3: "become optional").
  Same data; the compiler makes every consumer check `inLibrary` before it reads key, BPM or recording, and the
  reference before it plays (`PlayableTrack`). The play button takes `LibraryTrack` (a list's items have no
  `inLibrary`) and marks it.
- **The playlist is shown for a track not in the DJ's library, an episode or a local file too** (P3 asked Library only
  for a track of theirs, because anything else answered `nothing`). Product item 3 names the playlist for what Spotify
  plays; a track the DJ just added in Spotify is in their playlist before Flowkey reads it again. The "from" link
  selects nothing when the playlist does not hold it (P3), and has no `select` without a reference.
- **The fake player names what plays from the fake source's catalog** (review fix 1; Gate 3: "the fake's `now()`
  answers the reference, an empty title and artists, duration 0"). `FakeCatalog` (Library's fake infrastructure)
  answers title, artists and duration of a fake-source track, in the DJ's library or not; `FakePlayer` gets it as a
  `\Closure` wired in `services.yaml` (`!closure`), because the architecture test forbids Playback and Library to name
  each other. Needed because a track the DJ removed after playing it is no longer in their library and would have come
  back with duration 0. Cost to change: one argument and one config line.
- **Play is disabled on an ended episode or local file too**, not only a stopped one (Gate 3 *Least confident* 3 says
  "once stopped"): an ended bar's button plays the track again from 0:00 by its reference, which such an item has not.
  Enabled, the button would send nothing.
- **The `inLibrary === true` check in `PlayerStore.bpmCorrected` is for the type checker**: a `SourceTrack` has no
  `recordingId`, so TypeScript refuses to read it without the check; at run time no answer of the API gives a track not
  in the DJ's library a recording. The spec "leaves it as it is at a BPM correction" says so in its name (review fix 2).
- **`PlayerView::of` lost its playlist argument** (`from()` adds it): the controller needs to know whether something
  plays before it asks Library, and the view decides that.
- **Not-in-library line without artists**: "Not in your library" alone, not " · Not in your library" (a local file
  can have no artist).
- **No new Behat scenario and no e2e change**: on fakes every played track is in the DJ's library (as the plan says);
  the API test and the component specs cover it. `docs/spec.md` gained the scenario for the DJ to read.

## Review fixes (second commit)

1. **No "duration 0 has no end"**: it ended the bar at 0:00/0:00 on the first tick (e.g. a track the DJ removed after
   playing it, on the demo) and would make P5's `track_end` ask every 250 ms. `PlayerView` has one rule again (at or
   past the shown duration, also 0: `nothing`); the fake player names what plays from the fake source's catalog
   (`FakeCatalog`, `FakeCatalogTest`; `FakePlayerTest`: names from the catalog, none for a track it does not hold), so
   `GetPlayerTest` reaches "not in the DJ's library" with a real title and duration. `docs/architecture.md` corrected (a
   removed track is no longer in the DJ's library on fakes either).
2. **Honest name** for the store spec of a BPM correction on a track not in the DJ's library (see *Decisions*).
3. **Ended too**: play disabled on an ended episode or local file, recorded under *Decisions*.

## Proof so far (fast checks)

- PHPUnit `--filter 'Playback|Player'`: 105 tests OK. PHPStan max: no errors. Behat `player.feature`: 3/3.
- Infection on `PlayerView`, `PlayerSourceTrackView`, `PlayerTrackView`, `GetPlayerController` (their tests): 58
  mutants, all killed.
- Web: 527 tests pass; `ng lint`, strict `ng build`, the spec and e2e type checks clean. Stryker
  (`make fe-mutation INFECTION_BASE=6eabd8d`): `player.store.ts` 257 mutants, 100%; screen components
  `player-bar.component.ts` 11 and `play-button.component.ts` 2 mutants on the changed lines, 0 survived.
- Mermaid: 23 diagrams parse.

## Full run (2026-12-26, on `9ccc935`, the review fixes; only this log changed after it)

- `make quality INFECTION_BASE=6eabd8d`: green. PHPStan max no errors; PHPUnit 1129 tests OK; CRAP all 847 methods
  below 10; Infection on the changed PHP files 104 mutants, all killed, MSI 100%; Behat 16/16; strict build, typed
  lint, 527 Vitest tests; Stryker logic (`player.store.ts`, `types.ts`) 257 mutants, 100%; Mermaid 23 diagrams parse.
- `make test`: green (PHPUnit 1129, Behat 16 scenarios, Vitest 527).
- `make e2e`: green, 3 passed.
- Reported, not failing: `player-bar.component.ts` (changed lines) 11 mutants, 0 survived; `play-button.component.ts`
  2 mutants, 0 survived. The screens table also lists `set-page.component.ts` with 6 survivors: unchanged since
  `6eabd8d`, a result reused from the incremental report, not this slice's.
