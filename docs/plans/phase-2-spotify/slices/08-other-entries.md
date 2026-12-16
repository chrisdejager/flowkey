# Slice 8 — Other entries as greyed rows

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`; plan in `../04-slices.md`, entry 8.
Added by Chris on 2026-12-16, after Gates 1–4, so it has no Gate 3 section of its own: the design below follows the
approved architecture and is recorded here. Chris's decision: a playlist that holds a local file, an episode or a track
Spotify removed (an empty entry) stays read-only (slice 4) and shows those entries at their own positions as greyed,
inert rows, a local file or an episode with its name, an empty entry as "Unavailable track", with no play, insert,
remove or label. They are display rows on the index's read side, not tracks of the playlist ("a playlist only holds
tracks with a reference in its own source"), so the domain stays as it is. No test calls Spotify. Built in the git
worktree `../flowkey-slice` on `slice/08-other-entries` (`docs/debugging.md`, *A slice in a git worktree*).

- [x] 8a. The port (563690e). `SourceItems::$otherEntries` is a list of `OtherEntry` (Application\Port): its position
  in the source (every entry counted), its kind (`OtherEntryKind`: `local_file`, `episode`, `unavailable`), the name
  the source gives and who made it (`by`: a local file's artists, an episode's show), either null when the source has
  none; an unavailable entry has neither. `SourceItems` refuses other entries out of order, two at one position, or
  past the playlist's entries. `SpotifyTrackMapper::otherEntry` names a local file and an episode; a track Spotify
  took away, an empty (`null`) entry and a track without an id are unavailable. The items are read with
  `additional_types=track,episode`, so an episode comes as one with its show; an episode Spotify hands out as a
  track marked `episode: true` is one too (and no longer a `SourceTrack`). The fake source knows all three kinds:
  `FakeItem::$other` and `$by` (`FakeItem::localFile`, `episode`, `unavailable`), stored in `state.json` as
  `other`/`by`; a state with the older `localFile` still reads. Tests: `SourceItemsTest`, `SpotifyTrackMapperTest`,
  `SpotifyMusicSourceTest`, `FakeMusicSourceTest`, `FakeSourceStateTest`.
- [x] 8b. The index (ac8bc8f). Table `playlist_other_entry` (migration `Version20261216000003`): playlist, position in
  the source (primary key with the playlist), kind, name, `made_by` (`by` is an SQL keyword); it goes with its
  playlist (cascade); an unavailable row has no name (check). `OtherEntryStore` (`DbalOtherEntryStore`) replaces and
  reads a playlist's rows. `PlaylistIndexSync::index` writes them with the playlist, in its transaction, from the same
  `SourceItems` as `holds_other_entries`: rows exist exactly when the flag is true (none while the items are closed).
  `matches()` (behind `syncOne` and `ensureCurrent`) compares the tracks in order and the other entries by position,
  kind, name and `by`, instead of the flag alone. The test truncate knows the table. Tests: `DbalOtherEntryStoreTest`,
  `OtherEntryRowsMigrationTest`, `PlaylistIndexSyncTest`.
- [x] 8c. The read side (3005eae). `SourcePositions` maps an index position to the source's: the tracks fill the
  positions the other entries leave free. `GET /api/playlists/{id}` adds `otherEntries` (`OtherEntryView`:
  `sourcePosition`, `kind`, `name`, `by`) and each item's `sourcePosition`; `position` stays the address the item routes
  and commands take. Playlists of a track add `sourcePosition` (the other entries' positions come along in the same
  query, `array_to_json(ARRAY(...))`). Tests: `SourcePositionsTest`, `GetPlaylistTest`, `DbalPlaylistsOfTrackQueryTest`.
- [x] 8d. The web (ca594b8). `playlistRows` (`web/src/app/set/playlist-rows.ts`) merges items and other entries in
  Spotify's order; `otherEntryText` gives a greyed row its title (the name, else "Local file", "Episode";
  "Unavailable track"), the muted line under it ("Someone · Local file", "The Slow Show · Episode", nothing for an
  unavailable one) and why it is inert ("A local file: Flowkey cannot play or change it.", "An episode: …",
  "Spotify no longer has this track: …"), read by screen readers (visually hidden) and shown on hover (`title`).
  `SourcePlaylistComponent` and `PlaylistsModeComponent` render the rows: greyed like the ended player bar, no hover,
  no buttons, an empty play column; every number is Spotify's (`sourcePosition`): the rows, the selected track's
  "#n" and mode Playlists' "#n of count". `playlistWindow` windows rows: 2 tracks before and after the selected one
  with the other entries between them. `SetStore`'s `sameVersion` compares the other entries too. Tests:
  `playlist-rows.spec.ts`, `playlist-window.spec.ts`, `set.store.refresh.spec.ts`, `set-page.component.spec.ts`,
  `set-page.playlists-mode.spec.ts`.
- [x] 8e. Docs, each with its code: `docs/architecture.md` (the Spotify adapter, the ER diagram and the rows'
  consistency, the comparison, the endpoints, addressing by position, the query outlines, the web's rows),
  `docs/glossary.md` (other entries), `docs/debugging.md` (other entries in `state.json`), `docs/design.md` (`.other`
  rows), `docs/spec.md` (the screen, a US8 scenario, the constraint).

## Design (no Gate 3 section of its own)

- **Display rows, not items.** The `Playlist` aggregate and its invariant (items at 0, 1, 2, … all of its own source)
  stay. Other entries live beside it in `playlist_other_entry`, written by the index sync like Liked songs and found on
  (a store port in `Application\Sync`), read by the query side with plain SQL. `OtherEntry` sits in
  `Application\Port`, next to `SourceItems`, since the source hands it out; the domain never sees it.
- **Positions.** A row stores its position in the source. An item keeps its index position as its address (the
  item routes, insert, remove), and the read side adds `sourcePosition`, computed once in PHP (`SourcePositions`,
  unit-tested and mutation-tested) rather than stored on `playlist_item`, which would put a second position into the
  aggregate. For a playlist without other entries both are equal.
- **Consistency with `holds_other_entries`.** One writer: `PlaylistIndexSync::index` derives the flag from the very
  list it writes as rows, in the same transaction, so rows exist exactly when the flag is true. A playlist indexed
  before this slice holds the flag but no rows: migration `Version20261216000003` sets its snapshot id to
  `read-again-for-other-entries`, which no source hands out, so the next library read (which skips an unchanged
  snapshot) or refresh on return reads it again and writes its rows. Should rows still be missing, `matches()` sees the
  difference and `syncOne` reloads the playlist.
- **`ensureCurrent` and `matches()`.** The comparison covers every position: the tracks in order plus each other
  entry's position, kind, name and `by`. A local file moved, renamed or added in Spotify under the old (cached)
  snapshot reloads the playlist on the next refresh. Insert and remove stay refused for a playlist that holds other
  entries (`Playlist::assertCanInsert`/`assertCanRemove`, slice 4) before `ensureCurrent` is reached; a playlist that
  gains one in Spotify is reloaded and the change refused as before.
- **Which lists.** Every list that numbers rows of a playlist: the source playlist, an opened playlist in mode
  Playlists (and its "Show all"), the selected track's "#n" and the "#n of count" of mode Playlists. Suggestions have
  no positions.

## Deviations from Gate 3

- New (no Gate 3 entry): `OtherEntry`, `OtherEntryKind`, `OtherEntryStore`/`DbalOtherEntryStore`, table
  `playlist_other_entry`, `SourcePositions`, `OtherEntryView`, `sourcePosition` on `PlaylistItemView` and
  `PlaylistOfTrackView`, `PlaylistDetail::$otherEntries`; web `playlistRows`, `otherEntryText`.
- `SourceItems::$otherEntries` is a list of `OtherEntry`, no longer slice 4's count.
- `PlaylistIndexSync` takes `OtherEntryStore`; `matches()` reads the stored rows (one small query per `syncOne` and
  `ensureCurrent`).
- The items are read with `additional_types=track,episode`.
- `playlistWindow` windows rows (`PlaylistRow`), not items.

## Assumptions

- **Counts.** The source playlist's header and mode Playlists' "Show all (n)" count every row, other entries
  included, as Spotify does and as `GET /api/playlists` (the picker) and "#n of count" already did since slice 4.
- **Wording** of the greyed rows (the kind as the title when Spotify gives no name, "Someone · Local file", the
  reasons) is my own plain wording; Chris's decision fixed only "Unavailable track" and the name.
- **What shows for an episode**: its name and its show. **For a local file**: its name and artists. A track object
  Spotify hands out without an id but with a name (not local, no episode) counts as unavailable, without a name.
- **`additional_types`** is Spotify's documented parameter for episodes in playlist items; it could not be tried
  against Spotify here (no test calls Spotify). Without it the mapper still recognises a track-shaped episode by its
  `episode` flag, only without its show.
- **A followed playlist** shows its other entries too, when its items are readable (on fakes; Spotify keeps them
  closed since February 2026).

## Known gaps

- The Exportify importer (the fixtures) still knows no local files or episodes, so the preview's sample has no
  playlist with greyed rows; the fake's `state.json` (`docs/debugging.md`) and the tests have them.
- A playlist indexed before this slice shows its other entries only after the next library read or refresh on return
  (the migration's snapshot id makes sure that one reads it).

## Proof

Full run on commit ca594b8, `make quality INFECTION_BASE=aefac21` (PHPUnit cache and Stryker's incremental reports
cleared first): PHPStan max, no errors; PHPUnit 805 tests, 7574 assertions; CRAP all 631 methods below 10; Infection on
the 19 changed PHP files: 513 mutants killed, MSI 100%, covered MSI 100%; Behat 15 scenarios, 67 steps passed; lint
clean; Vitest 422 tests in 33 files; Stryker logic `playlist-rows.ts` 21 of 21, `playlist-window.ts` 28 of 28,
`set.store.ts` 435 of 435 killed, score 100%; screens: no mutants on the changed lines of
`source-playlist.component.ts`, `playlists-mode.component.ts`, `selected-track.component.ts`; Mermaid 21 diagrams
parse. `make e2e` on ca594b8: 2 of 2 passed.

Screenshot: the preview build after `make e2e`, the fixture state with a local file, an episode and an unavailable
entry put into "Perjantaitanssit 6.3.2026" (`state.json`), read with `flowkey:library:read`; Playwright, device scale
factor 2.

Reported, not failing: none.
