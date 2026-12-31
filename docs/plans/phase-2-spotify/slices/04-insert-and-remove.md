# Slice 4 — Insert and remove in the DJ's Spotify playlists

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`; plan in `../04-slices.md`, entry 4.
Spec: US8 (insert and remove) and US9 (refresh on return) on Spotify, and the Gate 1 rules "a change goes straight to
Spotify; if the playlist changed in Spotify since the DJ last saw it, Flowkey does not make the change: it reloads the
playlist and tells the DJ to try again" and "removing a track removes that one spot, also when the track is in the
playlist twice". Every test runs on fakes or `MockHttpClient`; no test calls Spotify. Built in the git worktree
`../flowkey-slice` on `slice/04-insert-and-remove` (`docs/debugging.md`, *A slice in a git worktree*).

- [x] 4a. Writes to Spotify. `SpotifyMusicSource::insert` sends `POST /playlists/{id}/items {uris: ["spotify:track:<id>"],
  position}`, `remove` sends `DELETE /playlists/{id}/items {positions: [i]}`: a top-level position only, no uri (by
  uri Spotify removes every copy) and no snapshot id (Spotify ignores it on a removal by position, spike 2); both
  return the snapshot id the write answers. A `400`, `403` or `404` on a write is `ChangeRefused` (409
  `change_refused`, the playlist reloaded), a `429` or `5xx` `SourceBusy` (`503 source_unavailable`, already in
  `SharedErrorCodes`), anything else stays `SpotifyRefused` (a `401` is slice 7). `SpotifyApi::send(method, path,
  json)` shares one call path with `get` (bearer, call log, busy check, refusal). Tests: `SpotifyMusicSourceTest`
  (method, URL and exact JSON body of both writes, the new snapshot, 400/403/404 → `ChangeRefused` for both, 401 stays
  a refusal, 429 → `SourceBusy`).
- [x] 4b. Other entries (2026-12-16: a playlist with a local file or an episode is refused for insert and remove).
  `MusicSource::items` returns `SourceItems`: the tracks in order and `otherEntries`, the count of entries that are
  no track of the source (Spotify: a local file, an episode, a track Spotify took away; `SpotifyTrackMapper` already
  left them out, `SpotifyMusicSource` now counts them). `Playlist` keeps `holdsOtherEntries` (column
  `playlist.holds_other_entries`, migration `Version20261216000002`, check `items_known OR NOT holds_other_entries`;
  older rows are filled from `track_count > count(items)`, as `track_count` was Spotify's total, other entries
  included), written by every read and reload, so it survives re-reads and a skipped (unchanged) playlist keeps it.
  `Playlist::assertCanInsert` and `assertCanRemove` throw `PlaylistHoldsOtherEntries` (`409
  playlist_holds_other_entries`) after the editable check and before the snapshot check. The track count of a
  playlist whose items were read is now `SourceItems::entryCount()` (tracks plus other entries, the count Spotify's
  positions run over); the listing's count stays for a playlist whose items are closed. The read models show such a
  playlist as not editable (`PlaylistEditable::COLUMN`, `editable AND NOT holds_other_entries`) and
  `GET /api/playlists/{id}` adds `holdsOtherEntries`, the reason. The fake source knows local files
  (`FakeItem::$localFile`, `"localFile": true` in `state.json`, optional when read): they hold a position, as in
  Spotify, and are left out of the items and Liked songs. Tests: `PlaylistTest` (kept and replaced, refused for both
  changes even with a stale snapshot, illegal without known items), `DoctrinePlaylistRepositoryTest` (round trip),
  `PlaylistIndexSyncTest` (indexed with the flag and the entry count), `OtherEntriesMigrationTest` (with
  `MigrationTestCase`, now shared with `TestDataRemovalTest`), `FakeMusicSourceTest`, `FakeSourceStateTest`,
  `SourceItemsTest`, `GetPlaylistTest`, `ListPlaylistsTest`, `InsertTrackTest` (`409 playlist_holds_other_entries`).
- [x] 4c. The check before a change. `PlaylistIndexSync::ensureCurrent(Playlist)` reads the playlist's items in the
  source and compares them with the index: the same track references in order and other entries or none. When they
  differ it reloads the playlist (`syncOne`) and throws `PlaylistChanged::inSource` (`409 playlist_changed`); the web
  already reloads the playlist after a refusal and says "The playlist changed in Spotify. It now shows what Spotify
  has; try again." `InsertTrackHandler` and `RemoveTrackHandler` call it after the index's own guards and before the
  write. `syncOne(Playlist)` reads the snapshot id first, then the items, and reloads when either differs from the
  index (`index.playlist_reloaded` with `snapshot_changed` and `items_changed`); a playlist whose items stay closed
  stays as it is. The reload of one playlist no longer lists all the DJ's playlists (about 30 calls on their library, in
  their request): it keeps the indexed name and editable flag, which the next library read takes over. `PlaylistChanged`
  gets two named constructors (`sinceShown`, `inSource`). `FakeMusicSource::busyNext()` makes the next call answer as
  a rate-limited Spotify. Tests: `PlaylistIndexSyncTest` (reload on a changed snapshot without a listing; nothing on
  the same snapshot and items; a changed order with the old snapshot; a local file with the old snapshot; a new
  snapshot with the same items; closed items stay; `ensureCurrent` passes on the same items under another snapshot,
  refuses and reloads on another order, a track less, a track more, a local file more, closed items),
  `PlaylistIndexSyncStepsTest` (the reload does not wait for a busy source), `InsertTrackTest` and `RemoveTrackTest`
  (a playlist changed in Spotify meanwhile under the old snapshot: `409 playlist_changed`, nothing written, the index
  equals the source; a busy source: `503 source_unavailable`; a refused change still reloads),
  `RefreshSourcePlaylistTest` (a change under the old snapshot shows; an unchanged playlist is not reloaded), the
  Behat scenario "Spotify refuses a change" (the change behind the app's back is now a new snapshot id with the same
  tracks, which the check before the write does not see and the reload after the refusal takes over).
- [x] 4d. The web. After a refresh `SetStore` keeps what it shows only when the playlist it read is the same version:
  the same snapshot id, tracks in order and editable flags (`sameVersion`); the snapshot id alone hid a change the DJ
  made in Spotify within its cached minute. The set page's header says "read-only: it holds a local file, an episode or
  a track Spotify removed" for such a playlist of the DJ's (a followed one just says "read-only": the detail's
  `holdsOtherEntries` is `editable AND holds_other_entries`, review fix); a refused change shows "This playlist holds a
  local file, an episode or a track Spotify removed, so Flowkey does not change it. Change it in Spotify." (`playlist_holds_other_entries`) and "Spotify is busy. Try again in a moment."
  (`source_unavailable`). Tests: `set.store.refresh.spec.ts` (other order, a track replaced or added, another source,
  editable and the reason under the same snapshot), `set-page.component.spec.ts` (the header, both messages).
- [x] 4e. Docs: `docs/architecture.md` (Spotify writes, the check before a change, `holds_other_entries` and the
  track count, the endpoints and their refusals, the flow diagram, the web's refresh), `docs/glossary.md` (other
  entries; snapshot id, refresh source playlist and targeted change brought up to date), `docs/debugging.md`
  (`index.playlist_reloaded`, `fake_source.busy`, a local file in `state.json`), `docs/deploy.md` (`main` no longer
  refuses changes; play still waits for slice 5).
- [x] 4f. Review fixes.
  - An empty (`null`) entry in `/items` counts as an other entry (`SpotifyApi::entries`, `SpotifyJson::entriesIn`);
    before, it was left out and every position behind it was one off Spotify's. Test: `SpotifyMusicSourceTest`.
  - One change to a playlist at a time: `PlaylistLock` around loading, checking, writing and saving in
    `InsertTrackHandler` and `RemoveTrackHandler`, so two removes from two tabs cannot both pass the check and delete
    two tracks. Test: `DbalPlaylistLockTest` with a second connection.
  - The detail's `holdsOtherEntries` is `editable AND holds_other_entries`: a followed playlist holding an episode
    just says "read-only". The reason names tracks Spotify removed too. Tests: `GetPlaylistTest`,
    `set-page.component.spec.ts`.
  - `docs/spec.md` (US9 and the constraints), the container diagram, the `GET /api/playlists/{id}` row, the
    controllers' docblocks and `SetStore.reload()`'s comment brought up to date; the Behat step follows the spec.

## Decisions

- **How the index knows (the maintainer's decision of 2026-12-16).** An explicit column written from what the source hands
  out, not derived from `track_count > count(items)`: the listing's count can be older than the items (the DJ changes
  the playlist between the two calls), which would refuse a playlist that holds only tracks; `ensureCurrent` needs the
  source's count at the moment of the change anyway, so the port reports it. Older rows are filled from the count
  once, by the migration.
- **Tracks Spotify took away count as other entries.** An entry whose track is `null` holds a position in Spotify and
  is left out of the index just like a local file, so a change by position behind it would hit the wrong track too.
  So does an empty entry (`null` in `/items`): `SpotifyApi::entries` keeps it where `pages` leaves it out, rather than
  taking the page's `total` minus the tracks, which would trust a count read apart from the entries (review fix).
- **Refusal code `playlist_holds_other_entries` (409)**, next to `playlist_not_editable`: the same family (Flowkey does
  not change it), but the page can say why. In normal use the DJ never meets it: the API shows such a playlist as not
  editable, so the page offers no insert slots or remove buttons and says why in the header; the code answers a page
  that is older than the read that saw the local file.
- **A reload of one playlist reads only that playlist** (snapshot id and items), not the DJ's whole list: on their
  library the listing is about 30 calls, 6–12 s in their request, after every refused change and every return within
  Spotify's cached minute. Name and editable flag follow at the next library read.
- **The snapshot before the items in `syncOne`**: should the playlist change between the two calls, the index holds a
  snapshot older than its items, which the next comparison reloads; the other way round a library read would skip the
  playlist with stale items.
- **No snapshot id in the removal**: Spotify ignores it on a removal by position (spike 2), and the index's snapshot
  can be a cached one after a reload; the check before the write is the guard.

## Deviations from Gate 3

- New after review: `PlaylistLock` (`DbalPlaylistLock`), held by `InsertTrackHandler` and `RemoveTrackHandler` from
  loading the playlist to saving it. A PostgreSQL advisory lock held by the connection, not `pg_advisory_xact_lock`
  in a `Transaction`: the work calls Spotify, and a reload or a token refresh written meanwhile must not roll back
  when the change fails (a lost rotated refresh token would end the DJ's login). `RefreshSourcePlaylist` and library
  reads do not take it (*Known gaps*).

- `MusicSource::items()` returns `SourceItems` (tracks plus the count of other entries), not `list<SourceTrack>`.
- `syncOne(Playlist)` and `ensureCurrent(Playlist)`: the playlist carries its user; Gate 3 had `syncOne(UserId,
  PlaylistReference)` and `ensureCurrent(UserId, Playlist)`. `syncOne` reloads from the snapshot id and the items
  without listing the DJ's playlists, keeping name and editable (*Decisions*); it no longer indexes a playlist the index
  does not have (every caller passes an indexed one).
- New: `Playlist::holdsOtherEntries`, `PlaylistHoldsOtherEntries`, the column and its migration, `PlaylistEditable`,
  `PlaylistDetail::$holdsOtherEntries`, `SpotifyApi::send` (Gate 3 named it, unused until now),
  `FakeMusicSource::busyNext`, `FakeItem::$localFile`, `SetStore`'s `sameVersion`.
- The track count of a playlist with known items comes from its items (tracks plus other entries), not the listing.

## Assumptions

- The header's "read-only: it holds a local file, an episode or a track Spotify removed" and the two messages are
  plain wording of my own; after review the reason names removed tracks too, since those are refused as well (the
  scope of that is with the maintainer). An empty entry is not named: Spotify shows none, and it is rarer still.
- `docs/spec.md` (US9's Gherkin and sync table, the constraints on changes made in Spotify and on insert and remove)
  now says what the code does: the tracks are compared too, before every change as well, and a playlist holding other
  entries is not changed (review fix).

## Known gaps

- **A race between the check and the write** remains: a change the DJ makes in Spotify in the 0.2–0.4 s between
  `ensureCurrent`'s read and the write is not seen. Accepted for one DJ on their own set (Gate 2, spike 2).
- **A snapshot id stored by a reload can be Spotify's cached one.** Harmless: the next comparison (a return, a
  library read) sees another snapshot id with the same items and reloads once more.
- **A playlist the DJ deleted in Spotify** answers `404` on the items read: `SpotifyRefused`, `500`, as before this
  slice on the snapshot read; the next library read drops nothing either (a deleted playlist stays in the index). From
  before this slice.
- **A Web API `401`** is still `SpotifyRefused` (`500`) until slice 7.
- A playlist that loses its last local file in Spotify becomes changeable at the next refresh on return or library
  read, not before.
- **Read-after-write lag.** Spotify's `/items` shows a write only after about a second. A change sent within that
  window makes `ensureCurrent` read items without the previous write: it sees a difference, reloads (the stale items)
  and answers `409 playlist_changed`; the next refresh or library read puts the index right.
- **Insert from a stale second tab.** After a reload under Spotify's cached snapshot id, an insert from a second tab
  that still shows older items can carry the same snapshot id and land at a position counted on that old view.
  Remove is protected by its track check (the track must be the one at that position).
- **Double reads on a mismatch.** On a mismatch `ensureCurrent` throws away the items it read and `syncOne` reads the
  snapshot id and items again, about twice the calls; refresh on return is two requests (snapshot id, then items)
  where Gate 2 counted one. Not optimised: reusing the items would read them before the snapshot id, and a stored
  snapshot id newer than the items it goes with is the order `syncOne` avoids.
- **A refresh or library read during a change** does not take `PlaylistLock`. If one reloads the playlist while a
  change is in flight, the change's save meets Doctrine's version check and answers `500` after Spotify changed; the
  next check reloads the playlist. Rare (a refresh on return while the DJ clicks), so left out of the lock for now.

## Proof

Full run after the review fixes on commit 5879df6, `make quality INFECTION_BASE=53b5329` (test caches and Stryker's
incremental reports cleared first): PHPStan max, no errors; PHPUnit 704 tests, 7147 assertions; CRAP all 596 methods
below 10; Infection 658 mutants killed, MSI 100%, covered MSI 100%; Behat 15 scenarios, 65 steps passed; lint clean;
Vitest 386 tests in 31 files; Stryker logic `set.store.ts` 428 of 428 killed, screens 6 of 6 killed; Mermaid 21
diagrams in 40 files parse. `make e2e` on 5879df6: 2 of 2 passed. (Before the review: the same gates green on
25871a7.)

Reported, not failing: none.
