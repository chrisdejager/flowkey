# Slices: phase 3 — Key and BPM

Built on Gates 1–3. Each slice ends with the tests and quality gates green (`make quality`, `make e2e` where a flow is
touched) and `docs/architecture.md` matching the code.

### 1. Lookups as their own step, on fakes (walking skeleton)
After it, locally and on a preview: the library reads as before, and the key and BPM of the fake tracks come from the
new lookup step on the worker's queue `audio_lookups`, not from inside the read; the demo opens with key and BPM as
now. The new structure, thin: `audio_lookup` (migration, `AudioLookup`, repository), `AudioLookupQueue` called by
`readStep` and `syncOne`, `LookUpAudioFeatures` and its handler (batches, the next step, idle at the end),
`AudioFeatureProvider` returning a `LookupAnswer`, `App\AudioSources` with `AudioFeatureChain`, `AudioSource`,
`SourceSettings`, `AudioSources` (`FLOWKEY_AUDIO_SOURCES`) and `FakeAudioSource`; `AudioFeatureFill` and
`FakeAudioFeatureProvider` removed; the worker consumes `audio_lookups`; `TestDjRead` runs the lookup in the
foreground; the architecture test fences `AudioSources`. Order of the batches as now (Liked songs first).
- Depends on: none

### 2. Key and BPM from Deezer previews (real happy path)
After it, on `main`: after a read the DJ's tracks with an ISRC on Deezer get a key and BPM from the analyser, newest
batches as they come; the header count grows. The `analyser` container (`docker/analyser`, in both compose files,
profile `analysis` on the server, the third prod image), `AnalyserClient`, `DeezerApi` (ISRC lookup and preview,
paced 200 ms), `DeezerPreviewSource` (`deezer_preview/essentia-1`), the one integration test against the real
analyser, `make analyse` and `flowkey:audio:analyse`, `docs/deploy.md` and `docs/debugging.md`. First step: the
analyser decodes in memory and gives the spike's numbers on the spike's previews (Gate 3, least confident 1). Needs
the maintainer before it goes live: `COMPOSE_PROFILES=analysis` and `FLOWKEY_AUDIO_SOURCES=deezer_preview` in `main`'s `.env`
(*Stop and ask*).
- Depends on: 1

### 3. From now back into the past
After it: the track the DJ added last, to any playlist or their Liked songs, is looked up first, across every user's
pool; each recording once. `DbalAudioFeatureStore::missing` with the new order, its integration test.
- Depends on: 1

### 4. A busy or failing source waits
After it: when Deezer refuses (429, or HTTP 200 with error code 4, or 5xx, or a timeout) or the analyser is down, what
was found so far is kept, the lookup waits until Deezer's `Retry-After` (else 60 s) or 15 min for the analyser, and goes
on by itself; nothing is marked not found for it. Every refusal is logged whole (`deezer.refused`). A preview the
analyser cannot read (422) is not found. `AudioSourceUnavailable`, the waiting state and `dispatchAfter`, the early
step, their unit tests.
- Depends on: 2

### 5. Found by artist and title
After it: a track without an ISRC on Deezer is found by artist and title, accepted only when an artist matches and the
duration is within 3 s; the spike's wrong match is refused. `DeezerApi::search`, `DeezerPreviewFinder` with the match
rule, `RecordingLookup::durationMs`.
- Depends on: 2

### 6. The DJ sees the lookup
After it: the header says "· looking up" or "· goes on at 14:30" and asks again every 60 s while the lookup runs or
waits; Suggestions shows the "so far" line while it is not done; a selected track without key and BPM gets notice B
(not looked up yet) or C (no source knows it); before any track has them, notice D with its new words.
`GET /api/index` with `lookup`, `keyBpmStatus` on playlist items, `IndexStore`, `app.ts`, `SuggestionsComponent`,
`docs/design.md`.
- Depends on: 4 (the waiting state)

### 7. The nightly read
After it, on `main`: every night at `FLOWKEY_NIGHTLY_READ_AT` (03:00 Finnish time) the DJ's library is read by itself,
and the lookup of new tracks follows. `NightlySchedule`, `ReadNightly` and its handler, `ReadTrigger::Nightly`
(migration), `SourceAccountRepository::usersOf`, the worker consumes `scheduler_nightly`; `FLOWKEY_NIGHTLY_READ=true` on
`main` (*Stop and ask*, with slice 2's variables).
- Depends on: 1

Independent once 1 and 2 are done: 3, 4, 5 and 7 (6 waits for 4).
