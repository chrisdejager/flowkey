# Follow-up slice F7 — A made-up library made at seed time, read ready

Log of slice F7, the plan [08-followup-straight-in.md](../08-followup-straight-in.md) (approved by the maintainer on
2026-12-20, built in autopilot). Why: a made-up library should be ready to use ("straight in, read ready"), and it
should not be ~160 committed CSV files but be made by a generator when the stack is set up. The fake login stays the
demo login. Built in the git worktree `../flowkey-slice` on `slice/f7-seeded-library`, from `1ace283`.

## What changed

- **`App\Library\Infrastructure\Fake\Sample\`**, the generator of F6's `tools/library-sample` ported to PHP; it builds
  a `FakeSourceState` directly, no CSV in between:
  - `Dice`: the only source of chance, a `Random\Randomizer` on a `Xoshiro256StarStar` engine with the seed, so the
    same seed gives the same numbers on every platform and PHP version (`int`, `chance`, `decimal`, `pick`,
    `weighted`, `shuffled`, `id`, `characters`).
  - `Words` (the word lists, unchanged from F6, plus `titleCase` and `plural`), `Rhythm` (the five rhythms with
    tempo, energy, share of a set and whether the energy rises), `Catalogue` (240 artists, weight `1/(i+3)`, a home
    rhythm each; tracks with remixes, featured artists, a release date before the first Added At, an `XX` ISRC, key,
    BPM and energy or about 3% none), `PlaylistNames` (the messy names, a playlist's id as Exportify names its file
    and its name read back from it), `SampleTrack`, `SampleArtist`, `SampleRow`, `SamplePlaylist`.
  - `SampleLibrary::madeUp()` (seed `20261220`) / `build($seed)`: F6's `library.mjs` step for step: the seeded
    cases, the rhythm playlists (2026 keeps the favourites of 2025), the seven sets as waves with the cases set
    `12.9.2025`, the followed and the 138 other playlists (10 read-only), the row without Added At, the 300 Liked songs
    with the second id at 200, and the greyed-rows set `Perjantaitanssit 26.9.2025` with `FakeItem::localFile`,
    `episode` and `unavailable` at 2, 5 and 8 (so `ExtraPlaylists` is not needed for it).
- **`flowkey:fake-source:seed [directory]`** (`SeedFakeSourceCommand`): the directory is optional; without it the fake
  source becomes the made-up library ("The fake source holds the 159 playlists of the made-up library."), with it an
  Exportify export as before. Every seed first runs `FakeDataPurge` (every user who only logged in on fakes, every
  row of source `fake`, orphaned recordings), so a seed starts the fake source over.
- **`flowkey:fake-source:read-for-test-dj`** (`Account\UI\Console\ReadForTestDjCommand`, new), the step right after
  the seed: refused unless `FLOWKEY_SOURCE=fake`; forgets the window of calls (`SourceCalls::forgetAll`, new, in
  `DbalSourceCalls` and the tests' `InMemorySourceCalls`); then `TestDjRead`:
  - Test DJ logs in through `LogIn` with the fake code (`FakeIdentityProvider::codeOf`, new, also used by
    `authorizeUrl`), as the callback does;
  - the DJ's first read is queued through the bus (`QueueLibraryRead`, `first_login`), as the callback does;
  - Messenger's own `Worker` takes the steps from the `library_reads` transport in this process and hands them to the
    bus (so `ReadLibraryHandler` and the command-logging middleware run as in the worker container), until
    `LibraryReadQuery::latest` says the read is finished, or 300 s (`StopWorkerOnTimeLimitListener`);
  - the command prints "Test DJ's library is read: 159 playlists and their Liked songs.", or fails with the read's state
    and error when it did not end done.
- **Wiring**: `make fixtures` runs both commands; `make setup` runs `make fixtures` when `api/var/fake-source/state.json`
  does not exist yet (the first time); `docker/php/prod-entrypoint.sh` runs both on fakes when there is no state yet
  (as before for the seed). `services.yaml` wires the command's source, `TestDjRead`'s queue, bus, Messenger's log
  channel and the time limit.
- **Removed**: `fixtures/library-sample`, `tools/library-sample`, `make library-sample` and `make library-sample-check`
  (`.PHONY`, `make quality`, `make help`), the `./fixtures` mount on `web` in `compose.yaml`, the `fixtures` chown in
  `.claude/hooks/cloud-up.sh` and in `docs/debugging.md`'s worktree recipe, the two `library-sample-check` mentions in
  `AGENTS.md`. The prod Dockerfile keeps `COPY fixtures`: `make e2e` seeds its preview with
  `../fixtures/exportify-sample` (comment updated).
- **Infection** leaves out `src/Library/Infrastructure/Fake/Sample` (`api/infection.json5` and the Makefile's list of
  changed files); PHPStan max and CRAP still apply.
- Docs: `README.md`, `docs/deploy.md` (start of php), `docs/debugging.md` (the worker paragraph, the daily budget,
  *Reproduce a problem locally*, the gates of `make quality`, *Claude cloud sessions*, the worktree recipe),
  `docs/glossary.md` (*Fake source*, *Fixtures*, *Library read*, new *Made-up library*), `docs/architecture.md` (the
  container diagram: `fixtures/exportify-sample` and `SampleLibrary` seed the fake source, the feature provider reads
  its state; the start of php, the library read, how Account's UI composes, *Debugging*, *External*), comments in
  `compose.yaml`, `compose.deploy.yml`, `ExtraPlaylists`.

## Decisions

- **The read for Test DJ is a step of its own, in Account's UI** (the plan's "or a step right after it"). Inside the
  seed (Library's infrastructure) it would have used `Account`'s `LogIn`, which the architecture test forbids: only UI
  layers compose the contexts, as `CallbackAuthenticator` does. So the seed only seeds, and
  `flowkey:fake-source:read-for-test-dj` does what the callback does, then consumes the read.
- **The least magic foreground read (the plan's least-confident point).** No second way of reading: the login and the
  queueing are the callback's calls, the run is created by `QueueLibraryReadHandler` with its message on the queue,
  and its steps are handled by `ReadLibraryHandler` through the bus, taken off the queue by Messenger's `Worker` class
  (the one `messenger:consume` uses), only in this process. Rejected: calling the handler directly (its next step
  would still go to the queue, for the worker container to run at the same time), a second handler instance with a
  long step (wiring that exists only for this), `PlaylistIndexSync::syncAll` plus a hand-made run (a second way to
  record a read). The worker container may take a step meanwhile (it shares the queue, and the messages are locked
  per consumer): then this process waits, polling, until the read is finished. It watches the read model
  (`LibraryReadQuery`, plain SQL), not the entity: Doctrine's identity map would keep a stale copy of a read the
  worker container moved on. The php container does not pace the fake source (`FAKE_SOURCE_CALL_INTERVAL_MS` is set on
  the worker only), so the read takes about 3 s (dev, 164 calls).
- **A seed starts the fake source over**, with and without a directory: `FakeDataPurge` first. Otherwise a second
  `make fixtures` would keep an index of the earlier state (F6's known gap) and Test DJ's finished read, and the
  e2e preview (whose first start now reads the made-up library for Test DJ) would never show a first read of
  `exportify-sample`: its seed now removes Test DJ, so the first login of `make e2e` is a first one again, and `make e2e`
  stays as it is.
- **The read for Test DJ forgets the window of calls** (fakes only): every `make fixtures` reads the whole library
  (about 165 calls), so the fourth in a day would hit the reads' ceiling (600) and leave the read waiting for hours.
  On fakes every call in the window is the fake source's. The seed itself does not do it, because it runs on any source.
- **`make setup` seeds only the first time** (no state file), as a preview's first start: after a pull the DJ's changes
  on the fake source stay; `make fixtures` starts it over.
- **A read that does not end done fails the command** (exit 1), so `make fixtures` says so. In the entrypoint that
  failure is not fatal (after the review): it logs "prod-entrypoint: reading the made-up library for Test DJ failed;
  the demo login reads it" and php starts, because php has no restart policy and a preview would stay down until the
  next push. The DJ's first login then reads the library, as there is no finished read yet.
- **No albums in the PHP generator.** `FakeTrack` has no album, so F6's album names and album artists had nothing to go
  into; a track's release date is its own, and the second id of a recording gets a release of its own before the
  original's. The output is not byte-identical to F6's CSVs (the plan allows it); the shape and the cases hold.
- **Light tests, by the maintainer's decision**: a few on the generator and on the two commands, none on words or names.

## Tests

- `SampleLibraryTest` (unit): the same seed gives the same state (`toArray`), another seed other tracks; 159
  playlists with distinct ids, 13 read-only, 300 Liked songs, the seven sets 30–75 and the ten rhythm playlists 40–170
  tracks; every entry of a track is a track of the state, over 1,500 tracks, under 6% without a key; the greyed-rows
  set's other entries at 1, 4 and 7 between the cases set's first seven tracks; the cases set holds one track twice,
  and two recordings have a second id (ISRCs).
- `FixtureCommandsTest` (extended): without a directory the fake source holds the made-up library and nobody has read
  it; a seed removes what was read before and the fake users; with a directory as before.
- `ReadForTestDjCommandTest` (new): after the seed and with a full window, the command reads the library for Test DJ
  (their account, one read `done`/`first_login`, 159 playlists, 300 Liked songs, fewer than 600 calls, nothing queued),
  and their demo login afterwards (the callback's `LogIn` and `QueueLibraryRead`) is the same account and queues no
  read; refused on `spotify` (no account made); a read that ends failed fails the command with its state and error.
- `TestDjReadTest` (new): a read of the DJ's already on its way whose step this process does not hold: it gives up at
  its time limit and hands back the read as it is (`queued`).
- `DbalSourceCallsTest`: `forgetAll` forgets every call.

## By hand

On the worktree's stack (`FLOWKEY_HTTP_PORT=8081 FLOWKEY_WEB_PORT=4301`): `make fixtures` (4.6 s: the seed, then the
read, its log on the console), and `make setup` from a stack without `api/var/fake-source/state.json` (it seeded and
read once). Then the demo login in Chromium (a scratch Playwright script in the official image, not kept):

1. Login screen as before; "Log in with Spotify" lands straight in the picker, no waiting screen: the header says
   "Index: 1,788 of 1,841 tracks with key/BPM", "Signed in as Test DJ", the note "Test data". The picker lists the
   seven sets (`10.1.2025` 50 tracks … `23.1.2026` 69), then the rhythm playlists (`Chaos 2025` 92 … `Stillness 2026`).
2. `12.9.2025` (72 tracks): Flowing first, BPM 102–112 in the first rows, collaborations and a rework among them.
   Track 3 (`Dune of the Tides`, 3B, 104) selected: "Key 3B · 2B · 4B · 3A — BPM 94–114 — 161 matches", found 2026,
   released 2018–2025.
3. `Chaos 2025` (92 tracks): BPM 117–128 in the first rows, one track without key and BPM (–).
4. `Perjantaitanssit 26.9.2025` (found with the search box): "read-only: it holds a local file, an episode or a track
   Spotify removed"; "Opening words (voice memo)" (Fixture DJ · Local file), "Arriving in the body: a short guided
   breath" (Moving Stillness · Episode) and "Unavailable track" greyed at 2, 5 and 8, between the first seven tracks of
   `12.9.2025`.

The preview's first start in `make e2e` logged "prod-entrypoint: no fake source state yet, seeding the made-up library
and reading it for Test DJ", both commands' success lines, then php-fpm started; the e2e seed of `exportify-sample`
then removed Test DJ and the three flows passed (first login and first read as before).

## Deviations from the plan

- The read for Test DJ is its own command in Account's UI, right after the seed (the plan allowed "or a step right
  after it"); the architecture test rules out doing it inside the seed.
- Every seed purges the fake source's data first, and the read for Test DJ forgets the window of calls: neither is
  in the plan; both follow from "make fixtures resets" with a read at every seed (above).
- `SourceCalls` has a new method, `forgetAll`.

## Known gaps

- **`make setup` on a stack set to `FLOWKEY_SOURCE=spotify` locally** (the recipe in `docs/debugging.md`) with no
  state file fails on its last step: the seed runs, then `read-for-test-dj` refuses. The next `make setup` passes (the
  state file exists by then).
- **`TestDjRead`'s in-process `Worker` has a fresh `EventDispatcher`**, without Doctrine's clearing of the entity
  manager after each message. A read that took more than one step, split between this process and the dev worker,
  could hit a stale `LibraryRead` and fail on an optimistic lock. Not reachable now (one step of about 3 s); the fix,
  if it ever matters, is to add `DoctrineClearEntityManagerWorkerSubscriber` to that dispatcher.
- **The php dev image's tag changes** (`docker/php/prod-entrypoint.sh` is in `docker/php/`, though only the prod
  stage copies it). Not a problem: CI's `dev-image.yml` builds the new tag on push (it ran on 12-16 and 12-19). In
  this cloud session the local build failed (`pecl install xdebug`) and GHCR refused the pull; for the by-hand
  `make setup` the unchanged dev image of `1ace283` was tagged with the new tag (`docker tag`).
- **Previews seeded before this merge** keep their old state until removed (plan, *Not in this slice*).
- `make fixtures` prints the read's whole log (about 330 JSON lines) before its success line: it is the debug log of
  a read, as `flowkey:library:read` prints it.
- A seed while a read is running (the worker container in the middle of a "Refresh") removes that read's run; its step
  then fails on a run that is gone. Only on a local stack, by hand; the next `make fixtures` is clean.

## Review

The independent review approved F7 with minor findings:

1. **The entrypoint stopped on a failed read** (`set -e`), and php in `compose.deploy.yml` has no restart policy, so a
   preview would stay down until the next push. Fixed: the read is not fatal there; it logs one line and php starts
   (*Decisions*).
2. Recorded as known gaps, no code change: (a) `make setup` with `FLOWKEY_SOURCE=spotify` and no state file fails on
   its last step; (b) the in-process `Worker` does not clear the entity manager after a message (not reachable with a
   one-step read); (c) the dev image tag change is not a problem, `dev-image.yml` builds it on push.

## Proof

Fast checks: `SampleLibraryTest`, `FixtureCommandsTest`, `ReadForTestDjCommandTest`, `TestDjReadTest`,
`DbalSourceCallsTest`, the architecture test, PHPStan, `make docs-check`, `make infection INFECTION_BASE=1ace283`
(after the test speed-ups below), `make e2e` (3 passed).

Infection's first run marked the 15 mutants of `ReadForTestDjCommand` *skipped*: the tests covering it took over its
10 s timeout under coverage (a test seeded and read twice). The failing-read test now watches an empty transport and
the purge test seeds an export only; see the full run below.

Full run on `1508fba` (`make quality INFECTION_BASE=1ace283`, `make test`, `make e2e`), all green: PHPStan no
errors; PHPUnit 1020 tests, 11740 assertions; CRAP all 785 methods below 10; Infection 121 mutants in the 7 changed
files outside `Fake/Sample`, all killed (MSI 100%, none skipped); Behat 15 scenarios, 67 steps; `ng build` and
`ng lint` clean; Stryker nothing to mutate (no TypeScript changed); Mermaid 21 diagrams in 57 files parse; Vitest 34
files, 462 tests; `make e2e` 3 passed.
