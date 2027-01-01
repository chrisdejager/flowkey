# Follow-up slice F3 — One listing per read

Log of slice 3 of the follow-up plan [05-followup-large-libraries.md](../05-followup-large-libraries.md) (approved by
the maintainer on 2026-12-19, built in autopilot). Why: every step of a library read listed all the DJ's playlists again before it
read one (Gate 3, 2026-12-15, sized for about 1,500). At about 10,000 playlists that is 200 calls per step at 50 per
page, and with F2's pacing (one call a second on the worker) over three minutes per step before any reading. Built in
the git worktree `../flowkey-slice` on `phase-2-spotify/large-libraries`, after F1 and F2.

## What changed

Backend (`api/`):

- **`MusicSource::playlistPage(int $offset): SourcePlaylistPage`** replaces `playlists()`: one page of the DJ's
  playlists in the source's order, with the source's `total` and the `nextOffset` (null on the last page).
  `SourcePlaylistPage` is new in `Library\Application\Port`.
  - `SpotifyMusicSource`: one `GET me/playlists?limit=50&offset=…` per page (through `SpotifyApi::get`, so F1's block
    and F2's pacing hold for it as for every call); the next offset is the offset plus 50 while Spotify names a `next`.
    The DJ's own playlists are told by their Spotify id as their login stored it (`AccessTokens::accountId()`, new: the
    `source_account.external_id`), so a page is one call, not two (before, `/me` was asked once per listing; per page
    it would double the calls).
  - `FakeMusicSource`: pages of 50 (`$playlistsPerPage`, smaller in tests), `fake_source.playlists` logs `offset`,
    `count`, `total`.
  - `SpotifyApi::pages()` is gone (only the whole listing used it); `entries()` stays for items and Liked songs.
- **`LibraryRead`**: `listingOffset` (where the next page starts in the source), `playlistsListed` (how many the pages
  so far hold), `listedPage(playlists, nextOffset, now)` (the last page sets `playlistsTotal` to the count listed; a
  whole listing refuses more pages), `listingWhole()`. `listed()` is gone: the listing is fixed per read, so the total
  no longer follows a playlist added meanwhile.
- **The listing in the database**: table `sync_run_playlist` (`sync_run_id`, `n`, `source`, `external_id`, `name`,
  `snapshot_id`, `editable`, `items_known`, `track_count`; primary key `(sync_run_id, n)`, `ON DELETE CASCADE`), behind
  the application port `LibraryReadListing` (`keep(read, from, playlists)`, `from(read, n)`), plain SQL in
  `DbalLibraryReadListing`. `DoctrineLibraryReadRepository::save` deletes a finished read's listing (done, failed, and
  failed as `stalled` when a request takes it over), so every way a read ends goes through one place.
- **Migration `Version20261219000003`**: the table, `sync_run.listing_offset` and `playlists_listed` (both `>= 0`),
  and `sync_run_listing_check` (`playlists_total` is null or the count listed). A read on its way when it runs kept no
  listing, so it is reset (`playlists_total` null, `playlists_done` 0) and its next step lists anew, walking past what
  is current; a finished read gets `playlists_listed = playlists_total`. Down: the table and the columns go.
- **`ReadProgress`** is now where a read is: `listingOffset()`, `listedPage(page)`, `playlistsTotal()`, `toRead()`
  (the listing from the playlists read so far, keyed by place), `playlistsRead(n)`, `likedSongsRead()`.
  `LibraryReadProgress` (the worker) keeps each page with the read's count and offset in one transaction and reads the
  listing back; `InMemoryReadProgress` (replaces `NoReadProgress`) keeps it in memory for `syncAll`.
- **`PlaylistIndexSync::read`**: lists page by page until the listing is whole, then reads the playlists of the listing
  from `playlists_done` on. The deadline counts a page listed like a playlist read anew (a step stops at the deadline
  only once it has moved), so the listing goes over steps a page each when it has to. `index.playlists_listed`
  (info: `offset`, `count`, `total`, `ms`) per page. `syncAll` does the same in one go.
- **A read that waits while listing** (F2) goes on at its `listing_offset`: nothing of its own changes, the offset is
  on the read.
- **`GET /api/sync`**: `playlistsListed`, how many playlists the listing holds so far.

Frontend (`web/`): `LibraryReadStatus.playlistsListed`; the header (`app.ts`) says "Listing your playlists: 2,350"
(no bar) while the read runs and lists, "Reading N of M playlists" after, F2's waiting text while it waits, and
"Reading your library…" until the read's status is in and while it is queued. The `/reading` screen is unchanged (it says "Listing your playlists…"
until the total is known); F4 removes it.

Docs: `docs/architecture.md` (the worker bullet, the Spotify adapter, `GET /api/sync`, the ERD with `sync_run`'s new
columns and `sync_run_playlist`, the read's sequence diagram, `index.playlists_listed`), `docs/debugging.md` (the
listing in the log and in the database), `docs/glossary.md` (*Listing*, *Library read*, *Step*), `docs/design.md` (the
header's listing text), `00-status.md`.

## Decisions

- **Table name `sync_run_playlist`**, not the plan's `library_read_playlist`: the read's table is `sync_run` (as F2's
  `sync_run.resumes_at`), so its listing follows it; the key is `sync_run_id`.
- **`track_count`**, not the plan's `items_total`: the name `SourcePlaylist` and `playlist` use for the same number.
  `items_known` is kept too (both sources list it true), so a row holds exactly a `SourcePlaylist`.
- **The listing is application data, not the aggregate's**: `LibraryRead` holds only its offset and counts; the rows
  hold source references as the rest of `Library` does (`source` + `external_id` columns, `PlaylistReference` in
  code), so no Spotify id enters the domain.
- **Deleted in the repository's `save` of a finished read**: done, failed, `login_required` and the take-over of a
  stalled read all save the read, so none can forget it; the cascade covers the purge of fake data.
- **A page and its counts commit together** (`Transaction`), so a step cut off mid-page leaves either both or neither;
  `keep` replaces a place kept before, so a page listed again does no harm either.
- **A page reads the run afresh, its row locked** (`LibraryReadRepository::getLocked`, review of F3): no clear of the
  unit of work comes between two pages, so the worker's copy of the run would still say running after a request took
  it over as stalled, and its pages would land on a finished run. The copy is detached and loaded again with
  `PESSIMISTIC_WRITE` (its readonly properties rule out `refresh`). The take-over then waits for the page, or the page
  for the take-over, which deletes the listing.
- **`save` of a read and the deletion of its listing are one transaction** (review of F3).
- **The DJ's Spotify id from their stored account** (`AccessTokens::accountId`) instead of `GET /me` per page: the id is
  the one their login read from `/me`, it does not change, and asking per page would double the listing's calls.
- **A page listed counts as a step that moved** for the deadline: at one call a second a page is quick, but a step
  must stop somewhere to show progress and keep a deploy's wait short.
- **What changes in Spotify during a read** is seen by the next read (plan). A playlist the DJ adds or deletes while the
  listing is under way shifts Spotify's offsets: that read may list one playlist twice (read once, the second time
  unchanged) or miss one; accepted, the next read lists it as it is. A playlist changed after its page was listed is
  skipped when the index already held the listed snapshot (the next read takes the change), or else read with its
  newer items under the older listed snapshot (the next read reads it again); `ensureCurrent` still checks a playlist
  right before every change.
- **A read on its way at the migration lists anew** rather than reading on from a listing it never kept.

## Deviations from the plan

- `sync_run_playlist` / `sync_run_id` / `track_count` for the plan's `library_read_playlist` / `read_id` /
  `items_total`, and `sync_run.listing_offset` for `library_read.listing_offset` (see *Decisions*).
- `sync_run.playlists_listed` is added (the plan names only `listing_offset`): the listing's count for `GET /api/sync`
  and the place the next page starts at; `listing_offset` is the source's offset, which differs when Spotify leaves out
  an empty entry.
- `AccessTokens::accountId()` (Account) is new, for the editable flag without a `/me` call per page.
- `SourcePlaylistPage::$total` is logged (`index.playlists_listed`), not stored: the header shows the count listed, as
  the plan's product text says ("Listing your playlists: 2,350").

## Known gaps

- `sync_run_listing_check` (`playlists_total` is null or the count listed, `Version20261219000003`) can fail the old
  worker's step when a read runs during the deploy: the old code writes `playlists_total` with `playlists_listed` 0, so
  that read fails `source_error`, and "Try again" or "Refresh" recovers. Not fixed (orchestrator, review of F3): deploy
  when no read runs; the pull request says so.

- The `/reading` screen still shows "Listing your playlists…" without the count (F4 removes the screen).
- `InMemoryReadProgress` keeps a whole listing in memory for the console's `syncAll` (about 10,000 small objects at
  most): fine for one go.

## Proof

Test first throughout. New and changed tests: `FakeMusicSourceTest` (pages from an offset, 50 per page, the log),
`SpotifyMusicSourceTest` (one call per page with limit and offset, the next offset, the last page, editable by the DJ's
stored id, an empty entry), `SpotifyApiTest` (`entries` over `next` links, `pages` gone), `AccessTokensTest`
(`accountId`), `LibraryReadTest` (pages, the offset, the count, whole, a whole listing refuses a page, the count
rules), `DoctrineLibraryReadRepositoryTest` (offset and count saved, a finished read keeps no listing),
`DbalLibraryReadListingTest` (kept by place, from any place, replaced, goes with its read),
`ListingPerReadMigrationTest` (a read on its way lists anew, a finished one keeps its numbers, the check, taken back),
`LibraryReadProgressTest` (pages kept with the next offset, reading from the playlists read, no total before whole, a
page for a read taken over is refused and not kept), `PlaylistIndexSyncStepsTest` (the listing over steps, a page as a
step that moved, walking past current playlists, a playlist added after the listing is seen by the next read, steps
end as one whole read), `ReadLibraryHandlerTest` (the listing kept and gone when done or failed, a wait while listing
goes on at its page), `LibraryReadsTest` (a stalled read's listing goes with the take-over), `LibraryReadTest` (API:
`playlistsListed`), `RefreshIndexTest`; Vitest `app.spec.ts` (the header's listing text). After the review: `LibraryReadProgressTest` (a page for a read taken
over by another process is refused without a fresh entity manager), `DoctrineLibraryReadRepositoryTest` (`getLocked`
reads afresh, an unknown read), `app.spec.ts` (a queued read says "Reading your library…").

Fast checks during the slice: PHPUnit green, PHPStan max clean, CRAP all below 10, Infection 100% MSI on the changed
files (641 mutants), Vitest 442, ng build and lint clean, Stryker logic 100%, the screens' changed lines all killed.
The full run on the final commit is in the report to the orchestrator.
