# Slice 2 — Source playlist and suggestions

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`.

- [x] 2a. Library values — done 2026-11-23: `CamelotKey` (neighbours, 12 borders 1), `Bpm` + `BpmWindow` (±10,
  inclusive), `ReleaseDate` with `ReleasePrecision` (year sorts as its first day; `fromStored` for the DB),
  `Position`, `TrackReference`, `RecordingId`. Proven: `CamelotKeyTest`, `BpmTest`, `ReleaseDateTest`, `ValuesTest`
  red (no classes), then green.
- [x] 2b. Fake source with tracks — done: the state holds `FakeTrack`s (title, artists, duration, ISRC, release,
  Camelot key, BPM), playlist items and Liked songs as `FakeItem`s (track + added at). `ExportifyImporter` parses at the
  boundary: artists split on `,` but not `\,`, Key/Mode → Camelot (key 2, mode 0 → 7A; -1 or empty → unknown), Tempo,
  release date with precision, Added At → ISO 8601; `liked_songs.csv` becomes Liked songs. `FakeMusicSource::items`
  and `likedSongs`; `FakeAudioFeatureProvider` hands out the fixtures' key/BPM. Proven: `ExportifyImporterTest` (the
  sample has 31 tracks: 29 liked, Moss & Ember, Basalt Choir's second id), `FakeSourceStateTest`,
  `FakeMusicSourceTest`, `FakeAudioFeatureProviderTest`.
- [x] 2c. Index sync — done: `Playlist` holds its `PlaylistItem`s (ORM one-to-many, cascade persist, orphan removal,
  ordered by position; only tracks of its own source, positions 0..n-1), migration `Version20261123000002`
  (recording, source_reference, audio_features, playlist_item with a deferred unique position, liked_song, found_on,
  the indexes of Gate 2). `PlaylistIndexSync::syncAll`: changed playlists with their items → `RecordingResolver`
  (reference, else ISRC, else new) → Liked songs → found on (`EarliestAddedAt` per sync, `least()` in SQL) →
  `AudioFeatureFill` (batches of 50, Liked songs first, not found stored). Proven:
  `tests/Integration/Library/Sync/PlaylistIndexSyncTest` (9 tests, real PostgreSQL), `DoctrinePlaylistRepositoryTest`
  (items saved, loaded in order, replaced); `make fixtures` → 69 items, 30 recordings (Basalt Choir's two ids are
  one), 29 found (Half Light: key only), 1 not found (Unknown Signal).
- [x] 2d. Read side — done: `GET /api/playlists/{id}` (`DbalPlaylistDetailQuery`: position, title, artists, key, BPM,
  found year, source reference, snapshot) and `GET /api/playlists/{id}/items/{position}/suggestions`
  (`GetSuggestions` → `DbalSuggestionCandidates` → `Matcher`; `reason: no_key_or_bpm`; the response carries the key
  set and BPM window it used). `404 unknown_playlist`, `404 no_item_at_position` (`LibraryErrorCodes`). Proven:
  `MatcherTest` (newest found, unknown last, ties by BPM distance, artist, title), `SuggestionCandidatesTest`,
  `GetPlaylistTest`, `SuggestionsTest` (Copper Wire's 10 matches in order on the sample).
- [x] 2e. Behat — done: `behat/behat` 4.1.1 + `friends-of-behat/symfony-extension` 2.7.0, `api/behat.dist.php`, one
  `api` suite, `features/suggestions.feature` with US4 1–3 in the spec's wording; `SuggestionsContext` builds a small
  fake source, refreshes the index through the bus and asks the API in-process. `make behat`, part of `make test` and
  `make quality`. Honesty check: an exclusive upper BPM limit in the SQL turns scenario 1 red; `max` instead of `min`
  in `EarliestAddedAt` turns scenario 3 red.
- [x] 2f. Set page — done: route `/set/:playlistId` (input binding), opened from the picker's links; `SetStore`,
  `SourcePlaylistComponent`, `SelectedTrackComponent`, `SuggestionsComponent`, pure `matching.ts` (key relation, BPM
  difference). Proven: `set.store.spec.ts`, `set-page.component.spec.ts` through the DOM, `matching.spec.ts`; in the
  browser: "Perjantaitanssit 21.11.2026" → "Copper Wire" (8A, 112) → "Key 8A · 7A · 9A · 8B — BPM 102–122 —
  10 matches": Iron Lattice, Basalt Choir, Night Market Loop, Tremor Garden (2025), Ember Path, Velvet Static, Paper
  Thunder, Hollow Sun (2024), Red Clay Dance (2023), Stone Circle (2021).
- [x] 2g. Docs — done: program design (types, files, call stack note, test plan), ER diagram, glossary, debugging,
  `docs/dependencies.md` (updating packages, `make audit`).

Results at the end of the slice: PHPUnit 180 tests, 810 assertions; Behat 3 scenarios, 9 steps; PHPStan max clean;
CRAP all 190 methods below 10; Infection 677 mutants, MSI 100%; web 33 tests; Stryker 113 mutants, 100%; lint clean;
Mermaid 8 diagrams in 13 files parse.

Decisions for slice 2:
1. **A playlist item's id is an integer identity column**, not a UUID (Gate 2's ER diagram said uuid; updated). It
   never leaves the database (the API addresses items by position), and the domain needs no id generator. Doctrine
   writes it; `PlaylistItem::$id` and `$playlist` are `public private(set)` so PHPStan sees them read without an
   ignore.
2. **Replacing a playlist's items replaces the collection**: Doctrine deletes the old rows with one statement before
   inserting the new ones. Inserts and removes (slice 3/4) shift positions under the deferred unique constraint.
3. **Found on per sync**: `EarliestAddedAt` takes the minimum over this sync's items and Liked songs, the SQL
   `least()` keeps it from moving later across syncs. A playlist with an unchanged snapshot adds nothing, which is
   right because its dates were recorded when it was indexed.
4. **`MusicSource::items()` is empty for a playlist whose items are not known**, so the sync does not check
   `itemsKnown` itself; `Playlist` refuses items when `itemsKnown` is false.
5. **The sync's stores are interfaces in `Application/Sync`** (`RecordingStore`, `LikedSongStore`, `FoundOnStore`,
   `AudioFeatureStore`) with DBAL implementations; `AudioFeatureResult` is called `AudioFeatures`;
   `AudioFeatureFill` takes the batch size (50, `services.yaml`).
6. **`Candidate` carries the Liked songs reference and the artists as a list**; labels come in slice 5. `Matcher::rank`
   and `GetSuggestions` have no label filter or sort yet (slice 6). A recording the DJ liked under two references is one
   candidate, with the reference the DJ liked last.
7. **The unit tests of the sync moved to integration** (`PlaylistIndexSyncTest` against PostgreSQL, as the test plan
   says), `RefreshIndexHandlerTest` and `InMemoryPlaylistRepository` went; `FixtureCommandsTest` still runs the handler
   through the bus.
8. **Playlists indexed in slice 1 had no items**: the migration gives them a snapshot no source hands out, so the next
   `make fixtures` (or refresh) fetches their items under the same ids.
9. **Behat 4 reads only PHP config** (`behat.dist.php`); the extension's bundle is registered for `test` only, the
   contexts are autowired services in `when@test`. Behat brought `symfony/translation` (dev); its recipe files were
   removed, its `symfony.lock` entry kept so Flex does not add them again.
10. **Web test helpers in `set/set.testing.ts`** are excluded from Stryker like the specs (Makefile and the Stryker
    config). `suggestions.component.spec.ts` of the test plan is part of `set-page.component.spec.ts`: the page is
    tested through the DOM as the DJ uses it.
