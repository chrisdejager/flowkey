# 1 — Lookups as their own step, on fakes

Log of slice 1 of phase 3 (`../04-slices.md`, Gates 1–4 approved), built in autopilot on
`phase-3-key-bpm/01-lookup-step`, from `cf89f5e` (`claude/quirky-knuth-8i0h9x`, the plan docs).

## What was built

In reading order: domain, application, infrastructure, UI, tests.

1. **The lookup's state** (`AudioLookupTest`, `DoctrineAudioLookupRepositoryTest`). `Library\Domain\AudioLookup`:
   `AudioLookup` (`idle`, `queue(): bool` only from idle, `started` from queued or running, `done` back to idle),
   `LookupState` (`idle | queued | running`), `AudioLookupRepository` (`get` under the row lock, `save`). Migration
   `Version20261229000001`: table `audio_lookup` with Gate 2's columns, one row (`id = 1`) inserted idle.
   `DoctrineAudioLookupRepository` finds the row and refreshes it `FOR UPDATE`, as php and the worker both change it.
2. **Ports** (`FoundFeaturesTest`). `AudioFeatureProvider::lookup` returns a `LookupAnswer` (found by recording id as
   `FoundFeatures`, a value with its origin, and not found by recording id with its origin); its `name()` is gone.
3. **The lookup step** (`LookUpAudioFeaturesHandlerTest`, `AudioLookupQueueTest`). `LookUpAudioFeatures` (no payload)
   and its handler: under the lock, a step that comes while the lookup is idle is left over and ends; otherwise the
   next 20 recordings without a status (`AudioFeatureStore::missing(int)`), none: idle; a batch: running, the provider
   asked, the answer stored and the next step sent in one transaction. A failure in asking or storing leaves the lookup
   idle and goes on to Messenger. `AudioLookupQueue::queue()` (nothing without a provider): idle → queued and the first
   step sent, in one transaction under the lock. `PlaylistIndexSync::readStep` (via `read`) and `syncOne` call it in
   place of `AudioFeatureFill`, which is removed; `SyncReport` loses `lookedUp`.
4. **Key/BPM sources** (`AudioFeatureChainTest`, `SourceSettingsTest`, `AudioSourcesTest`, `FakeAudioSourceTest`).
   New `App\AudioSources`: `AudioSource`, `SourceSettings` (`needsOneOf`, `batchSize`, `takes()`), `LookupField`
   (`isrc()`, `artistAndTitle()`, `referenceIn(Source)`), `SourceAnswer` (found, not found), `AudioFeatureChain` (the
   enabled sources in order, each handed what it can take and what still lacks a key or BPM, in its own batches; values
   never overwritten; not found only when every source that could take it said no, or none could), `AudioSources`
   (`FLOWKEY_AUDIO_SOURCES`, comma-separated; an unknown or repeated name is refused; empty: no chain).
   `Library\Infrastructure\Fake\FakeAudioSource` replaces `FakeAudioFeatureProvider` (needs a reference in the fake
   source, batches of 50). `SourceAdapters` no longer hands out a provider.
5. **Store** (`DbalAudioFeatureStoreTest`). `DbalAudioFeatureStore::missing(int)` over every user's pool, each recording
   once, Liked songs first, then by id (as before, but no longer per user: the handler has no user).
   `save(LookupAnswer, now)` writes each value's origin.
6. **Wiring**. `messenger.yaml`: transport `audio_lookups` (same table, own queue, no retries, redeliver 300 s),
   `LookUpAudioFeatures` routed to it. `services.yaml`: `AudioSources` (locator `fake`), the chain as the provider of
   `AudioLookupQueue` and of the handler (batch 20), `AudioLookupRepository`. `api/.env`: `FLOWKEY_AUDIO_SOURCES=fake`.
   `compose.yaml` and `compose.deploy.yml`: the worker consumes `library_reads audio_lookups scheduler_demo`.
7. **UI**. `TestDjRead` consumes `library_reads` and `audio_lookups` and stops once the read is finished and the
   lookup idle, so the demo and `make fixtures` open with key and BPM (`ReadForTestDjCommandTest` checks every
   recording of the pool has a status).
8. **Tests elsewhere**. `tests/Support/Worker` drains both queues (library reads first) and still counts library-read
   steps; `queued()` takes a queue. Every test helper that read the fake source with `syncAll` and then relied on key
   and BPM runs the worker after it (`ApiTestCase`, `TestApi`, `UserSeparationTest`, four Dbal query tests).
   `Database::empty` puts the lookup back to idle. `PlaylistIndexSyncTest`: a finished read queues the lookup once (a
   second read queues nothing), a reload queues it, and the lookup goes on in steps until 100 recordings are found;
   its own fake store is now the container's, which `FakeAudioSource` reads. `ReadLibraryHandlerTest`'s take-over at
   the last moment hooks into the lookup's `get()` (the read's last act now). The architecture test fences
   `AudioSources`.
9. **Docs**. `docs/architecture.md` (intro, fit diagram, the lookup as a bullet and a sequence diagram, domain map and
   diagram, data: `audio_lookup` in the ER diagram and its queries, debugging lines, door 10 brought up to date, door
   13, *Decisions (phase 3)*), `docs/debugging.md`, `docs/deploy.md`, `docs/glossary.md` (key/BPM source, lookup,
   origin).

## Decisions

- **One transaction for storing an answer and sending the next step**, and for queueing and sending the first: the
  Doctrine transport shares the app's connection, so exactly one step is on its way while the lookup is not idle. The
  end (idle) is decided under the lock after `missing()`, so a read that finishes meanwhile is either seen (its
  recordings are in the next `missing()`) or finds the lookup idle and queues it again.
- **A step that comes while the lookup is idle does nothing** (`audio_lookup.left_over_step`): a redelivery after the
  step that ended it. A second chain of steps, should one start that way, does the same work and ends with the first
  (the store's `ON CONFLICT DO NOTHING`).
- **A failing step leaves the lookup idle** and rethrows; with no retries the next read queues it again. Without this
  a bug in a source would leave it `running` for good.
- **A source that leaves a recording unanswered fails the step** (`LogicException` in the chain): there is no `stopped`
  yet (slice 4), and a silently skipped recording would be asked again in every step for ever.
- **The fake key/BPM source counts only on the fake music source** (`AudioSources`, *Decisions (phase 3)* 3 in the
  architecture): `api/.env` holds `FLOWKEY_AUDIO_SOURCES=fake` for every instance, and on `main` (Spotify) the chain
  would otherwise mark all the DJ's recordings not found for good (doors 10 and 13). So `main` looks up nothing, as
  before, until its settings name a real source.
- **The whole `audio_lookup` table now** (Gate 2's shape, with `resumes_at`, `wait_reason` and the `waiting` state in
  its checks), so slice 4 needs no migration; the PHP enum and mapping hold only what this slice uses.
- **Log lines**: `audio_lookup.step` (`batch`, `found`, `not_found`, `ms` for the whole step; per source comes with a
  real source), `audio_lookup.done`, `audio_lookup.left_over_step`.

## Deviations from Gate 3

- **`LookupAnswer::$notFound` is `array<string, string>`** (recording id → origin), not `list<RecordingId>`:
  `audio_features.key_origin` and `bpm_origin` are `NOT NULL`, and door 11 wants a not found row selectable by origin
  (Gate 3, least confident 4). The origin is the names of the sources that said no, comma-separated, or `none` when no
  enabled source could take it. A found value that is missing (a key without a BPM) takes the other value's origin, as
  the columns hold one in every row.
- **`LookupField` is a small final class with named constructors**, not an enum: `reference_in(source)` carries a
  music source, which a PHP enum case cannot.
- **`AudioLookup::idle()` takes the moment** (`updated_at` is `NOT NULL`), and the aggregate has `id()` and
  `updatedAt()` getters (PHPStan max: a private property never read is an error; the tests read `updatedAt`).
- **The fence "Library knows no AudioSources" has one exception**, `FakeAudioSource`, which Gate 3 places in
  `Library/Infrastructure/Fake` (it reads the fake source's state). `AudioSources` itself may use only `Library`'s port
  and domain values.
- **`FLOWKEY_AUDIO_SOURCES=fake` is a default in `api/.env`**, not in `compose.yaml` / `compose.deploy.yml`: a value in
  `environment:` there would override the instance file (`main`'s own settings), as `compose.deploy.yml`'s comment says.
- **`TestDjRead` reads the lookup's state through `AudioLookupRepository` in a transaction** (Account's UI may compose
  Library), since `LookupStatusView` comes with slice 6.
- Not built here, as planned: `stopped`/`AudioSourceUnavailable`, the waiting state, `dispatchAfter` (slice 4), the new
  order (slice 3), `RecordingLookup::durationMs` (slice 5), the header and notices (slice 6).

## Assumptions

- Liked songs first across every user's pool is "the order as now" for one DJ; slice 3 replaces it.
- The fake source's batch size stays 50 (as `AudioFeatureFill` had), the step's 20 (Gate 3).

## For AGENTS.md (not edited by the slice)

AGENTS.md, *Stack*, still says ReadLibrary is the one message on the async transport and the worker consumes
`library_reads scheduler_<name>`; Gate 2 (approved) adds `LookUpAudioFeatures` on `audio_lookups`.

## Review

Fixed:

1. **A step that failed finding its batch left the lookup stuck** (major). `nextBatch()` (the lock, `missing()`, the
   save) ran outside the `try`: a database error there dropped the message (no retries) and left the lookup queued or
   running with no step on its way, so no read could queue it again. Every part of a step is now inside the `try`; any
   failure leaves it idle (`LookUpAudioFeaturesHandlerTest`, `missing()` throws). Architecture and debugging updated.
2. **A found answer with neither key nor BPM** (minor) made a `FoundFeatures` without values, whose NULL origins the
   table refuses, failing that batch in every step. `FoundFeatures` now refuses it, and the chain counts such an answer
   as the source saying no (`AudioFeatures::isEmpty`; `FoundFeaturesTest`, `AudioFeatureChainTest`). `AudioFeatures`
   itself still allows it, so a source's odd answer is a no, not a failing step.
3. **Stale comments** in `DemoSchedule` and `DemoScheduleWiringTest`: the worker's queues now include `audio_lookups`.

Left open (for the maintainer, in the pull request): a stall rule for a lookup stuck `queued` or `running` (e.g. after a lost
message row); checking `FLOWKEY_AUDIO_SOURCES` at start instead of when the service is built; AGENTS.md's *Stack*.

## Proof

See the report of the gate run (`make quality INFECTION_BASE=origin/claude/quirky-knuth-8i0h9x`, `make e2e`) on the
final commit.
