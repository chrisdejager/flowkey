# P2 — Play goes on where Spotify paused

Log of slice P2 of the follow-up player sync (`../11-followup-player-sync.md`, Gates 1–4 approved), built in autopilot
in the git worktree `../flowkey-slice` on `slice/player-sync`, from `68b8eac` (P1 done).

## What was built

1. **Spotify adapter** (test first, `SpotifyPlayerTest`). `Player::resume()`; `SpotifyPlayer::resume()` is one `PUT
   me/player/play` without a body, so Spotify goes on in its own context and queue (an album, a playlist Flowkey does
   not know). A refusal with reason `NO_ACTIVE_DEVICE` is `NoActiveDevice`, as for pause and seek: no wake-up (Gate 3,
   *Least confident* 1).
2. **Fake player** (`FakePlayerTest`). `FakePlayer::resume()` logs `fake_player.resume`, is refused without an active
   device like every command, and plays again from where it paused (`FakePlayerState::resumedAt`: the position at that
   moment, playing, the clock counting on; while it plays already it plays on without a jump; before anything was
   played it keeps nothing playing). The stored array's shape is unchanged, so `FakePlayerState::VERSION` stays 1.
3. **The command** (`PlayTest`). `POST /api/commands/resume` → `ResumeController` → `Resume` + `ResumeHandler` on the
   command bus (no payload, 204; `409 no_active_device`). The Playback error map is unchanged.
4. **Web** (`player.store.spec.ts`, `player-bar.component.spec.ts`). `FlowkeyApi.resume()`. `PlayerStore.toggle()`:
   playing → `pause`; paused → `resume` (private `resume(track)`: the bar counts on from where it paused, from the
   moment the request was sent; refused, it stays paused with the error, as the other commands); stopped or ended →
   `play` with the track from 0:00, in its playlist when it has one, as today.
5. **Docs**: `docs/architecture.md` (the domain map, `SpotifyPlayer`'s resume, the endpoint row, the player bar's
   toggle, the fake player), `docs/debugging.md` (`fake_player.resume`), `docs/spec.md` (the sync table and the
   Playback row).

## Decisions and deviations from Gate 3

- **No `ResumeTest`**: the API test plan names one; the resume cases went into the existing `PlayTest` (pause, seek
  and resume answer 204, resume plays on from where it paused, `409` without an active device), which already covers
  the sibling commands with the same data providers.
- **No wake-up in resume**, as Gate 3 has it (*Least confident* 1): a paused bar whose device went away gets
  `no_active_device`, and the bar shows the alert with its "Open … in Spotify" link. Cost to change: the same
  `deviceToWake()` retry as play, one `catch` in `SpotifyPlayer::resume()`.
- **A stopped bar plays from 0:00**: the plan says "play with the track and position as today". A stopped bar is always
  at 0:00 (nothing in Flowkey moves a stopped bar's position), so `toggle()` now calls `play(track)` for stopped and
  ended alike; the old `state === 'ended' ? 0 : positionMs()` was an equivalent mutant Stryker could not kill.
- **The synced track still keeps the bar's `playlistId` for the same track** (P1): after a resume it is no longer used
  for paused → play, but it is for play again once the track ended or stopped; the spec now proves that path.

## Known gaps

- **No special 403 for resume**: pause treats a 403 as "already paused"; a play without a body while Spotify already
  plays could answer 403 too. Not in the plan and not seen; focus back syncs the bar first, so the bar is rarely paused
  while Spotify plays. Left as a refusal (the bar's generic error). Accepted by the orchestrator after reading P2.

## Proof so far (fast checks)

- PHPUnit `SpotifyPlayerTest|FakePlayerTest|PlayTest`: red first (route 404, missing method), then 58 tests OK;
  `Playback|Spotify`: 293 tests OK. PHPStan max: no errors (the stub in `GetPlayerControllerTest` gained `resume()`).
- Infection on `SpotifyPlayer`, `FakePlayer`, `FakePlayerState`, `Resume`, `ResumeHandler`, `ResumeController` with
  their tests: 138 mutants, 138 killed, MSI 100%.
- Web: 499 tests pass; `ng lint` and strict `ng build` clean. Stryker on the changed logic (`player.store.ts`,
  `flowkey-api.ts`): first run 1 survivor (the equivalent condition above, removed), then 338 mutants, 100%.
- Mermaid: 23 diagrams parse.

## Full run (2026-12-26, on `8c02901`; only this log changed after it)

The orchestrator read P2 without fixes. Then:

- `make quality INFECTION_BASE=68b8eac`: green. PHPStan max no errors; PHPUnit 1106 tests OK; CRAP all 837 methods
  below 10; Infection on the 7 changed files 138 mutants, 138 killed, MSI 100%; Behat 16/16; strict build, typed lint,
  499 Vitest tests; Stryker logic (`player.store.ts`, `flowkey-api.ts`) 338 mutants, 100%; Mermaid 23 diagrams parse.
- `make test`: green (PHPUnit 1106, Behat 16 scenarios, Vitest 499).
- `make e2e`: green, 3 passed.
- Reported, not failing: none (no screen component changed).
