# Debugging

How to follow one request, read the logs, step through the code and reproduce a problem locally. Start the stack
with `make up` (or `make setup` after a pull); `make help` lists every command.

## Follow one request: the request id

Every request gets an id, decided at the edge so it exists even when PHP never answers:

```mermaid
sequenceDiagram
    participant B as Browser (web, Angular)
    participant N as nginx
    participant S as Symfony (php)
    participant L as Logs (stderr)

    B->>N: GET /api/playlists (optional X-Request-Id)
    Note over N: keeps a well-formed X-Request-Id,<br/>else its own random $request_id
    N->>L: access line ... request_id=<id>
    N->>S: fastcgi, X-Request-Id: <id>
    Note over S: RequestIdSubscriber keeps it<br/>(or makes a UUIDv7 without nginx, e.g. in tests)
    S->>L: JSON lines with extra.request_id
    S-->>N: response, error body {"error", "requestId"}
    N-->>B: X-Request-Id: <id> (also on nginx's own 502/504)
```

- Well-formed means letters, digits and dashes, at most 64 (`docker/nginx/default.conf` and `RequestIdSubscriber` use
  the same rule).
- An error answer from the API is always `{"error": "<code>", "requestId": "<id>"}`; the codes per context are in the
  `ErrorCodeMap` implementations (architecture, decision 7). The UI shows the id with the error message ("Request id:
  …"), taken from the body, or from the header when PHP never answered.
- Find everything about one request: `docker compose logs php nginx | grep <id>`.

## Logs

- `make logs` follows all containers. Symfony (Monolog) writes one JSON object per line to stderr; nginx writes its
  access line with `request_id=`.
- Every command through the `CommandBus` logs one line, `command handled` or `command failed`, with `command`,
  `payload`, `outcome`, `duration_ms` (and `exception` when it failed) — `CommandLoggingMiddleware`. With the payload
  a command can be replayed. A property marked `#[NotLogged]` shows as `(not logged)`: the name of a playlist the DJ
  makes (`CreatePlaylist`), as names of their playlists stay out of the logs; make one up to replay it.
- The fake adapters log every call at info (`fake_source.playlists` per page with `offset`, `count` and `total`, `fake_source.items`, `fake_source.liked_songs`,
  `fake_source.create` with the new playlist's id and snapshot, never its name, `fake_source.insert` and `fake_source.remove` with position, track and new snapshot, `fake_source.refused` with the reason,
  `fake_source.busy` when a test made it answer as a rate-limited Spotify;
  `fake_player.play` with source, reference, position and the playlist it plays in (`null` on its own), `fake_player.pause`, `fake_player.seek`, `fake_player.resume`, `fake_player.play_on` with the device,
  `fake_player.volume` with the percent, `fake_player.refused` with the command when there is no active device, with
  the device for a play-on to one it does not have or that takes no commands, or with `volume_not_allowed` for a
  volume on the phone, which sets its own), so a session's log shows what Spotify would have received.
  `docker compose logs php | grep fake_player` shows exactly the commands the player bar sent: none on blur or focus.
  On focus back the bar asks what plays: one `player.synced` line per question with what Spotify played (`reason`,
  `state`, `in_library`, `context`: `playlist`, `other` or `none`, `device_kind`), on fakes and on Spotify alike; `grep player.synced`
  counts them. Opening the device menu logs `player.devices` (`count`, `taking_commands`, `active_kind`), choosing a
  device `player.transferred` (`device`), letting go of the volume slider `player.volume` (`percent`). The fake player answers from what it was last told, per user, in the cache pool `fake_player.cache`
  (in the database, table `cache_items`); `make down && make up` does not clear it,
  `docker compose exec php bin/console cache:pool:clear fake_player.cache` does (the demo's reset too).
- On Spotify (`main`) the adapter logs every call instead, as `spotify.call` with `method`, `path` (ids and query, e.g.
  `/v1/playlists/<id>/items?limit=100`), `status`, `duration_ms` and, on a refusal whose body names one, Spotify's
  `reason` (`NO_ACTIVE_DEVICE`, `PREMIUM_REQUIRED`, `QUOTA_EXCEEDED`, …), and on a `429` or `5xx` the seconds of its
  `Retry-After` as `retry_after` when it sends one; never a token, title or name. A `429` or `5xx`
  becomes `SourceBusy` (its message names the call and status; `503 source_unavailable` in a web request, with
  `retryAt` when Spotify named a wait), a `403` on a
  playlist's items is "items not known"
  (the playlist is indexed without them), a player command refused with reason `NO_ACTIVE_DEVICE` is "no active
  device", a `403` on pause is "already paused" (done), a `401` refreshes the DJ's token once and sends the call again
  (two `spotify.call` lines for it), and a refused refresh or a second `401` is `LoginNoLongerAccepted` (Spotify no
  longer accepts their login: `401 not_logged_in` in a web request, `login_required` in a read), any other refusal
  `SpotifyRefused` with its status and reason. `compose-deploy logs flowkey main | grep spotify.call` shows what Flowkey asked
  Spotify and how long each answer took. A play that woke the DJ's idle app shows as three lines:
  `PUT /v1/me/player/play` `404` `NO_ACTIVE_DEVICE`, `GET /v1/me/player/devices`, `PUT /v1/me/player/play?device_id=…`
  `204`.
- Library reads run in the `worker` container (`messenger:consume library_reads scheduler_nightly audio_lookups scheduler_demo`), not in php: `make worker-logs`
  follows it. A read is queued by the first login, "Refresh", or the login after a read stopped with `login_required` (`command queued` with `outcome: queued` in php's log),
  then the worker reads it (one exception, on fakes: `flowkey:fake-source:read-for-test-dj` after the seed, in `make
  fixtures` and a preview's first start, logs Test DJ in and handles their first read's steps itself, in the foreground,
  with the same lines on its console; the worker may take a step of it meanwhile) in steps of about a minute, each a `ReadLibrary` message of its own (`command handled`, and
  `command queued` for the next step). Per step it logs `library_read.step` (`read`, `user`, `playlists_done`,
  `playlists_total`, `liked_songs`), at the end `library_read.done` (`read`, `user`, `trigger`, `playlists`, `seconds`)
  or `library_read.failed` (`read`, `user`, `trigger`, `exception`), or `library_read.login_required` (`read`,
  `user`, `trigger`, a warning) when Spotify no longer accepts the DJ's login. The run itself is a `sync_run` row with
  its progress (`make psql`, then `select state, listing_offset, playlists_listed, playlists_done, playlists_total,
  liked_songs_done, updated_at, error from sync_run order by queued_at desc limit 5`); `GET /api/sync` shows the same.
  A read lists the DJ's playlists once, a page of 50 per call, over its first steps (`index.playlists_listed` per page:
  `offset`, `count`, `total` as Spotify says it, `ms`), and keeps the listing in `sync_run_playlist` until it ends:
  `select count(*), max(n) from sync_run_playlist where sync_run_id = '<read>'` shows how far the listing got, and
  `listing_offset` where the next page starts (also after a wait: the listing goes on there). While it lists,
  `playlists_total` is null and the sidebar says "Listing your playlists: N" (`playlists_listed`); once the last page
  is in, `playlists_total` is that count and the steps read the kept listing from `playlists_done` on. A finished read
  (done, failed, taken over) has no rows there any more. A playlist the DJ adds or deletes in Spotify while the listing
  is under way shifts Spotify's offsets, so that read may list one playlist twice or miss one; the next read sees it. A
  failed one says `source_busy` (Spotify still rate-limited after three waits of at most a minute; a longer wait pauses
  the read instead, *A read that waits* below) or `source_error` and is not retried; "Refresh" queues a new one, which
  skips what was read. One that says `login_required` stopped because Spotify refused the DJ's login (the refresh of
  their token, or a `401` again after it): the web sends the DJ to the login screen, and their next login queues a new
  read. A read whose `updated_at` is more than 10 minutes old has stalled (its worker died and the message is gone):
  `GET /api/sync` shows it `failed` / `stalled`, and the next "Refresh" or "Try again" marks it so
  (`library_read.taken_over`, a warning in php's log) and queues a new one. A step that was running when its read was
  taken over ends quietly (`library_read.taken_over` in the worker's log). A step whose read is gone (the purge of a
  fake user's data deleted it while the step was queued) ends quietly too (`library_read.gone`, `read`, an info line).
  The dev worker handles one message and restarts (`--limit=1`), so it runs the code as it is now, one step at a time;
  but a worker that was already waiting when a constructor changed fails its next message (`ArgumentCountError`, the
  read stays `queued` until it stalls):
  `docker compose restart worker` after such a change. A stop (`docker compose stop worker`, a deploy) ends the worker
  once the message it is on is done (`pcntl`): exit code 0, and in the preview's or the server's log
  `Received signal 3.` (SIGQUIT, the image's stop signal; 15 for SIGTERM) and `Stopping worker.` from the `messenger`
  channel, which the dev log leaves out. An exit code 137 means Docker killed it after `stop_grace_period`.
- A busy source inside a read is waited out: `index.source_busy` (`retry_after`, `wait` 1 to 3) before each wait,
  never longer than 60 s at once. On `main` the `spotify.call` line before it has status `429`.
- **A read that waits.** A `Retry-After` over 60 s is not waited out in the worker: the read pauses until the moment
  Spotify named and the worker is free meanwhile. The worker's log then has, instead of `library_read.failed`:

  ```text
  library_read.waiting {"read":"019b…","user":"019a…","resumes_at":"2026-12-19T13:14:57+00:00","reason":"source_busy"}
  ```

  (a warning), and `command queued` for the next step. In the database the run says `waiting` with `resumes_at`
  (`select state, resumes_at, wait_reason, updated_at from sync_run order by queued_at desc limit 1`), and its next step waits in
  `messenger_messages` until then (`select queue_name, available_at, delivered_at from messenger_messages`: one row,
  `available_at` = `resumes_at`, not delivered). `GET /api/sync` gives `state: waiting`, `resumesAt` and `waitReason`, and the
  sidebar says "Spotify asks Flowkey to wait; reading goes on at HH:MM." (`budget`: see *The daily budget*, below) At `available_at` the worker takes the step, the run
  goes back to `running` and reads on where it stopped. A step handed out again before that moment (its worker died
  after the pause, before the step was acknowledged) logs `library_read.early_step` (info, `resumes_at`) and does
  nothing: the delayed step is on its way. "Refresh" or a login meanwhile queue nothing new. A waiting read
  stalls only 10 minutes after `resumes_at` (no worker took its step: e.g. the row in `messenger_messages` was lost);
  the next "Refresh" then takes it over as usual. To go on sooner on a preview (only when the block is known to be
  over): `update messenger_messages set available_at = now()`.
  **Trying it on fakes** (only where `FLOWKEY_SOURCE=fake`: locally and on previews, never on `main`):
  `docker compose exec php bin/console flowkey:fake-source:busy 120` (the local prod build:
  `docker compose -p flowkey-prod-local exec php …`; on the server, a preview instance through compose-deploy) makes the
  fake source answer every call as busy for two minutes, in php and the worker alike (`fake_source.busy` with `until`;
  the DJ's insert, remove, move, play and a playlist's refresh then show "Spotify is limiting Flowkey right now; try again after
  HH:MM."). Then "Refresh": the read's first call meets it and the read waits until then; `… busy 0` ends the busy mode
  early (the waiting read still goes on at its moment), and `make fixtures` resets it too. Up to 60 s a read waits
  inside the step instead, as above.
- **The daily budget.** Spotify's quota is per 24 hours, per app (2026-12-19: blocked with `retry_after: 73503`,
  until exactly 24 hours after the day's first call, after about 850 calls). Every call `SpotifyApi` sends counts for
  24 hours (`CallBudget`, table `source_call`, one row per call, php's and the worker's together; a call the block
  holds back does not count, nor the login's calls to the accounts service and its one `/v1/me`). A library read's call
  is not sent while the window holds `SPOTIFY_READ_CEILING` (600) calls or more; the DJ's own actions, a login and a
  playlist's refresh always go, so the rest of the quota stays free for them. A read at the ceiling logs, in the
  worker:

  ```text
  read_budget.full {"call":"GET /v1/me/playlists","calls_in_window":600,"ceiling":600,"room_at":"2026-12-20T12:07:49+00:00"}
  library_read.waiting {"read":"019b…","user":"019a…","resumes_at":"2026-12-20T12:07:49+00:00","reason":"budget"}
  ```

  `room_at` is when the window has room for `SPOTIFY_READ_RESUME_MARGIN` (50) calls again, not the first call that
  leaves it: with yesterday's read at a call a second, room would come back a call a second, and the read would wake
  for each. A read waits for its budget in the queue, never inside the step. A list it started (a playlist's items,
  Liked songs) finishes past the ceiling: only its first page is checked. The run is `waiting` with
  `wait_reason = 'budget'`, `GET /api/sync` gives `waitReason: budget` and the sidebar says "Daily Spotify budget used;
  reading goes on at HH:MM." (the date too when not today). The window in the database (`make psql`, or on the server
  through the instance's db container): `select count(*), min(called_at), max(called_at) from source_call where
  called_at > now() - interval '24 hours'`; the calls per hour: `select date_trunc('hour', called_at), count(*) from
  source_call group by 1 order by 1`. **The real quota**: when Spotify blocks Flowkey, `spotify.blocked` carries
  `calls_in_window`, the calls Flowkey sent in the 24 hours before (`grep spotify.blocked`); that is about Spotify's
  quota, so the ceiling can be set from it (leave the DJ's actions a few hundred: 600 against about 850). **Changing the
  ceiling on the server**: `SPOTIFY_READ_CEILING` (and `SPOTIFY_READ_RESUME_MARGIN`, 1 up to the ceiling) in the repo's
  one `.env` (`docs/deploy.md`), then a redeploy of `main`; `docker compose exec worker printenv SPOTIFY_READ_CEILING`
  shows the value in use. A count that fails (the database) logs `read_budget.count_failed` (warning) and the call goes
  on; the window then counts too few. **Trying it on fakes, never on `main`** (the fake music source counts its calls
  the same way; the fake player does not; the command refuses unless `FLOWKEY_SOURCE=fake`):
  `docker compose exec php bin/console flowkey:read-budget:fill 120`
  fills the window up to the ceiling with calls that leave it two minutes from now; then "Refresh": the read waits for
  its budget until then, in the queue, and goes on by itself. The DJ's actions go on meanwhile (they only add to the
  window). The filled calls leave by themselves; to undo at once, on fakes only (on `main` it would wipe the real
  count): `delete from source_call`. `make fixtures` does that too (`flowkey:fake-source:read-for-test-dj`, on fakes
  only), as each one reads the whole library again (about 165 calls).
- **Pacing.** On the worker every call to Spotify waits until at least `SPOTIFY_CALL_INTERVAL_MS` (1000) has passed
  since the one before from that process (`CallPacer`), so the `spotify.call` lines of a read are about a second apart
  (their `duration_ms` excludes the wait); in php it is 0, so the DJ's actions are not slowed. A call the block holds
  back waits for nothing. The value is the worker's environment (`compose.yaml`, `compose.deploy.yml`):
  `docker compose exec worker printenv SPOTIFY_CALL_INTERVAL_MS`. The fake source paces a read's calls the same way
  with `FAKE_SOURCE_CALL_INTERVAL_MS` on the worker (0; `make e2e` starts its prod build with 1000, so the first login
  watches the sidebar fill while the read runs; to try it on the local prod build:
  `FAKE_SOURCE_CALL_INTERVAL_MS=1000 docker compose -f compose.deploy.yml up -d worker`).
- **Spotify blocks Flowkey.** Spotify's rate limit is per app, not per user: a `429` blocks every user, and the worker
  and php alike, until the moment its `Retry-After` names, rounded up to a whole second (a `429` that names no wait, or
  `0`, or a date: 30 s, Spotify's rolling window; `spotify.call` then has no `retry_after`, as Spotify sent none, and
  `spotify.blocked` says `"default":true`). A block looks like this in the log (php's or the worker's, whichever met it):

  ```text
  spotify.call {"method":"GET","path":"/v1/me/playlists?limit=50","status":429,"duration_ms":81,"reason":"QUOTA_EXCEEDED","retry_after":3600}
  spotify.blocked {"until":"2026-12-19T13:14:57+00:00","seconds":3600,"default":false,"calls_in_window":851}
  ```

  Until that moment `SpotifyApi` sends no call to Spotify, from either container, not even the DJ's token's refresh:
  each call it would send logs `spotify.call_skipped` (`call`, `blocked_until`) and is `SourceBusy` at once (a web
  request answers `503 source_unavailable` with `retryAt`, which the web shows as "Spotify is limiting Flowkey right
  now; try again after HH:MM." in their time; a read fails with `source_busy`). The exception is a login: its code
  exchange and profile call (`SpotifyIdentityProvider`) do not go through `SpotifyApi`, so a login during a block still
  sends them (and fails as "could not finish the login" if Spotify refuses). So
  `grep -E 'spotify\.(blocked|call_skipped)'` shows when a block began, until when it holds, and that nothing was sent
  meanwhile; the first `spotify.call` after `until` shows whether Spotify lets Flowkey in again. The last block's end is
  one row in `cache_items` (the cache pool `spotify.block_cache`): `make psql`, then
  `select item_id, to_timestamp(item_time + item_lifetime) as blocked_until from cache_items`. A `blocked_until` in the
  past means there is no block: the adapter ignores an expired row, which stays until the next block replaces it. To end
  a block early (only when it is known to be over, e.g. after a test on a preview): `delete from cache_items`.
- The index sync logs its progress at info, so a long refresh is visibly not hung: `index.playlist_synced` per playlist
  that was added or changed (context `n`, `total`, `playlist` (its id in the source, never its name), `outcome`, `ms`;
  an unchanged playlist logs it at debug: a read walks past the playlists that are current),
  and `index.liked_songs_synced` (`count`, `ms`).
  `docker compose logs -f worker | grep index\.` follows a refresh; the last `n` shows where a stopped run got to, and the
  next step or run continues there (a playlist is committed whole). On fakes a whole read is one step of a few seconds; a
  first read of the DJ's Spotify library (about 1,500 playlists) takes many.
- **The key/BPM lookup** runs after a read, in the worker too, on its own queue `audio_lookups` (`LookUpAudioFeatures`,
  `command handled`, and `command queued` for the next step). Each step looks up 20 recordings without a key/BPM status
  and logs `audio_lookup.step` (`batch`, `found`, `not_found`, `ms`); the last one logs `audio_lookup.done`. Where it
  is: `make psql`, then `select state, resumes_at, wait_reason, updated_at from audio_lookup` (`idle`: nothing to do;
  `queued` or `running`: a step is on its way; `waiting`: a source is busy or down, below). How far: `select status,
  key_origin, count(*) from audio_features group by 1, 2` (a not found row's origin names the sources that said no;
  `none`: no enabled source could take it). Which sources it asks: `FLOWKEY_AUDIO_SOURCES` (`docker compose exec worker
  printenv FLOWKEY_AUDIO_SOURCES`; the fake one only counts with `FLOWKEY_SOURCE=fake`). A step that fails, wherever
  (finding the batch, a source, storing, the database going away), leaves the lookup `idle` and the error in the
  worker's log; the next read queues it again. Stuck with no message in `messenger_messages` (`select queue_name,
  available_at, delivered_at from messenger_messages`; only after a lost row): `update audio_lookup set state = 'idle',
  resumes_at = null, wait_reason = null`, then a "Refresh" queues it anew.
- **A lookup that waits** (`waiting`) goes on by itself at `resumes_at`: a source was busy (`wait_reason` `source_busy`:
  Deezer refused; until its `Retry-After`, else 60 s) or down (`source_down`: Deezer answered 5xx or not at all, also 60 s
  without a `Retry-After`; the analyser, 15 minutes). The worker's log says why: `deezer_preview.stopped` (warning:
  `recording`, `isrc`, `why`, `retry_at`), for a refusal with Deezer's whole answer in `deezer.refused` just before it, and
  `audio_lookup.waiting` (warning: `source`, `reason`, `resumes_at`). What was answered before that is stored, the rest
  has no status yet. Its next step is the row in `messenger_messages` with queue `audio_lookups` and that moment as
  `available_at` (UTC). To have it go on now, for instance once the analyser runs again, move both, in one go:

  ```sql
  BEGIN;
  UPDATE audio_lookup SET resumes_at = date_trunc('second', now()) WHERE state = 'waiting';
  UPDATE messenger_messages SET available_at = now() AT TIME ZONE 'UTC' WHERE queue_name = 'audio_lookups';
  COMMIT;
  ```

  Moving only the message makes its step early: it ends quietly (`audio_lookup.early_step`) and nothing goes on.
- **One track holds up the lookup**: `deezer_preview.stopped` names the same `recording` after every wait, and the ones
  after it are never looked up. When `why` is a timeout of the analyser, restart that first (`docker compose restart
  analyser`; on the server `docker restart` with the name `docker ps` gives it): it handles one request at a time, so it
  can still be stuck on an earlier one, and docker does not restart an unhealthy container by itself. If it still stops
  there, give up on that track by hand, with its id from the log line:

  ```sql
  INSERT INTO audio_features (recording_id, status, key_origin, bpm_origin, fetched_at)
  VALUES ('<recording>', 'not_found', 'deezer_preview/essentia-1', 'deezer_preview/essentia-1', now());
  ```

  The lookup goes on without it at its next step (or now, with the block above). Deleting the row has it asked again.
- **The Deezer preview source** (`deezer_preview`, on `main`) logs one line per recording: `deezer_preview.analysed`
  (`recording`, `isrc`, `deezer_track`, `analysis`, `key`, `bpm`; the step's `ms` in `audio_lookup.step`, the analysis's
  in the analyser's line) or `deezer_preview.not_found` with `why`: `no preview on Deezer` (none by ISRC, and none by
  artist and title), `Deezer refused the preview` (a 4xx other than 429 on the preview's link: this track only), `the
  analyser cannot analyse the preview` (its 422) or `the analyser found neither key nor BPM` (silence and noise: a BPM
  outside 40–250 counts as none). `analysis` is the id the analyser's own line carries as `request_id`: grep for it to
  join the two. An ISRC that is none (12 letters and digits, separators left out) is not asked at Deezer.
- **The search by artist and title**: a recording without a preview by ISRC logs `deezer_preview.searched` first
  (`recording`, `artist`, `title`, `duration_ms`, `hits`: how many tracks with a preview the search gave, `matched` and
  `matched_title`: the Deezer track taken, null when no hit had one of its artists, its title and a duration within 3 s).
  Titles are compared without what a version or a guest adds (after ` - `, `(`, `[` or `feat.`), so a wrong key or BPM
  may come from another remix: compare `matched_title` with `title`, or listen at
  `https://www.deezer.com/track/<matched>`.
- **What Deezer refuses** is logged whole as `deezer.refused` (warning: `url`, `status`, `headers`, `body`, audio left
  out): 429, HTTP 200 with an error object other than "no data", 5xx, any other 4xx, an answer without a track or a list
  of hits. Two of those are about one track only and stop nothing: a preview refused with a 4xx other than 429, and a
  search whose query Deezer rejects (error codes 500, 501 and 600, or a 4xx other than 401, 403 and 429 without another
  error code: no hits). The others are `DeezerUnavailable`, as is no answer at all (a timeout, without that line). An
  analyser that does not answer as agreed is `AnalyserDown`, whose message names the analysis id. Either stops the batch
  (`deezer_preview.stopped`, with that message as `why`) and makes the lookup wait.
- **The analyser** logs one JSON line per analysis to its stderr: `analyser.analysed` (`request_id`, `ms`, `key`, `bpm`)
  or `analyser.refused` (`status` 422, `error`: unreadable audio, samples that are no numbers, more than 5 MB, or
  `analysis failed` with Essentia's exception). It answers one request at a time and drops a connection silent for 60 s.
  `make analyser-logs` follows it locally, `compose-deploy logs flowkey main analyser` on the server; `docker compose ps
  analyser` shows its health (`GET /health`).
- **One recording by hand**: `make analyse ISRC=<isrc>`, or `make analyse TRACK="<artist> - <title>"` (one of its artists
  and the whole title, case ignored; of several the first by id), runs that recording of the library through
  `deezer_preview` (`flowkey:audio:analyse` in php, with `FLOWKEY_AUDIO_SOURCES=deezer_preview`): the source's log lines
  on stderr, the answer on the console (or that a source cannot answer now, and until when), nothing stored, so it can
  be run again. It calls Deezer for real (no test does). On the server, inside the worker: `bin/console
  flowkey:audio:analyse <isrc>` (or `"<artist> - <title>"`) asks `main`'s own sources.
- `FAKE_PLAYER_ACTIVE_DEVICE=false` (in `api/.env.local`, then `make down && make up` or just reload: dev reads it per
  request) makes the fake player refuse every command like Spotify without a device: `409 no_active_device`; its device
  menu then lists no device ("No Spotify app is open."). With a device, it has "Fake laptop", "Fake phone" and "Fake
  TV" (the last one greyed: it takes no commands).
- A refusal the API answers (`409 playlist_changed`, `change_refused`, `400 invalid_command`, …) is one info line,
  `request refused`, with the error code and exception class.
- Dev logs at `info` and leaves out the noisy channels `event`, `doctrine`, `messenger` and `deprecation`
  (`api/config/packages/monolog.yaml`). To see every SQL query, set `level: debug` and remove `"!doctrine"` there.
- Tests log warnings and up to `api/var/log/test.log` only, so the test output stays clean. For a test about the log itself,
  the handler `recorded` (`monolog.handler.recorded`, a `TestHandler`) has the lines of every channel, from the level the test sets on it.

## Step through the code: Xdebug

Xdebug is in the php dev image in **trigger** mode (`docker/php/conf.d/xdebug.ini`): it only connects when asked, so
normal requests and test runs pay nothing.

- PhpStorm: a server named `flowkey` (compose sets `PHP_IDE_CONFIG=serverName=flowkey`) with the path mapping
  `api/` → `/app`, listening on port 9003.
- Browser requests: set the `XDEBUG_SESSION` cookie (a browser extension or `?XDEBUG_SESSION_START=1`).
- CLI and tests: `docker compose exec -e XDEBUG_TRIGGER=1 php vendor/bin/phpunit --filter <test>`, or
  `docker compose exec -e XDEBUG_TRIGGER=1 php bin/console flowkey:library:read <user id>` (the read the worker runs,
  in the foreground; the user id is in `app_user`).
- `XDEBUG_MODE=off make up` switches it off completely; coverage (`make coverage`) sets `XDEBUG_MODE=coverage`
  itself. No rebuild is needed for any of this.

## Reproduce a problem locally

- `make fixtures` starts the fake source over: every user, index and read of the fake source goes, the fake source
  becomes the made-up library (`App\Library\Infrastructure\Fake\Sample`, the same library from its fixed seed every
  time, with the set `Perjantaitanssit 26.9.2025`: a local file, an episode and a removed track as greyed rows), and
  Test DJ's library is read right away through the real sync (`flowkey:fake-source:read-for-test-dj`: their login and
  first read as the callback does them, the read's steps handled in the foreground from the worker's queue; its log
  is on the console). So every session starts from the same state, and "Log in" lands in a library that is ready.
  Locally, "Log in with Spotify" logs in the fake identity "Test DJ" (`FLOWKEY_SOURCE=fake` in `api/.env`). Tests and
  `make e2e` seed `fixtures/exportify-sample/` instead (`flowkey:fake-source:seed ../fixtures/exportify-sample`),
  which nobody has read yet: the first login reads it.
- The fake source's whole state is `api/var/fake-source/state.json`, readable JSON: look at it, or edit it and run
  `docker compose exec php bin/console flowkey:library:read <user id>` to see what the sync does with a change in the
  source.
  An insert, remove or move changes it under an exclusive `flock` on `state.json.lock` next to it.
- Play the DJ who changes a playlist in Spotify: `docker compose exec php bin/console flowkey:fake-source:remove-item
  <playlist id in the fake source> <position from 1>` removes one item and tells the app nothing; return to the browser
  tab (or click the list's Refresh) and the playlist follows. `docker compose logs php | grep -E
  "refresh-source|RefreshSourcePlaylist|fake_source|playlist_reloaded"`: every refresh logs `fake_source.items` (the
  items are compared too, as Spotify's snapshot id can be a minute old); one that reloads logs
  `index.playlist_reloaded` with `snapshot_changed` and `items_changed`. An insert, remove or move in a playlist changed
  meanwhile logs the same reload and `command failed` with `PlaylistChanged`, a second after the first look; when the second look is fine
  (Spotify was late with the DJ's last change) it logs `index.source_was_late` and goes on. An other entry in the fake source is an
  item with `"other": "local_file"`, `"episode"` or `"unavailable"` in `state.json` (`track` holds its name, `by` its
  artists or show): the playlist is then read-only in the app.
- The index is plain PostgreSQL: `make psql` (dev database `flowkey`; the tests use `flowkey_test`, rebuilt by
  `make db-test-reset`).
  Why a track gets no suggestions: its key/BPM status is in `audio_features` (`not_found`, or a null `bpm`), found on in
  `found_on`, the recording behind a Spotify id in `source_reference`. A suggestion's SQL pre-filter is
  `DbalSuggestionCandidates`; the keys and BPM window it gets are in the response (`keys`, `bpm`). Mode Search finds it
  whatever its key and BPM (`DbalLibrarySearchQuery`), when it is in the DJ's Liked songs or a playlist of theirs at
  all.
- Against real Spotify locally (a problem seen on `main` is reproduced on fakes first): register
  `http://127.0.0.1:4300/api/auth/callback` in the Spotify app's dashboard (`docs/deploy.md`, step 3), then put
  `FLOWKEY_SOURCE=spotify`, `SPOTIFY_CLIENT_ID=<the Client ID>` and
  `SPOTIFY_REDIRECT_URI=http://127.0.0.1:4300/api/auth/callback` in `api/.env.local` and open
  `http://127.0.0.1:4300` (not `localhost`: the session cookie must come back to the host Spotify returns to). The
  tokens are sealed with `api/.env`'s fixed key, fine on your own machine. Your library and the fake one are kept
  apart by user; remove the lines to go back to fakes.
- **The nightly read** (`FLOWKEY_NIGHTLY_READ=true`): `docker compose exec worker bin/console debug:scheduler` lists the schedule
  `nightly` with its next run ("No recurring messages" where it is off). The worker logs `command handled` for
  `ReadNightly`, and `library_read.done` with `trigger` `nightly` for each library.
- **A key/BPM lookup that stands still**: 10 minutes after it last moved (or after `resumes_at` while it waits) the next
  read, or opening a playlist that is refreshed, queues it anew (`AudioLookup::STALLS_AFTER_SECONDS`).
- **The demo's reset** (`FLOWKEY_DEMO=true`): `docker compose exec php bin/console flowkey:demo:reset` does
  what the schedule `demo` does every night at 04:00 Finnish time in the demo's worker: every user of the fake source
  goes with all their rows (a browser that was logged in is logged out), the fake source becomes the made-up library
  again, and Test DJ's library is read again in the foreground. It says "The demo is back to the made-up library: 159
  playlists read for Test DJ." and logs `demo.reset` (`playlists`); in the worker the nightly one also logs `command
  handled` for `ResetDemo` (its duration), or `command failed` and Messenger's error when it did not work. Off the
  fake source it refuses ("The demo resets only on the fake source …") and changes nothing. A read queued just before
  is dropped as `library_read.gone`. On the server: `compose-deploy logs flowkey demo | grep -E 'demo.reset|ResetDemo'`.
  Whether an instance resets at all: `docker compose exec php bin/console debug:scheduler` lists the schedule `demo`,
  with its next run when `FLOWKEY_DEMO=true` and "No recurring messages" otherwise. The local prod build as the demo, to
  see the banner: `mkdir -p /tmp/demo && echo FLOWKEY_DEMO=true > /tmp/demo/local.env && DEPLOY_CONFIG=/tmp/demo make
  prod-local`, then `docker compose -p flowkey-prod-local exec php bin/console flowkey:demo:reset`.
- On the VPS (`main`, the demo or a preview): take the request id from the error message, then
  `compose-deploy logs flowkey <branch> | grep <id>` on the server shows the request and the command lines with their
  payload; replay them locally on the fixtures, or on the same build with `make prod-local`.

## Tests and gates

- One test: `docker compose exec php vendor/bin/phpunit --filter <name>`; the frontend:
  `docker compose exec web npx ng test --watch=false`.
- End to end: `make e2e` builds the prod images, starts the prod build from empty (`compose.deploy.yml`, port
  8090, its volumes removed first), resets its fake source to the fixtures and runs Playwright (`web/e2e/`). One flow: `make e2e E2E_ARGS='--grep insert'`.
  A failed test leaves a trace in `web/test-results/` (in CI: the `playwright-traces` artifact); open it with
  `docker compose run --rm web npx playwright show-trace test-results/<test>/trace.zip` or at trace.playwright.dev.
  Every flow logs in through the login screen first (`web/e2e/login.ts`); the first login waits until the build's
  worker has read the fake library. The build's own logs: `docker compose -p flowkey-prod-local logs php nginx worker`.
- `make quality` runs every gate, cheapest first, and stops at the first red one: PHPStan (max), CRAP < 10 per
  method, every line of `api/src` run by a PHPUnit test (`make coverage-check`), Infection (every mutant killed in the
  PHP files changed since `INFECTION_BASE`, by default the uncommitted ones), Behat, the frontend gates
  (`make fe-quality`: strict build, lint, every line of `web/src` run by a Vitest test, and Stryker, which kills every
  mutant that unit specs reach in changed logic files, reusing earlier results: `STRYKER_ARGS=--force` reruns all) and
  `make docs-check`. Reports: `api/var/coverage/html`, `api/var/infection/`, `web/coverage/flowkey/`,
  `web/reports/mutation/`.
- Mutation testing covers only code that unit tests cover, and runs only unit tests (2026-12-30); the coverage
  gate proves that the rest is tested.
  - Backend: PHPUnit's suite `unit` (`make coverage-unit`), run with an unreachable database, so a test that needs one
    goes red there: it belongs in `tests/Integration` or `tests/Api`. Infection leaves out the made-up library's
    generator (`api/src/Library/Infrastructure/Fake/Sample`: word lists and random choices, light tests by decision);
    the other gates do not. Code no test has to run is listed in `api/phpunit.dist.xml` (`<source><exclude>`) with its
    reason, and nowhere else.
  - Frontend: the logic files (a `.ts` without a template) with the specs that render no component. A spec that does
    fails there, until `web/tools/stryker/vitest.config.mts` excludes it. A mutant no unit spec reaches is counted in
    the output but does not fail. One whose run crashed does (`RuntimeError`): add a test that fails on it. So does one
    that a `// Stryker disable` comment switched off.
    The lines of `web/src` are proven tested by all Vitest tests together (`make fe-coverage-check`): lines only, inline
    templates included (a `templateUrl` is refused: the report leaves its lines out), also of a file no spec loads and of
    code nothing uses. Code no test has to run is listed in `web/tools/coverage-check.mjs` with its reason, and nowhere
    else: an ignore comment in the code fails.
  - An equivalent mutant, one no test can tell from the code, is ignored in `api/infection.json5`, per mutator and method,
    with its reason. First see whether simpler code makes it disappear: the entry hides every such mutant in the method.
  - A mutant killed for a suspicious reason: `infection --noop` changes nothing, so every mutant must survive. One that
    is killed has a test that fails under Infection by itself, as a test on `flock` does (Infection's stream wrapper
    makes every lock a shared one). In the php container, after `make coverage-unit`:
    `vendor/bin/infection --noop --coverage=var/coverage-unit --skip-initial-tests --filter=<file>`.

## Claude cloud sessions

A cloud session runs docker as root behind a TLS-intercepting proxy. One cloud-only SessionStart hook,
`.claude/hooks/cloud-up.sh` (wired in `.claude/settings.json`, skill `claude-cloud-docker`), makes `make test`,
`make quality` and `make e2e` work there as they are; it does nothing unless `CLAUDE_CODE_REMOTE=true`, so a laptop
and CI never run it. On every start and resume it:

- starts dockerd (a resumed session restarts the machine, so docker is down), with Google's Docker Hub mirror;
- writes two git-ignored files: `compose.override.yaml` (the proxy's CA bundle in the `php` and `web` containers,
  for Composer and npm) and `local.mk`, which the Makefile includes when present: `UID`/`GID` 1000 and
  `BUILD_CA_CERTS`;
- gives `api/`, `web/` and `tools/` to uid 1000, because the containers run as that uid: as root they would ignore
  file permissions, and two `StoresTest` cases need a directory they cannot write to;
- runs `make setup`.

`BUILD_CA_CERTS` is not cloud-specific: any machine behind a TLS-intercepting proxy can set it (in `local.mk` or on
the command line) to a CA bundle with the usual roots plus the proxy's. `make prod-images` then passes it as the
optional build secret `ca-certificates`, which `composer install` (`docker/php/Dockerfile`) and `npm ci`
(`docker/nginx/Dockerfile`) trust. Without it the builds are what they always were.

The machine can also restart between two turns; then no hook runs. When `docker info` fails mid-session, run the hook
by hand: `CLAUDE_PROJECT_DIR=$PWD bash .claude/hooks/cloud-up.sh`. The same goes after a checkout that leaves new
root-owned files the containers must write.

### A slice in a git worktree

A slice-builder works in its own git worktree, with its own containers and databases, so several can build side by side
(on a laptop too). `make worktree` makes one next to the main checkout, ready to use in about a minute:

```bash
make worktree BRANCH=phase-3-key-bpm/04-source-waits BASE=phase-3-key-bpm/02-deezer-previews
```

It becomes `../flowkey-phase-3-key-bpm-04-source-waits` (Compose names the stack after that folder), with free ports in
its `.env`, which plain `docker compose` reads too, and this machine's `local.mk` and `compose.override.yaml`. Infection
finds the changed files with git on the host, which works in a worktree.

**One `make e2e` at a time**: the e2e build (`compose.deploy.yml`) has a fixed project name and image tag, so two runs
would break each other. Three stacks ran side by side in a cloud session (4 cores, 15 GB; 2026-12-29); the full gate
runs went one after another.

When the branch is done: `docker compose down --volumes` in its folder, then `git worktree remove <folder>` here.
