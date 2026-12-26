# P4 — A track not in her library

Log of slice P4 of the follow-up player sync (`../11-followup-player-sync.md`, Gates 1–4 approved), built in autopilot
in the git worktree `../flowkey-slice` on `slice/player-sync`, from `6eabd8d`.

## What was built

1. **The endpoint** (test first: `GetPlayerControllerTest`, `GetPlayerTest`). `PlayerView::of` no longer answers
   `nothing` for an item that is not a track of hers (P1's placeholder). A track not in her library, an episode and a
   local file get `PlayerSourceTrackView`: `{source, reference, title, artists, durationMs, inLibrary: false}` as the
   source names it, `source` and `reference` `null` when the item has no reference. A track of hers keeps
   `PlayerTrackView` (`inLibrary: true` with recording, key, BPM). The end rule ("at or past the duration: nothing")
   uses the duration of the track shown. `PlayerView::of($now, $hers)` builds the view, `plays()` says whether
   something plays for the bar, `from($playlist)` adds the playlist; `GetPlayerController` asks Library for the
   playlist only when something plays for the bar (and Spotify plays from a playlist).
2. **Web types** (`api/types.ts`). `LibraryTrack` (a list's track of her library: what a row's play button takes),
   `SourceTrack` (not in her library: title, artists, duration, `inLibrary: false`, a reference or none),
   `SyncedTrack = LibraryTrack & {inLibrary: true} | SourceTrack`, `PlayTrack = SyncedTrack & {playlistId?,
   playlistName?}`, `PlayableTrack` (the members with a reference).
3. **Store** (`player.store.spec.ts`). `play()` takes a `PlayableTrack`; `toggle()` on a stopped or ended bar plays
   only a track with a reference; `canToggle` (new computed) says when the main button can act; `bpmCorrected` touches
   only a track of her library. The play button adds `inLibrary: true` to the row's track.
4. **Bar** (`player-bar.component.spec.ts`). "Not in your library" in place of key · BPM (alone when Spotify gives no
   artist); ±10, the progress and pause/resume work; the main button is disabled through `canToggle` (a stopped or
   ended episode or local file); the "from" link opens the playlist without `select` when the track has no reference;
   a `no_active_device` refusal for an item without reference has no "Open … in Spotify" link.
5. **Docs**: `docs/architecture.md` (the endpoint row, the focus-back paragraph, a note in the sequence diagram, the
   fake player), `docs/spec.md` (the player bar paragraph, scenario "A track not in her library"), `docs/design.md`
   (no artist, the disabled button).

## Decisions and deviations from Gate 3

- **`source` and `reference` are `null` for an episode or a local file** (Gate 3: `SyncedTrack` picks them from
  `PlaylistItem` as strings). The web type keeps the two together: either both strings or both `null`. Cost to change:
  a sentinel source would leak a fake reference into `play`; none chosen.
- **`PlayTrack` is a union on `inLibrary`**, not one type with optional recording fields (Gate 3: "become optional").
  Same data; the compiler makes every consumer check `inLibrary` before it reads key, BPM or recording, and the
  reference before it plays (`PlayableTrack`). The play button takes `LibraryTrack` (a list's items have no
  `inLibrary`) and marks it.
- **The playlist is shown for a track not in her library, an episode or a local file too** (P3 asked Library only for a
  track of hers, because anything else answered `nothing`). Product item 3 names the playlist for what Spotify plays;
  a track she just added in Spotify is in her playlist before Flowkey reads it again. The "from" link selects nothing
  when the playlist does not hold it (P3), and has no `select` without a reference.
- **A duration of 0 has no end to judge** (`PlayingItem`: "0 when the source does not say"). Spotify always gives a
  duration; the fake gives 0 for a reference she does not have, which is how the API test reaches "not in her
  library" with the fake path unchanged. A track of hers always has the library's duration.
- **`PlayerView::of` lost its playlist argument** (`from()` adds it): the controller needs to know whether something
  plays before it asks Library, and the view decides that.
- **Not-in-library line without artists**: "Not in your library" alone, not " · Not in your library" (a local file
  can have no artist).
- **No new Behat scenario and no e2e change**: on fakes every played track is in her library (as the plan says); the
  API test and the component specs cover it. `docs/spec.md` gained the scenario for her to read.

## Proof so far (fast checks)

- PHPUnit `--filter 'Playback|Player'`: 105 tests OK. PHPStan max: no errors. Behat `player.feature`: 3/3.
- Infection on `PlayerView`, `PlayerSourceTrackView`, `PlayerTrackView`, `GetPlayerController` (their tests): 58
  mutants, all killed.
- Web: 527 tests pass; `ng lint`, strict `ng build`, the spec and e2e type checks clean. Stryker
  (`make fe-mutation INFECTION_BASE=6eabd8d`): `player.store.ts` 257 mutants, 100%; screen components
  `player-bar.component.ts` 11 and `play-button.component.ts` 2 mutants on the changed lines, 0 survived.
- Mermaid: 23 diagrams parse.
