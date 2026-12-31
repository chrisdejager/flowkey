# Architecture: phase 3 — Key and BPM

Starts from `docs/architecture.md` (phase 2 as built) and the code. Decided before this gate: own analysis of a
30-second preview as the main key/BPM source, at the maintainer's own risk under Deezer's terms (spike, 2026-12-29); one lookup
flow with a setting per source; lookups from now back into the past.

## Fit

What exists: `AudioFeatureProvider` (port, `lookup(list<RecordingLookup>)`), `AudioFeatureFill` (asks the provider for
every recording without a status, in batches, at the end of every library read and after a playlist reload, inline),
`audio_features` (one row per recording, found or not found, origin per value), the fake provider, Suggestions, BPM
corrections, `GET /api/index`, the worker with its schedule `demo`.

What changes:

- **A new container, `analyser`**: Python 3 with Essentia and a small HTTP server from the standard library. One
  endpoint: audio bytes in, key and BPM out. It holds no state, writes nothing to disk and has no network access of its
  own: Flowkey fetches the preview and hands it over in memory, so no audio is ever stored (Deezer's terms, III.4).
  Only on instances that analyse (`main`); the demo and the previews run on the fake provider.
- **Lookups leave the library read.** At about 0.7 s per track with Deezer's pause (the DJ's library: about 2 hours)
  they cannot run inline in a read step of 60 s. A new message, `LookUpAudioFeatures`, on its own queue
  (`audio_lookups`, the same Doctrine transport) does one batch per step and queues the next while recordings are
  missing, like `ReadLibrary` does. The one worker consumes `library_reads` first, then `audio_lookups`, then the
  schedules: a read never waits behind lookups.
- **One lookup flow, a setting per source** (Gate 1). `AudioFeatureChain` implements the existing port: it asks
  the enabled sources in order, passes on only what is still missing (a key, a BPM, or both), and calls a recording
  "not found" only when every source said no. Each source has its settings: what it needs (ISRC, artist and title, or a
  reference in one music source), its batch size, the pause between its requests, and its order; a source that is busy
  (429, `Retry-After`) or down makes the step wait, it never stores "not found". Now one real source,
  `deezer_preview` (find the preview on Deezer by ISRC, else by artist and title, and have the analyser analyse it),
  plus the fake.
- **The nightly read**: a schedule `nightly` in the worker (as `demo`), on when `FLOWKEY_NIGHTLY_READ=true` (`main`):
  at 03:00 Finnish time a `ReadLibrary` for every user with a source login whose read is not already on its way. The
  lookups follow by themselves.
- **Suggestions, the header and the selected track** read the lookup's state: "· looking up", "· goes on at 14:30",
  and per track whether it was not looked up yet or not found.

```mermaid
flowchart LR
    dj([DJ in their browser]) --> web[web: Angular]
    web --> api[php: Symfony API]
    api --> db[(PostgreSQL)]
    worker[worker<br/>messenger:consume library_reads audio_lookups scheduler_nightly scheduler_demo] --> db
    worker -- MusicSource --> spotify[Spotify Web API]
    worker -- AudioFeatureChain: deezer_preview --> deezer[Deezer public API<br/>ISRC or search, preview MP3]
    worker -- preview bytes over HTTP --> analyser[analyser: Python + Essentia<br/>key and BPM, nothing stored]
    api -- queues ReadLibrary, LookUpAudioFeatures --> db
```

## Domain map

No new context. Key/BPM stays generic (behind `AudioFeatureProvider`), consumed by `Library` (core).

| Context | Kind | Change |
| --- | --- | --- |
| `Library` | core | `LookUpAudioFeatures` and its handler; `AudioLookup` (the lookup's state, one for the instance); the order of missing recordings; the read model of a track says why it has no key and BPM; Suggestions' notices |
| Key/BPM sources | generic | `AudioFeatureChain` with `SourceSettings`; `DeezerPreviewSource` (Deezer client + analyser client); the fake stays |
| `Account` | supporting | `NightlySchedule` (as `DemoSchedule`) |
| `Shared` | technical | `CallPacer` reused per key/BPM source |

```mermaid
flowchart LR
    library[Library<br/>core]
    sources[Key/BPM sources<br/>generic: chain, deezer_preview, fake]
    account[Account<br/>supporting: nightly schedule]
    shared[Shared<br/>technical]
    sources -- implements AudioFeatureProvider --> library
    account -- dispatches ReadLibrary --> library
    library --> shared
    sources --> shared
```

## Endpoints

- `GET /api/index` — as now (`tracks`, `withKeyAndBpm`) plus `lookup`: `{state: idle | looking_up | waiting, resumesAt}`
  for the header and the line under the match count.
- `GET /api/playlists/{id}` and the other track lists — each track gains `keyBpmStatus`: `found | pending | not_found`,
  so the selected track's notice says which.
- No new command: lookups are queued by the system (after a read, after a playlist reload, after a step), never by the
  DJ.

## Data

`audio_features` stays as it is (one-way door 4). Its origin columns get the method and its version:
`deezer_preview/essentia-1` (door 11 below). One new table for the lookup's state, one row for the instance (key/BPM
are global, so is their lookup):

```mermaid
erDiagram
    recording ||--o| audio_features : has
    audio_features {
        uuid recording_id PK
        text status "found or not_found"
        text camelot_key "nullable"
        text key_origin "source/method-version"
        numeric bpm "nullable"
        text bpm_origin "source/method-version"
        timestamptz fetched_at
    }
    audio_lookup {
        smallint id PK "always 1"
        text state "idle, queued, running or waiting"
        timestamptz resumes_at "while waiting"
        text wait_reason "source_busy or source_down, while waiting"
        timestamptz updated_at
    }
```

`sync_run.trigger` gains `nightly`.

Queries:
- **Next batch** (`AudioFeatureStore::missing`, changed): recordings in anyone's pool without an `audio_features` row,
  ordered by their latest add over every user's playlist items and Liked songs, newest first (nulls last), then by
  recording id; `LIMIT :batch`. Replaces "Liked songs first". Uses `playlist_item_reference`, `liked_song_pkey` and
  `source_reference_recording`; a few thousand candidate rows, sorted in memory.
- **Index status**: as now, plus `SELECT state, resumes_at FROM audio_lookup`.
- **Track lists**: the left join on `audio_features` already there; `keyBpmStatus` = `found`/`not_found` from its
  status, `pending` when there is no row.
- **Queue the lookup once**: `UPDATE audio_lookup SET state = 'queued' WHERE state = 'idle'`; only when a row changed is
  a message dispatched, in the same transaction (as `sync_run_active` guards reads).

## Flow

```mermaid
sequenceDiagram
    participant R as ReadLibraryHandler (worker)
    participant L as LookUpAudioFeaturesHandler (worker)
    participant S as AudioFeatureStore
    participant C as AudioFeatureChain
    participant D as Deezer API
    participant A as analyser
    R->>S: read done: queue the lookup if idle (audio_lookup idle to queued, dispatch)
    L->>S: running, next batch of 20, newest last add first
    loop each recording, one request at a time (pause per source)
        C->>D: GET /track/isrc:{isrc}, else /search artist and title (duration within 3 s)
        D-->>C: preview URL, or none
        C->>D: GET preview (30 s MP3, in memory)
        C->>A: POST /analyse (bytes)
        A-->>C: key, BPM
    end
    C-->>L: found per recording, not found only where every source said no
    L->>S: save batch (origin deezer_preview/essentia-1)
    alt more missing
        L->>L: dispatch the next step
    else none missing
        L->>S: idle
    end
    Note over L,D: a busy or failing source: nothing saved for the rest of the batch, state waiting with resumes_at, the next step delayed (DelayStamp)
```

The nightly read: `NightlySchedule` sends `ReadNightly` at 03:00 Europe/Helsinki; its handler queues a `ReadLibrary`
(trigger `nightly`) for every user with a `source_account`, skipping one whose read is on its way (`sync_run_active`).
A read whose login Spotify refuses fails as now; the DJ sees it when the DJ comes back.

The demo and `make fixtures` read Test DJ's library in the foreground right after the seed (`TestDjRead`); the lookup
step then runs in the foreground too, on the fake provider, so the demo opens with key and BPM.

## Debugging & observability

- Every step logs `audio_lookup.step` (batch size, found, not found, ms per source) and `audio_lookup.waiting` (source,
  reason, resumes at); the request id of the step travels to the analyser in `X-Request-Id`, which logs one line per
  analysis to stderr with it (duration, key, BPM, or the error).
- `select state, resumes_at, wait_reason from audio_lookup` shows where it is; `select key_origin, count(*) from
  audio_features group by 1` how far.
- Reproduce one analysis locally: `make analyse ISRC=…` (a console command that runs one recording through the chain
  and prints each step).
- The analyser's health: `GET /health`, its compose healthcheck.

## External

- **Deezer public API**, no key: `GET https://api.deezer.com/track/isrc:{ISRC}`, `GET /search?q=…`, the preview URL it
  returns (signed, short-lived: fetched right before the analysis, never stored). About 50 requests per 5 seconds per
  IP (unofficial); an overrun can come as HTTP 200 with error code 4, which counts as busy. Flowkey keeps to half of it
  (2026-12-29: do not hammer their servers): 25 requests per 5 seconds, one at a time (200 ms apart; two per
  track). A refusal (HTTP 429, or HTTP 200 with an error object) is logged whole (`deezer.refused`: status, headers,
  body), so we see exactly what Deezer sends when it blocks, and the lookup waits before it goes on.
- **Essentia** (AGPL-3.0, compatible with Flowkey's licence) and NumPy in the `analyser` image, from PyPI.
- Env names: `FLOWKEY_AUDIO_SOURCES` (ordered list: `deezer_preview` on `main`, `fake` on fakes, empty: no lookups),
  `DEEZER_CALL_INTERVAL_MS` (default 200: half of Deezer's limit), `ANALYSER_URL` (`http://analyser:8000`), `FLOWKEY_NIGHTLY_READ`.

## One-way doors

Phase 3's, continuing the numbering of `docs/architecture.md`:

11. **Origin with method and version** (`deezer_preview/essentia-1`). Protects: analysing again when the method
    improves (select by origin) and removing one source's values if its terms require it (door 4). Cheapest form: a
    convention in the existing text columns, no new column.
12. **No audio is ever stored.** The analyser receives bytes and returns numbers; no volume, no cache, no file. A
    preview URL is fetched right before use and not stored. Protects: Deezer's terms (III.4, *Local Storage*) as far as
    Flowkey can keep them, and a clean removal if the maintainer stops the source. Cheapest form: the design itself.
13. **"Not found" only when every enabled source said no; a busy or failing source never counts.** Extends door 10:
    a Deezer outage or an analyser crash must not mark the DJ's library "not found" for good. Cheapest form: the chain's
    rule and a waiting state.

## Decisions

1. **The analysis runs in its own `analyser` container (Python + Essentia), not in the PHP image** — Essentia has no PHP
   binding; adding Python and NumPy to the PHP image would grow every php and worker container and every preview. A
   new runtime in the stack: the maintainer's approval at this gate. Alternative: Essentia's prebuilt command-line extractor in
   the worker image, called per file: no HTTP, but a file on disk per analysis (door 12) and a much slower full
   extractor.
2. **Lookups on their own queue in the same worker, one batch of 20 per step** (about 15 s), the next step queued by
   the handler — the same proven shape as `ReadLibrary`: a deploy pauses it, a crash loses one batch at most, and a read
   goes first. Alternative: a second worker: twice the memory, and two processes pacing the same source.
3. **Settings per source, but only what the chosen source needs**: needs, batch size, pause between requests (the
   existing `CallPacer`), order, on or off. A quota per day or month is not built now (Deezer has none); it is the
   next field when a source needs one (Gate 1: "a limiter per source").
4. **Deezer by ISRC first, else by artist and title**, a search hit accepted only when one of its artists matches one
   of ours (case and accents ignored) and its duration is within 3 s of ours — the spike's one wrong match (another
   track by the same artist) would have been refused.
   Amended 2026-12-30: the base title must match too (the title without " - …", "(…)" or "[…]"), so another
   track of about the same length by the same artist is refused.
5. **The lookup's state is one row for the instance** (`audio_lookup`), not per user, as key and BPM are global; the
   order uses every user's latest add, so for one DJ it is theirs.
6. **The nightly read is a schedule in the worker** (AGENTS.md: symfony/scheduler, no cron), per instance by
   `FLOWKEY_NIGHTLY_READ`.
7. **The analyser only on `main`**: a compose profile `analysis`, started on instances that set it (open below).
8. **The maintainer's risk, recorded**: own analysis of Deezer previews is not cleared by Deezer's terms (spike, *Open for
   Gate 2*); the maintainer chose it on 2026-12-29. Turning it off is one setting (`FLOWKEY_AUDIO_SOURCES`).

Decided at the gate (2026-12-29):
- The analyser runs on `main` only (a compose profile `analysis` that the `main` instance turns on).
- It is tested by one PHP integration test against the real container (a generated tone with a known key and tempo);
  no Python test tooling in `make quality`.
