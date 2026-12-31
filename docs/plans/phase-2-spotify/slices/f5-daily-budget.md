# Follow-up slice F5 — Daily call budget for reads

Log of slice F5, the plan addition [06-followup-daily-budget.md](../06-followup-daily-budget.md) to the follow-up plan
[05-followup-large-libraries.md](../05-followup-large-libraries.md) (approved by the maintainer on 2026-12-19, built in
autopilot). Why: Spotify's limit turned out to be a quota per 24 hours per app (`429 QUOTA_EXCEEDED`,
`retry_after: 73503`, blocked until exactly 24 hours after the day's first call; about 850 calls used). F2's pacing per
second does not protect a daily quota. The maintainer: a 24-hour window; reads stop when all calls to Spotify in the last 24
hours reach 600; the DJ's own use is never held back by the budget. Built in the git worktree `../flowkey-slice` on
`phase-2-spotify/large-libraries`, after F1–F4.

## What changed

Backend (`api/`):

- **`CallBudget`** (`Shared\Infrastructure`, next to `CallPacer`, as the fake source uses it too): the rolling window
  of 24 hours (`WINDOW_SECONDS`) over every call to the source. `called()` records a call; `check($call)` refuses a
  library read's call while the window holds `$readCeiling` calls or more, with **`ReadBudgetUsed`**
  (`Shared\Application`, a `SourceBusy`) whose `retryAt` is the moment the window has room for `$resumeMargin` calls
  again (review: hysteresis; rounded up to a whole second) and logs `read_budget.full` (`call`, `calls_in_window`, `ceiling`,
  `room_at`); the DJ's own calls pass. `callsInWindow()` for the log; `fill($seconds)` for trying it (below). The
  ceiling is at least one call, the margin 1 up to the ceiling. Counting is best effort (review): a record that fails
  logs `read_budget.count_failed` (warning) and the call goes on, as Spotify may have applied the DJ's change by then.
- **Storage**: port `SourceCalls` (`record(at, forgetBefore, calls)`, `countSince`, `newestSince(since, n)`),
  `DbalSourceCalls` on table **`source_call`** (`called_at timestamptz`, indexed; migration `Version20261219000005`).
  A record deletes the rows that left the window, then inserts (two statements per call: fine at a call a second);
  moments are stored to the microsecond (Doctrine's `datetimetz` type drops them). Tests empty the table with the rest
  (`tests/Support/Database.php`); unit tests use `tests/Support/InMemorySourceCalls.php`. A record is its own
  transaction (a savepoint inside the DJ's command's), so a failed one leaves their command's transaction usable.
- **`SpotifyApi`**: checks the budget right after the block (before the DJ's token, so a refused read refreshes nothing)
  and counts every request it sends right after its answer (the retry after a `401` too; not a call the block holds
  back, which is never sent). Of a paged list (`entries`: items, Liked songs) only the first page is checked (review):
  a list a read started finishes past the ceiling. **`SpotifyBlock`**: `spotify.blocked` gets `calls_in_window`.
- **Which calls are a read's**: `ActingUser::actAsLibraryRead(user)` (and `readsLibrary()`), set by
  `ReadLibraryHandler` for each step instead of `actAs`, and by `flowkey:library:read`; `forget()` and `actAs()` clear
  it. `CallBudget` asks it.
- **`ReadLibraryHandler`**: a `ReadBudgetUsed` pauses the read as F2's long `SourceBusy` does, with the reason,
  however soon the window has room: `PlaylistIndexSync::patiently` never waits it out in the step (review). A full
  budget never fails a read.
  `library_read.waiting` gets `reason` (`source_busy` or `budget`).
- **`LibraryRead`**: `WaitReason` (domain enum: `SourceBusy`, `Budget`), `waitUntil(resumesAt, reason, now)`,
  `waitReason()`, cleared with `resumesAt`. Migration `Version20261219000006`: `sync_run.wait_reason`
  (`sync_run_wait_reason_known`: one of the two; `sync_run_wait_reason_check`: set exactly when waiting); a read
  waiting when it runs gets `source_busy`. Down: the column goes.
- **`GET /api/sync`**: `waitReason` (`source_busy`, `budget`, or null; null for a stalled waiting read too).
- **The fake music source counts the same way** (the fake player does not): `FakeMusicSource` takes an optional `CallBudget` (wired in
  `services.yaml`): every call is counted, a read's call (playlists, items, Liked songs, in a read's acting context)
  is held back at the ceiling, in `SpotifyApi`'s order (refused as asked, budget, pace, count).
- **`bin/console flowkey:read-budget:fill <seconds>`** (1 to 86400): fills the window up to the ceiling with calls
  that leave it after that many seconds, so the next read waits for the budget until then. Refused unless
  `FLOWKEY_SOURCE=fake` (review).
- Wiring: `SPOTIFY_READ_CEILING` (600) and `SPOTIFY_READ_RESUME_MARGIN` (50) in `api/.env`, `services.yaml`
  (`CallBudget`, `SourceCalls`, the fill command's `FLOWKEY_SOURCE`), `compose.deploy.yml` in the php environment
  anchor, so **php and the worker both** get `${SPOTIFY_READ_CEILING:-600}` and `${SPOTIFY_READ_RESUME_MARGIN:-50}`
  from the server's shared `.env`.

Frontend (`web/`): `LibraryReadStatus.waitReason`; `waitingText` says "Daily Spotify budget used; reading goes on at
HH:MM." for `budget` (the date when not today, F1's time formatting), F2's text otherwise.

Docs: `docs/architecture.md` (worker bullet, Spotify adapter, `GET /api/sync`, the ERD's `sync_run.wait_reason`,
`source_call`, the read's sequence diagram, logs, the fake source), `docs/debugging.md` (*The daily budget*: the log,
the window in the database, the real quota from `calls_in_window`, changing the ceiling on the server, trying it on
fakes; `wait_reason` and `reason` in *A read that waits*), `docs/deploy.md` (`SPOTIFY_READ_CEILING`, `SPOTIFY_READ_RESUME_MARGIN`),
`docs/glossary.md` (*Daily budget*, *Acting user*, *Library read*), `docs/design.md` (the header's waiting texts),
`00-status.md`.

## Trying it

Locally or on a preview (fakes): `docker compose exec php bin/console flowkey:read-budget:fill 150`, then "Refresh".
The read's first call meets the full window: the header says "Daily Spotify budget used; reading goes on at HH:MM."
(two and a half minutes on), the DJ's insert or play meanwhile go on, and at that moment the worker reads on by itself,
also when that is under a minute away. Tried in the worktree's dev stack before the review: `fill 90` and Refresh
logged `read_budget.full`, and the read ended `done`; `fill 150` gave `GET /api/sync`
`waiting` with `resumesAt` and `waitReason: budget`, and `messenger_messages` one row with `available_at` then.

## Decisions

- **A flag on the acting context marks a read's calls** (`ActingUser::actAsLibraryRead`), as the plan suggests. The
  acting user is already set by the read's step for whom it acts and forgotten in the step's `finally`; one more fact
  on it marks every call the step makes, through `SpotifyApi` and the fake alike, with no new service and no static.
  The alternative, a separate `SpotifyApi` entry point for reads, would need a second `SpotifyApi`, `SpotifyMusicSource`,
  `FakeMusicSource` and `PlaylistIndexSync` wired for `ReadLibraryHandler` (the same `items()` serves a playlist's
  refresh), and a fake set up in a test (`busyNext`) would be the other instance.
- **`ReadBudgetUsed` is a `SourceBusy`** (so `SourceBusy` is no longer `final`): every place that waits for a busy
  source waits for it the same way, and the type tells the reason with a guaranteed `retryAt`.
- **Hysteresis: a refused read goes on once the window has room for `SPOTIFY_READ_RESUME_MARGIN` (50) calls**
  (orchestrator's decision after the review, reversible). Room from the first call that leaves would wake the read for
  every call that leaves on the second day (yesterday's read went at a call a second), and the header would flap. The
  moment is when only the newest `ceiling − margin` calls are left (`newestSince(since, ceiling − margin + 1)`), so it
  also covers the DJ's own calls having taken the window above the ceiling. The refusal itself stays at the ceiling.
- **A started list finishes** (orchestrator's decision after the review, reversible): `SpotifyApi::entries` checks the
  budget before its first page only. Refused part-way, a list (Liked songs at 50 a page, a playlist over 100 items)
  started again from page 1 on every try (`PlaylistIndexSync::patiently` repeats the whole call), used up the room it
  got and might never finish. Its further pages still count, are paced and are held by Spotify's block.
- **A full budget is never waited out in the step** (review): `ReadBudgetUsed` goes straight to F2's queue wait
  (`waiting`, reason `budget`), so it never fails a read either.
- **A read's own overshoot is small**: the rest of one list, plus one call because count and send are not one
  transaction (one worker). The DJ's own calls are never held back, so they can take the window well past the ceiling;
  that is what the room above it is for. No lock per call.
- **Counting is best effort** (review): Spotify has answered, and may have applied the DJ's change, by the time a call
  is counted; a failed count is logged (`read_budget.count_failed`) and the window counts one too few.
- **The fake music source counts every call and holds back a read's**, as Spotify would; a console command reaches the ceiling
  (rather than a low ceiling on a preview), as F2's `flowkey:fake-source:busy` plays the block: no timing, and it works
  in a shared preview without a redeploy. It refuses anywhere but on the fake source (review): on `main` it would fill
  the real window.
- **php and the worker both get the ceiling** from the server's shared `.env`: only the worker's reads and php's
  `flowkey:library:read` use it, and one value for both avoids a console read with a different ceiling.

## Deviations from the plan

- The plan's `retryAt` is "the moment the oldest counted call leaves the window"; it is the moment the window has room
  for the resume margin (*Decisions*, review), a new setting `SPOTIFY_READ_RESUME_MARGIN`.
- The plan has a read ask for room "before each call"; the further pages of a list it started are not checked
  (*Decisions*, review).
- Log lines the plan does not name: `read_budget.full` (when a read's call is held back) and
  `read_budget.count_failed`; `spotify.blocked` gets `calls_in_window` and `library_read.waiting` its reason as planned.
- A full budget is not waited out in the step (F2 waits out a short `SourceBusy` up to three times) and never fails a
  read.
- `flowkey:read-budget:fill`, a console command, is how the ceiling is reached on fakes (one of the plan's two options).
- Gate 3 (`03-program-design.md`) shows `SourceBusy` as `final`; it is not any more, for `ReadBudgetUsed`.

## Known gaps

- The login's profile call (`GET /v1/me` in `SpotifyIdentityProvider`, one per login) is Web API but does not go
  through `SpotifyApi`, so it is not counted: `calls_in_window` is short by the logins of the last 24 hours.
- Spotify's own count may differ from ours (whether it counts a `429`, the window's exact start); `calls_in_window` on
  the next block tells, and the ceiling is a setting.

## Proof

Test first throughout. New and changed tests: `CallBudgetTest` (the window with a mock clock: counting, the call that
leaves at exactly 24 hours, pruning, room under the ceiling, the moment of room at and above the ceiling, the DJ's calls
never refused, `fill`, the ceiling's minimum), `DbalSourceCallsTest` (integration: count, n-th newest to the
microsecond, pruning, the test reset), `ActingUserTest`, `SpotifyApiTest` (every request counts, the `401` retry too,
not a held-back call; a read's call under the ceiling and at it without a request; no token refresh at the ceiling;
their calls above the ceiling), `SpotifyBlockTest` (`calls_in_window`), `FakeMusicSourceTest` (every call counts, a
read's call at the ceiling waits uncounted), `ReadLibraryHandlerTest` (a read at the ceiling waits with reason
`budget` and the right `resumes_at`, through the real acting context), `LibraryReadTest`,
`DoctrineLibraryReadRepositoryTest`, `WaitReasonMigrationTest`, `LibraryReadTest` (API: `waitReason`),
`ReadBudgetFillCommandTest`. After the review: `CallBudgetTest` (room for the margin, a read still calls in the
margin, the margin's bounds, a failed count logged), `SpotifyApiTest` (a list started under the ceiling finishes past
it; a change is not failed by a failed count), `ReadLibraryHandlerTest` (a full budget is never waited out in the
step), `DbalSourceCallsTest` (a failed record leaves the DJ's command's transaction usable), `ReadBudgetFillCommandTest`
(refused off the fake source); Vitest `source-busy.spec.ts` (the budget text) and `app.spec.ts` (the
header's budget text).

Fast checks during the slice: PHPUnit 1,001 green, PHPStan max clean, CRAP all below 10, Infection 100% MSI on the
changed files (473 mutants), Vitest 462, lint clean, Mermaid parses. The full run on the final commit is in the report
to the orchestrator.
