# Follow-up slice F4 — Work during the read

Log of slice 4 of the follow-up plan [05-followup-large-libraries.md](../05-followup-large-libraries.md) (approved by
the maintainer on 2026-12-19, built in autopilot). Why: with about 10,000 playlists the DJ's first read takes hours (F2's pacing:
a call a second, and Spotify may ask to wait longer), so a waiting screen until it is done keeps the DJ out of the app;
and a picker that loads all their playlists at once does not scale to that. Built in the git worktree `../flowkey-slice`
on `phase-2-spotify/large-libraries`, after F1–F3.

## What changed

Backend (`api/`):

- **`GET /api/playlists?q=&offset=&limit=`** → `{ items, total }` (`ListPlaylistsController`): a page of the DJ's
  playlists (name, track count, editable, as before), in their library's order (review: `source_position`, then for
  playlists no read placed yet `lower(name)`, `name`, `id`), those whose name holds `q` (case-insensitive;
  `position(lower(q) IN lower(name))`, so `%` and `_` are taken literally), from `offset` (default 0), `limit` 1–100
  (default 20); `total` counts all that match. `?ids=a,b,…` (at most 20) gives those playlists instead, in that order,
  leaving out an id that is not the DJ's: the picker's recently opened ones. A bad value answers `400 invalid_query`,
  also a `q` that is no UTF-8 or holds a NUL byte (review: the database refused the one with a 500 and cut the search at
  the other). Plain SQL in `DbalPlaylistsQuery` (`page`, `byIds`; `forUser` is gone), the page type `PlaylistPage` in
  `Library\Application\Query`.
- **The DJ's library's order** (review, the maintainer 2026-12-19): migration `Version20261219000004` adds `playlist.source_position`;
  `PlaylistIndexSync` gives every playlist of a read's listing its place (`LibraryOrderStore::place`, plain SQL in
  `DbalLibraryOrderStore`), the unchanged ones too, right after it walks past or reads one and before the progress
  moves on, so a step that stops in between places it again. Outside the `Playlist` aggregate: placing every playlist
  on every read would otherwise load and version each one. The fake's listing order (the fixtures' manifest, then the
  extra playlists) gives the place.
- **The index holds only fully read playlists** (checked, nothing to change): `PlaylistIndexSync::index` writes a
  playlist with its items, recordings and found-on in one transaction, so during a first read the picker sees only
  playlists read whole, and during a refresh a changed playlist is the old version until its new one commits.
- **`GET /api/me`** no longer has `library` (`reading`/`ready`): only the reading screen used it. `LibraryReadQuery::
  hasFinishedOnce` is gone with it (the repository's `hasFinishedOnce` stays: the login still queues a first read until
  one is done).
- **`CallPacer` moved to `Shared\Infrastructure`** (from `App\Spotify`): the fake source uses it too, and the
  architecture test keeps `App\Spotify` out of every other context.
- **The fake source can pace a read** (`FakeMusicSource`, optional `CallPacer`: `playlistPage`, `items`, `likedSongs`;
  not the DJ's changes): `FAKE_SOURCE_CALL_INTERVAL_MS` (`api/.env` 0; `compose.deploy.yml` passes it to the worker,
  default 0; `make e2e` starts its preview with 1000), wired as the service `flowkey.fake_source.pacer`.
- **The e2e sample has 24 playlists**: `fixtures/exportify-sample/extra-playlists.json` adds twelve empty ones
  (`Warm-up 01`–`12`), so the picker has a second page. Only `flowkey:fake-source:seed` reads that file (`make e2e`);
  the PHPUnit and Behat tests import the CSVs and keep their twelve.

Frontend (`web/`):

- **No `/reading` screen**: the route, `ReadingPageComponent` and its spec are gone. `sessionGuard` lets the DJ through
  once the DJ is known; `App` loads the header's index once the DJ is known (no longer only with a ready library), so
  `IndexStore.load()` follows their first read after their first login exactly as it follows a refresh after a reload.
  What the reading screen handled:
  - **read done**: it reloaded the DJ's session and opened the picker. Now the DJ is in the picker already; when the
    read ends `IndexStore.refreshes` moves and the picker loads its first page again.
  - **read failed** (also stalled): it showed "Reading your library did not work." with "Try again". Now the header
    shows the same text (`IndexFailure` `{kind: 'read'}`), and the Refresh button says "Try again" (the same action:
    `refresh-index`, which takes over a stalled read). `IndexStore.load()` now shows a failed latest read too, not only
    one that fails while the DJ watches (before, a failed refresh was forgotten on reload).
  - **`login_required`**: it sent the DJ to the login screen. `IndexStore` already did (on load and while following).
  - **a failed question** (`GET /api/sync`): it showed the request id. `IndexStore` shows a failed request with its
    request id ("Could not refresh the index. Request id: …") while it follows a read; on load a failed question is
    information only, as before.
  - **login refused** (`?error=not_allowed`): not the reading screen's; the login screen shows it, unchanged.
- **`PlaylistPages`** (`playlists/playlist-pages.ts`, provided per screen): the server's pages for a query: `show(query,
  mark?)` loads the first page for a new query (trimmed), `more()` the next 20 (once at a time, not while a first page
  is on its way; a playlist More brings again because the read added one in front meanwhile is left out). Only the
  answer to the latest request counts, so a slow answer to an older query never replaces a newer one. With the same
  query and a new `mark` it loads the first page again, at most every 10 s (`REFILL_MS`), only without a query, with
  only the first page loaded and nothing on its way; More cancels a refill that was due, a new query too.
- **The picker** (`PlaylistPickerComponent`): the first 20 of all the DJ's playlists, "More" with "20 of 1,503", search
  on the server (no debounce: one request per keystroke, the latest answer wins), Enter opens the first hit of the query
  shown. The mark is `refreshes/playlistsDone` of the read the header follows, so the list fills as playlists are read
  and once more when the read ends. Without a query the recently opened ones come first ("Recently opened", fetched
  with `?ids=`), then "All playlists". While a read runs: "The list fills as your library is read."; with no playlist
  read yet, "Your playlists show here as they are read." instead of the search field; with none and no read on its
  way, "Your playlists show here once your library is read.", and only on test data the `make fixtures` hint (review). A failed load is an alert above
  the list (the list stays).
- **Linking playlists to a label** (`LinkPlaylistsComponent`): searched on the server through its own `PlaylistPages`,
  the first 20 hits and "More"; "Select all" takes the hits shown; the DJ's picks are kept with their names (chips in
  the order the DJ picked them, and linked in that order). `LabelsStore` no longer loads all the DJ's playlists. The
  hits shown are `PlaylistPages.items` as they are (review: the template shows them only with a query).
- **Header polling** (`IndexStore`, `readPollMs`): every 2 s while a read is queued or runs; while it waits, at the
  moment it goes on when that is within a minute (never sooner than 2 s), else once a minute; a `resumesAt` it cannot
  read counts as a minute. Stops when done or failed, as before.
- `matchPlaylists` (client-side search) is gone; `PLAYLIST_PAGE_SIZE` (20) and `FlowkeyApi.playlists(query, offset)`,
  `playlistsById(ids)` are new; `Me` has no `library`.

E2E (`web/e2e`): `first-login.spec.ts` (new, runs first): the first login lands in the picker while the read runs,
the header says how far it is, the picker shows the read playlists and later more, and once the read is done the
first 20 and "More" for the other four. `login.ts` `libraryRead(page)` waits for `GET /api/sync` done; `set.spec.ts`
uses it before it searches. `make e2e` starts the preview with `FAKE_SOURCE_CALL_INTERVAL_MS=1000` (a read of the 24
playlists takes about half a minute).

Docs: `docs/architecture.md` (the API table: `/api/me`, `/api/sync` polling, `/api/playlists`; the read's paragraph and
the first-login sequence diagram without the reading screen; `CallPacer`'s place; decisions 2 and 10),
`docs/design.md` (the picker row in place of the reading screen's, the link choice's "More", the header's states and
polling, the bare login screen), `docs/glossary.md` (*Picker*, *Library read*), `docs/debugging.md` and
`docs/deploy.md` (the fake's pace), `fixtures/exportify-sample/README.md`, `00-status.md`.

## Decisions

- **The refill rule** (brief: choose and say): the picker loads its first page again when the read's `playlistsDone`
  moved or the read ended, at most every 10 s counted from the last first-page load, never while the DJ has a query or
  has loaded more than the first page, and not while a request is on its way (it is checked again when that answer
  comes). Clearing the query loads the first page as it is then. So the list never changes under the DJ while the DJ
  reads past the first page or searches.
- **Header polling while waiting** (brief: choose and say): until `resumesAt` when that is within a minute, else every
  60 s: a wait of hours costs one request a minute, and a take-over or a "Refresh" in another tab still shows within a
  minute; at `resumesAt` and after, every 2 s until the step has started.
- **A failed read in the header with "Try again" on the Refresh button**, not a second button: both queue a read.
  It also shows a failed latest read after a reload (the DJ's first read failed while the app was closed is exactly the
  case the reading screen covered).
- **"Recently opened" kept** (the brief: keep the existing picker behaviour): above the first page instead of in its
  place, so the first 20 and "More" are always there ("always the first 20 with More"). The recent ones need
  their summaries, so `GET /api/playlists?ids=` (at most 20; the browser keeps 10). A failure there shows all of them
  as ever.
- **The link choice searches on the server too** (brief: every caller of `/api/playlists`): it does not need the whole
  list; its "Select all" takes the hits shown. At 10,000 playlists the labels screen would otherwise load about a
  megabyte before it shows.
- **No debounce on the search**: one request per keystroke on an indexed table of one user, the latest answer wins;
  a debounce would add timers to every test for little gain at this size.
- **`library` removed from `GET /api/me`**: nothing reads it any more; a dead field misleads.
- **The fake's pace instead of F2's busy mode for the e2e read**: busy makes the read wait, not move; a paced read
  shows the picker filling, which is the flow. `CallPacer` is reused, so it moved to `Shared\Infrastructure`.
- **Twelve empty extra playlists in the e2e sample** rather than a new fixture directory: one file, read only by the
  seed command; the tests that import the CSVs keep their numbers.

## Deviations from the plan

- `GET /api/playlists` also takes `ids` (the recently opened ones), and a label's link choice is paged too ("More"):
  the plan names only the picker's paging.
- `GET /api/me` loses `library`, and `CallPacer` moves from `App\Spotify` to `Shared\Infrastructure` (not in the plan).
- The plan's *Product* 2 ("all playlists, in Spotify's order"): first built by name as the brief said; after the review
  (the maintainer's answer) the picker follows the DJ's library's order, which needed `playlist.source_position` (a migration the
  plan did not name).

## Known gaps

- During a read, "More" asks by offset: a playlist read meanwhile shifts the others, so a page may repeat one (left
  out) or, if one was deleted meanwhile, skip one until the next first page.
- The search sends a request per keystroke (no debounce); fine for one DJ.
- The mockup `mockups/first-sync.html` still shows the waiting screen: it is the Gate 1 record, not changed.
- "More" clicked while a refill of the first page is on its way is dropped: the DJ clicks again.
- After a failed first page for a query, typing the same query again does not retry (a changed query does).
- In the link choice the previous query's hits stay clickable for the milliseconds until the new answer comes.
- A playlist the DJ removed from their library keeps its last place (and stays in the index) until the index learns to
  drop it; it can share that place with another one, then the name decides.

## Open question → decided

- The picker's order (open at the first report): the maintainer, 2026-12-19: the DJ's library's order, Spotify's listing, for the
  list and its search hits. Built in the review commit.

## Proof

Test first throughout. New and changed tests: `DbalPlaylistsQueryTest` (a page with the total, a fixed order for equal
names, search anywhere ignoring case with its count, `%` and `_` literally, by ids in order leaving out what is not
the DJ's), `ListPlaylistsTest` (`{items, total}`, 20 by default and the next from an offset, search with paging, `ids`,
nine bad queries), `MeTest` (name and test data only), `FakeMusicSourceTest` (a read's calls paced, their changes not),
`FixtureCommandsTest` (24 playlists), `UserSeparationTest` and Behat `LoginContext` (the page shape); Vitest
`playlist-pages.spec.ts` (new: paging, search, latest answer wins, More once at a time, duplicates left out, failures,
the refill rule with fake timers, refills cancelled by a search or More, destroyed), `playlist-picker.component.spec.ts`
(rewritten: first page, More, recent first, server search, no match, Enter, Escape, empty, failures, filling during a
read and not while searching or after More), `index.store.spec.ts` (`readPollMs`, polling while waiting, failure
kinds, a failed latest read on load), `app.spec.ts` (first read: picker at once with the header's progress; a failed
read with "Try again"; no index before the DJ is known or after the DJ logs out), `session.guard.spec.ts`,
`labels-page.component.spec.ts` (server search, More, Select all over the hits shown, picks in order, a failed
search), `labels.store.spec.ts`; Playwright `first-login.spec.ts`.

Fast checks during the slice: PHPUnit 962 green, Behat 15 scenarios, PHPStan max clean, CRAP all below 10, Infection
100% MSI on the changed files (241 mutants), Vitest green, ng build and lint clean, Stryker logic 100%, `make e2e` 3
passed. The full run on the final commit is in the report to the orchestrator.

Review commit, test first: `PlaylistIndexSyncTest` (every read places each listed playlist, the unchanged ones too; one
no longer listed keeps its place), `DbalLibraryOrderStoreTest`, `DbalPlaylistsQueryTest` (the DJ's library's order, the
unplaced ones last by name, search hits in that order), `ListPlaylistsTest` (source order; `q=%FF` and a NUL byte
answer 400), `playlist-picker.component.spec.ts` (the `make fixtures` hint only on test data, the neutral text
otherwise).
