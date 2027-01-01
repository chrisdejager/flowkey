# Slice 9 — Sync on return and refresh

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`.

- [x] 9a. Commands and endpoints — done 2026-11-27: `POST /api/commands/refresh-source-playlist {playlistId}` (`RefreshSourcePlaylist`
  + handler: look the playlist up for the user, then `PlaylistIndexSync::syncOne`, which asks the source for the snapshot id
  first and reloads only when it differs; `404 unknown_playlist`, `400 invalid_command`), `POST /api/commands/refresh-index`
  (the existing `RefreshIndex`, now on the bus from HTTP too) and `GET /api/index` (`IndexStatusQuery` →
  `DbalIndexStatusQuery`: the recordings in the DJ's playlists and Liked songs, each once, and how many have `audio_features.status = found`).
  Nothing existed of the three yet except `RefreshIndex` and its console command, so no duplicate. Proven:
  `RefreshSourcePlaylistTest` (change in the source shows after the refresh; **same snapshot id with different items in the
  source leaves the index alone**; 404; two malformed bodies), `RefreshIndexTest`, `DbalIndexStatusQueryTest` (a recording
  in a playlist and Liked songs counts once; someone else's tracks do not count).
- [x] 9b. Behat 10 — `features/sync.feature` (US9 "Refresh the source playlist on return", the spec's wording) with `SyncContext`:
  the playlist is changed in the fake source behind the app's back, "I switch back to the app" sends
  `refresh-source-playlist` and reads the playlist as the page does. Honesty check: removing the `syncOne` call from the handler
  turns the scenario red ("Failed asserting that two strings are identical": the app's snapshot is not Spotify's); reverted.
- [x] 9c. Dev tool — `flowkey:fake-source:remove-item <playlist id> <position from 1>` plays the DJ who removes a track in
  Spotify: it changes the fake source and tells the app nothing. Tested in `FixtureCommandsTest`. Needed for the
  click-through (steps in `docs/debugging.md`).
- [x] 9d. Web:
  - `FlowkeyApi.refreshSourcePlaylist/refreshIndex/indexStatus`, types `RefreshSourcePlaylist`, `IndexStatus`.
  - `index/index.store.ts` (`providedIn: 'root'`): `status`, `refreshing`, `error`, `refreshes` (a count of finished
    refreshes); `load()`, `refresh()` (POST, then the status, one at a time).
  - `SetStore`: `refresh()`, `refreshing`, `refreshError`. An effect on `FocusService.focused` calls `refresh()` on the change
    from not focused to focused (not at the start); another effect reloads when `IndexStore.refreshes()` goes up. `refresh()`
    sends the command, then reads the playlist and changes nothing on screen when its snapshot id is the one shown. A changed
    playlist: the selected track stays selected at its nearest new position with its results loaded again (the candidate goes,
    as in every `select`), or the selection is cleared when the track is gone. The reload after an index refresh is
    forced (labels change under the same snapshot id) and also reads the opened playlist again.
  - `App` header: the status (`Index: 7,412 of 10,083 tracks with key/BPM`), `Labels`, `Refresh`; a failed refresh shows the
    request id. The source playlist's card head got the icon button `Refresh source playlist`, disabled while it runs, with
    its own failure message.
  - Proven: `set.store.refresh.spec.ts` (16), `set-page.refresh.spec.ts` (4, the list's button and focus through the DOM),
    `index.store.spec.ts` (7), `app.spec.ts` (2 new). "No request from the player on focus" still holds: the player bar specs are unchanged and green, and
    the only request on focus is `refresh-source-playlist` (plus the read of the playlist).
- [x] 9e. Click-through — see the build report.

Decisions and deviations for slice 9:
1. `refresh-source-playlist` answers `204` for both outcomes, as the architecture says, so the client cannot tell from the
   answer whether it changed. It reads `GET /api/playlists/{id}` (one indexed read) and compares the snapshot id with the one it
   shows. "No reload" is therefore: the API does not go to the source for the items (the log shows no `fake_source.items`) and
   the screen does not change (selection, suggestions and candidate stay).
2. The selected track is followed by source + reference, nearest to its old position when it is in the set twice. A removed
   selected track clears the selection (like removing the last track) instead of selecting a neighbour: the DJ did not remove it themselves.
3. Not while an insert or remove is on its way, and one refresh at a time: the request is skipped, not queued. The next focus
   or click covers it.
4. The status loads once when the app starts and after each header refresh; it is not polled. Its failure is silent (it is
   information); a failed Refresh shows the request id.
5. `refresh-index` is synchronous (phase 1, as decided): the button is disabled while it runs. With the sample it takes a moment because
   unchanged playlists are skipped.
6. `FocusService` is in a root service and the page's `SetStore` reads it per page instance, so leaving the set page ends the
   focus refresh (the effect dies with the store).

Results (`make quality INFECTION_BASE=HEAD`): PHPUnit 344 tests, 2237 assertions; Behat 12 scenarios; PHPStan max clean; CRAP all 344 methods below 10; Infection MSI 100%; web 257 tests; Stryker 410 mutants, 100% (the first run had 4 survivors in `SetStore.reload`/`syncing`/`clearSelection`, killed by sharper specs); lint clean; Mermaid parses.

## Review fixes

- A refresh read that lands after, or while, an insert or remove ran is dropped (`reload` compares the playlist on screen with the one it started from, and waits out a change on its way), so the inserted track stays selected. Insert and remove are not blocked by a refresh.
