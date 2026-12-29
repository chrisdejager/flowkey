# 5 — Found by artist and title

Built on `phase-3-key-bpm/05-search` from slice 2; slice 3 was merged in after the build, so its pull request is stacked on
`phase-3-key-bpm/03-newest-first`.

A track without a preview on Deezer by its ISRC (it has no ISRC, or Deezer does not know it or has no preview for it) is
found by artist and title, accepted only when an artist matches and the duration is within 3 s.

## What was built

- `DeezerApi::search(artist, title)`: `GET /search?q=artist:"…" track:"…"`, the hits with a preview in Deezer's order. It
  goes through the same paced call and the same refusal path as `byIsrc` (new private `json()`), so a busy Deezer is
  `DeezerUnavailable`, never "not found", and what slice 4 does with a refusal holds for a search too.
- `DeezerPreviewFinder::find`: by ISRC first, else the search and the match rule: one of the recording's artists, accents
  and case ignored, and at most 3,000 ms apart; the first such hit in Deezer's order. One log line per search,
  `deezer_preview.searched` (artist, title, duration, how many hits, the track taken).
- `DeezerTrack` with its artists and duration, `RecordingLookup::durationMs` (selected in `DbalAudioFeatureStore`), and
  `DeezerPreviewSource` takes a recording with an ISRC or an artist and title.
- `flowkey:audio:analyse "<artist> - <title>"`, and `make analyse TRACK="…"`: one recording without an ISRC by hand
  (slice 2 left it to this slice).

## Decisions

- **The query names the first artist only.** Deezer's hits carry one artist, its main one, and services put that one
  first. The match rule looks at all of the recording's artists.
- **A quote or backslash in a name becomes a space in the query**: Deezer documents no way to escape a quote inside a
  quoted field. Everything else is URL-encoded and stays as it is.
- **Accents and case ignored through ICU** (`intl`, already in the php image): marks removed, Latin letters to their
  ASCII form (`ø` is `o`, `ß` is `ss`), small letters. No other likeness counts: "Ilse Dun Tribute" is not "Ilse Dun".
- **The title is not compared**, as Gate 2's rule names artist and duration only.
- **An ISRC hit is not checked against artist and duration**: an ISRC names the recording.
- **A hit without an artist or a duration never matches**, a hit that is no track or has no preview is skipped: one odd
  hit does not stop the lookup. An answer without a list of hits is a refusal.
- **The origin stays `deezer_preview/essentia-1`**: the analysis did not change. So recordings marked not found before
  this slice are not asked again by themselves; `docs/deploy.md` keeps the statement that clears them.

## Deviations from Gate 3

- **`AudioFeatureStore::recordingByArtistAndTitle`** is new in the port (not in Gate 3), for the command's second form:
  one of the artists and the whole title, case ignored; of several the first by id.
- **`DeezerApi::search(string $artist, string $title)`** instead of `(string $title, array $artists)`: one artist is what
  it can use, and a list would hide that the rest is ignored.
- **`DeezerPreviewFinder::find(RecordingLookup)`** without the separate `int $durationMs`: the lookup holds it.
- **The finder takes a logger**, for the search's log line.

## Assumptions

- The search's query form and answer (`data[]` with `id`, `duration` in seconds, `preview`, `artist.name`) were built
  from Deezer's public documentation, as the spike kept no search answer; one real search by hand afterwards (a well-known
  track) answered in exactly that shape. No test calls Deezer.

## Proof

Written test first. The spike's wrong match (another track by the same artist, another length) is refused in
`DeezerPreviewFinderTest`; her real track is not named, as the repository is public.
