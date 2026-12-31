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
- [x] 5g. Carried over from slice 4: a create that fails after the DJ closed the dialog shows under "New playlist", with the text
  of the dialog, until the DJ dismisses it or opens the dialog again.

Decisions for slice 5:

1. **No code path can replace a playlist.** Spotify's reorder call with `uris` in it replaces every track. The body is built in
   `SpotifyMusicSource::move` only, from two positions, and `SpotifyApi`, which every call goes through, throws before it sends a `PUT`
   outside `me/player` with any other body than `range_start`, `insert_before` and `range_length`, or with a query (Spotify takes `uris` there too).
2. **The insert slots are inside the row of the selected track**, no rows of their own. A drop position then counts tracks only,
   and the slots go along when that track is dragged.
3. **The list never changes while a track is off its place or a change is on its way.** A refresh or a library read asked for meanwhile, or
   whose answer comes then, waits. A held refresh is dropped when the change was made, or refused as `playlist_changed` or `change_refused`:
   the API compared the playlist with Spotify itself then. After any other failure it runs. A held library read always runs, and keeps the message of a
   refusal and the candidate.
   **When such an answer has another list, no change is sent on the one on screen** (other tracks, other entries, or not the DJ's to change any more). The
   index has the new list by then and Spotify's snapshot id can be the old one, so the API could not see it and would move another
   track than the DJ dragged. The store refuses it as `playlist_changed` and shows the new list. Insert and remove from a preview had the same hole.
4. **A move waits for a refresh or a library read that is on its way** and sends the snapshot id it brings. Spotify's id can change while the
   tracks do not; with the old one the API would refuse the move for no reason the DJ can see.
5. **What is dropped is what the list shows**: also when the DJ lets go above, below or beside the list, as in the mockup. A
   cancelled touch (a call comes in) puts the track back.
6. **After any refused change the selection follows the track**, not the number: before, the same position could be another
   track, or none, in the list Spotify had. Its matches load again then, as the list is another one. This changes insert and remove too.
7. **A refresh that finds the same tracks under another snapshot id** no longer loads the matches again or drops the candidate.
8. **Rows are tracked by a key of their own** that stays with the item, so the moved row keeps its element and its focus, also
   for a track that is in the playlist twice.
9. **The row under the pointer is at 95%**, so the line of its new place shows beside it, and rows move without a transition: with
   one they slid over each other after the drop.
10. **The list scrolls 10px a frame at its edges** (the CDK's own step is 2): 60 tracks in some five seconds.

11. **Before it refuses a change, the API looks a second time after one second** (`PlaylistIndexSync::ensureCurrent`; the
   orchestrator's decision). Spotify can take about a second to show a change in a playlist's items, so the second of two quick moves got a false
   `playlist_changed`. A change on an unchanged playlist never waits. Not in `syncOne`: a refresh would take a second longer each time the DJ
   comes back from a real change in Spotify, and it holds no lock, so a change of theirs in that second would collide with it more often. What it
   costs the DJ there is a list that is old until the next refresh (Known gaps).

Deviations from Gate 3:

- In `SetStore`: `moving`, `rowKeys`, `version` and `startDrag`; the page hands it the positions it shows, and the store turns them into the API's.
- `positionBefore` and `withMove` in `moving.ts`; `rowKeys` and `trackOf` in `playlist-rows.ts`.
- The second look in `ensureCurrent` (decision 11), with the `Sleeper` that library reads had already; `FakeMusicSource::showNextChangeLate` for its tests.
- `SetStore.move` returns whether it was made; the page announces that.
- The guard in `SpotifyApi` (decision 1). `PositionOutOfRange` takes the last allowed place, as a move has one fewer than an insert.
- Mode Search searches again on `SetStore.version`, not on every new playlist: a move changes nothing about what is in it.
- The steps of the feature are in `InsertContext`, not in a context of their own.

Known gaps:

- Escape does not end a drag by mouse: the CDK has no such thing. Dropping the track where it came from sends nothing.
- A screen reader in browse mode takes the arrow keys itself; on the handle the DJ has to switch to focus mode.
- When Spotify made the move but its answer got lost, the old order shows with the message until the next refresh.
- An insert or a remove does not wait for a refresh on its way (decision 4), as before this slice: it can be refused once then.
- A refresh within about a second after a change can still read the old items from Spotify and show the old order (as before this slice). The
  next refresh, or the check before the next change, puts it right.
- When Spotify takes longer than that second to show a change, the next one is refused once.
- On a real account a move is not tried yet: after the deploy the maintainer does **two quick moves in a row**, not one (`../04-slices.md` says one),
  and looks in Spotify whether both arrived and the transitions are still there.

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

Review of `b2ebb69`: changes needed, one major finding. All fixed, test first:

- *Major:* a move was still sent after the store itself had read another list, when the snapshot id was the same: the DJ's track could land one place
  off without a message (decision 3). Specs for an answer during the drag, during a preview and after the drop, for a library read, and for an
  insert and a remove from a preview.
- A library read that ended during an insert or a remove took the message of its refusal and the candidate away, or got lost (decision 3).
- A refused move could be announced as made, when the DJ selected a track before the message was there.
- `NG0911` in the console after leaving the playlist during a preview or a move.
- A held refresh was dropped after any failure, and one asked for after the change could be dropped too.
- A move did not take the new snapshot id of a library read on its way (decision 4).
- Two quick moves on the real Spotify (decision 11): unit specs cannot reach `PlaylistIndexSync`, whose tests run against the database; there a late source
  passes after one wait, a changed one is refused after one wait, and an equal one never waits. An API test does two moves in a row on a fake that shows the first one late.
- The message of a create that failed after the dialog was closed names the playlist, and is announced in a dialog that is open again. Never in a log.

Full run on `072c277` against `8ae9111`: `make quality` green. PHPStan no errors; 1,364 PHPUnit tests; CRAP below 10 for all 920
methods; every line of `api/src` run; Infection 461 of 461 mutants detected (one by a time-out); Behat 23 scenarios, 104 steps; strict build
and lint; 842 Vitest tests, every line run (2,211); Stryker 889 of 889 killed; 28 diagrams parse. `make e2e`: 6 of 6. Nothing
reported without failing. The first `make quality`, on `1ed0c8f`, stopped at PHPStan, which took the second look at the source for a repeat of
the first (`@phpstan-impure`). The scripts of the reviewer and the drags by mouse, touch and keyboard ran again, without a finding.
