# Follow-up slice F8 — Demo instance with a nightly reset

Log of slice F8, the plan [09-followup-demo.md](../09-followup-demo.md) (approved by the maintainer on 2026-12-21, built in
autopilot; the release workflow is F9). Why: a public demo at `demo-flowkey.example.com` on fakes with the made-up
library, which goes back to its seeded state every night. Built in the git worktree `../flowkey-slice` on
`slice/f8-demo-reset`, from `f3a4d9b`.

## What changed

- **New dependency `symfony/scheduler` 8.1.15** (approved by the maintainer, 2026-12-21: the one way Flowkey runs scheduled
  tasks). `composer.json` pins it exactly; nothing else came along. Its Flex recipe made `src/Schedule.php`, an
  example schedule: removed (the recipe stays in `symfony.lock`). `config/reference.php` shows the scheduler enabled.
- **`Shared\Infrastructure\Scheduler\DailyAt`**: a `TriggerInterface` for "every day at HH:MM on a zone's clock",
  through daylight saving time (04:00 Europe/Helsinki is 01:00 UTC in summer and 02:00 in winter). It refuses a time
  that is not `HH:MM` from 00:00 to 23:59.
- **`Account\UI\Schedule\`**: `DemoSchedule` (`#[AsSchedule('demo')]`): one `ResetDemo` at 04:00 Europe/Helsinki
  when `FLOWKEY_DEMO=true`, otherwise empty. It is stateful (`cache.app`) and catches up a missed run once
  (`processOnlyLastMissedRun`). `ResetDemo` is the message, with no fields. `ResetDemoHandler` is registered for the
  command bus in `services.yaml`, so `CommandLoggingMiddleware` logs it.
- **`Account\UI\Console\`**: `DemoReset` refuses off source `fake`, then seeds the made-up library
  (`FakeSourceSeed::madeUp`, which purges first), forgets the window of calls (as `ReadForTestDjCommand` does), reads
  Test DJ's library in the foreground (`TestDjRead`) and logs `demo.reset` (`playlists`). If the DJ's read does not end
  `done` it throws `DemoResetFailed`. `ResetDemoCommand` (`flowkey:demo:reset`) prints "The demo is back to the
  made-up library: 159 playlists read for Test DJ.", or the error with exit 1.
- **`Library\Infrastructure\Fake\FakeSourceSeed`**, taken out of `SeedFakeSourceCommand`: one rule for "a seed starts
  the fake source over" (purge, then save), with `madeUp()` and `exported($directory)`. The seed command and the reset
  both use it. One small change: an export is now imported before the purge, so a directory that cannot be read purges
  nothing.
- **`GET /api/me`** answers `demo` (`FLOWKEY_DEMO`, `%env(bool:…)%`; `api/.env` defaults to `false`).
- **Web**: `Me.demo`. When it is true the banner says "**Demo** — a made-up library. Everything you change goes back
  every night.", in place of the test-data text, with the same style and `role="note"`.
- **Compose**: the worker in `compose.deploy.yml` consumes `library_reads scheduler_demo`. The dev worker in
  `compose.yaml` does the same, so a local stack runs as the server does (the schedule stays empty unless
  `FLOWKEY_DEMO=true`). The header comment of `compose.deploy.yml` (no basic auth, the demo, which instances have a
  settings file) is updated, and so is `docker/nginx/prod.conf`'s comment.
- **Docs**:
  - `deploy.md`: the demo in the title, the intro and the diagram (host, socket, worker, dumps), the worker, the
    settings, the `environments` line; *Basic auth* became *No basic auth* (`rm …/htpasswd`); a new section *The
    demo* (environment `demo` → label `demo-flowkey`, `flowkey--demo.env`, the rule "no git branch named `demo`", the
    reset, the schedule's state across a deploy); step 4 "Basic auth off on `main`" of the Spotify list is removed;
    logs on the server; the local preview as the demo.
  - `debugging.md`: *The demo's reset* (by hand, its output and log lines, `debug:scheduler`, the local preview as the
    demo) and the worker's two transports.
  - `architecture.md`: the fit diagram (worker, edge without basic auth), the demo and the schedule, no basic auth,
    the nightly read to come as a schedule, the log lines, *External*, the cookie line, decision 11 of phase 1
    (changed in F8), and new decision 12 of phase 2 (symfony/scheduler, `DailyAt`, the alternatives).
  - `glossary.md`: *Demo*. `external/README.md`: the basic-auth row is gone and a row for the demo's settings file is
    added.
  - `AGENTS.md`: one stack line, *Scheduled tasks* (symfony/scheduler in the worker, turned on per instance by its
    environment, no cron).

## Decisions

- **The reset lives in `Account\UI\Console`, next to `TestDjRead`, not next to the purge in
  `Shared\Infrastructure\FakeData`** (the plan named FakeData and allowed a better place). The reset composes two
  contexts: Library's seed and Account's login and read for Test DJ. AGENTS.md keeps `App\Shared` for technical
  building blocks, and only UI layers compose contexts (the architecture test's rule, and F7's reason for putting
  `TestDjRead` there). The purge stays in FakeData; the reset uses it through `FakeSourceSeed`. The schedule, its
  message and its handler sit beside it in `Account\UI\Schedule`, as one more way in, like `Console` and `Http`.
- **`DailyAt` instead of `RecurringMessage::cron('0 4 * * *', …, 'Europe/Helsinki')`.** In symfony/scheduler, `cron()`
  needs `dragonmantank/cron-expression`, a second new package that was not approved. `every('1 day', from: 04:00)`
  counts seconds, so it would move an hour at each change of the clock. `DailyAt` is about 20 lines, has its own unit
  test (across both changes of the clock) and does what `0 4 * * *` in Europe/Helsinki does. If the maintainer prefers cron
  syntax for later tasks, adding `dragonmantank/cron-expression` and switching is a one-line change.
- **The cache pool for the schedule's state is `cache.app`** (a directory in the worker container). It is enough for
  "a run missed while the worker restarted runs once when it starts again". A deploy replaces the container and its
  cache, so a deploy at 04:00 can skip that night's reset (the plan's *Least confident* 2). A pool in the database
  (`cache_items`, as `spotify.block_cache` uses) would survive a deploy. Not done, because the plan accepts the gap.
- **No lock on the schedule**: there is one worker (phase 2 decision 9).
- **The reset runs inside the worker's own `messenger:consume`**: `ResetDemoHandler` runs `TestDjRead`, whose
  in-process `Worker` takes the read's steps from `library_reads`. Checked by hand with a real `messenger:consume
  library_reads scheduler_demo` and the time set to one minute ahead (*By hand*). A step queued before the reset is
  taken by that inner worker first and dropped as `library_read.gone`. Nothing else runs meanwhile, because there is
  one worker.
- **A failed reset throws** (`DemoResetFailed`), so in the worker `CommandLoggingMiddleware` logs `command failed` and
  Messenger logs the error; the next night tries again. On the console it is exit 1 with the message.
- **The dev worker consumes `scheduler_demo` too**, so a local stack with `FLOWKEY_DEMO=true` in `api/.env.local`
  resets as the demo does.
- **The demo banner keeps the class `test-data`**: the demo is test data, and the class only sets the banner's style.
- **AGENTS.md got a *Scheduled tasks* line**: the maintainer's 2026-12-21 decision is a stack decision, and the next scheduled
  task (phase 3's nightly read) should find it there.

## Tests

- `DailyAtTest` (unit): the next run later the same day, strictly after a run, the next day, in summer time, on both
  nights the clock changes, and from another zone; a time at a minute (23:59 UTC) and its description; six refused
  times.
- `DemoScheduleTest` (unit): empty off the demo; on the demo one `ResetDemo` "every day at 04:00 Europe/Helsinki",
  next run 2026-12-22T04:00+02:00; stateful with that pool, catching up once, in both cases.
- `DemoScheduleWiringTest` (kernel): the container's schedule `demo` is empty in the test environment and has the reset
  with `FLOWKEY_DEMO=true`; the transport `messenger.transport.scheduler_demo` exists for the worker.
- `DemoResetCommandTest` (integration, a few seconds): `DemoReset`, `flowkey:demo:reset` and `ResetDemoHandler` with a
  stand-in for Test DJ's read and a real seed, purge and window of calls. The command's output, the made-up library in
  the store, the visitor gone and Test DJ logged in, the calls forgotten, `demo.reset`; the handler; refused on
  `spotify` (nothing changed, no log line); a read ending `failed (source_error)` or still `queued` fails the reset.
- `DemoResetTest` (API, whole, `#[CoversNothing]`):
  1. Test DJ logs in through the demo login, inserts, removes, creates and links a label, then
     `flowkey:demo:reset` brings back the fake source and the index of the fresh seed (playlists, snapshots, items in
     order, Liked songs), no labels and one finished read. The DJ's session answers 401; the next demo login has their
     library ready with nothing queued.
  2. Two resets in a row (the second as `ResetDemo` through the command bus) give the same demo.
  3. A read queued by "Refresh" before the reset is dropped as `library_read.gone` with its id, nothing is left on
     the queue, and the library is the seeded one.
- `MeTest`: `demo: false` by default and `demo: true` with `FLOWKEY_DEMO=true`. Behat's `LoginContext` expects `demo`.
- `app.spec.ts`: the demo banner (text, `strong`, a note above the header, only one note) with `demo`; the test-data
  banner as before without it. The fixtures of the other specs got `demo: false`.

## By hand

1. **The schedule in a real worker** (dev stack): `debug:scheduler` shows "No recurring messages found for schedule
   \"demo\"" without `FLOWKEY_DEMO`, and "every day at 04:00 Europe/Helsinki … Tue, 22 Dec 2026 04:00:00 +0200" with
   it. Then the time was set one minute ahead for a moment (not committed), and `messenger:consume library_reads
   scheduler_demo` with `FLOWKEY_DEMO=true` logged at that minute: `QueueLibraryRead` handled, `library_read.done` (159
   playlists, 2 s), `demo.reset`, then `command handled` for `ResetDemo` (3.1 s).
2. **The local preview as the demo**: `local.env` with `FLOWKEY_DEMO=true` in a scratch directory, then
   `DEPLOY_CONFIG=<that directory> make preview`. Both php and the worker had `FLOWKEY_DEMO=true`, and `debug:scheduler`
   in the preview showed the next reset. In Chromium (a scratch Playwright script in the official image, not kept):
   - The demo login lands in the picker with the demo banner ([1](f8-demo-reset/1-picker.png)).
   - `12.9.2025` has 72 tracks; with track 1 selected, the first suggestion was inserted below it: 73 tracks
     ([2](f8-demo-reset/2-inserted.png)).
   - Label "Flowing" created ([3](f8-demo-reset/3-label.png)).
   - `docker compose -p flowkey-preview exec php bin/console flowkey:demo:reset`: "[OK] The demo is back to the
     made-up library: 159 playlists read for Test DJ."; in the database 0 labels, `12.9.2025` with 72 tracks, one read
     `done/first_login`.
   - The old session opening `/labels` lands on the login screen ([4](f8-demo-reset/4-logged-out.png)); logging in
     again, `12.9.2025` has 72 tracks ([5](f8-demo-reset/5-after-reset.png)) and the labels screen says "0 labels".

## Deviations from the plan

- The reset is in `Account\UI\Console`, not `Shared\Infrastructure\FakeData` (*Decisions*).
- `DailyAt` stands in for the cron expression `0 4 * * *` with the same times (*Decisions*); the schedule's tests check
  the trigger's description and next run instead of a cron string.
- `FakeSourceSeed` is new: the seed command's purge-and-save, shared with the reset.
- AGENTS.md has a new line (*Decisions*).
- The README demo link waits for F9, as briefed.

## Known gaps

- **A deploy at 04:00 can skip that night's reset**: the schedule's state lives in the worker container (plan, *Least
  confident* 2).
- **The labels screen does nothing on plain HTTP from a host other than localhost**: `LabelsStore` makes the label's
  id with `crypto.randomUUID()`, which browsers offer only in a secure context. This is older than F8 and does not
  affect the demo (HTTPS) or a local stack (`localhost`). It showed up in the by-hand run, where Playwright reaches the
  preview as `http://nginx`; the scratch script added `crypto.randomUUID` with an init script.
- **`DemoResetTest` counts for no coverage** (`#[CoversNothing]`, the first in the repo): each test reads the whole
  made-up library (about 4 s, more under coverage), and Infection skipped all 19 mutants of the reset as too slow
  while those tests covered it. The parts are covered by `DemoResetCommandTest` (5 tests, about 8 s under coverage,
  under Infection's 10 s).
- **The nightly reset is paced like the worker's reads of the fake source** (after the review):
  `FAKE_SOURCE_CALL_INTERVAL_MS` comes from the shared `.env` and an instance file cannot override it. At 1000 ms the
  reset's read of about 165 calls would pass `TestDjRead`'s 300 s limit, so the reset logs `DemoResetFailed`, while
  the worker still finishes the read. Not fixed in code: `deploy.md` (*The demo*) says to keep it at 0 on the server,
  and `TestDjRead`'s docblock says the same.
- **A visitor's reset is not announced**: whoever has the demo open at 04:00 Finnish time gets a 401 on their next
  action and lands on the login screen (plan, *Product* 3).

## Review

The independent review approved F8 and found nothing serious; it judged the four deviations sound. Fixed after it
(`69ccaca`):

1. `DemoScheduleTest` showed only the schedule's settings. It now drives Symfony's `MessageGenerator` with a
   `MockClock`, one generator per start of the worker, all sharing one pool. A first start resets nothing; 04:00 in
   Helsinki resets once; a restart just after resets nothing; three nights down give one reset at the next start; on
   the night summer time starts the reset is at 01:00 UTC.
2. The header of `messenger.yaml` now says `ResetDemo` from `scheduler_demo` is handled in the worker too.
3. The pace of the nightly reset is in `TestDjRead`'s docblock, in `deploy.md` (*The demo*) and in *Known gaps*.
4. The exception is named in the architecture test's docblock and in `architecture.md`: the fake-data tooling (the
   seed, like `FakeDataPurge`) may be used across contexts from a UI layer. This covers `DemoReset` using `Library`'s
   `FakeSourceSeed`.

The first full run then stopped at `make fe-mutation`: the only changed logic file was `web/src/app/api/types.ts`
(interfaces, 0 mutants), Vitest found no related test, and Stryker refused a dry run with no tests. Fixed in
`ce949e1`: `allowEmpty: true` in `web/tools/stryker/stryker.config.mjs`. A logic file with mutants and no tests still
fails the 100% threshold, because its mutants count as NoCoverage.

## Proof

Fast checks during the build:
- PHPUnit on the new and touched tests: green.
- PHPStan: no errors. Behat: green.
- Infection on the changed PHP files: 42 mutants, all killed, none skipped.
- `make fe-test`, `fe-lint`, `fe-build`, `docs-check`: green.

Full run on `ce949e1` (`make quality INFECTION_BASE=claude/modest-davinci-uerrrt`, `make test`, `make e2e`), all green:
- PHPStan: no errors.
- PHPUnit: 1048 tests, 11923 assertions.
- CRAP: all 799 methods below 10.
- Infection: 52 mutants in the 11 changed files, all killed, none skipped (MSI 100%).
- Behat: 15 scenarios, 67 steps.
- `ng build` and `ng lint` clean. Vitest: 34 files, 463 tests.
- Stryker: logic `api/types.ts` has no mutants; the screen component `app.ts:17-19` (template lines) has none either
  ("n/a").
- Mermaid: 21 diagrams in 59 files parse.
- `make e2e`: 3 passed.
