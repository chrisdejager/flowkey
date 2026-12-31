# Slice 3 — Search her library

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`. Built in autopilot on
`claude/trusting-ptolemy-15f016`, from `974dc4c`, on 2026-12-31.

- [x] 3a. `GET /api/playlists/{id}/library-tracks?q=` (`LibraryTracksTest` first): `LibrarySearchQuery`, its views and
  `DbalLibrarySearchQuery`. The check of `q` moved from `ListPlaylistsController` to `SearchText`, for both endpoints.
- [x] 3b. `features/search.feature`, the two scenarios of US12; their steps are in `SuggestionsContext`, which has the
  selected track and her library.
- [x] 3c. `LibrarySearchStore` (unit spec first): 200 ms after her last key, only the latest answer counts.
- [x] 3d. Mode `search` in `SetStore` (unit spec first).
- [x] 3e. `LibrarySearchComponent` and the third tab; the row of a suggestion is `MatchRowComponent` now, for both lists.
- [x] 3f. The query measured on 10,083 tracks (below).

Decisions for slice 3:

1. **Search works before a track is selected.** In the mockup something is always selected, or the playlist is empty and
   the same search shows. In the store, slots need a selected track, but searching and playing do not. So the tab works, and
   once she picks a track a line says to select the one it goes next to.
2. **In mode Search the candidate stays when she selects another track.** The other modes drop it, as their lists change
   with the selected track; in the mockup it goes in Search too. But then decision 1 would be a dead end, and trying another
   place would mean picking the track again. It goes after an insert and when she leaves the mode, as everywhere.
3. **A track in the source playlist stays insertable**, as in mode Playlists (a playlist can hold a track twice); it says "in
   set" in place of the years, as in the mockup. The mockup leaves the selected track itself out; here it shows, "in set",
   so the count is right and she is not left wondering why a track is not found.
4. **"In set" goes by recording, not by reference**, as Suggestions does when it leaves out what the playlist holds. It comes
   from the server only, so the search runs again whenever the source playlist changes: after an insert, a removal, a
   refresh and a corrected BPM.
5. **The query is forgotten when she goes to another tab**, as in the mockup. It stays after an insert and when she selects
   another track.
6. **One line says how many there are**, and that the newest are shown and typing more narrows it. It has the words of the
   mockup's "whatever the key and BPM".
7. **"Try again" after a failed search**: without it she would have to change what she typed.
8. **`LibrarySearchComponent` reports `picked` and `played`** and does not make the candidate itself, so slice 4 can let a
   pick insert the first track.
9. **Accents count**: "beyonce" does not find "Beyoncé". The plan says literal; PostgreSQL's `unaccent` needs a migration.

Deviations from Gate 3:

- New files it does not name: `SearchText` (API) and `set/match-row.component.ts` (the row, taken out of
  `SuggestionsComponent` instead of copied).
- `PlaylistSearchComponent` is `SearchFieldComponent` in `search/` now, as it no longer searches only playlists.
- `Candidate` needed no change: it only holds the title and the reference.
- `searchSummary` is in `set/matching.ts`, beside `matchSummary`.

## The query on a library of her size

In a throwaway database (dropped after), with the schema of the dev database: 10,083 recordings, 11,091 references, 3,361
Liked songs, 190 playlists of 85 tracks, 12 labels on all of them, and a second user with as much. PostgreSQL 18 in the
dev container; the whole call of `DbalLibrarySearchQuery` from PHP, six times each.

| Query | Hits | Median | Slowest | `EXPLAIN ANALYZE` |
| --- | --- | --- | --- | --- |
| none | 10,083 | 52 ms | 69 ms | 77 ms |
| `e` | 10,027 | 66 ms | 92 ms | 110 ms |
| `ember night` | 83 | 39 ms | 44 ms | 56 ms |
| `e a r i` | 8,823 | 82 ms | 102 ms | 90 ms |

A second fill gave the same (26 to 78 ms, 120 ms at most). All under 0.5 s, so no index. Only on tables PostgreSQL has
no statistics of at all it is slower, 0.45 to 1.3 s: autovacuum was switched off for that run; by itself it gathers them
within about a minute after a first library read.

## Proof

Fast checks while building: `LibraryTracksTest` and `ListPlaylistsTest` 35 tests, Behat's two features 6 scenarios, PHPStan no
errors, Infection nothing to mutate (no unit test covers the changed PHP; the API tests do), 700 Vitest tests, lint, strict
build, 629 of 629 mutants killed in the changed logic of the web, `make docs-check`. Looked at in Chromium at 1440x900,
1100x800 and 390x844: her newest finds, a common letter, no hits, a candidate with and without a selected track, a track
without a key, and an insert with the removal after it. Nothing scrolls sideways. That showed one mistake, fixed: a row without a BPM has no ⋯, and its
values stood out of line.
