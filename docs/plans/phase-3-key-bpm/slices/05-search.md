# 5 — Found by artist and title

Built on `phase-3-key-bpm/05-search` from slice 2; slice 3 was merged in after the build, so its pull request is stacked on
`phase-3-key-bpm/03-newest-first`.

A track without a preview on Deezer by its ISRC (it has no ISRC, or Deezer does not know it or has no preview for it) is
found by artist and title, accepted only when an artist and the title match and the duration is within 3 s.

## What was built

- `DeezerApi::search(artist, title)`: `GET /search?q=artist:"…" track:"…"`, the hits with a preview in Deezer's order. It
  goes through the same paced call and the same refusal path as `byIsrc` (new private `json()`), so a busy Deezer is
  `DeezerUnavailable`, never "not found", and what slice 4 does with a refusal holds for a search too. Only a query
  that Deezer itself rejects is no hits (*Review* 1).
- `DeezerPreviewFinder::find`: by ISRC first, else the search and the match rule: one of the recording's artists, accents
  and case ignored, the same base title, and at most 3,000 ms apart; of several the closest in duration, then Deezer's
  order. One log line per search, `deezer_preview.searched` (artist, title, duration, how many hits, the track taken and its title).
- `DeezerTrack` with its artists, duration and title, `RecordingLookup::durationMs` (selected in `DbalAudioFeatureStore`), and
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
- **The base title must be the same** (2026-12-30, on top of Gate 2's artist and duration): the title up to
  " - ", "(", "[", "feat.", "ft." or "featuring", folded as artist names are and with blanks collapsed. So "Copper
  (Extended Mix)" is "Copper - Extended Mix" and "Copper", not "Silver" or "Copper Sky". When nothing is left ("(Intro)")
  the whole title counts. A hit without a title, or a title that folds to nothing, never matches.
- **An ISRC hit is not checked against artist and duration**: an ISRC names the recording.
- **A hit without an artist, a title or a duration never matches**, a hit that is no track or has no preview is skipped:
  one odd hit does not stop the lookup. An answer without a list of hits is a refusal.
- **The origin stays `deezer_preview/essentia-1`**: the analysis did not change. So recordings marked not found before
  this slice are not asked again by themselves: with that origin when Deezer did not have their ISRC, with origin `none`
  when they have no ISRC (`AudioFeatureChain::NO_SOURCE`: no source could take them). The statement in `docs/deploy.md`
  clears both.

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

- Deezer's error code 500 (`ParameterException`, with HTTP 200) is confirmed: slice 4's builder got it by hand for an empty
  `q`. 501 (a missing parameter) and 600 (an invalid query) are the reviewer's and the builder's recollection of Deezer's
  documentation; its page asks for a login and a web search found no table (2026-12-29). A wrong one would show as
  `deezer.refused` in the log.
- A 401 or 403 on a search is taken as a block of our address, never as this query's fault: the query is URL-encoded in
  one parameter, so a 403 about the query itself is unlikely, and a block must not mark tracks not found for good (one-way
  door 13).

## Known gaps

A wrong track that the match rule still accepts: another remix of the same title by the same artist, within 3 s (a test
case states it; it shows in `matched_title`).

Right tracks that the match rule refuses, so they stay not found:

- an artist in another script ("Кино" on one service, "Kino" on the other);
- "&" on one service and "and" on the other;
- a duo listed as one artist on one service and as two on the other;
- a track whose main artist on Deezer is our second: the query names our first artist only, so Deezer may not return it;
- a title with other punctuation or spelling on the two services.

## Review

Findings, and what was done with them (each fixed test first):

1. **A query Deezer rejects stopped the lookup for everyone** (major), as `missing()` hands out the same batch again. For
   a search only, error codes 500, 501 and 600, "no data", and a 4xx other than 401, 403 and 429 without an error code
   are now no hits for this track, still logged whole. 401, 403, 429, 5xx, a quota, a busy service, unknown codes and an answer that is not JSON
   with status 200 stay `DeezerUnavailable`; for an ISRC nothing changed.
2. **The `DELETE` in `docs/deploy.md` missed the tracks without an ISRC**: the chain stored them with origin `none`. It
   now takes both origins, and the decision above says why.
3. **The first accepted hit was taken**, though another could be closer in duration: now the closest, with Deezer's
   order for those as close.
4. **Nothing to compare or search by**: a query field that is empty once cleaned is not searched, and an artist name that
   folds to nothing (accents only, a space) never matches.
5. **The spike's wrong match had our own title in its test**; it now has another one, and a second case has
   another title by the same artist within 3 s: accepted at first, refused since the title counts (9).
6. **A wrong match was invisible in the log**: `deezer_preview.searched` has `matched_title`.

7. **A 401 or 403 on a search stays `DeezerUnavailable`** (after the fixes above): it looks like a block of our address.
8. **`DbalAudioFeatureStore::save` lost its early return for an empty answer**: with real test databases for mutation
   testing it showed as redundant, as the statement itself stores nothing then (`DbalAudioFeatureStoreTest` saves one).

9. **Another track by the same artist within 3 s was accepted**: put to the maintainer as a Gate 2 decision, who decided on
   2026-12-30 that the base title must be the same too (*Decisions*).

Left open: nothing.

## Proof

Written test first. The spike's wrong match (another track by the same artist, another length) is refused in
`DeezerPreviewFinderTest`; the DJ's real track is not named, as the repository is public.
