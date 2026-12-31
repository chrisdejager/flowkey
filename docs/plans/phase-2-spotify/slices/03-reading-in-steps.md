# Slice 3 — Reading in steps, with progress

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`; plan in `../04-slices.md`, entry 3.
Spec: the behaviour rules of `../01-product.md` on the first read ("the waiting screen shows how many playlists are
done; closing the page does not stop it") and "Refresh" ("the DJ can keep working meanwhile"); mockup
`../mockups/first-sync.html`. Every test runs on fakes; no test calls Spotify. Built in the git worktree
`../flowkey-slice` on `slice/03-reading-in-steps` (`docs/debugging.md`, *A slice in a git worktree*).

- [x] 3a. A read keeps its progress and when it last moved; a stalled read is taken over (slice 1 review, item 4).
  `LibraryRead` gets `playlistsTotal` (null until a step listed the DJ's playlists), `playlistsDone`, `likedSongsDone`
  and `updatedAt` (set at `queued`, every `started`, every progress call, `done` and `failed`): `listed(n, now)` sets
  the total and keeps the count at most n (the DJ deleted a playlist meanwhile), `playlistsRead(count, now)` keeps the
  maximum, capped at the total (a next step walks the read playlists again, unchanged), `likedSongsRead(now)`; a
  finished read refuses all three (`ReadFinished`). `hasStalled(now)`: queued or running and not moved for more than
  `STALLS_AFTER_SECONDS` (600: longer than a step with its waits and than the transport's 5-minute
  `redeliver_timeout`). Migration `Version20261216000001`: `playlists_total`, `playlists_done`, `liked_songs_done`,
  `updated_at` (filled from the last state change for older rows), checks `playlists_done <= coalesce(playlists_total,
  0)`. `LibraryReadRepository::active(user)`. `QueueLibraryReadHandler`: when another read is on its way and has
  stalled, it is marked `failed` with `error = stalled` (`library_read.taken_over`, a warning) and the new read is
  queued in the same transaction; another request that took it over first wins (the second insert is a no-op).
  Tests: `LibraryReadTest` (progress, the count only forward and never past the total, a finished read takes no
  progress, the 600 s boundary, queued stalls too, finished never), `DoctrineLibraryReadRepositoryTest` (progress
  round trip, `active`), `LibraryReadsTest` (9 minutes: no-op; 11 minutes: taken over, two messages; the old message
  does nothing and the new read reads the library).
- [x] 3b. Reading in steps. `PlaylistIndexSync::readStep(user, ReadProgress, until): bool` lists the DJ's playlists
  (`listed`), walks them in order, skipping the current ones, reads the changed ones and reports
  `playlistsRead(n)` after each playlist's own transaction; it stops at the deadline only once it has read something
  anew, after the playlist it is on, so every step moves on (a re-walk of read playlists never stops it), and stops
  before their Liked songs the same way; the last step reads Liked songs (`likedSongsRead`) and the fill, and answers
  true. `syncAll` stays for the console's foreground read (`NoReadProgress`), on the same walk without a deadline.
  A busy source (`SourceBusy`) is waited out in a read through the new port `Sleeper` (`SystemSleeper`: `sleep()`):
  its `Retry-After`, at most three times per call (`playlists`, `items`, `likedSongs`), never more than 60 s at once
  (`index.source_busy` with `retry_after`, `wait`), then `SourceBusy` goes on. `syncOne` (the DJ's request) does not
  wait. `ReadLibraryHandler` runs one step: `started`, `readStep` with a deadline of `$stepSeconds` (60) and a
  `LibraryReadProgress` that loads the read, moves it and saves it per report (the unit of work is cleared per
  playlist), then queues the next `ReadLibrary` for the run (`library_read.step`: playlists done of all, Liked songs)
  or marks it done (`library_read.done`: trigger, playlists, seconds). A failing step marks the run `failed` with
  `source_busy` (`SourceBusy`) or `source_error` and goes on to Messenger; a read finished while its step ran (taken
  over as stalled) lets the step end quietly (`library_read.taken_over`), also when that happened after its last
  progress. `GET /api/sync` adds `playlistsDone`, `playlistsTotal`, `likedSongs`, and shows a stalled read as
  `failed` / `stalled`, so the screens offer "Try again", whose request takes it over. Tests:
  `PlaylistIndexSyncStepsTest` (one step before the deadline; past it one playlist anew per step and the walk past the
  read ones; the deadline reached exactly; steps end with the same index as one whole read; busy waited out per call
  and logged; a fourth busy stops the read; a wait over a minute is not waited; `syncOne` does not wait),
  `ReadLibraryHandlerTest` (progress written and the next step queued; the steps until done, with the log lines; a
  step of a minute reads a small library at once; a step taken up again after its worker died; `source_busy`; taken
  over during a step and after its last progress), `LibraryReadTest` (API: progress, total unknown, stalled shows
  failed, 590 s still as it is, a finished read as it ended), `RefreshIndexTest` +, `SystemSleeperTest`.
  On the dev stack: the fake library (158 playlists) from an empty index in one step of 3 s; a read left `queued` by a
  worker that failed it before the handler ran showed `failed` / `stalled` after 10 minutes, and "Refresh" took it
  over and read the library.
- [x] 3c. The screens. The reading screen shows a progress bar (`aria-label="Playlists read"`) and "612 of 1,503
  playlists" with "Liked songs: to do" / "done" (`aria-live="polite"`), a bar without a value and "Listing your
  playlists…" until the DJ's playlists are listed, as the mockup, in place of the spinner. `IndexStore.read` is the
  latest answer of the read a refresh follows (null otherwise), and `IndexStore.load()` follows a read already on its
  way when the app loads (after a reload); the header shows "Reading 612 of 1,503 playlists" with a 96px
  bar (or "Reading your library…") between `Labels` and `Refresh` while the DJ keeps working. Tests:
  `reading-page.component.spec.ts` (numbers and bar, every 2 s; no value before the listing and before the first
  answer; the bar gone on a failure), `index.store.spec.ts` + (`read` follows, null before and after),
  `app.spec.ts` + (the header's progress). Screenshots of both on the dev stack checked against the mockup.
- [x] 3d. Docs: `docs/architecture.md` (the read in steps, the busy waits, a deploy pauses a read, `sync_run`'s new
  columns, the stalled rule, `GET /api/sync`, the flow diagram, the log lines), `docs/debugging.md` (step and
  `taken_over` lines, the progress in `sync_run`, `index.source_busy`, a worker waiting when a constructor changed),
  `docs/design.md` (reading screen and header progress), `docs/glossary.md` (step, stalled), `compose.deploy.yml` (the
  worker's comment: what a deploy does to a read).

## Decisions

- **Progress as a position, not a counter.** Every step lists the playlists again (Gate 3) and walks past the ones
  read before, so a step reports "the first n of the listing are read" and the run keeps the maximum. A counter
  (Gate 3's `playlistDone()`) would count the walked-past playlists again in every step.
- **A step stops only after it read something anew.** Checking the deadline after every playlist, read or not, could
  leave a step that only walks past read playlists and stops: a read that never ends. So the deadline counts once a
  playlist was added or changed in this step; a step past its deadline still finishes the playlist it began.
- **A stalled read shows as failed in `GET /api/sync`.** A read whose message is gone never moves again, and the
  screens follow it forever; shown as `failed` / `stalled`, the reading screen offers "Try again" and the header's
  Refresh is free, and either request takes it over. The row itself changes only when a request takes it over.
- **At most 60 s per wait.** Spotify can answer `429` with a `Retry-After` of hours; the worker would then sleep through
  them, holding every other read. Above 60 s the read fails `source_busy` at once, and "Refresh" or "Try again" later
  goes on where it stopped.

## Deviations from Gate 3

- `ReadProgress` is `listed(int)`, `playlistsRead(int $count)` (a position, see *Decisions*) and `likedSongsRead()`;
  `LibraryRead`'s progress methods take the time too (`updated_at`, decided after Gate 3 in the slice 1 review) and are
  named `listed`, `playlistsRead`, `likedSongsRead`. New: `LibraryRead::hasStalled`, `STALLS_AFTER_SECONDS`,
  `LibraryReadProgress` (the handler's `ReadProgress` on the run), `NoReadProgress`, `SystemSleeper`.
- Error codes of a failed read: `source_busy` (new) and `stalled` (new) besides `source_error`; `login_required` comes
  with slice 7, as planned.
- `syncAll` stays next to `readStep`, for the console's `flowkey:library:read` and the sync tests.
- `GET /api/sync` shows a stalled read as `failed` / `stalled` (*Decisions*).
- A wait for a busy source is capped at 60 s (*Decisions*); Gate 3 has only "three waits per call".
- The reading screen's spinner is gone: the mockup has a progress bar only.

## Assumptions

- "Liked songs: to do" before they are read (the mockup shows only "done"); the DJ's Liked songs come after the
  playlists.
- Every failed read shows the same text ("Reading your library did not work." / "Could not refresh the index."), also
  `source_busy` and `stalled`: the code is in `GET /api/sync` and the logs for debugging.
- `STALLS_AFTER_SECONDS` 600 and the 60 s step are the two-way doors of Gate 2; a first read of the DJ's real library
  will show whether the step should grow (Gate 3, *Least confident* 3).

## Known gaps

- **Closed 2026-12-16** ([follow-up: pcntl](followup-pcntl.md)): the php image has `pcntl`, so the worker finishes the
  step it is on and stops; a step that outlasts `stop_grace_period` (now 120 s) is still killed and redelivered. What
  the gap was: **a deploy pauses a read for up to about 6.5 minutes, not one step.** The php image has no `pcntl`, so
  `messenger:consume` does not stop on SIGTERM between two steps: Docker kills it after `stop_grace_period` (90 s), and
  the step it was on is handed to the next worker after `redeliver_timeout` (5 minutes). The read goes on where the
  index stopped, as the slice asks ("a deploy only pauses it"). With `pcntl` in `docker/php/Dockerfile` the worker
  would stop between steps and the next one would go on at once; that is a change to the image (both stages), so a
  question for the maintainer, not taken here.
- **One worker only.** A step can run longer than the 300 s `redeliver_timeout`: up to three waits of 60 s on the
  listing, the 60 s budget, then up to three waits on each call of the last playlist. A second worker replica would
  then be handed the same step again and read the same run twice. Written in `docs/architecture.md` and at the worker
  in `compose.deploy.yml`; more workers need a longer `redeliver_timeout` or a lock per run.
- **No version on `LibraryRead`** (from before this slice), so a take-over that lands between a step's load and save
  of its run is not refused by Doctrine. The step saves only the fields it changed: a `done` over the take-over would
  leave `state = done` with `error = stalled`, which `sync_run`'s check `(state = 'failed') = (error IS NOT NULL)`
  refuses, so the step fails, finds its run finished and ends quietly; a progress write over it moves
  `playlists_done` and `updated_at` of the failed run, and the step stops at its next write. Needs a step to stand
  still for 10 minutes and then write in the same moment: very unlikely. Doctrine optimistic locking on `sync_run` (a
  `version` column) would refuse the stale write outright.
- **Phase 3: the fill in the last step has no deadline and writes no progress.** With a real key/BPM provider it can
  run for longer than 600 s, and the read then looks stalled and is taken over by the next request. Phase 3 gives the
  fill its own steps (or progress), or touches `updated_at` per batch.
- A row written by hand with sub-second timestamps (`now()` in `psql`) cannot be loaded by the ORM (`Y-m-d H:i:sO`):
  use `date_trunc('second', now())` when changing `sync_run` by hand. The application writes whole seconds.

## Review

The reviewer approved with minor findings; what was done (commits "Phase 2 slice 3, review fix: …").

1. `library_read.taken_over` logged `updated_at` after `failed()` had set it to the take-over time: it is read before
   now (test: `LibraryReadsTest::the_take_over_logs_when_the_stalled_read_last_moved`).
2. A total of 0 playlists counted as "not listed yet": both screens test `!== null` and show "0 of 0 playlists" with a
   full bar (a `progress` max of 0 does not exist). Tests in `reading-page.component.spec.ts` and `app.spec.ts`.
3. The mockup's `mono` is tabular figures: `.counts` states `font-variant-numeric: tabular-nums`; `docs/design.md`.
4. After a reload the header follows a read that is on its way: `IndexStore.load()` asks `GET /api/sync` after the
   status (tests in `index.store.spec.ts`: none on its way, none yet, an old failure shows no error, a running read
   followed to the end, no double follow with a refresh; `app.spec.ts`: the header after a reload). The gap is gone.
5. Docs: one worker replica (`docs/architecture.md`, `compose.deploy.yml`), the comment on `STALLS_AFTER_SECONDS`, and
   two known gaps (no version on `LibraryRead`; phase 3's fill without a deadline). The `pcntl` gap stays, a question
   for the maintainer.

## Proof

The first full run, on `17ed1a9`, was green (PHPUnit 659, Infection MSI 100% with 280 killed, Vitest 373, e2e 2 of
2). After the review fixes, the one full run on commit `d7de664b3250689eb5cd41add57ea77ceab1fdd6` against the slice's base `2773705` (test cache cleared
first), with no change needed:

- `make quality INFECTION_BASE=2773705`: PHPStan max no errors; PHPUnit 660 tests (6767 assertions) OK; CRAP all 576
  methods below 10; Infection on the PHP files changed in `api/src` MSI 100% (280 killed); Behat 15 scenarios, 65
  steps; strict build, typed lint ("All files pass linting"), Vitest 379; Stryker: logic (`index.store.ts`) 59
  mutants, 58 killed and 1 timeout, none survived; changed lines of screen components 1 killed, none survived;
  `make docs-check` 21 diagrams parse.
- `make e2e`: 2 of 2 flows (on fakes).
- Reported, not failing: none.
