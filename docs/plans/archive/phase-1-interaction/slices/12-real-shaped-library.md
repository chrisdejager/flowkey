# Slice 12 — Real-shaped library

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`.

- [x] 12a. Suggestion pool = Liked songs plus every track in any playlist of the DJ's (followed and read-only too).
  `DbalSuggestionCandidates`: the pool is the shared subquery `PoolReferences::SUBQUERY` (`liked_song` and the
  `playlist_item`s of the DJ's playlists; also used by the key/BPM lookup queue in `DbalAudioFeatureStore`). The source
  match is in the outer join (`pool.source = p.source`), not in the subquery, so a Spotify playlist still gets
  Spotify references only. One reference per recording
  (`DISTINCT ON (recording)`): the one the DJ liked last; if never liked, the one most recently added to a playlist;
  then the lowest external id. Found on is untouched. Tests: `SuggestionCandidatesTest` (a track in no playlist and
  not liked is out, one in a playlist or only in a followed read-only playlist is in, the choice among several
  references), Behat scenario "Suggestions come from my whole library". Docs: spec (scope, glossary table, US4,
  matching rule 3, new "One reference per recording"), glossary (new term *Pool*, Liked songs, Match, Suggestion
  candidate), architecture query outline, program design. Spec, glossary and test names no longer say "Liked" for the
  source of suggestions.
- [x] 12b. `make fixtures` and the first seed of the prod image (`prod-entrypoint.sh`) use
  `fixtures/library-sample`; tests and `make e2e` keep `exportify-sample`. Seeding the sample and refreshing the index
  found one real problem and no importer bug: in dev, `flowkey:index:refresh` ran out of memory (128 MB) because
  Doctrine's debug data holder kept every query of the run (DBAL `profiling` defaults to `kernel.debug`; there is no
  profiler bundle, and the dev logs drop the doctrine channel, so nothing reads it). Set `profiling: false`; the refresh now takes about 25 s from empty for 158
  playlists and 2105 items, 1 s when nothing changed. The full-size run (below, 12f) found a second importer bug:
  Spotify's release date `0000` (year unknown) made the seed fail; `ExportifyImporter` now reads it as unknown.
- [x] 12c. "Open a playlist": `app-playlist-search` (autofocus, case-insensitive substring, Enter opens the first hit
  and remembers it, Escape clears). Without a query: the recently opened playlists (ids in `localStorage`,
  `flowkey.recent-playlists`, max 10, most recent first, a two-way door), else the first 10 alphabetically with a
  hint to search. "No playlists match “…”." for no hits. Track count and "read-only" kept. Enter with no query does
  nothing. Shared code: `playlists/playlist-search.ts` (`matchPlaylists`, the recent ids) and the component.
- [x] 12d. Labels screen: the `<select>` is replaced by `LinkPlaylistsComponent` (same search component): a checkbox
  per hit, linked playlists shown as "linked" with a disabled checked box, "Select all" / "Deselect all" over the
  current hits, one "Link N playlists" button. Without a query it lists nothing (1500 playlists). **Several link
  calls from the store** (`LabelsStore.linkMany`: the existing, idempotent link command once per playlist, labels
  reloaded once at the end, and also after a failure so the DJ sees which got linked) instead of a new API command:
  a loop over a command that already exists, no new endpoint to test and keep idempotent.
- [x] 12e. `docs/design.md`: the search field and the checkbox list. Playwright opens its playlist through the search.
- [x] 12f. Review fixes and the index refresh at full size (1,451 playlists, 35,819 items, 14,906 recordings, 1,762
  Liked songs). The refresh did not finish in 18 minutes: the work was quadratic in the unit of work, and one
  transaction per new recording. Fixed in our code (the fake-source caching stays):
  - `UnitOfWork::clear()` (Application port, `DoctrineUnitOfWork`: EntityManager `clear()`, labels too) after each playlist, so the flush walks one playlist.
  - One transaction per playlist (`Transaction` port, `DbalTransaction`): its new recordings, items and found on commit
    together; a run that stops halfway leaves whole playlists and the next run continues (tested). Found on is now
    recorded per playlist, not once at the end, so a stopped run no longer loses it.
  - `RecordingResolver::resolveAll`: a playlist's tracks resolved with 2 lookups and 2 inserts (`jsonb_to_recordset`),
    not 2 to 4 statements per track. `DbalFoundOnStore::recordEarliest`, `DbalLikedSongStore::replace` and
    `DbalAudioFeatureStore::save` are multi-row upserts (found on and Liked songs in chunks of 1,000);
    `AudioFeatureFill` asks the store for 20 batches at a time (the "missing" query scans the DJ's whole pool).
  - Progress logs: `index.playlist_synced` (n/total/ms), `index.liked_songs_synced`, `index.audio_features_filled`;
    `docs/debugging.md`.
  - Measured from an empty index (dev stack, `timeout`ed): before, 300 playlists 122 s, 600 not finished in 150 s.
    Now 60 playlists (4,566 items) 6.1 s; 300 playlists 18.7 s; 600 playlists (16,690 items) 34.2 s; full 73.4 s.
    Linear (about 2 ms per item, most of it the ORM's one insert per item with an identity id). Statements for the 60
    cut: 6.5k (log lines), was 25.8k; commits: about 60 instead of 3,396.
  - Suggestions query on the full library: 184 ms with the pool as the driving side. Restructured to start from
    `audio_features_key_bpm` and reach the pool per reference (`PoolReferences::placesOf`): 26 ms, same rows. For
    8A/7A/9A/8B and 105-118 BPM it returns 747 candidates, so no cap is needed (the matching in PHP is cheap at that
    size). Architecture decision 4 and the query outline carry the numbers.

Assumptions: "first playlists alphabetically" = the API order (`lower(name)`); recents are not shared between
browsers; the hits are not capped.
