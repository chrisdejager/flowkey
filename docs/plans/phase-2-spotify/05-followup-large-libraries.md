# Follow-up — large libraries and Spotify's rate limit

A follow-up to phase 2 after its merge into `main` (2026-12-19). One short plan for all four gates, at the maintainer's request
(2026-12-19: "short plan first"); approved as a whole, then built in autopilot like the phase's slices.

## Problem (logs of `main`, 2026-12-19)

- The DJ's girlfriend's first read (about 10,000 playlists) sent its calls to Spotify back to back. At 12:14:56 Spotify
  answered `429` with reason `QUOTA_EXCEEDED`; the read failed at once (`library_read.failed`, `SourceBusy`), without
  a single `index.source_busy` wait, so Spotify's `Retry-After` was over `MAX_WAIT_SECONDS` (60).
- The limit is per app, not per user: from then on every call failed, the maintainer's too (`refresh-source-playlist` → `503
  source_unavailable` at 13:20, over an hour later). Every "Refresh" queued a read that failed on its first call, and
  so did every request that asks Spotify for a snapshot.
- The frontend shows a general error; it does not say that Spotify asks Flowkey to wait, or until when.
- Every step of a read lists all the DJ's playlists again (Gate 3, 2026-12-15, sized for about 1,500): at 10,000 that is
  200 calls per step before it reads a single playlist.
- `Retry-After` is not logged, so how long Spotify blocks the app is unknown. Spotify publishes no number for
  Development Mode; the design below holds whether the block lasts a minute, hours or a day.

## Product (changes to Gate 1)

1. **The DJ works while their library is read** (replaces Gate 1 input 3, the waiting screen of the first read). After
   logging in the DJ lands in the app at once. The picker shows only playlists that are fully read (2026-12-19)
   and fills as the read goes on; the header shows the progress ("Listing your playlists: 2,350", then "Reading 120 of
   10,000 playlists"), as it already does for "Refresh". The `/reading` screen goes.
2. **All playlists, in Spotify's order** (2026-12-19): no split into own and followed.
3. **Spotify asks to wait**: when Spotify blocks Flowkey for longer than a minute, the read pauses and carries on by
   itself at the moment Spotify names. The header says so ("Spotify asks Flowkey to wait; reading goes on at 14:30").
   An action that needs Spotify meanwhile (insert, remove, play, a playlist's refresh) is refused at once without
   calling Spotify, with "Spotify is limiting Flowkey right now; try again after 14:30." instead of a general error.
   "Refresh" during a pause queues nothing new; the paused read goes on.
4. **The picker: the first 20 playlists, with "More"**, also while searching (2026-12-19, point 1 after the
   merge). With 10,000 playlists the list is paged by the server.

## Architecture (changes to Gate 2)

- **One listing per read**, in pages, kept in the database: `library_read_playlist` (`read_id`, `n`, `external_id`,
  `name`, `snapshot_id`, `editable`, `items_total`), deleted when the read ends. Listing goes over steps like reading
  does (a page of 50 per call, the next offset on `library_read`). Replaces the Gate 3 decision of 2026-12-15 that every
  step lists again; what changes in Spotify during a read is seen by the next read, and `ensureCurrent` still checks a
  playlist's snapshot right before every change.
- **Pacing in the Spotify adapter**: `SpotifyApi` keeps a minimum interval between two calls,
  `SPOTIFY_CALL_INTERVAL_MS`, set on the `worker` only (start: 1000 ms; 0 in the `php` container and in tests, so the
  DJ's actions stay quick). At one call a second a first read of 10,000 playlists takes about three hours. The interval
  is a setting, so it can be tuned once `Retry-After` is in the logs.
- **A shared "Spotify blocked until"**: a 429 with `Retry-After` writes the moment into a cache pool on the
  `doctrine_dbal` adapter (shared by `php` and `worker`, no new service). Before every call `SpotifyApi` checks it and
  throws `SourceBusy` with the remaining seconds without calling, so a block is never extended by our own calls.
- **A read waits in the queue, not in the worker**: a `Retry-After` over `MAX_WAIT_SECONDS` puts the read in a new
  state `waiting` with `resumes_at`, and its next step goes on the Doctrine transport with a `DelayStamp` (Messenger's
  delay: `available_at`), so the worker stays free and a deploy loses nothing. `CommandBus` gets `dispatchAfter()`.
  A waiting read does not count as stalled until `resumes_at` plus `STALLS_AFTER_SECONDS`.
- **Errors**: `SourceBusy` stays `503 source_unavailable`; the body gets `retryAt` (ISO time) when known.
- **Logs**: `spotify.call` gets `retry_after` on a 429; a pause logs `library_read.waiting` (`read`, `user`,
  `resumes_at`).

## Program design (changes to Gate 3)

- `LibraryRead`: state `waiting` (`waitUntil(resumesAt, now)`; `started()` from `waiting` goes back to `running`),
  `resumesAt()`, `listingOffset`. Migration: `library_read.resumes_at`, `library_read.listing_offset`,
  `library_read_playlist`.
- `MusicSource::playlists()` becomes a page: `playlistPage(int $offset): SourcePlaylistPage` (playlists, total, next
  offset or null). `PlaylistIndexSync::read` lists until the listing is whole (deadline per step, as for reading), then
  reads from `library_read_playlist` from `playlists_done` on. `syncAll` (console) does the same in one go.
- `SpotifyApi`: `CallPacer` (interval, `Sleeper`) and `SpotifyBlock` (the cache pool) as its collaborators.
- `GET /api/playlists?q=&offset=&limit=20` → `{ items, total }` (plain SQL read model, search on the name,
  case-insensitive); `GET /api/sync` gets `resumesAt` and the listing count.
- Frontend: `sessionGuard` no longer sends the DJ to `/reading`; the picker loads page by page ("More") and loads its
  first page again when the read's `playlistsDone` has moved (at most every 10 s while the DJ does not search); the
  header shows listing, reading and waiting; the 503 message uses `retryAt`.

## Tests (no call to Spotify, as always)

- PHPUnit: `CallPacer` and `SpotifyBlock` with a fake clock and sleeper; `SpotifyApi` against `MockHttpClient` (a 429
  with `Retry-After` writes the block, a call during it is refused without a request, pacing between calls);
  `LibraryRead` state rules; `PlaylistIndexSync` with the fake source: listing over steps, reading from the stored
  listing, a long `Retry-After` → `waiting` and a delayed next step; API tests for `/api/playlists` paging and search
  and for `retryAt` in the 503.
- Vitest/TestBed: the picker's "More" and search, the header's three texts, the 503 message.
- Playwright: the first login lands in the picker while the read runs (fake source with a slow read).
- The fake source gets a "busy" mode (a 429 with a `Retry-After`) for the tests and for trying it in a preview.

## Slices

1. **See the block** — `retry_after` in `spotify.call`, the shared block (no calls during it), `retryAt` in the 503 and
   the frontend message. Small; deploy it first, so the next block's length shows in the logs.
2. **Pacing and waiting** — `CallPacer` on the worker, state `waiting` with the delayed next step, the header text.
3. **One listing per read** — `library_read_playlist`, listing in pages over steps, reading from it.
4. **Work during the read** — no `/reading` screen, the paged picker with "More" and search on the server, the picker
   filling as the read goes on; e2e.

## Open

- After the block: is `QUOTA_EXCEEDED` a rolling 30-second limit or a daily quota? Slice 1's log answers it. With a
  daily quota a read of 10,000 playlists may take more than a day; the design handles that (it waits and carries on),
  but the header should then say the date as well as the time.
