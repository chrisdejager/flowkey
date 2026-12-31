# 4 — A busy or failing source waits

Log of slice 4 of phase 3 (`../04-slices.md`, Gates 1–4 approved), built in autopilot on
`phase-3-key-bpm/04-source-waits`, from `8879ea1` (`phase-3-key-bpm/02-deezer-previews`), next to slices 3 and 5. Slice 5
(`0be0131`, with slice 3 in it) was merged in after the review, so its pull request is stacked on
`phase-3-key-bpm/05-search` (*Merged with slice 5*).

## What was built

In reading order: domain, port, sources, application, UI, tests.

1. **The waiting state** (`AudioLookupTest`, `DoctrineAudioLookupRepositoryTest`). `LookupState::Waiting`,
   `LookupWaitReason` (`source_busy`, `source_down`), `AudioLookup::waitUntil`, `waitsStill`, `resumesAt`, `waitReason`.
   The moment is kept in whole seconds, rounded up, as the column holds it, so it is never before the one the source
   named. `started` refuses a lookup that waits still; every other move clears the moment and the reason. Slice 1's
   migration had the columns and their checks already.
2. **Why a source stopped** (`Library\Application\Port\AudioSourceUnavailable`: source, busy or down, until when), as
   `$stopped` in `SourceAnswer` and `LookupAnswer`: the recordings in neither list were not answered.
3. **Deezer's refusals** (`DeezerApiTest`, `RetryAfterTest`). `DeezerUnavailable` carries `busy` and `retryAt`, set in
   the two places every call goes through: `refused()` (any answer that is no use) and `answer()` (no answer).
   `RetryAfter` reads the header in both HTTP forms, seconds and a date (also the two obsolete date notations RFC 9110
   asks a recipient to accept); no header, 0, a negative number, a passed date or anything else is 60 s.
4. **The source stops** (`DeezerPreviewSourceTest`). `DeezerPreviewSource::lookup` returns what it answered so far with
   `stopped` when Deezer is unavailable (its moment) or the analyser is down (15 minutes), and logs
   `deezer_preview.stopped` (recording, ISRC, why, until when).
5. **The chain** (`AudioFeatureChainTest`). A stopped source is asked no further batch; the recordings it did not
   answer are left out of the whole answer and asked of no later source; what it did answer still goes to the next
   source. The first source that stopped says until when.
6. **The step** (`LookUpAudioFeaturesHandlerTest`). On `stopped`: store the answer, `waitUntil`, and
   `dispatchAfter` the next step, in one transaction; `audio_lookup.waiting` (source, reason, `resumes_at`). A step that
   comes while the lookup waits still ends quietly (`audio_lookup.early_step`). `AudioLookupQueue` needed no change: a
   waiting lookup is not idle, so a read queues nothing (`AudioLookupQueueTest`).
7. **UI** (`AnalyseCommandTest`). `flowkey:audio:analyse` says that a source cannot answer now and until when, instead
   of "Not found".
8. **On the real queue** (`WaitingLookupTest`). No test covered a delayed message on the Doctrine transport (all have
   it in memory). This one runs Messenger's `Worker` on it with the container's own handler and Deezer source, Deezer's
   answers scripted: a 429 after the first recording leaves that one stored and one message whose `available_at` is not
   before `resumes_at`; the worker leaves it alone until then; once the time has come the lookup finishes by itself. A
   second test: when the next step cannot be queued, neither the answer nor the wait is kept.
9. **Docs.** `docs/architecture.md`, `docs/debugging.md` (*A lookup that waits*, and how to have it go on now),
   `docs/deploy.md`, `docs/glossary.md`.

## Decisions

- **Busy or down**: an answer Deezer gave below 500 (429, an error object, an answer without a track) is `source_busy`;
  a 5xx, no answer, and the analyser are `source_down`. Only the log and `wait_reason` show the difference.
- **Every refusal waits, not only the four named ones**: also another error object, a 403 or 404 of the API itself or
  an answer that is no JSON, as they were refusals in slice 2 already. Marking not found for them could mark the DJ's
  whole library when Deezer blocks the server (door 13).
- **A code that is no ISRC is not asked** (`DeezerApi::byIsrc`: 12 letters and digits, separators and blanks left out
  first). Checked by hand on Deezer:
  unknown or oddly written codes are "no data" (800), but a blank in the URL is a 403 page and a slash a 404 page. With
  the wait, one such track would be asked again every minute for ever and hold up all others.
- **At most a week** for a `Retry-After`: a longer one, or a nonsense number, is cut to that, as nothing else ends a wait.
- **What an earlier source found is dropped when a later one stops at that recording**: a stored recording is never
  completed later, so storing its key alone would lose its BPM for good. Only matters with two real sources.
- **`ms` in `audio_lookup.step` comes from the injected clock**, not `hrtime`, so the test pins it.

## Deviations from Gate 3

- `$stopped` is the last parameter with default null in `SourceAnswer` and `LookupAnswer`, so a source or test that
  never stops leaves it out.
- `DeezerPreviewSource` takes the clock, for the analyser's 15 minutes; `AnalyserDown` stays without a moment.

## Known limits

- **One track that is refused every time holds up the lookup**: a preview that crashes the analyser, or an error object
  Deezer gives for one ISRC. `deezer_preview.stopped` names it. A search can no longer cause it by its own query: a query Deezer
  rejects has no hits (slice 5, *Review* 1).
- A lookup that waits with its message lost stays waiting, as a queued or running one does (the stall rule is open for
  the maintainer).
- **Found, not fixed: the mutation gate counts mutants as killed that no test kills.** Infection runs PHPUnit with
  `TEST_TOKEN=1`, `doctrine.yaml` turns that into the database `flowkey_test1`, which nothing creates, so every
  database test fails and "kills" any mutant it covers. This slice's logic files were therefore checked with the
  coverage of the unit tests alone: every covered mutant killed.

## Review

Verdict: approve with minor findings. All fixed, the first one test first:

1. **A valid ISRC written with separators or blanks** (`GB-DUW-00-00059`, a trailing blank) was not asked and so stored
   as not found for good. `DeezerApi::byIsrc` now leaves out everything that is no letter or digit, and only then
   requires 12 characters (`DeezerApiTest`).
2. **No way out when one track holds up the lookup**: `docs/debugging.md`, *One track holds up the lookup*: restart the
   analyser first when it timed out (one request at a time; docker does not restart an unhealthy container by itself),
   else store that recording as not found by hand. The SQL was run once on the test database.
3. Lines past the width around them, in `MessengerCommandBus` and `docs/debugging.md`.

Left open:

- **For the maintainer: a track that is refused every time stalls the lookup**, accepted for now (*Known limits*). The reviewer's
  alternative: remember the recording the lookup stopped at and put it last in the next batch, which changes door 13.
- **Known gap: a redelivered step can start a second chain of steps.** Harmless: both do the same work and end together.
- **For slice 6**: `waiting` with a `resumes_at` in the past can last for minutes, while a library read goes first in the
  worker, so the header must not say "goes on at" a moment that has passed.

## Merged with slice 5

What the merge decided, where both slices changed the same code:

- **Every refusal of Deezer carries busy or down and its moment, a search's too** (`DeezerApi::refused()` and `answer()`,
  which slice 5's `json()` goes through). Only a search's refusal about the query itself (`isAboutTheQuery`) is no hits;
  it is still logged whole. So a search that gets a 401, 403, 429, 5xx, a quota or an answer without hits, or no answer at
  all, makes the lookup wait (`DeezerApiTest`), and stops the batch with what was answered kept (`DeezerPreviewSourceTest`,
  and `WaitingLookupTest` on the real queue: there the search is what Deezer refuses).
- **A code that is no ISRC goes on to the search**: `byIsrc` answers null for it without asking, which the finder takes as
  not found by ISRC (`DeezerPreviewFinderTest`).
- **A recording whose search was refused is asked again from the start**, by its ISRC first: one call more, and nothing
  to remember between steps.
- **An answer that stopped before anything was found stores nothing** through the same statement as any other, as slice 5
  took the early return out of `DbalAudioFeatureStore::save` (`DbalAudioFeatureStoreTest`).
- `docs/deploy.md` no longer describes turning the source on before slices 4 and 5; how to clear the rows that were
  marked not found before the search existed stays.
