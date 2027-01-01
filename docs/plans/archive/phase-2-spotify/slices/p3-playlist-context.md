# P3 — The playlist it plays from

Log of slice P3 of the follow-up player sync (`../11-followup-player-sync.md`, Gates 1–4 approved), built in autopilot
in the git worktree `../flowkey-slice` on `slice/player-sync`, from `6e97ea3` (P2 done).

## What was built

1. **Library read model** (test first, `DbalPlaylistsQueryTest`). `PlaylistsQuery::byReference(user, source,
   externalId): ?PlaylistSummary` + `DbalPlaylistsQuery`: the DJ's playlist with that source reference (one plain
   `SELECT` on `playlist`, keyed by `user_id, source, external_id`): a playlist in their index (also one of another
   Spotify user that the DJ follows), null for one not in their index (another Flowkey user's, or one Flowkey has not
   read) or another source.
2. **The endpoint** (`GetPlayerTest`, `GetPlayerControllerTest`). `GetPlayerController` asks `PlaylistsQuery` for the
   context's playlist when `NowPlaying` has one; `PlayerView::of(now, track, playlist)` answers `playlist: {id, name}`
   (`PlayerPlaylistView`, new) for a track of the DJ's that plays, `null` otherwise. `PlayerView` now lists its fields in the
   order of the plan (`state, positionMs, track, playlist, device`); `device` stays typed `null` (P6).
3. **Web, player** (`player.store.spec.ts`, `player-bar.component.spec.ts`). `PlayerSnapshot.playlist:
   PlayerPlaylist | null` (`{id, name}`); `PlayTrack.playlistName?`. A synced track takes `playlistId` and
   `playlistName` from the snapshot's `playlist` (none when it is null). The bar shows `from <name>` under the artist
   line (`a.from.sub`, `--accent`, underlined on hover and focus), a `routerLink` to
   `/set/<id>?select=<source>:<reference>`, when the track has both.
4. **Web, set page** (`set.store.spec.ts`, `set-page.select.spec.ts` new, `app.spec.ts`, `route-reuse.spec.ts` new).
   `SetStore.open(id, select?)` selects the first position whose `<source>:<reference>` matches once the playlist is
   there (`SetStore.selectReference`); `SetPageComponent` takes `select` from the route (component input binding),
   opens with it, and on a later `select` (a link to the open playlist) only selects; once the store has it, it drops
   `select` from the URL at once (`replaceUrl`; see *Review fixes*). `ParamsRouteReuseStrategy` (new, in `app.config.ts`): a route whose path
   parameters change gets a new screen.
5. **Docs**: `docs/architecture.md` (the endpoint row, the focus-back flow and its diagram), `docs/spec.md` (the player
   bar paragraph, scenario "The playlist it plays from"). `docs/design.md` already described the "from" line (Gate 1).

## Decisions and deviations from Gate 3

- **`byReference(UserId, string $source, string $externalId)`**, not `(UserId, PlaylistReference)`: the architecture
  test lets Playback's UI use Library's queries, `CurrentUser` and `PlaylistId`, not other Library domain values
  (`PlaylistReference`, `Source`). Plain names, as `LibraryTrackQuery::byReference` takes them, keep that rule; a source
  Library does not know simply finds no row (no `Source::tryFrom` in the controller). Cost to change: widen the test's
  list and wrap the strings.
- **P1's same-track carry-over is gone**: the synced track's `playlistId` is the snapshot's `playlist` only. A track
  played in the DJ's playlist still plays on in it (Spotify reports that context; the fake keeps it), and a track
  Spotify now plays from an album or Liked songs no longer keeps a playlist Flowkey once played it in (it would have
  played the rest of that playlist after the end). Spec: "plays from no playlist when Spotify plays it from none of the
  DJ's, also when Flowkey played it in one".
- **The "from" line comes from Spotify only**: a play from a row in Flowkey (which knows `playlistId`, not the name)
  shows no "from" line until the next sync says where it plays from. The product names the line for what Spotify
  plays; showing it for Flowkey's own plays would need the name through `app-play-button`. Cost to change: a
  `playlistName` input on the play button, two call sites.
- **`PlayTrack.playlistName?`** next to `playlistId?`, not a `playlist` object (the plan wrote "+ playlist"): play needs
  only the id, and every list already passes it; the name is only the bar's.
- **New `ParamsRouteReuseStrategy`** (not in the plan): Angular keeps a screen when only its path parameters change, so
  the link from `/set/p-1` to `/set/p-2?select=…` (the bar is pinned on the set screen, where the DJ clicks it most)
  would have left playlist p-1 open under p-2's URL, with p-1's `SetStore`. Another playlist now gets a new screen and
  store; a change of query parameters only keeps the screen, which reads `select`. No other route has path parameters,
  so nothing else changes. Proven in `app.spec.ts` ("from" link from `/set/p-1` opens p-2 with the track selected, URL
  `/set/p-2`).
- **`select` is dropped also when the playlist does not hold the track or fails to load**: it is a one-time
  instruction; a reload must not select again.
- **No scroll to the selected row**: the plan does not ask for it and the selected track shows in the right column; in
  a long source playlist the row can be out of sight. Cost to add: one `scrollIntoView` after the select.

## Review fixes (second commit)

1. **`?select=` goes from the URL at once**, when the store has it (in `ngOnInit` and in the effect), not after the
   selection: the drop waited for the suggestions, and a navigation away meanwhile was undone by the destroyed page's
   `router.navigate([], {relativeTo})`. Spec: leaving while the suggestions load stays left (`set-page.select.spec.ts`).
2. **Wording**: `byReference` finds a playlist in the DJ's index, which also holds playlists of other Spotify users that
   the DJ follows (they get a "from" line); null is for a playlist not in their index (another Flowkey user's, or one
   Flowkey has not read). Fixed in `docs/architecture.md`, the `PlayerSnapshot` doc, the `PlaylistsQuery` docblock,
   `GetPlayerTest` and this log.
3. **`replaceUrl` tested**: back after the drop goes to where the DJ came from, not to `?select=`
   (`provideLocationMocks`).
4. **`GetPlayerController` asks Library for the playlist only for a track of the DJ's** (else the answer is `nothing`):
   `GetPlayerControllerTest`, a `PlaylistsQuery` stub that fails when asked.

## Known gaps

- **No context, no playlist** (for the maintainer, no change): with P1's carry-over gone, if Spotify reports no context for a
  play Flowkey started in a playlist (e.g. a private session), play again after the end plays the track on its own.

## Proof so far (fast checks)

- PHPUnit `DbalPlaylistsQueryTest|GetPlayerTest|GetPlayerControllerTest`: red first (field order, `playlist` null),
  then green; `Playback|Library|Demo|Architecture`: 695 tests OK (the architecture test caught the first signature, see
  above). PHPStan max: no errors. Behat `player.feature`: 3 scenarios passed.
- Infection on `GetPlayerController`, `PlayerView`, `PlayerPlaylistView`, `DbalPlaylistsQuery` with their tests: 87
  mutants, 87 killed, MSI 100%.
- Web: 513 tests pass (`app.spec.ts` red first: p-2 was never requested); `ng lint`, strict `ng build`, spec type check
  clean. Stryker on the changed code since `6e97ea3`: logic (`types.ts`, `player.store.ts`, `set.store.ts`,
  `route-reuse.ts`, `app.config.ts`) 100%; screen components reported: `player-bar.component.ts` 10 mutants, 0
  survived; `set-page.component.ts` 21 mutants, 8 survived (the effect's first-run guard and the drop's condition and
  options: equivalent in tests, since `selectReference` and a drop without `select` change nothing, and no test reads
  the history).
- Mermaid: 23 diagrams parse.

## Full run (2026-12-26, on `0a6386a`, the review fixes; only this log changed after it)

- `make quality INFECTION_BASE=6e97ea3`: green. PHPStan max no errors; PHPUnit 1116 tests OK; CRAP all 841 methods
  below 10; Infection on the 5 changed files 88 mutants, 88 killed, MSI 100%; Behat 16/16; strict build, typed lint,
  515 Vitest tests; Stryker logic 788 mutants, 100% (`route-reuse.ts` 9, `set.store.ts`, `player.store.ts` among
  them); Mermaid 23 diagrams parse.
- `make test`: green (PHPUnit 1116, Behat 16 scenarios, Vitest 515).
- `make e2e`: green, 3 passed.
- Reported, not failing:
  - `player-bar.component.ts`: 10 mutants, 0 survived.
  - `set-page.component.ts`: 23 mutants, 6 survived (the effect's first-run guard, the drop's `select !== undefined`
    and `queryParamsHandling`: equivalent, since `selectReference` before the load and a drop without `select` change
    nothing, and the specs have no other query parameter).

