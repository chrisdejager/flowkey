# 2 — Key and BPM from Deezer previews

Log of slice 2 of phase 3 (`../04-slices.md`, Gates 1–4 approved), built in autopilot on
`phase-3-key-bpm/02-deezer-previews`, stacked on `phase-3-key-bpm/01-lookup-step` (`e9f1ad8`).

## First step: the analyser gives the spike's numbers (Gate 3, least confident 1)

Proven before anything was built on it. The analyser container (`docker/analyser`, final image: read-only
filesystem, every package pinned) analysed the spike's 89 previews (the tracks ReccoBeats knew; kept outside the repo,
in the session's scratchpad, as the spike's were) the way Flowkey sends them, the bytes over HTTP, decoded in memory:

| | Spike (files, `MonoLoader`) | Analyser (in memory, `soundfile`) |
| --- | --- | --- |
| Key (`edma`) against ReccoBeats: same / neighbour / relative / diagonal / further | 35 / 20 / 4 / 17 / 13 | 35 / 20 / 4 / 17 / 13 |
| BPM (`degara`) against ReccoBeats: within 2 / half or double / further | 81 / 2 / 6 | 81 / 2 / 6 |
| Key per track, analyser against the spike | | the same on 89 of 89 |
| BPM per track, analyser against the spike's `degara` | | at most 0.38 apart, 88 within 0.1 |
| Time per preview | 0.16 s for the BPM alone | 0.13 s for decoding, BPM and key |

The first try failed on every preview: **libsndfile does not skip an ID3v2 tag when it reads from memory** (from a file
on disk it does), and every Deezer preview starts with an empty ID3v2.4 tag, so `soundfile` on `BytesIO` said "Format
not recognised". `analyse.py` now drops a leading ID3v2 tag (its size from the header, plus the footer when flagged)
before decoding; the integration test sends Deezer's empty tag in front of its MP3. Decoded from memory, a preview comes out 28
samples shorter (of 1.3 million) than from the file, likely why one track's BPM is 0.38 apart.

End to end, once, by hand (the only real Deezer calls of the slice; no test calls Deezer): `flowkey:audio:analyse` on
a dev recording given one of the spike's ISRCs found the track on Deezer, fetched its preview and got `4A`, 127.1 BPM,
the same as the analyser on the spike's file; the analyser's log line carried the analysis id Flowkey sent.

## What was built

In reading order: domain, application, infrastructure, UI, tests.

1. **No domain change.** The origin `deezer_preview/essentia-1` is a convention in the existing columns (door 11).
2. **Port** (`DbalAudioFeatureStoreTest`). `AudioFeatureStore::recordingWithIsrc(string)`: a recording of the library
   with that ISRC (any case), whatever its status, for the command below; `DbalAudioFeatureStore` shares the row
   mapping with `missing()`.
3. **The analyser** (`docker/analyser`). `analyse.py`: `http.server` of the standard library, one request at a time
   (Essentia's algorithms are not thread-safe); `POST /analyse` decodes the body in memory (`soundfile`, after the ID3
   tag), mono, resampled to 44.1 kHz when it is not, `RhythmExtractor2013(method="degara")`,
   `KeyExtractor(profileType="edma")`, Camelot; answers `{"key": "8A", "bpm": 120.2}` (either may be null), 422 for
   bytes it cannot read or cannot analyse, or more than 5 MB (after review); a BPM outside 40–250 is none; `GET /health`. One JSON line per analysis to stderr with the caller's
   `X-Request-Id`. `Dockerfile`: `python:3.13-slim`, `requirements.txt` with every package pinned (installed with
   `--no-deps`), a non-root user, a healthcheck; the optional build secret `ca-certificates` for pip behind a proxy.
4. **The analyser's client** (`AnalyserClientTest`). `AudioSources\Analyser\AnalyserClient::analyse(string, string): ?AudioFeatures`:
   `POST {ANALYSER_URL}/analyse` with the caller's analysis id as `X-Request-Id` (after review); 422 is null; any other status, no
   answer, or an answer not as agreed (not JSON, no `key`/`bpm`, a key that is no Camelot code, a BPM of 0) is
   `AnalyserDown`, whose message names the analysis id.
5. **Deezer** (`DeezerApiTest`). `AudioSources\Deezer\DeezerApi`: `byIsrc` (`GET https://api.deezer.com/track/isrc:{ISRC}`,
   in capitals) returns a `DeezerTrack` (id, preview URL), null for Deezer's "no data" (error code 800) or a track
   without a preview; `preview` returns the MP3's bytes. Every call is paced (`CallPacer`, `DEEZER_CALL_INTERVAL_MS`,
   200 in `api/.env`: two calls per track, 200 ms apart). Anything but a usable answer (429, another error object such
   as code 4, 5xx, not JSON, a track without an id) is logged whole (`deezer.refused`: URL, status, headers, body) and
   thrown as `DeezerUnavailable`; no answer at all (a timeout) is `DeezerUnavailable` too. A preview refused with a 4xx
   other than 429 is no preview (after review).
6. **The source** (`DeezerPreviewSourceTest`). `AudioSources\DeezerPreviewSource` (`deezer_preview/essentia-1`, needs
   an ISRC, batches of 20): per recording, one at a time, the track by ISRC, its preview, the analyser. Not found: no
   preview on Deezer, Deezer refused the preview, the analyser cannot analyse it (422), or it found neither key nor BPM. One log line per recording
   (`deezer_preview.analysed` with key and BPM, or `deezer_preview.not_found` with `why`). The preview's bytes
   exist only inside one private call. `DeezerUnavailable` and `AnalyserDown` go on up and fail the step, which leaves
   the lookup idle (slice 1), so nothing is marked not found for them (door 13).
7. **Wiring** (`SourceAdaptersWiringTest`). `services.yaml`: `deezer_preview` in the `AudioSources` locator, its pacer
   (`flowkey.deezer.pacer`), `ANALYSER_URL`; `api/.env`: `ANALYSER_URL=http://analyser:8000`,
   `DEEZER_CALL_INTERVAL_MS=200`. The wiring test proves `FLOWKEY_AUDIO_SOURCES=deezer_preview` on Spotify builds a
   chain that goes to `api.deezer.com/track/isrc:…` (refused by the test container's transport: no test calls Deezer).
   The architecture test lets `AudioSources` use `Shared` (Gate 2's domain map: `CallPacer` per key/BPM source).
8. **UI** (`AnalyseCommandTest`). `flowkey:audio:analyse <isrc>` (`Library\Infrastructure\Console\AnalyseCommand`):
   the library's recording with that ISRC through the instance's chain, the answer printed (key and BPM with their
   origins, or not found with its origin), nothing stored; refused without a source or without such a recording.
   `make analyse ISRC=…` runs it in php with `FLOWKEY_AUDIO_SOURCES=deezer_preview`.
9. **Containers and images.** `compose.yaml`: `analyser` (`flowkey-analyser:local`, read-only, no port), always on;
   `make analyser-image` builds it before `setup` and `up` (from the layer cache in seconds, with `BUILD_CA_CERTS`
   behind a proxy); `make analyser-logs`. `compose.deploy.yml`: `analyser` with `profiles: [analysis]`,
   `flowkey-prod-analyser:${DEPLOY_SHA}`, read-only, `mem_limit: 384m`, the hourly healthcheck of the other services.
   `prod-images.yml` builds it as the third image for every commit (the compose file names it by the commit);
   `release.yml` checks and version-tags it with the other two; `make preview-images` builds it too.
10. **Tests elsewhere.** `AnalyserTest`, the one test against the real analyser (Symfony's real HTTP client): a kept
    10-second MP3 of an A minor chord struck at 120 BPM (`tests/Fixtures/audio/a-minor-120-bpm.mp3`, made by the
    script next to it in the analyser's image, byte for byte the same each time) with Deezer's empty ID3 tag in front
    comes back as `8A` within 2 of 120 BPM (119.9); garbage bytes as no analysis (422).
11. **Docs.** `docs/architecture.md` (intro, five containers and the fit diagram with the analyser and Deezer, the
    lookup bullet and its sequence diagram with the per-recording loop, the domain map and its diagram, the fence,
    debugging lines, *External*, doors 11 and 12, decisions 4 and 5), `docs/debugging.md` (the source's and the
    analyser's log lines, `make analyse`), `docs/deploy.md` (the third image, the profile, *Key and BPM on `main`*,
    *Running your own*), `docs/glossary.md` (key/BPM source, origin, analyser, preview), `docs/dependencies.md` (the
    analyser's packages and how to update them).

## Decisions

- **The analyser drops a leading ID3v2 tag** before decoding (above): the only way to decode Deezer's previews in
  memory with `soundfile`, without a file on disk (door 12) or a new decoder.
- **The analyser's 422 is not found now**, not in slice 4 (`04-slices.md` lists it there): `AnalyserClient` returns
  null for it as Gate 3's signature says, and a failing step instead would stop the whole lookup on one unreadable
  preview, at every read. Slice 4 keeps its other part: `AnalyserDown` and `DeezerUnavailable` make the lookup wait.
- **Until slice 4, an unavailable Deezer or analyser fails the step** (the lookup idle, the next read queues it again):
  nothing is marked not found for them, which is door 13; what the step found before is not stored.
- **A refusal is logged whole already** (`deezer.refused`), as the refusal is thrown here anyway and Gate 2 asks for
  it on Deezer; slice 4 adds the retry moment.
- **One log line per recording** (`deezer_preview.analysed` / `.not_found`) at info: grep an ISRC to see why a track
  has no key or BPM, and `flowkey:audio:analyse` shows its steps on stderr through the same lines. About 10,000 lines
  over her first lookup, then only her new tracks.
- **An id per analysis** (a UUIDv7 the source makes): a lookup runs in the worker, outside any request, so there is no
  request id to pass on; the source's line logs it as `analysis`, the analyser's as `request_id` (after review).
- **The analyser's filesystem is read-only** in both compose files, so door 12 is enforced by the container, not only
  by its code.
- **`requirements.txt` pins every Python package**, Essentia's and soundfile's dependencies too, installed with
  `--no-deps`: the image is the same on every build, as the lock files do for PHP and npm.

## Deviations from Gate 3

- **The integration test's MP3 is a kept file**, not built in the test: PHP has no MP3 encoder, and adding one (ffmpeg
  or LAME in the php image) would be a new dependency. It is a synthetic chord, no one's recording, so door 12 is
  untouched; its generator sits next to it.
- **`AnalyserClient::analyse` returns `?AudioFeatures`**, not a separate `Analysis`: the same two nullable values with
  the same meaning already exist in the port; and it takes no `RequestIdHolder` (none exists, and no analysis runs in a
  request: the source passes an id per analysis instead).
- **`DeezerTrack` holds the id and the preview URL only**: artists and duration are for the match rule of slice 5,
  which adds them with `search`. `DeezerApi` takes no clock yet: the retry moment is slice 4's.
- **`AnalyseCommand` sits in `Library\Infrastructure\Console`**, with Library's five other console commands, not in
  `Library\UI\Console`; it takes an ISRC only (`<artist> - <title>` comes with slice 5's search). It finds the
  recording in the library (`AudioFeatureStore::recordingWithIsrc`, new) rather than making one up, so the chain gets
  its real reference, title and artists (and slice 5 its duration).
- **`docker/analyser/requirements.txt`** next to the Dockerfile instead of the versions in its `pip install` line.
- **`release.yml`** also checks and version-tags the analyser image (Gate 3 names only `prod-images.yml`): a release
  is what a self-hoster runs, and `compose.deploy.yml` names the analyser by the same tag.
- **The architecture test lets `AudioSources` use `Shared`**: slice 1's fence allowed only `Library`'s port and domain,
  but Gate 2's domain map has the key/BPM sources use `Shared`'s `CallPacer`.

## Assumptions

- **`COMPOSE_PROFILES=analysis` for `main` alone**: `docs/deploy.md` says where it must not go (the repo's one `.env`
  starts it on every preview; the instance file reaches only the containers). Where compose-deploy takes a compose
  variable for one environment is compose-deploy's, not in this repo: **open for the maintainer** at the deploy, with
  `FLOWKEY_AUDIO_SOURCES=deezer_preview` in `flowkey--main.env`.
- The analyser sits on the project's default network like every service (it makes no calls of its own); an
  `internal` network for it is left out, as compose-deploy's rules for networks are not known here.
- `mem_limit: 384m`: the analyser took about 145 MB after the 89 previews.
- Deezer's "no data" is error code 800 (seen in the spike); every other error object is a refusal.

## Review

Verdict: approve with minor findings. All fixed, test first (`89117bf`; `b02c30f` pins two status edges Infection found):

1. **One bad track stopped the lookup for everyone** (major). A preview refused with a 4xx other than 429 (a CDN 403 or
   404 for one track) was `DeezerUnavailable`, and as `missing()` keeps its order the same batch failed at every read.
   It is now no preview, still logged whole: the recording is not found (`Deezer refused the preview`). In the analyser
   any exception of the analysis closed the socket (`AnalyserDown`, the same stall); it is now caught per request,
   logged with the request id and answered 422 (not found; Gate 3 decision 4 accepts that through the origin version).
   `AnalyserTest` shows it with a WAV at 100 Hz, which Essentia cannot resample.
2. **Silence gave 738.3 BPM**, stored as found: a BPM outside 40–250 is now none, so silence is not found (slice 1's
   rule for a found answer with neither value). `AnalyserTest`: a second of silence has neither.
3. **The analyser's limits**: at most 5 MB (20 MB decoded to about 440 MB and would be killed under 384 MB; a larger
   body is read and dropped in chunks, so the caller gets the 422 instead of a closed socket), and a connection silent
   for 60 s is dropped (`Handler.timeout`). Found while testing: **Essentia loops for ever on NaN samples**, which
   would hold the one-request-at-a-time analyser for good; samples that are no numbers are now unreadable (422).
   `AnalyserTest` covers both.
4. **Door 12 by construction**: the preview's response is buffered in `php://memory` (HttpClient's `php://temp`
   spills to a file above 2 MB; `DeezerApiTest` checks the buffer); `deezer.refused` leaves out a body of type
   `audio/*`.
5. `AnalyserClientTest` asserts the 30 s timeout.
6. **Joinable logs**: `DeezerPreviewSource` makes the analysis id and passes it to `AnalyserClient::analyse`;
   `deezer_preview.analysed` and `.not_found` log it as `analysis`.
7. **The analyser's own logic** in `AnalyserTest`: a 48 kHz WAV built in the test (the resample path) is `8A` at 120
   BPM, and an ID3v2.4 tag with its footer flag in front of the MP3 is skipped.
8. `docs/deploy.md`, *Key and BPM on `main`*: what turning the source on before slices 4 and 5 means, and how to clear
   those not-found rows by origin.

Left open: nothing from the review. Still open for the maintainer, as before: where compose-deploy takes
`COMPOSE_PROFILES=analysis` for `main` alone.

## Proof

See the report of the gate run (`make quality INFECTION_BASE=origin/phase-3-key-bpm/01-lookup-step`, `make e2e`) on
the final commit.
