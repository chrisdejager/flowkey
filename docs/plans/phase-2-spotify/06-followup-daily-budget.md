# Follow-up F5 — a daily call budget for library reads

An addition to [05-followup-large-libraries.md](05-followup-large-libraries.md), approved by the maintainer on 2026-12-19 in
chat ("ja, venster van 24 uur. maar zorg dat het syncen niet het budget voor normaal gebruik blokkeert"). It reopens
that plan's pacing decision: a minimum interval between calls does not protect a daily quota. Built as slice F5 on the
same branch as F2–F4, one pull request to `main`.

## What we learned (logs and database of `main`, 2026-12-19)

- After F1's deploy Spotify answered `429 QUOTA_EXCEEDED` with `retry_after: 73503`: blocked until
  `2026-12-20T12:07:49Z`, exactly 24 hours after the first call of the day (the maintainer's first login, 12:07:48). Spotify's
  limit is a **quota per 24 hours, per app**, counted from the first call of the window.
- `sync_run` shows what used it: the maintainer's first login (47 playlists), their refresh, and the DJ's first read (1,540 playlists,
  569 read in under 4 minutes, every step listing all 31 pages again). Estimated **about 850 calls** before the first
  429 (one measurement; the real quota is somewhere around 800–1,000).
- The DJ's first read needs about 1,650 calls (one per playlist, extra pages for long ones, 31 listing pages, Liked
  songs): more than one day's quota whatever the pace.

## Product

1. **Normal use comes first**. The DJ's own actions (insert, remove, play, a playlist's refresh, login) are never
   held back by Flowkey; only Spotify's own block stops them (F1).
2. **Reads use what normal use leaves under a ceiling**: a read makes a call only while **all** calls to Spotify in the
   last 24 hours (the DJ's, the maintainer's and the reads together) stay under **600**. A busy day of normal use leaves
   the reads less, never the other way round; above the ceiling the rest of the quota (about 250–400) stays free for
   normal use.
3. **The most recent playlists first** ("daar werkt ze vooral mee"): a read goes in Spotify's listing order (F3
   reads the stored listing in that order). The DJ's most recent ~550 playlists are read within minutes, the rest on the
   next days. To check once the block has passed: is Spotify's order of `me/playlists` the order of the DJ's library,
   newest first? (The API documents no order and gives no creation date.)
4. **The header says why a read waits**: "Daily Spotify budget used; reading goes on at HH:MM." — not the text of a
   block by Spotify.

## Architecture

- **Every call to Spotify's Web API is counted** in a rolling 24-hour window, shared by `php` and `worker` (database,
  like `SpotifyBlock`): `SpotifyApi` records each request it sends (not the ones the block holds back). Old entries
  are pruned. The accounts service (token refresh, login code exchange) is not counted: it is not the Web API.
- **A read asks for room before each call**: `SpotifyApi` knows whether a call belongs to a library read (set by the
  read's step, e.g. a flag on the acting context, or a separate entry point for reads; choose the least magic one).
  When the window holds `SPOTIFY_READ_CEILING` (default 600) or more calls, a read's call is not sent and
  `SourceBusy` comes back with `retryAt` = the moment the oldest counted call leaves the window (so there is room
  again), and a reason that tells the budget apart from Spotify's block. F2's waiting state does the rest: the read
  waits in the queue and goes on by itself.
- **Pacing stays** (1 call/s on the worker, against Spotify's 30-second window).
- **Logs**: `spotify.blocked` gets `calls_in_window` (what we had sent in the last 24 hours when Spotify blocked us),
  so the real quota can be read from the log and the ceiling tuned; `library_read.waiting` gets `reason`
  (`source_busy` or `budget`).
- `GET /api/sync` gives the waiting reason, so the header can say which text.

## Tests (no call to Spotify)

- PHPUnit: the window (count, prune, the moment of room) with a mock clock; `SpotifyApi` sends a read's call under the
  ceiling, refuses it at the ceiling without a request, never refuses a normal call; a block records
  `calls_in_window`; a read at the ceiling waits with reason `budget` and the right `resumes_at`.
- Vitest/TestBed: the header's budget text.
- The fake source: a way to reach the ceiling in a preview (e.g. a low `SPOTIFY_READ_CEILING` with the fake counting
  its calls the same way, or a console command), said in the slice log.

## Open

- The ceiling (600) is an estimate from one measurement; `calls_in_window` on the next block tells the real quota.
