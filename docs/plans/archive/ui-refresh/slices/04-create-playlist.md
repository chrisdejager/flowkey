# Slice 4 — Create a playlist

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`. Built in autopilot on
`claude/trusting-ptolemy-15f016`, from `98cb386`, on 2026-12-31.

- [x] 4a. `POST /api/commands/create-playlist` on the fake and on Spotify (`CreatePlaylistTest` and the unit tests first):
  `PlaylistName`, `Playlist::createdEmpty`, `MusicSource::create`, `CreatePlaylistHandler`.
- [x] 4b. `#[NotLogged]`, and a test that the DJ's name for a playlist is in no log line of any channel (the handler `recorded` of the test
  environment is on all of them), whether it is made,
  refused, busy, invalid or fails unexpectedly; the Spotify call log in `SpotifyMusicSourceTest`.
- [x] 4c. A library read at the same moment (`PlaylistLock::adding`, below).
- [x] 4d. `features/new-playlist.feature`, the two scenarios of US11; their steps are in `InsertContext`, which plays the page.
- [x] 4e. "New playlist" and its dialog in the sidebar (component spec first).
- [x] 4f. The empty playlist and `SetStore.insertFirst` (unit spec first), "Pick a first track" with `LibrarySearchComponent`.
- [x] 4g. `web/e2e/new-playlist.spec.ts`.

Decisions for slice 4:

1. **One lock per user around adding a playlist to the DJ's index**, in place of a lock on the client's id. It covers the double
   submit and the retry as the plan's lock does (one playlist, when the index has it: Known gaps), and also a library read that lists the new playlist before our save: without it the
   read indexes the playlist under another id and our save breaks on the unique reference (500, and a retry makes a second
   playlist), or our save comes first and the read breaks. The read takes the same lock before it adds a playlist and looks
   again. Rejected: catching the unique violation, as Doctrine's entity manager is closed after it, and it would have to
   be handled on both sides.
2. **The same id with another name is the same playlist** (the id belongs to the opened dialog). When the playlist was
   made and indexed but the answer never came to the browser, a retry under a new name opens it with the first name, instead of leaving the DJ with two.
3. **Control characters in a name are refused**: PostgreSQL cannot hold a NUL, and Spotify would have made the playlist before the save failed.
   The web app sends them as spaces, so a pasted tab is no reason to refuse. An empty string is `invalid_command`, from the validation of the command.
4. **The DJ can close the dialog while the playlist is being made** (Escape, or the button, which says "Close" then and
   not "Cancel"). The create cannot be stopped, so the playlist comes in the DJ's lists, but does not open; a line in
   the dialog says so.
5. **A double-click does one thing.** On "Create": the dialog stays at least 600 ms, else the second click lands on the page
   (on a narrow screen it led away from the new playlist). On a found track: a shield over the columns until the track is in, at least 600 ms after the click.
   A shield and not `inert`: a double-click on inert content selected text elsewhere on the page.
6. **The browser's own `<dialog>`**: focus in, trapped and back, and Escape, without code or a dependency.
7. **A followed playlist whose tracks Spotify keeps closed is not called empty.** It looked the same to the web app (no
   items), and said "0 tracks". `GET /api/playlists/{id}` has `itemsKnown` now, and the screen says that Spotify does not show the tracks.
8. **After the first track the mode is Suggestions**, also when the playlist became empty in another mode.
9. **The end-to-end tests reach the app as `http://localhost`** (the e2e container shares nginx's network). On `http://nginx`
   Chromium has no `crypto.randomUUID`, which the dialog uses, as creating a label already did; every deploy is HTTPS.

10. **When Spotify may have made the playlist, the dialog says to look there first**: without an answer, and on a 5xx. Not on a
   4xx, nor on a `503` with a `retryAt` (a 429, or a call Flowkey held back after one): nothing was made then. The API tells
   no more than that; its own code for "maybe made" would have to go through the port and every source error.
11. **After the first pick the focus goes to the new row** in the source playlist, unless the DJ moved it meanwhile.

Deviations from Gate 3:

- The lock (decision 1): `PlaylistLock::adding`, used by `CreatePlaylistHandler` and `PlaylistIndexSync`.
- `PlaylistRepository::find`, `itemsKnown` in `PlaylistDetail` (API and web), `SetStore.empty`: not named there.
- `FakePlaylist` needed no change; the fake puts a new playlist on top of the DJ's library.
- The steps of the feature are in `InsertContext`, not in a context of their own.

Known gaps:

- An answer lost between the API and Spotify (the 10 s timeout, a 5xx, no `id` or `snapshot_id` in it), or a crash between Spotify and
  our database (accepted at Gate 2, decision 5 there): the index does not have the playlist, so trying again makes a second one. The dialog warns (decision 10).
- A 5xx of Spotify with a Retry-After looks like its rate limit to the web app: then the dialog does not warn.
- A create that fails after the DJ closed the dialog is not reported: the playlist just does not come in their list. (Closed in slice 5.)
- An id that belongs to another user ends in a 500 after Spotify made the playlist (only with a hand-made request).
- What the DJ types in "Search playlists" is in nginx's access log (`?q=`), as before this slice; that can be a playlist's name.

## Proof

Fast checks before the review: PHPUnit 1,297 tests, PHPStan no errors, Behat 21 scenarios, Infection
448 of 448 mutants killed on the changed PHP, 732 Vitest tests, lint, 681 of 681 mutants killed in the changed
logic of the web, `new-playlist.spec.ts` green, `make docs-check`. The test of a read during a create fails without the
second look under the lock.

Looked at in Chromium at 1440x900, 1100x800 and 390x844: the dialog, its error, the empty playlist, a played track, the first track in. Nothing scrolls sideways.
Double-clicks on a found track 60 to 480 ms apart and Enter held down: one insert, no candidate, no slot, nothing played.
Double-clicks on "Create" 40 to 480 ms apart: one playlist, nothing picked.

Review: approved with minor findings, all fixed in `c50028f`.

- The texts promised one playlist per id where Spotify's answer gets lost too; corrected, and the dialog warns (decision 10).
- A pasted tab gave the wrong reason: the web app sends control characters as spaces.
- "Cancel" cancelled nothing while the playlist was being made: "Close" and a line (decision 4).
- The log test listened to six loggers: now to every channel. On the fake nothing goes through `http_client`; Symfony
  logs the method and URL there, and `POST me/playlists` has the name in the body only.
- An empty string is `invalid_command`; an id of another user is a known gap now.
- The focus ring on "Cancel" in a screenshot came from the Tab presses of the script that made it. In Chromium the name field has
  the focus, opened with the mouse and with the keyboard; the e2e spec asserts both.
- After the first pick the focus goes to the new row (decision 11), in the e2e spec too. Enter held down first broke it.

Full run on `c50028f` against `98cb386`: `make quality` green. PHPStan no errors; 1,297 PHPUnit tests; CRAP below 10 for all
906 methods; every line run (3,092 of 3,092 in PHP); Infection 448 of 448 killed; Behat 21 scenarios, 96 steps; strict build
and lint; 739 Vitest tests, every line run; Stryker 681 of 681 killed; 28 diagrams parse. `make e2e`: 6 of 6, all on
`http://localhost`. Nothing reported without failing. A first `make quality` on this work stopped in the coverage report, out of memory: the new log
handler recorded every test. It records only where a test asks for it now.
