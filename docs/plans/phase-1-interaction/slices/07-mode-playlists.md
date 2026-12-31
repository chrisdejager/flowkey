# Slice 7 — Mode Playlists

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`.

- [x] 7a. Endpoint — done 2026-11-27: `GET /api/playlists/{id}/items/{position}/playlists`.
  `PlaylistsOfTrackQuery::at` (interface in `Application/Query`, view `PlaylistOfTrackView {id, name, position,
  trackCount}`) and `DbalPlaylistsOfTrackQuery`: the recording of the item at that position, then every other playlist
  of the user with that recording (so the same track under another source id counts), the first position of a track
  that is there twice, by name ignoring case, the source playlist itself left out. `UnknownPlaylist` and
  `NoItemAtPosition` answer `404 unknown_playlist` / `no_item_at_position`. Proven: `DbalPlaylistsOfTrackQueryTest`
  (5) and `PlaylistsOfTrackTest` (2: the fixture sample, Copper Wire's four other playlists; the two 404s).
- [x] 7b. Behat — done: `features/playlists-mode.feature` with US6 "Playlists of a track, alphabetically" and "Take
  over a sequence from an earlier set" in the spec's wording. `PlaylistsOfTrackContext` builds the source playlist and
  three playlists with the track at a different place and length each, and asks the API as mode Playlists does.
  `InsertContext` got the take-over steps: the context plays the page, it opens the earlier set from the list of the
  selected track, makes "Track E" the candidate from the opened playlist, inserts below, checks the opened playlist is
  still in the list of the new selected track with it at that position, then does the same with "Track F" and checks
  the order in the Spotify (fake) playlist. Honesty check: ordering the SQL by track count instead of by name turns
  scenario 6 red (the first fixture had counts in the same order as the names, so the check found the fixture was too
  weak; the counts now differ in order); reverted.
- [x] 7c. Web — done: `playlistWindow` (pure, by position), `FlowkeyApi.playlistsOfTrack`, the `Candidate` type
  (`title`, `source`, `reference`: a suggestion or an item of an opened playlist). `SetStore`: `mode`, `setMode`,
  `playlistsOfTrack`, `playlistsError`, `openedId`, `opened`, `openedError`, `showAll`, `openedPosition`,
  `togglePlaylist`, `showAllTracks`, `isInSource`. `select(position, keepOpened)` loads only the active mode's results
  and closes the opened playlist; `insert` calls it with `keepOpened`, and the playlist stays open when the new
  selected track's playlists include it, otherwise it closes. Answers for an earlier selection are dropped, as for the
  suggestions. `PlaylistsModeComponent`: the list ("#9 of 22", ▸/▾), the opened playlist as a table around the
  selected track (highlighted, no button), a click on another track makes it the candidate, "already in source
  playlist" in the artists line, "Show all (n)", "<title> is in no other playlist." The page has the two mode tabs as
  buttons. Proven: `playlist-window.spec.ts` (5), `set.store.playlists-mode.spec.ts` (26),
  `set-page.playlists-mode.spec.ts` (18, through the DOM).
- [x] 7d. Click-through — see the build report; state reset with `make fixtures`.

Results (`make quality INFECTION_BASE=HEAD`): PHPUnit 319 tests, 2052 assertions; Behat 9 scenarios; PHPStan max clean; CRAP all 306 methods below 10; Infection MSI 100%; web 159 tests; Stryker 288 mutants, 100%; lint clean; Mermaid parses.

Decisions and deviations for slice 7:
1. The window is by position, not by index; positions of a playlist are contiguous, so it is the same.
2. Selecting another track by hand closes the opened playlist; only an insert keeps it open (program design: "insert
   keeps the opened playlist"). With `keepOpened` it stays when its list holds the new selected track, else it closes.
3. Changing the mode drops the candidate: it was made in a list that is no longer shown. Choosing a label filter or
   sort still keeps it (slice 6, decision 5).
4. The "already in source playlist" marker compares source and reference, not the recording: the same recording under
   another Spotify id is not marked. The API could answer by recording; left until it shows in the DJ's real data.
5. The selected track in an opened playlist is highlighted and is not clickable; every other track is a button that
   makes it the candidate. A track that is already in the source playlist can still be made the candidate (the marker
   informs, it does not forbid).
6. A playlist that holds the track twice shows its first position and is opened around that one.
7. No play buttons yet: they come with the player bar (slice 8), as in the suggestions.
8. The take-over Behat steps live in `InsertContext`, not in a context of their own: the spec's "Then "Track E" is the
   selected track" is already a step there, and two contexts cannot define the same step.
9. The API answers a bare list (like `GET /api/playlists`), not an object.

## Review fixes

- Playing a track of an opened playlist also makes it the candidate (not the selected track); `isCandidate` compares source and reference; the component uses `SetStore.openedPosition` for the window.
- `setMode` to the current mode returns early, so the candidate stays.
- The forced reload (header refresh) drops the opened playlist's answer when the DJ closed or switched it meanwhile.
