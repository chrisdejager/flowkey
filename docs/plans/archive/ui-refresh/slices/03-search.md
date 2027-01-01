# Slice 3 — Search the DJ's library

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`. Built in autopilot on
`claude/trusting-ptolemy-15f016`, from `974dc4c`, on 2026-12-31.

- [x] 3a. `GET /api/playlists/{id}/library-tracks?q=` (`LibraryTracksTest` first): `LibrarySearchQuery`, its views and
  `DbalLibrarySearchQuery`. The check of `q` moved from `ListPlaylistsController` to `SearchText`, for both endpoints.
- [x] 3b. `features/search.feature`, the two scenarios of US12; their steps are in `SuggestionsContext`, which has the
  selected track and the DJ's library.
- [x] 3c. `LibrarySearchStore` (unit spec first): 200 ms after the DJ's last key, only the latest answer counts.
- [x] 3d. Mode `search` in `SetStore` (unit spec first).
- [x] 3e. `LibrarySearchComponent` and the third tab; the row of a suggestion is `MatchRowComponent` now, for both lists.
- [x] 3f. The query measured on 10,083 tracks (below).

Decisions for slice 3:

1. **Search works before a track is selected.** In the mockup something is always selected, or the playlist is empty and
   the same search shows. In the store, slots need a selected track, but searching and playing do not. So the tab works, and
   once the DJ picks a track a line says to select the one it goes next to.
2. **In mode Search the candidate stays when the DJ selects another track.** The other modes drop it, as their lists
   change with the selected track; in the mockup it goes in Search too. But then decision 1 would be a dead end, and
   trying another place would mean picking the track again. It goes after an insert (unless the DJ picked another one
   meanwhile) and when the DJ leaves the mode, as everywhere. The price: a click on a row now puts slots under the
   pointer, so new and moved slots take no click for 400 ms (review, 1).
3. **A track in the source playlist stays insertable**, as in mode Playlists (a playlist can hold a track twice); it says "in
   set" in place of the years, as in the mockup. The mockup leaves the selected track itself out; here it shows, "in set",
   so the count is right and the DJ is not left wondering why a track is not found.
4. **"In set" goes by recording, not by reference**, as Suggestions does when it leaves out what the playlist holds. It comes
   from the server only, so the search runs again whenever the source playlist changes: after an insert, a removal, a
   refresh and a corrected BPM.
5. **The query is forgotten when the DJ goes to another tab**, as in the mockup. It stays after an insert and when the DJ selects
   another track.
6. **One line says how many there are**, and that the newest are shown and typing more narrows it. It has the words of the
   mockup's "whatever the key and BPM".
7. **"Try again" after a failed search**: without it the DJ would have to change what the DJ typed.
8. **`LibrarySearchComponent` reports `picked` and `played`** and does not make the candidate itself, so slice 4 can let a
   pick insert the first track.
9. **Accents, the kind of apostrophe and the punctuation around a word do not count**, and at most 20 different words do
   (after the review; the plan says "literally"). In plain SQL: no extension, no migration. A letter that is no letter with
   an accent, such as ø or ß, is still another letter than o or s.

Deviations from Gate 3:

- New files it does not name: `SearchText`, `SearchWords` and `FoldedText` (API) and `set/match-row.component.ts` (the row, taken out of
  `SuggestionsComponent` instead of copied).
- `PlaylistSearchComponent` is `SearchFieldComponent` in `search/` now, as it no longer searches only playlists.
- `Candidate` needed no change: it only holds the title and the reference.
- `searchSummary` is in `set/matching.ts`, beside `matchSummary`.

## The query on a library of the DJ's size

In a throwaway database (dropped after), with the schema of the dev database: 10,083 recordings, 11,091 references, 3,361
Liked songs, 190 playlists of 85 tracks, 12 labels on all of them, and a second user with as much. PostgreSQL 18 in the
dev container; the whole call of `DbalLibrarySearchQuery` from PHP, six times each.

| Query | Hits | Median | Slowest | `EXPLAIN ANALYZE` |
| --- | --- | --- | --- | --- |
| none | 10,083 | 93 ms | 103 ms | 108 ms |
| `e` | 10,027 | 94 ms | 98 ms | 109 ms |
| `ember night` | 83 | 82 ms | 83 ms | 99 ms |
| `e a r i` | 8,823 | 92 ms | 95 ms | 111 ms |
| 500 pasted words, no hit | 0 | 77 ms | 78 ms | 89 ms |
| 480 pasted letters, 8 different | 5,884 | 98 ms | 99 ms | 113 ms |

All under 0.5 s, so no index. Before the review's changes the first four took 39 to 82 ms: folding the text of every track
costs some 40 ms. Without any statistics on the tables (autovacuum switched off for that run) it takes 0.33 to 0.63 s.

## Review

One major finding and four smaller ones, fixed test first in the commit after the slice's:

1. **A double-click on a row inserted the candidate into Spotify**: the first click made the slots appear, the second landed on
   one. New and moved slots now take no click for 400 ms, nor the second click of a slower double-click. In Chromium at
   1440x900 and 390x844, with `insert-track` intercepted: 36 double-clicks (50, 150 and 300 ms apart; on a row above, below
   and without a selection; with the browser's click count and as two single clicks) and Enter twice and held: none
   inserted. A click on a slot half a second later did, in all 18 runs that tried it, as did Enter on it. Picking a candidate with a double-click
   inserted nothing either.
2. The tests of whose library it is: a track the DJ took out is found no longer, and two users with the same recording
   each see one row with their own year, BPM and labels.
3. The text of a search: decision 9.
4. A track picked while an insert was on its way was dropped with the inserted one.
5. "Select the track … it goes next to." is a status that is always there, so a screen reader hears it.

Known gaps:

- When another search finds as many tracks as the one before, a screen reader hears nothing: the line does not change.
- When the playlist cannot be read again after a BPM correction in Search, the found tracks show the old BPM until the next
  search.
- In the first minute or so after a first library read, until PostgreSQL has gathered statistics, a search can be slower.

## Proof

Fast checks while building, before the review: `LibraryTracksTest` and `ListPlaylistsTest` 35 tests, Behat's two features 6 scenarios, PHPStan no
errors, Infection nothing to mutate (no unit test covers the changed PHP; the API tests do), 700 Vitest tests, lint, strict
build, 629 of 629 mutants killed in the changed logic of the web, `make docs-check`. Looked at in Chromium at 1440x900,
1100x800 and 390x844: the DJ's newest finds, a common letter, no hits, a candidate with and without a selected track, a
track without a key, and an insert with the removal after it. Nothing scrolls sideways. That showed one mistake, fixed:
a row without a BPM has no ⋯, and its values stood out of line.

The one full run, on `b0ac62f` (after the review's fixes), against `974dc4c`; after it only this log changed:

- `make quality`: green. PHPStan no errors; PHPUnit 1,256 tests; CRAP all 888 methods below 10; every line of `api/src`
  run by a test; Infection 12 of 12 mutants killed (`SearchWords`; the other new PHP is covered by API tests only, so not
  mutated); Behat 19 scenarios, 88 steps; strict build and lint; Vitest 702 tests, every line of `web/src` run by one;
  Stryker 633 of 633 mutants killed in the changed logic; 27 Mermaid diagrams parse. Nothing reported without failing.
- `make e2e`: 5 of 5 passed; the insert there waits for the slot as the DJ would. No end-to-end test uses Search yet: the one
  of slice 4 will.
