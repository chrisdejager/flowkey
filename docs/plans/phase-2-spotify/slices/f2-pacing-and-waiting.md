# Follow-up slice F2 — Pacing and waiting

Log of slice 2 of the follow-up plan [05-followup-large-libraries.md](../05-followup-large-libraries.md) (approved by
the maintainer on 2026-12-19, built in autopilot). Why: a read of 10,000 playlists sent its calls to Spotify back to back, met a
`429` with a `Retry-After` far over a minute and failed at once; every "Refresh" then queued a read that failed on its
first call. Built in the git worktree `../flowkey-slice` on `phase-2-spotify/large-libraries` (started as
`phase-2-spotify/f2-pacing-and-waiting` from `claude/modest-davinci-uerrrt` at `8671a8e`, renamed when the maintainer decided
that F2–F4 share one branch and one pull request).

## What changed

Backend (`api/`):

- **`CallPacer`** (`App\Spotify`), a collaborator of `SpotifyApi`: right before every request to the Web API (every
  page of a list, a change, a player command, the retry after a `401`) it waits until at least
  `SPOTIFY_CALL_INTERVAL_MS` has passed since the last request of the process. It waits on Symfony's
  `ClockInterface::sleep()`, so tests run on a clock that moves on instead (`tests/Support/SleepingClock.php`, a
  `MockClock` that keeps every wait). A call the block holds back (`SpotifyBlock`, F1) waits for nothing: the block is
  checked before the pacer. Wiring: `config/services.yaml` (`%env(int:SPOTIFY_CALL_INTERVAL_MS)%`), `api/.env` 0 (php
  and tests), `compose.yaml` worker `1000`, `compose.deploy.yml` worker `${SPOTIFY_CALL_INTERVAL_MS:-1000}`.
- **`LibraryRead` state `waiting`**: `waitUntil(resumesAt, now)` (only from `running`), `resumesAt()`, `started()` from
  `waiting` goes back to `running` (its first start kept) and clears `resumesAt`, `failed()` clears it too.
  `hasStalled()` counts a waiting read from `resumes_at`, so it stalls only `STALLS_AFTER_SECONDS` after that moment.
  `done()` and `waitUntil()` refuse a read that is not running ("is not running", was "has not started").
- **`CommandBus::dispatchAfter(command, seconds)`**: `MessengerCommandBus` adds a `DelayStamp` (a delay already past
  is none); the Doctrine transport stores it as `available_at`, so the worker is free meanwhile.
- **`ReadLibraryHandler`**: a `SourceBusy` over `PlaylistIndexSync::MAX_WAIT_SECONDS` (one the step did not wait out)
  no longer fails the read: in one transaction the read waits until `retryAt` (else now plus its seconds, rounded up
  to a whole second) and its next `ReadLibrary` goes on the transport delayed until then; the step ends quietly (no
  exception for Messenger) and logs `library_read.waiting` (warning: `read`, `user`, `resumes_at`). A shorter busy is
  still waited out in the step; three waits still fail it as `source_busy`.
- **Migration `Version20261219000002`**: `sync_run.resumes_at`, the state check with `waiting`, a check that
  `resumes_at` is set exactly when waiting, and `sync_run_active` with `waiting`, so "Refresh" and a login during a
  wait queue nothing new (`DoctrineLibraryReadRepository::active()` likewise). Down: a waiting read goes back to
  `running`.
- **`GET /api/sync`**: `state` can be `waiting`, and `resumesAt` (ISO 8601, UTC, `…Z` like `finishedAt`) is set for a
  waiting read; a waiting read stalled shows as `failed` / `stalled` without `resumesAt`.
- **The fake source's busy mode**: `FakeSourceState::$busyUntil` (in its JSON file, shared by php and the worker; a
  state saved before has none), set by `bin/console flowkey:fake-source:busy <seconds>` (0 ends it; `make fixtures`
  resets it). Until then every call of `FakeMusicSource` is `SourceBusy` with the seconds left and that `retryAt`
  (`fake_source.busy` with `until`), as while Spotify blocks the app. `FakeMusicSource` now reads a clock
  (`busyNext`'s wait was computed with `time()`).

Frontend (`web/`):

- `api/source-busy.ts`: `waitingText(read)`: "Spotify asks Flowkey to wait; reading goes on at 14:30." for a waiting
  read with `resumesAt` (the time formatting of F1's `limitedText`: the DJ's local time, rounded up to the minute, the
  date when not today), else null.
- `IndexStore` follows a `waiting` read as one on its way (the Refresh button stays off). The header (`app.ts`) shows the
  waiting text in place of "Reading N of M playlists", with the progress bar; the reading screen keeps its counts and
  adds the waiting text under them (`.waiting`, minimal, as F4 removes the screen). `LibraryReadStatus` has `waiting`
  and `resumesAt`.

Docs: `docs/architecture.md` (worker and Spotify adapter bullets, `GET /api/sync`, `refresh-index`, the ERD's
`sync_run`, indexes and stalling, the first-read sequence diagram with the wait, logs, the fake's busy mode),
`docs/debugging.md` (*A read that waits*: log, database, `messenger_messages`, trying it on fakes; *Pacing*),
`docs/deploy.md` (the worker's `SPOTIFY_CALL_INTERVAL_MS` and where to tune it), `00-status.md`.

## Trying it

Locally or on a preview (fakes): `docker compose exec php bin/console flowkey:fake-source:busy 120` (preview:
`docker compose -p flowkey-preview exec php …`), then "Refresh" in the header. The read's first call meets the busy
source; the header says "Spotify asks Flowkey to wait; reading goes on at HH:MM." (two minutes on), an insert or a play
meanwhile says "Spotify is limiting Flowkey right now; try again after HH:MM.", and at that moment the worker reads on
by itself. Tried in the worktree's dev stack: `GET /api/sync` gave `waiting` with `resumesAt`, `messenger_messages` one
row with `available_at` at that moment, and the read went on and ended `done` after it.

## Decisions

- **A long `SourceBusy` without `retryAt`** resumes at now plus its `retryAfterSeconds`, rounded up to a whole second
  (as F1 rounds every moment). In practice every long one has a `retryAt` (F1 sets it for each `429` and each `5xx`
  with a `Retry-After`); a `5xx` without one is 1 s and never long.
- **Only a wait the step does not wait out pauses the read.** A source still busy after three short waits fails as
  before (`source_busy`), as the plan names only the long `Retry-After`.
- **The pause and its delayed step commit together** (`Transaction`, as `QueueLibraryReadHandler` does), so a waiting
  read always has its step on the way; if the step is lost anyway, the read stalls 10 minutes after `resumes_at` and
  the next "Refresh" takes it over.
- **The delay is rounded up**, so the step never comes before the moment (at most a second late).
- **The pacer works per process** (the worker's one `CallPacer` service): only the worker reads, and it is one replica.
  Its wait is `usleep`, which a handled stop signal can cut short: at worst one call a little early. `duration_ms` of
  `spotify.call` does not include the wait.
- **`library_read.waiting` is a warning**: a read paused by Spotify is something to notice in the logs, like
  `login_required`.
- **A step that comes before `resumes_at` does nothing** (review of F2): a redelivery after the worker died between
  the pause's commit and the ack would otherwise meet the block and queue a second delayed step, two chains of steps
  for one read. `LibraryRead::waitsStill(now)` tells; it logs `library_read.early_step` (info).
- **The block is checked again after a paced wait** (review of F2): php can record a block while the worker waits its
  interval; the first check stays before the pacer, so a held-back call waits for nothing.
- **The busy mode is a moment in the fake's state, not a count of calls**: it is shared by php and the worker (as
  Spotify's block is), survives the dev worker's restart after every message, and needs no timing: switch it on, then
  "Refresh".
- **`waitingText` takes the read or null**, so the components need no null check of their own (a screen mutant
  survived on it).

## Deviations from the plan

- The plan names the column `library_read.resumes_at`; the table is `sync_run` (the `LibraryRead` aggregate), so it is
  `sync_run.resumes_at`.
- `compose.deploy.yml` sets the worker's interval from the repo's shared `.env` with a default of 1000
  (`${SPOTIFY_CALL_INTERVAL_MS:-1000}`), so it can be tuned without a commit, as the plan wants ("a setting, so it can
  be tuned once `Retry-After` is in the logs").
- A console command (`flowkey:fake-source:busy`) switches the fake's busy mode, rather than an env var: see
  *Decisions*.
- `ReadState::Waiting` makes `done()`'s refusal say "is not running" instead of "has not started".
- `CallPacer` waits on Symfony's `ClockInterface::sleep()` (`tests/Support/SleepingClock.php` in tests) instead of the
  plan's `Sleeper` port: `Sleeper` waits whole seconds and belongs to `Library`'s application layer, the pacer needs
  milliseconds in the Spotify adapter.

## Known gaps

- The `/reading` screen's waiting line sits inside `@if (total !== null)`, so a read Spotify blocks while it is still
  listing shows only "Listing your playlists…" there (the header says it). Not fixed (orchestrator, review of F2): F4
  removes this screen on the same branch.

- The header and the reading screen poll `GET /api/sync` every 2 s during a wait that can last hours (as they do during
  any read). Fine for one DJ; F4 reworks the header's polling.
- A read paused while F3 is not built yet still lists all the DJ's playlists again on its next step (F3 removes that).

## Proof

Test first throughout. New and changed tests: `CallPacerTest` (first call, the rest of the interval, after the
interval, no interval), `SpotifyApiTest` (the interval over pages and every kind of call; no wait for a call the block
holds back), `LibraryReadTest` (waiting, back to running, stalling from `resumes_at`, failed clears it, refusals),
`DoctrineLibraryReadRepositoryTest` (saved with its moment, active, a second read not stored), `MessengerCommandBusTest`
(`DelayStamp`, a past delay, failure unwrapped), `ReadLibraryHandlerTest` (a long wait pauses the read with a delayed
step and the log line, the fallback moment, a short wait does not pause, the delayed step reads on), `LibraryReadsTest`
(Refresh and login during a wait, take-over 10 minutes after `resumes_at`); after the review also
`ReadLibraryHandlerTest` (an early step does nothing), `SpotifyApiTest` (a block recorded during a paced wait holds the
call back), `LibraryReadTest` (`waitsStill`), `CallPacerTest` (whether it waited), `LibraryReadTest` and `RefreshIndexTest`
(API: `resumesAt`), `FakeSourceStateTest`, `StoresTest`, `FakeMusicSourceTest` (the busy mode on every call),
`FixtureCommandsTest` (the busy command), `WaitingReadsMigrationTest` (one read on its way, the check on `resumes_at`,
taken back: waiting goes back to running; it found that `down()` left `resumes_at` set); Vitest `source-busy.spec.ts` (`waitingText`), `index.store.spec.ts`,
`app.spec.ts` (the header's waiting text), `reading-page.component.spec.ts`.

Fast checks during the slice: PHPUnit green, PHPStan max clean, CRAP all below 10, Infection 100% MSI on the changed
files (498 mutants), Vitest 441, ng build and lint clean, Stryker logic 100%, screens' changed lines all killed. The full
run on the final commit is in the report to the orchestrator.
