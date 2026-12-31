# Slice 3 — Insert

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`.

- [x] 3a. Domain — done 2026-11-23: `Playlist::assertCanInsert` (not editable or items not known →
  `PlaylistNotEditable`; other snapshot → `PlaylistChanged`; `ForeignTrack`; `PositionOutOfRange`, 0 … item count
  allowed) and `inserted` (items from the position move one down, new snapshot, track count + 1);
  `PlaylistItem::movedTo`; `PlaylistRepository::get`. Proven: `PlaylistTest` red (no methods), then green;
  `DoctrinePlaylistRepositoryTest::insert_in_the_middle_shifts_later_positions_in_one_flush` (old rows keep their ids,
  one row added, the deferred unique constraint holds).
- [x] 3b. Fake source — done: `MusicSource::snapshotOf` / `insert`, `ChangeRefused` (Application/Port).
  `FakeSourceStore::change` (load, change, save) under an exclusive `flock` on `state.json.lock`, with the atomic
  rename as before. `FakeMusicSource` refuses what Spotify would (a playlist the DJ cannot edit, a position past the
  end, an unknown or foreign track) and the next change after `refuseNextChange()`; the new snapshot follows the
  import's rule (`FakePlaylist::snapshotOf`). Logs `fake_source.insert` / `fake_source.refused`. Proven:
  `FakeMusicSourceTest`, `StoresTest` (another open file cannot take the lock during a change; released after it, also
  when the change throws).
- [x] 3c. Command — done: `PlaylistIndexSync::syncOne` (snapshotOf first, the playlist only when it changed, found on
  and key/BPM for new recordings, no Liked songs); `InsertTrack` + `InsertTrackHandler`; `InsertTrackController`
  (`POST /api/commands/insert-track`) with `Shared\UI\CommandBody` → `400 invalid_command`; `LibraryErrorCodes`:
  `409 playlist_changed`, `playlist_not_editable`, `change_refused`. Proven: `InsertTrackTest` red (no route), then
  green: insert below and above, stale snapshot, read-only, refused change with the index equal to the source after it
  changed behind the app's back, double submit inserts once, found on recorded only when there was none, 10 malformed
  bodies; `PlaylistIndexSyncTest` (3 syncOne tests).
- [x] 3d. Behat — done: `features/insert.feature` with US8 "Insert below the selected track" and "Spotify refuses a
  change" in the spec's wording; `InsertContext` plays the page through the API. Honesty check: appending instead of
  inserting in `FakePlaylist::withInserted` turns scenario 8 red; dropping `syncOne` in the handler turns scenario 9
  red.
- [x] 3e. Web — done: `SetStore.candidate`, `setCandidate`, `insert('above' | 'below')`, `inserting`, `insertError`;
  a click on a suggestion makes it the candidate (plays nothing); two dashed slots "+ Insert here: <title>" directly
  above and below the selected track, only with a candidate and an editable playlist, disabled while inserting; after
  an insert the playlist reloads and the inserted track is selected with its suggestions, no candidate; a refusal shows
  "Spotify refused the change…" (or "The playlist changed in Spotify…") with the request id and reloads the playlist.
  Proven: `set.store.spec.ts`, `set-page.component.spec.ts`, `request-id.spec.ts`.
- [x] 3f. Click-through — done: `make fixtures`, "Perjantaitanssit 21.11.2026", select "Copper Wire" (#6), click
  "Basalt Choir" in the suggestions: two slots "Insert Basalt Choir above / below Copper Wire". The slot below: in
  `api/var/fake-source/state.json` the playlist reads … 6 Copper Wire, 7 Basalt Choir, 8 Kinetic Bloom (new snapshot,
  added at now; log line `fake_source.insert` position 6); the page selects #7 Basalt Choir, shows no slots and its 9
  matches. State reset with `make fixtures` afterwards.

Results at the end of the slice: PHPUnit 226 tests, 1146 assertions; Behat 5 scenarios, 20 steps; PHPStan max clean;
CRAP all 225 methods below 10; Infection 805 mutants, MSI 100%; web 50 tests; Stryker 182 mutants, 100%; lint clean;
Mermaid 8 diagrams in 13 files parse.

Decisions for slice 3:
1. **No `ChangeRefusedBySource`**: the handler reloads and rethrows the port's `ChangeRefused`, which the error map
   answers with `409 change_refused`. One exception, one decision.
2. **`syncOne` returns nothing** (program design said `Playlist`): no caller needs it. It asks `snapshotOf` first, so
   an unchanged playlist is not fetched; for a playlist the source no longer has it does nothing.
3. **`ForeignTrack` and `PositionOutOfRange` stay unmapped (500)**: with the page's own snapshot only a client bug
   gets there, and a bug should log as critical. So does a track the index does not know: the handler refuses it before
   the source sees it, since `playlist_item` references `source_reference`.
4. **`400 invalid_command`** for a malformed command body (`Shared\UI\CommandBody`, `SharedErrorCodes`), instead of
   letting a bad value reach a value object as a 500. Remove (slice 4) reuses it.
5. **`Playlist::$items` is appended to, not replaced**, in a targeted change: Doctrine deletes a replaced collection
   whole (one DELETE), which would lose the moved items. `items()` sorts by position.
6. **The fake source refuses what Spotify would** (not the DJ's, past the end, unknown track), besides
   `refuseNextChange`, so a bug in the guards shows as `change_refused` instead of a corrupt fake state.
7. **No separate `insert-slot.component.ts`**: the two slots are a few lines in `source-playlist.component.ts`; their
   tests are in `set-page.component.spec.ts` with the page, as slice 2 did for the suggestions.
8. **After a refusal the selection and the candidate stay**, so the DJ can try again on the reloaded playlist.
9. **`api/.gitignore` ignores `/.lock`**: Infection's mutant of the lock path (`'.lock'` alone) leaves that file in
   `api/`; the tests kill the mutant.
