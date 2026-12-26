# P5 — The end of a track

Log of slice P5 of the follow-up player sync (`../11-followup-player-sync.md`, Gates 1–4 approved), built in autopilot
in the git worktree `../flowkey-slice` on `slice/player-sync`, from `5fb1cd8`. Web only: the server has answered
`GET /api/player?reason=track_end` since P1, with the one end rule (at or past the shown track's duration, duration 0
included: `nothing`).

## What was built

1. **Store** (`player.store.spec.ts`, test first). When the bar's clock reaches the duration, `tick()` ends the bar as
   before (`ended`, at the duration, the clock stopped) and calls `sync('track_end')` once. `sync` keeps one question on
   its way (`Question`: why it asked and what the bar goes back to without an answer); only `focus` changes the focus
   epoch, forgets the error and shows `checking`, so at the end the bar keeps its ended look while it asks. The answer
   goes through `newsIn`: at the end, the same track again (same reference and title, `isSameTrack`) is no news; then
   `synced` as on focus: another track playing or paused replaces the bar's track at Spotify's position, in the
   playlist of hers it plays from (also a track not in her library, P4); `nothing`, an error or the same track leave it
   ended. No second question for that end.
2. **Focus and commands while the end's question is out** follow the focus sync's rules with no new code: a blur drops
   the answer (`freeze` puts the bar back to `ended` and forgets the question), focus coming back asks anew with
   `reason=focus`; a command Spotify accepts meanwhile (play on the ended bar) drops the answer as the later news.
3. **Bar** (`player-bar.component.spec.ts`): the ended test now shows the ended look ("Played to its end", not frozen)
   while the `track_end` question is out, and after Spotify answers `nothing`.
4. **Docs**: `docs/architecture.md` (the endpoint row, the client paragraph, a paragraph *The end of a track* after the
   focus flow's diagram, the fake player), `docs/spec.md` (the player bar paragraph, the Playback row), `docs/design.md`
   (the ended look while it asks at the end, instead of "Checking Spotify…" for both). `AGENTS.md` already named "once
   when a track runs out on the bar's clock" (P1).

## Tests added or extended

- Store, *end of track*: the first test now asks exactly one `?reason=track_end` at the duration, keeps `ended` (and
  `canToggle`) meanwhile, stays ended after `nothing` and asks nothing more 10 s later; new: the next track playing in
  its playlist and counting on; the next track paused; the same track again (no clock, no second request); another
  release with the same title (told apart by reference); no answer (503: ended, no error, no second request); the
  error of her last command stays at the end; blur drops the end's answer, focus asks anew; a play she clicks on the
  ended bar wins over Spotify's older answer; `sync('track_end')` on an empty bar takes what plays (the method is
  public; this also covers the null guard, which the bar itself never reaches).
- Store, *a track not in her library*: the next track at the end is one not in her library; the next episode is told
  apart from the one that ran out by its title (neither has a reference); the same episode again stays ended.
- Store, *play*: the "30 seconds later" test gains that no `GET /api/player` goes out either until the end, exactly one
  at the end, and none in the minute after.
- Every other store test that lets a track run out now answers the end's question (`playedToItsEnd`, `endQuestion`).

## Decisions and deviations from Gate 3

- **A paused answer with another track replaces the bar's track too** (Gate 3, *Program design*: "a `playing` answer
  with another track replaces the bar's track"). The brief and product item 6 ("the bar shows that track as in 1") ask
  for it; the answer is applied as on focus, so `paused` holds at Spotify's position.
- **"The same track" is the same reference and title**: the reference alone would treat two episodes or local files
  (no reference) as one, the title tells them apart. A track she plays on repeat in Spotify (repeat one) therefore stays
  ended at its end; the bar shows it again at her next focus. Cost to change: a position check in `newsIn`.
- **No second question 2 s later** (*Least confident* 5's proposal) is built: the same track at the end leaves the bar
  ended. Left for later if it shows: in practice the server answers `nothing` for the old track at or past its
  duration, and a playlist's next track answers as soon as Spotify switched.
- **The error stays at the end**: only focus coming back forgets it (she may have opened Spotify meanwhile); the end of
  a track is not her action, and her next command forgets it as before.
- **A command whose answer comes while the end's question is out drops that question's answer** (the existing rule of
  `command`: the command is the later news). This also holds for a seek sent just before the end whose answer arrives
  after it: the bar then stays ended. Rare (the clock has to reach the end while the seek is on its way); not
  separated, as it would need a per-question token in `command`.

## Proof so far (fast checks)

- Web: `make fe-test` 539 tests pass (player specs 148); `make fe-lint` clean; `make fe-build` (strict build, spec and
  e2e type checks) clean; `make docs-check`: 23 diagrams parse.
- Stryker (`make fe-mutation INFECTION_BASE=5fb1cd8`): `player.store.ts` 288 mutants, 100% (two survivors in the first
  run, both killed by the tests *another release with the same title* and *an empty bar*); no screen component changed.
- No backend change, so no PHPUnit, PHPStan or Infection run in this slice's loop; e2e not changed (no flow lets a track
  run out). The full run comes on request.
