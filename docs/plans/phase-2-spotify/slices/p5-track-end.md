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
   goes through `answered` (first build: `newsIn`): at the end, the same track again (same reference and title,
   `isSameTrack`) was no news (changed by review fix 1); then `synced` as on focus: another track playing or paused replaces the bar's track at Spotify's position, in the
   playlist of the DJ's it plays from (also a track not in their library, P4); `nothing`, an error or the same track
   leave it ended. No second question for that end.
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
  error of the DJ's last command stays at the end; blur drops the end's answer, focus asks anew; a play the DJ clicks on
  the ended bar wins over Spotify's older answer; `sync('track_end')` on an empty bar takes what plays (the method is
  public; this also covers the null guard, which the bar itself never reaches).
- Store, *a track not in the DJ's library*: the next track at the end is one not in their library; the next episode is
  told apart from the one that ran out by its title (neither has a reference); the same episode again stays ended.
- Store, *play*: the "30 seconds later" test gains that no `GET /api/player` goes out either until the end, exactly one
  at the end, and none in the minute after.
- Every other store test that lets a track run out now answers the end's question (`playedToItsEnd`, `endQuestion`).

## Decisions and deviations from Gate 3

- **A paused answer with another track replaces the bar's track too** (Gate 3, *Program design*: "a `playing` answer
  with another track replaces the bar's track"). The brief and product item 6 ("the bar shows that track as in 1") ask
  for it; the answer is applied as on focus, so `paused` holds at Spotify's position.
- **"The same track" is the same reference and title**: the reference alone would treat two episodes or local files
  (no reference) as one, the title tells them apart. A track the DJ plays on repeat in Spotify (repeat one) therefore
  stays ended at its end; the bar shows it again at their next focus. Cost to change: a position check in `newsIn`.
  *Superseded by review fix 1*: more than 5 s left plays on.
- **No second question 2 s later** (*Least confident* 5's proposal) in the first build, as briefed. *Superseded by
  review fix 1*: the review found that it does show (see there).
- **The error stays at the end**: only focus coming back forgets it (the DJ may have opened Spotify meanwhile); the end
  of a track is not their action, and their next command forgets it as before.
- **A command whose answer comes while the end's question is out drops that question's answer** (the existing rule of
  `command`: the command is the later news). A seek sent just before the end and accepted after it left the bar ended
  in the first build; review fix 2 plays on from it.

## Review fixes (second commit)

1. **(major) The bar runs ahead of Spotify, so *Least confident* 5 does show** (deviation from the first build and from
   Gate 3, which left the proposal for later; the coordinator reversed the brief). `play`, `resume` and `seek` start the
   bar's clock when the request is sent, Spotify after the round trip and its start-up, so at the bar's end Spotify
   often still plays the old track a little before its duration and the main flow stayed ended. Built, bounded: a
   `track_end` answer naming the same track, playing with at most 5 s left (`BEHIND_MS`), keeps the bar ended and asks
   once more after that remaining time plus 1 s (`AFTER_ITS_END_MS`, `askAgainIn`), at most one follow-up per end
   (`Question.again`). The follow-up's answer applies by the same rules, except that the same track with at most 5 s
   left again leaves it ended. The same track with more than 5 s left is news (repeat-one, a restart: plays on at
   Spotify's position), also in the follow-up (*Assumption*: "a same-track answer then leaves it ended" read as the
   ≤ 5 s case, so repeat-one found at 0:01 by the follow-up plays on). Paused, `nothing` and errors as before. The
   question stays on its way while the follow-up waits, so a blur, a focus question or an accepted command replaces or
   forgets it and the follow-up asks nothing (no separate cancel); the timeout is cleared when the store is destroyed.
   `docs/architecture.md` and `docs/spec.md` say the follow-up belongs to the same end, at most one. Not changed:
   `AGENTS.md` still says "once when a track runs out on the bar's clock" (project instructions, left to the
   coordinator).
2. **A seek accepted after the clock ended** plays on from its position (`begin(to, startedAt)` in seek's `applied`
   when the bar is `ended`); its acceptance drops the end's answer as any command does.
3. **A stale error after a replaced track**: `synced` forgets the error whenever it applies Spotify's track (focus had
   already forgotten it), so an answer with another track at the end clears it; `nothing`, a failure and the same track
   that leaves the bar ended keep it. The same track with more than 5 s left (news) clears it too.

Tests (the five behaviour tests fail against the first build's store; the cancel tests pin that no follow-up goes
out): the follow-up fires once, at exactly the remaining time plus 1 s (5 s left: nothing at 5.999 s, the question at
6 s), and applies the next track; a same-track follow-up answer stays ended with no further request in the next minute;
the follow-up finding it at 0:01 plays it; 5.001 s left plays on at once; paused with 40 s left stays ended; blur, and
blur then focus with its own question, ask no follow-up; play on the ended bar asks none; destroying the store clears
its timeout; the seek across the end plays on at `to` plus the time since it was sent and drops the end's answer; an
error goes when the end's answer replaces the track. The "30 seconds later" test now runs the worst case: the end's
question, its one follow-up (same track again), then a minute without a request. The episode test "still names the
episode" uses a paused answer (title-based sameness, no follow-up).

## Proof so far (fast checks, first build)

- Web: `make fe-test` 539 tests pass (player specs 148); `make fe-lint` clean; `make fe-build` (strict build, spec and
  e2e type checks) clean; `make docs-check`: 23 diagrams parse.
- Stryker (`make fe-mutation INFECTION_BASE=5fb1cd8`): `player.store.ts` 288 mutants, 100% (two survivors in the first
  run, both killed by the tests *another release with the same title* and *an empty bar*); no screen component changed.
- No backend change, so no PHPUnit, PHPStan or Infection run in this slice's loop; e2e not changed (no flow lets a track
  run out). The full run comes on request.

## Full run (on `777e33e`, the review fixes; this log commit changes only this file)

- `make quality INFECTION_BASE=5fb1cd8`: PHPStan max no errors; PHPUnit 1129 tests OK; CRAP: all 847 methods below
  10; Infection: no changed PHP since `5fb1cd8`, nothing to mutate; `ng lint` clean; strict build and type checks clean;
  Vitest 548 tests pass; Stryker `player.store.ts` 325 mutants, 100% (no screen component changed, nothing reported);
  docs check: 23 diagrams parse. Exit 0.
- `make test`: PHPUnit 1129 OK, Behat 16 scenarios (72 steps) passed, Vitest 548 passed.
- `make e2e`: 3 passed (first login; select, choose a candidate, insert; play, lose focus, get it back).
