# Slice 5 — Move a track

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`. Built in autopilot on
`claude/trusting-ptolemy-15f016`, from `8ae9111`, on 2026-12-31.

- [x] 5a. `Playlist::assertCanMove` and `moved` (`PlaylistTest` first), and the positions in the database after a move across the
  whole list (`DoctrinePlaylistRepositoryTest`; the unique constraint is deferred).
- [x] 5b. `MusicSource::move` on the fake and on Spotify, with the exact body for a move up and a move down pinned, and the guard
  in `SpotifyApi` (decision 1).
- [x] 5c. `POST /api/commands/move-track` (`MoveTrackTest`), and `features/move.feature`, the two scenarios of US13.
- [x] 5d. `moving.ts`, the row keys, and the preview, the move and its refusals in `SetStore` (unit specs first).
- [x] 5e. The handle, dragging and the arrow keys in `SourcePlaylistComponent` (`set-page.move.spec.ts`), with `@angular/cdk` 22.3.0.
- [x] 5f. Dragging a track to the top with a real mouse, and the order after a reload, in `web/e2e/new-playlist.spec.ts`.
- [x] 5g. Carried over from slice 4: a create that fails after she closed the dialog shows under "New playlist", with the text
  of the dialog, until she dismisses it or opens the dialog again.

Decisions for slice 5:

1. **No code path can replace a playlist.** Spotify's reorder call with `uris` in it replaces every track. The body is built in
   `SpotifyMusicSource::move` only, from two positions, and `SpotifyApi`, which every call goes through, throws before it sends a `PUT`
   outside `me/player` with any other body than `range_start`, `insert_before` and `range_length`, or with a query (Spotify takes `uris` there too).
2. **The insert slots are inside the row of the selected track**, no rows of their own. A drop position then counts tracks only,
   and the slots go along when that track is dragged.
3. **The list never changes while a track is off its place.** A refresh or a library read asked for meanwhile, or whose answer comes then, waits. After
   a move a held refresh is dropped, as the move compared the playlist with Spotify itself; a held library read still runs.
4. **A move waits for a refresh that is on its way** and sends the snapshot id it brings. Spotify's id can change while the
   tracks do not; with the old one the API would refuse the move for no reason she can see.
5. **What is dropped is what the list shows**: also when she lets go above, below or beside the list, as in the mockup. A
   cancelled touch (a call comes in) puts the track back.
6. **After any refused change the selection follows the track**, not the number: before, the same position could be another
   track, or none, in the list Spotify had. Its matches load again then, as the list is another one. This changes insert and remove too.
7. **A refresh that finds the same tracks under another snapshot id** no longer loads the matches again or drops the candidate.
8. **Rows are tracked by a key of their own** that stays with the item, so the moved row keeps its element and its focus, also
   for a track that is in the playlist twice.
9. **The row under the pointer is at 95%**, so the line of its new place shows beside it, and rows move without a transition: with
   one they slid over each other after the drop.
10. **The list scrolls 10px a frame at its edges** (the CDK's own step is 2): 60 tracks in some five seconds.

Deviations from Gate 3:

- In `SetStore`: `moving`, `rowKeys`, `version` and `startDrag`; the page hands it the positions it shows, and the store turns them into the API's.
- `positionBefore` and `withMove` in `moving.ts`; `rowKeys` and `trackOf` in `playlist-rows.ts`.
- The guard in `SpotifyApi` (decision 1). `PositionOutOfRange` takes the last allowed place, as a move has one fewer than an insert.
- Mode Search searches again on `SetStore.version`, not on every new playlist: a move changes nothing about what is in it.
- The steps of the feature are in `InsertContext`, not in a context of their own.

Known gaps:

- Escape does not end a drag by mouse: the CDK has no such thing. Dropping the track where it came from sends nothing.
- A screen reader in browse mode takes the arrow keys itself; on the handle she has to switch to focus mode.
- When Spotify made the move but its answer got lost, the old order shows with the message until the next refresh.
- An insert or a remove does not wait for a refresh on its way (decision 4), as before this slice: it can be refused once then.
- On a real account a move is not tried yet: after the deploy Chris moves one track on their own (`../04-slices.md`).

## Proof

Fast checks before the review: PHPStan no errors; 1,361 PHPUnit tests; Behat 23 scenarios; Infection 453 of 453 mutants
detected on the changed PHP (one by a time-out); 817 Vitest tests, every line of the web app run; strict build and lint; Stryker
835 of 835 killed on the changed logic; `new-playlist.spec.ts` green on its own; `make docs-check`; `make audit` clean with the CDK.
The full `make quality` and `make e2e` come after the review.

Looked at in Chromium with real drags in a playlist of 60 tracks, the order compared with the API's after each one:

- 1440x900 with the mouse: first to last and back with the list scrolling at its edge, one up, one down, over the selected
  track with its slots both ways, the selected track itself, let go above the list and over the matches. Back on its own place, a click on the handle
  and a wiggle of 2px send nothing. No drag selected, inserted or played anything. At 1100x800 one up and one down.
- 390x844 and 1100x800 with touch: a drag, a cancelled touch, scrolling at the edge down and up. A finger on the row itself still scrolls,
  a tap selects; play and ⋯ work next to the handle.
- The arrow keys: 30 places down with the list following, Enter, Escape, leaving with Tab and with a click on another row.
- A refused move, and a create that fails after the dialog was closed (both answered by the script).
