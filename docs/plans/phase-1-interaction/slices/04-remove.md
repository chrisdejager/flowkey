# Slice 4 — Remove

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`.

- [x] 4a. Domain — done 2026-11-23: `Playlist::assertCanRemove` (not editable or items not known →
  `PlaylistNotEditable`; other snapshot → `PlaylistChanged`; no item there → `NoItemAtPosition`; another track there →
  `ItemMismatch`) and `removed` (the item leaves the collection, orphan removal deletes its row, later items move one
  up, new snapshot, track count - 1). Proven: `PlaylistTest` red (no methods), then green;
  `DoctrinePlaylistRepositoryTest::remove_in_the_middle_deletes_one_row_and_shifts_later_positions_in_one_flush`.
- [x] 4b. Fake source — done: `MusicSource::remove(playlist, at, track, expected)`; `FakePlaylist::withoutItemAt`;
  `FakeMusicSource::remove` refuses what Spotify would (not the DJ's, another snapshot, no item there, another track
  there) and the next change after `refuseNextChange()`; logs `fake_source.remove` / `fake_source.refused`. Proven:
  `FakeMusicSourceTest` (only the item at the position goes, the other copy of the same track stays; 4 refusals).
- [x] 4c. Command — done: `RemoveTrack` + `RemoveTrackHandler` + `RemoveTrackController`
  (`POST /api/commands/remove-track`, same body and errors as insert-track). On `ChangeRefused` the handler runs
  `syncOne` and rethrows, as insert does. Proven: `RemoveTrackTest` (15): 204 and only that item gone from the
  fake source, the same track twice, a removed track is suggested again (`GET …/suggestions` before and after),
  stale snapshot, read-only, refused change with the index equal to the source, double submit, another track at the
  position (500, nothing changed), no item at the position (404), unknown playlist, 5 malformed bodies.
- [x] 4d. Web — done: `SetStore.remove(position)` and a "×" button per row of an editable playlist
  (`aria-label` "Remove <title>", disabled while a change is on its way). After a removal the playlist reloads; when the
  removed track was selected its predecessor is selected (the new first one when it was first, nothing when the
  playlist is empty); another selected track stays selected (its position follows); the suggestions reload either way,
  so the removed track can be suggested. `insert` and `remove` share a private `change()`. Proven: `set.store.spec.ts`
  (9 new), `set-page.component.spec.ts` (4 new).
- [x] 4e. Click-through — see the report of the build; state reset with `make fixtures`.

Results at the end of the slice (`make quality INFECTION_BASE=HEAD` on the slice's changes): PHPUnit 255 tests, 1539
assertions; Behat 5 scenarios; PHPStan max clean; CRAP all 238 methods below 10; Infection 183 mutants, MSI 100%;
web 64 tests; Stryker 132 mutants, 100%; lint clean; Mermaid 8 diagrams in 14 files parse.

Decisions for slice 4:
1. **No Behat scenario**: the Gate 3 list of 10 has none for remove; "Remove a track" is the API test
   (`a_removed_track_can_be_suggested_again`) and "Remove the selected track" the store and page tests.
2. **`ItemMismatch` stays unmapped (500)**, like `ForeignTrack` (slice 3, decision 3): with a fresh snapshot only a
   client bug gets there. A position without an item is `404 no_item_at_position`, which already existed.
3. **The fake also checks the snapshot on remove** (Spotify's remove takes the snapshot id): another snapshot is a
   `ChangeRefused`. The handler guards the same in the index, so this only fires when the source changed behind it.
4. **Any removal drops the candidate**, because the new selection (`select`) clears it. Cost: one click to pick it again.
5. **`Playlist::$items` can have gaps** after a remove (an unset key); `items()` sorts and never relies on keys.
6. **`insertError` / `inserting` became `changeError` / `changing`** (and `InsertFailure` → `ChangeFailure`), the
   default message "Could not change the playlist.", since remove shares them.
