# Program Design: phase 3 — Key and BPM

Built on Gate 2 ([02-architecture.md](02-architecture.md)) and the code of phase 2 (`docs/architecture.md`). Nothing
outside `App\AudioSources\Deezer` knows a Deezer URL or JSON shape, and nothing outside the `analyser` container knows
Essentia.

## Files

Repo root, docker and docs.

| File | Why there |
| --- | --- |
| `docker/analyser/Dockerfile` | `python:3.13-slim`, `pip install essentia==2.1b6.dev1389 soundfile numpy` (pinned); runs `analyse.py` as a non-root user; no volume |
| `docker/analyser/analyse.py` | The analyser: `http.server` (standard library), `POST /analyse` and `GET /health`; decodes the MP3 from memory (`soundfile` on `BytesIO`), `RhythmExtractor2013(method="degara")`, `KeyExtractor(profileType="edma")`, Camelot mapping; one log line per request to stderr with `X-Request-Id` |
| `compose.yaml` | `analyser` service (built from `docker/analyser`, always on in dev and CI, for the integration test); worker consumes `library_reads audio_lookups scheduler_nightly scheduler_demo`; `FLOWKEY_AUDIO_SOURCES=fake`, `ANALYSER_URL` |
| `compose.deploy.yml` | `analyser` service with `profiles: [analysis]` (image `flowkey-prod-analyser:${DEPLOY_SHA}`, no ports, `mem_limit`), worker's new queues and variables, defaults `FLOWKEY_AUDIO_SOURCES=fake`, `FLOWKEY_NIGHTLY_READ=false`, `FLOWKEY_NIGHTLY_READ_AT=03:00` |
| `.github/workflows/prod-images.yml` | Builds a third image, `analyser` |
| `Makefile` | `analyse ISRC=…` (one recording through the chain, `flowkey:audio:analyse`); `analyser-logs` |
| `docs/deploy.md` | `main`'s `.env`: `COMPOSE_PROFILES=analysis`, `FLOWKEY_AUDIO_SOURCES=deezer_preview`, `FLOWKEY_NIGHTLY_READ=true`; the analyser's memory |
| `docs/debugging.md` | `audio_lookup` state, the lookup's log lines, `make analyse` |
| `docs/design.md` | Header suffixes and the three notices as built (texts from `01-product.md`) |
| `docs/glossary.md` | Lookup, key/BPM source, analyser, origin |
| `docs/architecture.md` | Gate 2's diagrams and tables, as each slice builds its part; one-way doors 11–13 |

`api/src/` — new and changed files only.

```text
Library/
  Domain/AudioLookup/AudioLookup.php           aggregate over the one audio_lookup row: state, resumes at, wait reason
  Domain/AudioLookup/LookupState.php           enum idle | queued | running | waiting
  Domain/AudioLookup/LookupWaitReason.php      enum source_busy | source_down
  Domain/AudioLookup/AudioLookupRepository.php
  Domain/LibraryRead/ReadTrigger.php           + Nightly
  Application/Port/AudioFeatureProvider.php    changed: lookup() returns a LookupAnswer
  Application/Port/LookupAnswer.php            found (with origin per value), not found, and why the rest was not asked
  Application/Port/FoundFeatures.php           key + its origin, BPM + its origin
  Application/Port/AudioSourceUnavailable.php  value: source, busy or down, retry at
  Application/Command/LookUpAudioFeatures.php + Handler   one batch, async (audio_lookups); queues the next step or waits
  Application/Lookup/AudioLookupQueue.php      queue(): idle → queued + dispatch, in one transaction; nothing when not idle
  Application/Sync/AudioFeatureFill.php        removed: its job moves to the handler
  Application/Sync/AudioFeatureStore.php       changed: missing(limit) over every user's pool, newest last add first; save(LookupAnswer)
  Application/Sync/PlaylistIndexSync.php       changed: readStep and syncOne queue the lookup instead of filling inline
  Application/Query/IndexStatusView.php        + lookup (LookupStatusView)
  Application/Query/LookupStatusView.php       state looking_up | waiting | idle, resumesAt
  Application/Query/PlaylistItemView.php       + keyBpmStatus found | pending | not_found
  Infrastructure/Doctrine/DoctrineAudioLookupRepository.php + mapping/AudioLookup.orm.xml
  Infrastructure/Dbal/DbalAudioFeatureStore.php            the new order; origins per value
  Infrastructure/Dbal/Query/DbalIndexStatusQuery.php       + audio_lookup
  Infrastructure/Dbal/Query/DbalPlaylistDetailQuery.php    + keyBpmStatus
  Infrastructure/Fake/FakeAudioFeatureProvider.php         removed: becomes FakeAudioSource
  Infrastructure/Fake/FakeAudioSource.php      AudioSource over the fake source's Key, Mode and Tempo (origin `fake`)
  UI/Console/AnalyseCommand.php                flowkey:audio:analyse <isrc> | <artist> - <title>: one lookup, each step printed
AudioSources/                                  new, generic: the key/BPM sources behind AudioFeatureProvider
  AudioSource.php                              one source: name (origin), settings, lookup(list<RecordingLookup>): SourceAnswer
  SourceSettings.php                           needs, batch size; pacing lives in each source's client
  LookupField.php                              enum isrc | artist_and_title | reference_in(source) — what a source needs
  SourceAnswer.php                             found, not found, unavailable (one source's answer)
  AudioFeatureChain.php                        implements AudioFeatureProvider: sources in order, passes on what is still missing
  AudioSources.php                             builds the chain from FLOWKEY_AUDIO_SOURCES (null when empty)
  Deezer/DeezerApi.php                         HTTP: /track/isrc:{isrc}, /search, the preview; CallPacer; refusals logged whole
  Deezer/DeezerPreviewFinder.php               ISRC first, else artist and title; the match rule (artist, duration ± 3 s)
  Deezer/DeezerTrack.php                       id, artists, duration, preview URL (never stored)
  Analyser/AnalyserClient.php                  POST bytes to ANALYSER_URL, X-Request-Id; key + BPM or a refusal
  Analyser/Analysis.php                        CamelotKey, Bpm
  DeezerPreviewSource.php                      AudioSource `deezer_preview/essentia-1`: finder → preview bytes → analyser
Account/
  Domain/SourceAccountRepository.php           + usersOf(string $source): list<UserId>
  UI/Schedule/NightlySchedule.php              #[AsSchedule('nightly')]: ReadNightly at FLOWKEY_NIGHTLY_READ_AT (default 03:00) Europe/Helsinki when FLOWKEY_NIGHTLY_READ
  UI/Schedule/ReadNightly.php + ReadNightlyHandler.php    QueueLibraryRead(nightly) for every user with a source login
  UI/Console/TestDjRead.php                    changed: also runs the lookup's steps in the foreground (audio_lookups)
Shared/
  Infrastructure/SourceAdapters.php            changed: no audio_feature_provider any more (AudioSources picks them)
api/migrations/Version2026123…php              audio_lookup (one row, idle), sync_run trigger + nightly, drop nothing
api/config/services.yaml, packages/messenger.yaml, packages/scheduler (cache pool for nightly)
```

`web/src/app/` — changed only.

```text
api/types.ts                     IndexStatus.lookup; PlaylistItem.keyBpmStatus
index/index.store.ts             lookup, lookingUp; asks the status again every 60 s while the lookup is not idle
app.ts                           header suffix: · looking up | · goes on at 14:30 (date when not today, as for reads)
set/suggestions.component.ts     notice D's new words; notices B (pending) and C (not_found); the "so far" line
```

```mermaid
flowchart LR
    handler[LookUpAudioFeaturesHandler] --> store[AudioFeatureStore]
    handler --> provider[AudioFeatureProvider]
    handler --> repo[AudioLookupRepository]
    chain[AudioFeatureChain] -- implements --> provider
    chain --> deezerSource[DeezerPreviewSource]
    chain --> fakeSource[FakeAudioSource]
    deezerSource --> finder[DeezerPreviewFinder] --> api[DeezerApi]
    deezerSource --> client[AnalyserClient]
    sync[PlaylistIndexSync] --> queue[AudioLookupQueue] --> repo
    nightly[ReadNightlyHandler] -- QueueLibraryRead nightly --> sync
```

## Types & signatures

```php
// Library\Domain\AudioLookup
final class AudioLookup
{
    public static function idle(): self;                                     // the migration's row
    public function queue(\DateTimeImmutable $now): bool;                    // true only from idle
    public function started(\DateTimeImmutable $now): void;                  // queued|waiting(past resumesAt) → running
    public function waitUntil(\DateTimeImmutable $resumesAt, LookupWaitReason $reason, \DateTimeImmutable $now): void;
    public function waitsStill(\DateTimeImmutable $now): bool;               // an early, redelivered step
    public function done(\DateTimeImmutable $now): void;                     // → idle
    public function state(): LookupState;
    public function resumesAt(): ?\DateTimeImmutable;
}
interface AudioLookupRepository { public function get(): AudioLookup; public function save(AudioLookup $lookup): void; }

// Library\Application\Port
interface AudioFeatureProvider
{
    /** @param list<RecordingLookup> $recordings */
    public function lookup(array $recordings): LookupAnswer;
}
final readonly class LookupAnswer
{
    /**
     * @param array<string, FoundFeatures> $found    by recording id
     * @param list<RecordingId>            $notFound every source said no
     * @param ?AudioSourceUnavailable      $stopped  why the recordings in neither list were not asked
     */
    public function __construct(public array $found, public array $notFound, public ?AudioSourceUnavailable $stopped);
}
final readonly class FoundFeatures
{
    public function __construct(public ?CamelotKey $key, public ?string $keyOrigin, public ?Bpm $bpm, public ?string $bpmOrigin);
}
final readonly class AudioSourceUnavailable
{
    public function __construct(public string $source, public bool $busy, public \DateTimeImmutable $retryAt);
}

// Library\Application\Sync
interface AudioFeatureStore
{
    /** @return list<RecordingLookup> recordings in anyone's pool without a status, latest add first, then by id */
    public function missing(int $limit): array;
    public function save(LookupAnswer $answer, \DateTimeImmutable $now): void;
}

// Library\Application\Command
final readonly class LookUpAudioFeatures {}                                  // no payload: one lookup per instance
final readonly class LookUpAudioFeaturesHandler
{
    public function __construct(AudioLookupRepository $lookups, AudioFeatureStore $store, ?AudioFeatureProvider $provider,
        CommandBus $bus, Transaction $transaction, ClockInterface $clock, LoggerInterface $logger, int $batchSize = 20);
    public function __invoke(LookUpAudioFeatures $message): void;
}
final readonly class AudioLookupQueue
{
    public function __construct(AudioLookupRepository $lookups, ?AudioFeatureProvider $provider, CommandBus $bus, Transaction $transaction, ClockInterface $clock);
    public function queue(): void;                                           // nothing without a provider (door 10)
}

// AudioSources
interface AudioSource
{
    public function name(): string;                                          // the origin: deezer_preview/essentia-1
    public function settings(): SourceSettings;
    /** @param list<RecordingLookup> $recordings only those with every field it needs */
    public function lookup(array $recordings): SourceAnswer;
}
final readonly class SourceSettings
{
    /** @param list<LookupField> $needsOneOf a recording is passed when it has at least one */
    public function __construct(public array $needsOneOf, public int $batchSize);
}
final readonly class SourceAnswer
{
    /** @param array<string, AudioFeatures> $found by recording id; @param list<RecordingId> $notFound */
    public function __construct(public array $found, public array $notFound, public ?AudioSourceUnavailable $stopped);
}
final readonly class AudioFeatureChain implements AudioFeatureProvider
{
    /** @param non-empty-list<AudioSource> $sources in order */
    public function __construct(array $sources);
}

// AudioSources\Deezer and Analyser
final readonly class DeezerApi
{
    public function __construct(HttpClientInterface $http, CallPacer $pacer, ClockInterface $clock, LoggerInterface $logger);
    public function byIsrc(string $isrc): ?DeezerTrack;                      // throws DeezerUnavailable (429, error code 4, 5xx, timeout)
    /** @param list<string> $artists */
    public function search(string $title, array $artists): list<DeezerTrack>;
    public function preview(DeezerTrack $track): string;                     // the MP3's bytes, kept in memory only
}
final readonly class DeezerPreviewFinder
{
    public function find(RecordingLookup $recording, int $durationMs): ?DeezerTrack;
}
final readonly class AnalyserClient
{
    public function __construct(HttpClientInterface $http, string $analyserUrl, RequestIdHolder $requestId);
    public function analyse(string $audio): ?Analysis;                       // null: the analyser could not read it (422); throws AnalyserDown
}
```

`RecordingLookup` gains `durationMs` (the match rule). The fake keeps returning every recording as found or not found;
it is never unavailable.

## Call stack

**After a read** (`ReadLibraryHandler` → `PlaylistIndexSync::readStep`, after the DJ's Liked songs; and `syncOne` after
a reload): `AudioLookupQueue::queue()` → transaction { `AudioLookupRepository::get()` → `AudioLookup::queue()` → save →
`CommandBus::dispatch(new LookUpAudioFeatures())` when it changed }.

**One lookup step** (worker, queue `audio_lookups`):

```mermaid
sequenceDiagram
    participant H as LookUpAudioFeaturesHandler
    participant R as AudioLookupRepository
    participant S as AudioFeatureStore
    participant C as AudioFeatureChain
    participant D as DeezerPreviewSource
    H->>R: get, waitsStill? end quietly
    H->>R: started, save
    H->>S: missing(20)
    alt none
        H->>R: done (idle)
    else a batch
        H->>C: lookup(batch)
        C->>D: lookup(those with an ISRC or artist and title)
        D-->>C: SourceAnswer (found, not found, stopped)
        C-->>H: LookupAnswer
        H->>S: save(answer)
        alt answer.stopped
            H->>R: waitUntil(retryAt), dispatchAfter, one transaction
        else
            H->>H: dispatch the next step
        end
    end
```

`DeezerPreviewSource::lookup`, per recording, one at a time: `DeezerPreviewFinder::find` (`DeezerApi::byIsrc`, else
`search` and the match rule) → none: not found → `DeezerApi::preview` → `AnalyserClient::analyse` → found (key and BPM,
either may be null) or not found (422). `DeezerUnavailable` or `AnalyserDown` stops the batch there: what was answered so
far is returned, the rest is unasked, `stopped` says until when (Deezer: `Retry-After` or 60 s; the analyser: 15 min).

`AudioFeatureChain::lookup`: for each source in order, the recordings it can take (`needsOneOf`) and that still lack
a key or a BPM; found values are merged without overwriting one an earlier source found, each with its origin; a
recording is not found when every source that could take it said no, or none could; the first `stopped` ends the
chain for the rest.

**Nightly**: scheduler → `ReadNightlyHandler` → for each `SourceAccountRepository::usersOf(source)` →
`CommandBus::dispatch(new QueueLibraryRead($user, 'nightly'))` (skips a user with a read on its way, as now).

**Header**: `GET /api/index` → `DbalIndexStatusQuery` (counts as now, `audio_lookup` row) → `IndexStore` → `app.ts`.

## Test plan

API (PHPUnit; Deezer and the analyser behind fakes, except the one integration test).

- `tests/Unit/Library/Domain/AudioLookupTest` — queues only from idle; started from queued and from a waiting lookup
  whose time has come, not before (`waitsStill`); done goes back to idle; a waiting lookup holds its reason and moment.
- `tests/Unit/AudioSources/AudioFeatureChainTest` — one source: its answer passes through with its origin; two sources:
  the second gets only what the first did not find (a missing BPM only), values never overwritten, origins per value;
  not found only when every source said no; a recording no source can take is not found; the first stopped source ends
  the chain and leaves the rest unasked.
- `tests/Unit/AudioSources/Deezer/DeezerPreviewFinderTest` (`MockHttpClient`) — ISRC hit; ISRC miss then search; a search
  hit with another artist is refused (the spike's wrong match); a duration more than 3 s off is refused; accents and
  case ignored; no preview URL is not found.
- `tests/Unit/AudioSources/Deezer/DeezerApiTest` — 429 with `Retry-After`, HTTP 200 with `error.code 4`, 5xx and a
  timeout are `DeezerUnavailable` with their retry moment; each refusal is logged with status, headers and body; calls
  are paced 200 ms apart (`MockClock`).
- `tests/Unit/AudioSources/DeezerPreviewSourceTest` — found, not found, the analyser's 422 is not found, an unavailable
  Deezer or analyser stops the batch keeping what was answered.
- `tests/Unit/Library/Application/Command/LookUpAudioFeaturesHandlerTest` — a batch is saved and the next step queued;
  nothing missing ends idle; a stopped answer saves what was answered, waits and queues the step for then, in one
  transaction; an early step ends quietly; no provider: nothing asked, idle.
- `tests/Integration/Library/Dbal/DbalAudioFeatureStoreTest` — order: the latest add over every user's playlist items
  and Liked songs, newest first, nulls last; each recording once; recordings with a status skipped; origins per value
  saved; not found saved without values.
- `tests/Integration/Library/Dbal/Query/DbalIndexStatusQueryTest` — + the lookup's state and resumesAt.
- `tests/Integration/Library/Dbal/Query/DbalPlaylistDetailQueryTest` — + keyBpmStatus found, pending and not_found.
- `tests/Integration/Library/Sync/PlaylistIndexSyncTest` — a finished read queues the lookup once; a second read while
  it runs queues nothing; a reload of one playlist queues it.
- `tests/Integration/AudioSources/AnalyserTest` — **the one test against the real analyser container**: a generated
  10-second MP3 (A minor chord pulsed at 120 BPM, built in the test with no file kept) comes back as `8A` and BPM within
  2 of 120; garbage bytes come back as 422.
- `tests/Integration/Account/ReadNightlyHandlerTest` — queues a nightly read for every user with a source login, none for
  one whose read is on its way; `NightlySchedule` is empty unless `FLOWKEY_NIGHTLY_READ`, and runs at
  `FLOWKEY_NIGHTLY_READ_AT` (a malformed time fails at start).
- `tests/Api/IndexStatusTest`, `tests/Api/PlaylistDetailTest` — the new fields through the real container.
- `tests/Unit/Architecture/DomainIsPlainPhpTest` — + only `AudioSources` knows `AudioSources\Deezer` and
  `AudioSources\Analyser`; Library knows no `AudioSources`.

Web (Vitest, TestBed with the real store and `HttpTestingController`).

- `index/index.store.spec.ts` — lookup state from the status; asks again after 60 s while looking up or waiting, stops
  when idle.
- `app.spec.ts` — header suffix "· looking up", "· goes on at 14:30", with the date when not today, none when idle.
- `set/suggestions.component.spec.ts` — notice D's words; notice B for a pending track, C for a not found one; the "so
  far" line while the lookup is not idle, not once it is.

E2E: none new (the fake source fills at once; the flows are unchanged). Behat: none.

## Least confident decisions

Decided at the gate (2026-12-29): the time of the nightly read is a setting, `FLOWKEY_NIGHTLY_READ_AT`
(`HH:MM` on Finnish time, default 03:00); the header asks for the status every 60 s only while the lookup runs or
waits, never while it is idle. The points below are approved as they are.

1. **MP3 decoded in memory with `soundfile`** (libsndfile ≥ 1.1 reads MP3), not Essentia's `MonoLoader`, which wants a
   file (door 12). The spike used files; the first slice checks that the numbers stay the same on the spike's previews.
2. **The step's batch of 20 and one recording at a time inside it.** Deezer allows no batch lookup; 20 keeps a step at
   about 15 s, so a deploy waits little. Larger batches are cheaper in queue rows only.
3. **The header polls the status every 60 s while the lookup is not idle.** The counts should move while the DJ watches
   for hours; it is our own API, not Spotify (the player rule is untouched). Alternative: only on focus, as the player.
4. **The analyser's 422 counts as not found** (a preview it cannot read), so it is never asked again. A bug in the
   analyser that answers 422 for good previews would then mark them for good; the origin's version (`essentia-1`) lets
   them be selected and asked again.
5. **`AudioFeatureFill` and `FakeAudioFeatureProvider` are removed**, not kept next to the new flow: the lookup no longer
   runs inside a read, and the fake becomes one `AudioSource` behind the same chain as Deezer.
6. **The `analyser` service always runs in dev and CI**: `make test` needs it for the one integration test; on the
   server it runs on `main` only.
