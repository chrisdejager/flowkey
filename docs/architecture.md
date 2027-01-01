# Architecture

The current state of Flowkey: phase 1 (interaction, offline) and phase 2 (Spotify) as built. Phase 2's slices 1–8 and
the pcntl follow-up added the login with Spotify and the `Account` context, the DJ's library read in steps by a worker
with progress, insert, remove and move in their Spotify playlists, playing in their Spotify app, the suggestions notice
while nothing has key/BPM, expired and revoked access, and other entries as greyed rows. `main` runs on Spotify once its
settings file is on the server (`docs/external/README.md`); everything else runs on fakes. Phase 3 (key and BPM,
`plans/phase-3-key-bpm/`) is being built: so far key/BPM lookups run as their own step on the worker's queue
`audio_lookups`, behind one chain of key/BPM sources (`App\AudioSources`): the fake one, and `deezer_preview`, which
has the `analyser` container analyse a track's Deezer preview (on `main` once its settings name it, `docs/deploy.md`).
Brought over from
`plans/archive/phase-1-interaction/02-architecture.md` at the start of phase 2; that plan file is frozen and this page is
updated by every slice. Phase 2 is designed in `plans/archive/phase-2-spotify/02-architecture.md`. *Decisions* below are phase
1's and phase 2's, with why.

## Fit

Five containers in docker compose: web, api, the worker that reads the DJ's library, looks up key and BPM and runs the
scheduled tasks, the analyser (the key and BPM of a preview's bytes; always on locally and in CI, on the VPS on `main`
only: profile `analysis`), and the database. On the VPS, where the DJ uses `main`, the public demo runs and a pull request gets a preview on
request, the host nginx of compose-deploy sits in front (phase 1 decision 11). The API talks to four ports;
`FLOWKEY_SOURCE` picks the adapters: `spotify` on `main`, `fake` everywhere else (previews, local stacks, tests).

```mermaid
flowchart LR
    dj([DJ in their browser])
    edge[host nginx on the VPS<br/>compose-deploy: HTTPS]
    subgraph compose[docker compose, on the VPS and locally]
        web[web<br/>Angular 22]
        api[api<br/>nginx + PHP-FPM, Symfony 8.1]
        worker[worker<br/>messenger:consume library_reads scheduler_nightly audio_lookups scheduler_demo]
        db[(db<br/>PostgreSQL 18)]
        analyser[analyser<br/>Python + Essentia,<br/>nothing stored]
    end
    subgraph fakes[fake adapters, FLOWKEY_SOURCE=fake]
        src[FakeMusicSource<br/>state in var/fake-source/]
        player[FakePlayer<br/>logs commands, keeps<br/>what plays per user]
        idp[FakeIdentityProvider<br/>logs in Test DJ]
    end
    subgraph spotifyAdapters[Spotify adapters, FLOWKEY_SOURCE=spotify on main]
        spotifySource[SpotifyMusicSource<br/>reads their library, creates,<br/>inserts, removes and moves]
        spotifyPlayer[SpotifyPlayer<br/>remote control of their app]
        spotifyIdp[SpotifyIdentityProvider<br/>PKCE login, token refresh]
    end
    subgraph audioSources[key/BPM sources, FLOWKEY_AUDIO_SOURCES]
        chain[AudioFeatureChain<br/>the enabled sources in order]
        feat[FakeAudioSource<br/>key/BPM from the fake state,<br/>only on FLOWKEY_SOURCE=fake]
        deezerSource[DeezerPreviewSource<br/>deezer_preview/essentia-1]
    end
    deezer[(Deezer public API<br/>track by ISRC, search, preview MP3)]
    fixtures[/fixtures/exportify-sample<br/>made-up export: tests, make e2e/]
    sample[SampleLibrary<br/>made-up library, fixed seed]
    spotify[(Spotify Web API<br/>and accounts service)]

    dj -- HTTPS --> edge
    edge -- unix socket per instance --> api
    api -- serves the built app --> web
    api --> db
    api -- queues ReadLibrary and LookUpAudioFeatures in messenger_messages --> db
    worker -- consumes --> db
    api -- MusicSource --> src
    api -- Player --> player
    api -- IdentityProvider --> idp
    worker -- MusicSource --> src
    worker -- AudioFeatureProvider --> chain
    chain --> feat
    chain --> deezerSource
    deezerSource -- "HTTPS, a call per 200 ms" --> deezer
    deezerSource -- "the preview's bytes, in memory" --> analyser
    api -- MusicSource, Player, IdentityProvider --> spotifyAdapters
    worker -- MusicSource --> spotifySource
    spotifyAdapters -- HTTPS, the DJ's token --> spotify
    dj -. "login: to accounts.spotify.com and back" .-> spotify
    fixtures -- seed --> src
    sample -- seed --> src
    feat -- reads --> src
```

- On the VPS, compose-deploy runs `main` as an **environment** at `https://flowkey.example.com` (what the DJ uses,
  dumped before every deploy, never removed by cleanup), the public **demo** as a second environment with no git branch
  behind it (`demo`, served as `https://demo-flowkey.example.com`: on fakes, `FLOWKEY_DEMO=true`, reset every
  night, deployed by a release) and a pull request with the label `preview` as a **preview** at
  `https://flowkey--<branch>-preview.example.com`, removed when the label is taken off or the pull request is
  closed; anything else gets nothing. Its host nginx terminates HTTPS and passes each instance to the stack's nginx
  over a unix socket. In the stack, that nginx serves the built `web/` and passes `/api` to PHP-FPM
  (`docker/nginx/prod.conf`). Locally, the Angular dev server serves `web/` and proxies `/api`.
- No basic auth (2026-12-21): `main`, the demo and the previews are public. The previews and the demo run on
  fakes, where the fake login lets anyone in as "Test DJ" on the made-up library; on `main` the Spotify login and
  Spotify's tester list are the way in. compose-deploy has one `htpasswd` per repo, so a password on the previews would
  have covered the demo too.
- The nightly read: where `FLOWKEY_NIGHTLY_READ=true` the schedule `nightly` sends `ReadNightly` at
  `FLOWKEY_NIGHTLY_READ_AT` (03:00, Finnish time) and `ReadNightlyHandler` queues a read (trigger `nightly`) for everyone
  with an account at the instance's source, except one whose read is on its way; the key/BPM lookup follows as after any
  read. The worker consumes `scheduler_nightly` before `audio_lookups`, as a lookup of hours would hold the read up.
- The demo: `GET /api/me` answers `demo: true`, and the web shows the demo banner in
  place of the test-data one. The worker consumes the schedule `demo` (symfony/scheduler, the one way Flowkey runs
  scheduled tasks; transport `scheduler_demo`) next to its reads: on the demo only it sends `ResetDemo` every night at
  04:00 Finnish time (`DailyAt`, `Shared\Infrastructure\Scheduler`: a time of day on a zone's clock, through summer
  time), and `ResetDemoHandler` runs `DemoReset` (`Account\UI\Console`, also `flowkey:demo:reset` by hand): the fake
  source starts over (`FakeSourceSeed`: `FakeDataPurge`, then the made-up library) and Test DJ's library is read in the
  foreground (`TestDjRead`), as after `make fixtures`. One worker, so a reset never runs during a read; a read queued
  before the reset finds its run gone (`library_read.gone`). Refused off the fake source. The schedule is stateful (its
  last run in the cache pool `cache.app`, a directory in the worker container), so a reset missed while the worker
  restarted runs once when it starts again.
- Deploy: CI (`prod-images.yml`) builds the prod images on a push to `main` and on every push to a pull request
  with the label `preview`, tagged with the commit, and compose-deploy's workflow tells the server to pull
  them and run `compose.deploy.yml`
  (`compose-deploy deploy flowkey <branch> <sha>` over ssh); nothing is built on the server. The demo is deployed
  only by a **release**: a pushed tag `vX.Y.Z` runs `release.yml`, which checks that the tagged commit's images are
  already in GHCR, tags those images with the version as well (`flowkey-prod-php:v0.2.0`, a manifest copy), makes a
  GitHub release with generated notes and runs `compose-deploy deploy flowkey demo <sha>` inline (the reusable
  workflow would take the tag as the branch). Anyone else runs a release with plain `docker compose`, the same
  `compose.deploy.yml` and those version tags (`docs/deploy.md`). At start the
  php container migrates and, on fakes, the first time only, seeds the fake source with the made-up library and reads
  it for Test DJ in the foreground (`flowkey:fake-source:seed`, then `flowkey:fake-source:read-for-test-dj`), before
  php-fpm starts, so the demo login lands in a library that is ready. The worker runs the same image. The fake source's
  state lives in a named volume, so it survives a redeploy; removing the preview resets it. While a deploy replaces the
  containers, visitors see `web/public/updating.html`: the build puts it in the nginx image, and compose-deploy copies
  it out of the running container just before that stops, so a changed page shows from the next deploy on.
- The library read (all the DJ's playlists and Liked songs into the index) runs in the `worker` container: the first
  login and "Refresh" queue a `ReadLibrary` message on Messenger's Doctrine transport (table `messenger_messages`, queue
  `library_reads`), the worker consumes it (on fakes, Test DJ's read right after the seed is consumed in the foreground
  by `flowkey:fake-source:read-for-test-dj`, from the same queue). A read goes in steps of about a minute (`PlaylistIndexSync::readStep`).
  It lists the DJ's playlists **once**, a page of 50 per call (`MusicSource::playlistPage`), over as many steps as that
  takes: each page is kept with the run (`sync_run_playlist`, through `LibraryReadListing`) together with the run's
  `listing_offset` (where the next page starts) and `playlists_listed`, in one transaction that reads the run afresh
  with its row locked (`LibraryReadRepository::getLocked`: a run a request took over meanwhile refuses the page); the
  last page sets
  `playlists_total`. Then the steps walk the kept listing from `playlists_done` on, past the playlists that are
  current, read the changed ones until the deadline, give every playlist of the listing its place in it, the
  unchanged ones too (`playlist.source_position` through `LibraryOrderStore`: the sidebar's order, the DJ's library's; a
  playlist no longer listed keeps its last place), write the progress to the run after each playlist, and queue the
  next `ReadLibrary` for the same run; the last step reads their Liked songs, queues the key/BPM lookup (below) and
  marks the run done. A run that ends
  (done, failed, or taken over as stalled) keeps no listing: `DoctrineLibraryReadRepository::save` deletes it in the
  run's own transaction, and the
  rows go with their run (`ON DELETE CASCADE`). What changes in Spotify during a read (a playlist added, removed or
  changed after its page was listed) is seen by the next read; `ensureCurrent` still checks a playlist right before
  every change. A playlist added or removed while the listing is under way shifts Spotify's offsets, so one playlist
  can be listed twice or missed by that read (accepted: the next read lists it as it is). A deploy stops the worker: the php image has `pcntl`, so
  `messenger:consume` handles Docker's stop signal (SIGQUIT, the `php:fpm` image's `STOPSIGNAL`, as it does SIGTERM),
  finishes the step it is on and stops, and the next worker goes on with the next step at once. A busy-wait in that
  step is waited out whole (`SystemSleeper`: a signal does not cut it short). A step that outlasts the worker's
  `stop_grace_period` (120 s: the 60 s budget plus a wait or two) is killed, as before; it is handed to the next worker
  after the transport's `redeliver_timeout` (5 minutes) and goes on where the index stopped, a playlist being committed
  whole: a deploy only pauses a read. **One worker** (one replica of the `worker` service, one message at a time): a
  step can run longer than the 300 s `redeliver_timeout` (up to three waits of 60 s on a call, the 60 s budget,
  then up to three waits on each call of the last playlist or page), and a second worker would then be handed the same step
  again and read the same run twice. More workers need a longer `redeliver_timeout` or a lock per run. A busy source (`SourceBusy`, Spotify's `429`) is waited out inside the step through the
  `Sleeper` port: its `Retry-After`, at most three times per call and never more than 60 s at once, then the run fails
  `source_busy`. A longer `Retry-After` is waited out in the queue, not in the worker: the run goes to state `waiting`
  with `resumes_at` (the moment Spotify named, else its seconds from now), and its next step goes on the transport with
  a `DelayStamp` (`CommandBus::dispatchAfter`, Messenger's `available_at`), in one transaction, so the worker is free
  meanwhile and a deploy loses nothing; that step runs it again (a step that comes earlier, handed out again after its
  worker died, ends at once: `library_read.early_step`). A waiting run is on its way ("Refresh" and a login
  queue nothing new) and stalls only 10 minutes after `resumes_at`. A read also waits for its **daily budget**: a step
  acts for the DJ as a library read (`ActingUser::actAsLibraryRead`), and at the reads' ceiling its call is not sent
  (`ReadBudgetUsed`, a `SourceBusy`; see the Spotify adapter below); it waits in the queue as for a long `Retry-After`,
  with `wait_reason` `budget` instead of `source_busy`, never inside the step however soon the window has room, and a
  full budget never fails a read. The nightly read goes through the same queue (trigger `nightly`, above).
- **The key/BPM lookup** is a step of its own, not part of the read: a read at its end, and a reload of one playlist
  (`PlaylistIndexSync::syncOne`), call `AudioLookupQueue::queue()`, which under the row lock of `audio_lookup` (one row
  for the instance: key and BPM are global, `AudioLookup`) moves an idle lookup to `queued` and sends
  `LookUpAudioFeatures` to the worker's queue `audio_lookups` (same table, its own queue), in one transaction; a lookup
  on its way is left alone, as its next steps take the new recordings, unless it has stalled (not moved for 10 minutes, or
  since it was to go on after a wait): then it is queued anew. The worker consumes `library_reads` first, so a
  read never waits behind lookups. Each step (`LookUpAudioFeaturesHandler`) takes the next 20 recordings without a
  key/BPM status from anyone's pool (the track added last goes first; `AudioFeatureStore::missing`), asks the provider,
  and stores the answer and sends the next step in one transaction, so exactly one step is on its way while the lookup
  runs; with nothing missing it is `idle` again, decided under the lock, so a read that finishes meanwhile is never
  lost. A step that comes while the lookup is idle is left over and does nothing; a step that fails anywhere (finding
  the batch, asking, storing: a source, or the database going away) leaves the lookup idle (no retries), and the next
  read queues it again. A source that calls a recording found with neither key nor BPM said no. The provider is the
  chain of the enabled key/BPM sources (`App\AudioSources`, below); with none enabled nothing is queued (door 10). On
  fakes `TestDjRead` handles the lookup's steps in the foreground after the read, so the demo opens with key and BPM.
  The real source, `deezer_preview`, takes the recordings with an ISRC or an artist and title, one at a time: Deezer's
  track by ISRC, else (no ISRC, or Deezer does not know it or has no preview for it) the hit of a search on the first
  artist and the title that has one of the recording's artists and the same title without what a version adds (accents
  and case ignored) and a duration within 3 s, the closest of several (`DeezerPreviewFinder`); a query Deezer rejects has no hits; then its 30-second preview (two calls,
  or three with a search, 200 ms apart, half of Deezer's limit), whose bytes go straight to the analyser (`POST
  /analyse`) and come back as a key and a BPM; the bytes are dropped at once (door 12). No preview on Deezer, a preview
  Deezer refuses for this track (a 4xx other than 429), one the analyser cannot analyse (422: unreadable, or the
  analysis failed) or finds nothing in (a BPM outside 40–250 counts as none): not found.
- **A busy or failing key/BPM source makes the lookup wait**, not fail. A Deezer that refuses otherwise (429, HTTP 200
  with an error object such as the quota's code 4, 401, 403, 5xx) or does not answer, for a search as for any other
  call, or an analyser that is down, stops the batch there: the source answers what it had so far and says until when
  (`AudioSourceUnavailable`: Deezer's `Retry-After`, in seconds or as a date, else 60 s, at most a week; the analyser 15
  minutes). The chain leaves the unanswered recordings out of its answer whole, so nothing is marked not found for it
  (door 13). The step stores what was answered, sets the lookup to `waiting` (`resumes_at` in whole seconds, rounded up;
  `wait_reason` `source_busy` for a refusal, `source_down` for a 5xx, no answer or the analyser) and queues the next
  step for that moment (`CommandBus::dispatchAfter`, the message's `available_at`), in one transaction, so the worker is
  free meanwhile, a deploy loses nothing and the lookup goes on by itself. A read that ends meanwhile queues nothing; a
  step that comes before the moment (a redelivery) ends quietly.
- Login: every `/api` route but `/api/auth/*` needs a session (Symfony Security, one firewall, remember-me for a
  year; both cookies `Secure` when `FLOWKEY_COOKIE_SECURE` is true, on `main` and the demo). On `main`, "Log in with Spotify" goes
  to Spotify's authorize page (Authorization Code with PKCE, no client secret) and back to `/api/auth/callback`; on
  fakes it logs in the fake identity "Test DJ" without leaving the app. Who a request or a worker run is for is the
  *acting user* (`Shared\Application\ActingUser`), which `Library`'s `CurrentUser` and `Account`'s `AccessTokens` read.
- Spotify on `main` (`App\Spotify`, the only code that knows a Spotify URL or JSON shape; an architecture test keeps it
  out of the contexts): `SpotifyApi` calls the Web API with the DJ's access token from `AccessTokens` (refreshed under
  the account's row lock when it has expired), follows the `next` links of a list (only ones under
  `https://api.spotify.com/v1/`, so their token goes nowhere else), and turns a `429`, a `5xx` or a call that does not
  get through into `SourceBusy` (`Shared\Application`, `503 source_unavailable`) with Spotify's `Retry-After` (a `429`
  that names no wait: 30 s, Spotify's rolling window); with a wait, `SourceBusy::$retryAt` names the moment (rounded up
  to a whole second) and the 503 carries it as `retryAt` (ISO 8601, UTC). Spotify's rate limit is per app, so a `429` is
  a block for every user and process: `SpotifyBlock` keeps "blocked until" in the cache pool `spotify.block_cache`
  (Symfony's `doctrine_dbal` adapter, table `cache_items`, shared by `php` and `worker`), and until then `SpotifyApi`
  sends no call at all, not even the DJ's token's refresh (`SourceBusy` with the seconds left and `retryAt`), so
  Flowkey's own calls never make a block longer. Every request waits for the interval since the one before from the same
  process (`CallPacer` in `Shared\Infrastructure`, `SPOTIFY_CALL_INTERVAL_MS`: 1000 ms on the `worker`, 0 in `php` so
  the DJ's actions stay quick), so a read never sends its calls back to back (about one call a second: a first read of
  10,000 playlists takes about three hours); a call the block holds back waits for nothing, and a call that waited is
  checked against the block again (php may have met a `429` meanwhile). Spotify's quota is also **per 24 hours**, per
  app (2026-12-19: about 850 calls, then `429 QUOTA_EXCEEDED` until 24 hours after the window's first call), so every
  request `SpotifyApi` sends counts in a rolling 24-hour window (`CallBudget` in `Shared\Infrastructure`, table
  `source_call`, shared by `php` and `worker`, pruned as it goes; not a call the block holds back): a library read's
  call is not sent while the window holds `SPOTIFY_READ_CEILING` (600) calls or more (`ReadBudgetUsed` with `retryAt`
  the moment the window has room for `SPOTIFY_READ_RESUME_MARGIN` (50) calls again, so a read goes on for a while
  instead of waking for every call that leaves), the DJ's own calls always are, so the rest of the quota stays free for
  their actions, the maintainer's login and a playlist's refresh; they can take the window well past the ceiling. Of a
  paged list (items, Liked songs) only the first page is checked: a list a read started finishes, as one refused
  part-way would start again from its first page on every try. Which calls are a read's is said by the acting user
  (`ActingUser::actAsLibraryRead`, set by `ReadLibraryHandler` and `flowkey:library:read` and forgotten after the step),
  not by a second set of adapters. A read's own overshoot is small: at most the rest of one list, plus one call because
  count and send are not one transaction. Counting is best effort: a count that fails logs `read_budget.count_failed`
  (warning) and the call goes on, as Spotify may have applied the DJ's change by then.
  The login's own calls (`SpotifyIdentityProvider`: the code exchange and the
  profile) do not go through `SpotifyApi` and are not held back. The web shows "Spotify is limiting Flowkey right now; try again after
  HH:MM." with it. `SpotifyMusicSource` reads the DJ's playlists a page at a time (`GET me/playlists?limit=50&offset=`,
  one call; editable when theirs, told by their Spotify id as their login stored it (`AccessTokens::accountId`), or
  collaborative), their items from `/playlists/{id}/items` only (a `403` is `ItemsNotReadable`: the playlist is indexed
  with its items not known), Liked songs and snapshot ids; `SpotifyTrackMapper` turns an entry into a `SourceTrack`
  (`item` in a playlist, `track` in Liked songs; local files, episodes, tracks Spotify took away and empty (`null`)
  entries are left out). In a playlist each of those is an *other entry* at its position (`SourceItems::$otherEntries`,
  `SpotifyTrackMapper::otherEntry`): a local file with its name and artists, an episode with its name and show (asked
  for with `additional_types=track,episode`), else unavailable (also a chapter or audiobook); their names are read
  leniently, a missing or odd one is none, as only a greyed row's text is at stake. It inserts one track with `POST
  /playlists/{id}/items {uris, position}` and removes one with `DELETE /playlists/{id}/items {positions: [i]}` (a
  top-level position only: by uri Spotify removes every copy), keeping the snapshot id the write answers; a `400`,
  `403` or `404` on a write is `ChangeRefused`. `SpotifyPlayer` sends the player commands (`PUT /me/player/play`,
  `pause`, `seek`; `SpotifyApi::put` reads no answer): a track played in a playlist goes as that playlist's
  `context_uri` with the track as `offset.uri`, so the playlist and the DJ's transitions go on after it; a suggestion
  goes by its `uris`. On a refusal with Spotify's reason `NO_ACTIVE_DEVICE` (a `404`; also the DJ's Spotify app when it
  is open but has not played since it started) play asks `GET /me/player/devices` once and retries on the first device
  that is not restricted, with its `device_id`; none, or the same refusal again, is `NoActiveDevice` (`409
  no_active_device`). Resume is `PUT /me/player/play` without a body, so Spotify goes on in its own context and queue
  (an album, a playlist Flowkey does not know). Pause, seek and resume do not retry. A `403` on pause means Spotify is
  paused already (the DJ paused it outside Flowkey), so pause counts as done. What plays is one `GET
  /me/player?additional_types=episode` (`now()`), asked only when the player bar asks (`GET /api/player`): a `204` (nothing plays, no active device) or no `item` (an
  ad, a private session) is nothing; a track goes by its id, an episode or a local file without a reference; a
  `context` of type `playlist` is the `PlaylistContext`, any other none; its `device` is the `Device` it plays on. The
  DJ's devices are one `GET /me/player/devices` (`devices()`, also what play's wake-up reads), asked only when the DJ
  opens the device menu: Spotify's `type` folds into `DeviceKind` (`Computer`; `Smartphone`, `Tablet` → phone;
  `Speaker`, `AVR`, `AudioDongle`, `CastAudio` → speaker; `TV`, `STB`, `CastVideo` → tv; anything else other),
  `is_restricted` is "takes no commands", the volume only with `supports_volume`; a device without an id is left out.
  Play-on is `PUT /me/player {device_ids: [id]}` without `play`, so Spotify keeps it playing or paused; a `404` for
  another reason than `NO_ACTIVE_DEVICE` is `UnknownDevice` (`404 unknown_device`). The volume is
  `PUT /me/player/volume?volume_percent=`; Spotify's `403` with the reason `VOLUME_CONTROL_DISALLOW` (a device that sets
  its own volume) is `VolumeNotAllowed` (`409 volume_not_allowed`). `SpotifyApi::get` answers `[]` for an answer
  without a body. A `401` on any call refreshes the DJ's token once (`AccessTokens::refreshedAfter`,
  under the same lock and re-check) and sends the call again: Spotify can reject a token before it expires, and a
  `401` applied nothing. A refused refresh or a second `401` is `LoginNoLongerAccepted`, a `NotLoggedIn` (`401
  not_logged_in`, in the worker
  `login_required`): Spotify no longer accepts the DJ's login, as when the DJ removed Flowkey's access in their account.
  Any other refusal is `SpotifyRefused` with its status and reason (`SpotifyJson::errorReason`, also in the call log). No call ever asks what plays. `main` has no key/BPM source yet (the fake one counts only on the fake music source), so its lookup is never queued (door 10).
- Changes are checked against the source first: Spotify ignores the snapshot id on a write (spike 2), so right before
  an insert, a remove or a move `PlaylistIndexSync::ensureCurrent` reads the playlist's items and compares them, in order, with
  the index. When they differ it can be the DJ's own last change that Spotify does not show yet (it can take about a second, so two quick moves would
  meet it): it waits one second (`Sleeper`) and reads them once more (`index.source_was_late` in the log when they are equal then). When they still
  differ it reloads the playlist and answers `409 playlist_changed`. The check and the write
  hold the playlist's lock (`PlaylistLock::holding`), so two changes to one playlist never pass the check together. Refresh on return
  (`syncOne`) compares the items too, not only the snapshot id, which Spotify caches for up to a minute after a change.
  The items are the tracks in order and the other entries with their positions, kinds and names.
  A move is Spotify's reorder call, `PUT /playlists/{id}/items`, and **the same call with `uris` replaces the whole playlist**.
  Its body (`range_start`, `insert_before`, `range_length: 1`) is built in one place from two positions
  (`SpotifyMusicSource::move`; `insert_before` counts from before the move, so going down it is one more than the new
  position), and `SpotifyApi` throws a `LogicException` before it sends any other `PUT` than such a body, a player command or a like.
  A like is `GET /tracks/{id}` for the track's data, then `PUT /me/library?uris=spotify:track:{id}` (it replaced
  `PUT /me/tracks` in February 2026); a `403` is `PermissionMissing`.
  A playlist that holds other entries (`playlist.holds_other_entries`) is not changed from Flowkey: the index leaves
  them out, so its positions behind the first one are lower than Spotify's (`409 playlist_holds_other_entries`; the
  API shows it as not editable, the page says why).

## Domain map

| Context | Kind | Holds |
| --- | --- | --- |
| `Library` | core | Recordings, key/BPM, the DJ's playlists and Liked songs as indexed, labels, found on, matching, playlist changes, the index sync |
| `Playback` | supporting | The remote control: play at a position, pause, seek, resume, play on another device, set its volume; what plays and the DJ's devices, read only at their moments (focus back, the end of a track, the device menu opening) |
| `Account` | supporting | Users and their source account (source, external id, display name, tokens sealed at rest by `TokenCipher`), login (`LogIn`), a valid access token for the acting user (`AccessTokens`) and the security glue |
| Source adapters | generic | One per music source behind `MusicSource`, `Player` and `IdentityProvider`, chosen by `FLOWKEY_SOURCE` (`SourceAdapters`): `Fake`, and `Spotify` (`App\Spotify`: music source, player and identity provider) |
| Key/BPM sources | generic | `App\AudioSources` behind `AudioFeatureProvider`: `AudioFeatureChain` asks the sources `FLOWKEY_AUDIO_SOURCES` enables (`AudioSources`), in order, each with its `SourceSettings` (what it finds a recording by, `LookupField`, and its batch size): `FakeAudioSource`, which sits with the fake source in `Library\Infrastructure\Fake`, and `DeezerPreviewSource` (`deezer_preview/essentia-1`: `Deezer\DeezerPreviewFinder` finds the track through `Deezer\DeezerApi`, by ISRC or else by artist, title and duration, `DeezerApi` fetches its preview, `Analyser\AnalyserClient` has the analyser container analyse it). With no source enabled the lookup is never queued |
| `Shared` | technical | Request id, logging, `CommandBus`, error-code mapping, `UserId` and the acting user (who a request or a worker run is for), the source link of the running build (`GET /api/about`). No domain |

`Library` stays one context: matching needs recordings, Liked songs, labels and found on together, and splitting them
now would only add translation between contexts we do not need yet. `Playback` knows nothing of `Library`; the UI hands
it a source reference, and for a track played in a playlist that playlist's source reference too (`PlayController` looks
it up with `PlaylistsQuery::reference`, the DJ's playlists only).

```mermaid
flowchart TB
    subgraph core[core]
        library[Library]
    end
    subgraph supporting[supporting]
        playback[Playback]
        account[Account]
    end
    subgraph generic[generic]
        source[Source adapters<br/>Fake, Spotify]
        provider[Key/BPM sources<br/>AudioFeatureChain: fake, deezer_preview]
    end
    shared[Shared: UserId, acting user]
    ui[UI layer<br/>composes responses]
    ui --> library
    ui --> playback
    ui --> account
    source -- implements MusicSource --> library
    source -- implements Player --> playback
    source -- "implements IdentityProvider,<br/>asks AccessTokens for an AccessToken" --> account
    provider -- implements AudioFeatureProvider --> library
    provider --> shared
    library --> shared
    playback --> shared
    account --> shared
```

Dependencies point to the core: adapters implement ports that `Library`, `Playback` and `Account` own. The Spotify
adapter also asks `Account`'s `AccessTokens` for the acting user's `AccessToken`, which `Account` refreshes through
`IdentityProvider` when it has expired. The three do
not depend on each other, only their UI layers compose (the architecture test checks it). The security layer (`Account\UI\Security`) sets the acting
user from the session on every request (`ActingUserSubscriber`); the worker sets it per run (`ReadLibraryHandler`).
After a login, `CallbackAuthenticator` dispatches `Library`'s `QueueLibraryRead`: UI code may use any context's
commands. On fakes `ReadForTestDjCommand` (`Account\UI\Console`, right after the seed) does the same for Test DJ, then
handles their read's steps and then the key/BPM lookup's from the worker's queues in the foreground (`TestDjRead`,
Messenger's `Worker`), watching `Library`'s `LibraryReadQuery` until the read is finished and `AudioLookup` until the
lookup is idle; the demo's reset (`DemoReset`, next to it) seeds the fake
source first. That seed (`Library`'s `FakeSourceSeed`) is the one place a UI layer uses another context's
infrastructure, on purpose: the fake-data tooling (the seed, like `FakeDataPurge`) is an operation on the fake source
and the database, not a use case, so a UI layer may use it across contexts. `Library` names `App\AudioSources` only in
its fake key/BPM source (`FakeAudioSource`, which reads the fake source's state); `AudioSources` uses only `Library`'s
port and domain values and `Shared`'s technical building blocks (`CallPacer`), and only `AudioSources` knows its
`Deezer` and `Analyser` parts (the architecture test checks all three). Playback's UI reads only `Library`'s queries (`PlayController` reads a playlist's source reference with
`PlaylistsQuery`, with `CurrentUser` and `PlaylistId`).

## Endpoints

Queries are plain `GET` → query handler. Commands are `POST /api/commands/<name>` with primitives, answering `204`, or
an error code (see *Decisions* 7). All ids are our own UUIDs; a source reference only appears where the UI must hand it
to `Playback` or link to Spotify. Every `/api` route but those under `/api/auth/` and `GET /api/about` (the source link
on every screen) answers `401 not_logged_in` without a session (`JsonEntryPoint`). Every `POST` under `/api/` (commands
and logout) must be `application/json`, else `415 unsupported_media_type` (`JsonOnlySubscriber`, before the
firewall): with the `SameSite=Lax` session cookie, that is the protection against cross-site requests, as a cross-site
form cannot send JSON.

| Verb + route | Purpose |
| --- | --- |
| `GET /api/auth/login` | Starts the login: a new `state` and PKCE verifier in the session, `302` to the source's authorize page (fake: straight to the callback with code `fake:fake-dj`) |
| `GET /api/auth/callback?code&state` | `CallbackAuthenticator`: checks `state`, `LogIn` (exchange, profile, user and source account), logs in with remember-me, queues the first library read unless one is done (or, after that, a read again when the DJ's latest stopped with `login_required`), `302 /`. A refusal goes `302 /login?error=not_allowed` (not an allowed tester) or `?error=login_failed` |
| `POST /api/auth/logout` | Ends the session and the remember-me cookie; `204`. Records `app_user.logged_out_at`, which is in the remember-me signature and in `SecurityUser::isEqualTo`, so every other cookie and session of the DJ's from before ends too |
| `GET /api/me` | `{name, testData}`: who is logged in, whether this runs on fakes (the banner) |
| `GET /api/about` | `{sourceUrl, commit}`, without a login: the repository (`FLOWKEY_SOURCE_URL`) and the commit that runs (`FLOWKEY_COMMIT`, a deploy's `DEPLOY_SHA`, else `local`), for "Source code" on every screen (in the sidebar, and under the login screen): `<sourceUrl>/tree/<commit>`, the repository itself for `local`. The AGPL's offer of the source to everyone who uses it over a network (`Shared\UI\Http\AboutController`: a fact about the running build, no context's model, so no domain) |
| `GET /api/sync` | The DJ's latest library read `{state: queued\|running\|waiting\|done\|failed, playlistsDone, playlistsTotal, playlistsListed, likedSongs, finishedAt, error, resumesAt, waitReason}` (`playlistsTotal` null until the listing of their playlists is whole, `playlistsListed` how many it holds so far; `error` `source_error`, `source_busy`, `stalled` or `login_required`; `resumesAt`, ISO 8601 in UTC, when a `waiting` read goes on, and `waitReason`, why: `source_busy` or `budget`); a read that has stalled shows as `failed` / `stalled`, so the sidebar offers "Try again". `404` before the first. The sidebar asks every 2 s while one is queued or running, and while it waits once a minute or at `resumesAt` when that is sooner (`readPollMs`); it says "Listing your playlists: N" while it lists, "Reading N of M playlists" after, and "Spotify asks Flowkey to wait; reading goes on at HH:MM." while it waits for Spotify, "Daily Spotify budget used; reading goes on at HH:MM." while it waits for its budget (the date too when not today) |
| `GET /api/playlists?q=&offset=&limit=` | `{items, total}`: a page of the DJ's playlists (name, track count, editable), in their library's order (`source_position`, their place in the latest read's listing; playlists no read placed yet last, by name ignoring case, then name and id), those whose name holds `q` (case-insensitive, taken literally; none for all), from `offset` (default 0), `limit` 1–100 (default 20); `total` counts all that match. A `q` that is no UTF-8 or holds a NUL byte answers `400 invalid_query`. `?ids=a,b` (at most 20) gives those instead, in that order, leaving out what is not the DJ's ("Recent" in the sidebar). A bad value answers `400 invalid_query`. Plain SQL (`DbalPlaylistsQuery`); the index holds a playlist only once it is read with its items. Serves the sidebar and a label's link choice |
| `GET /api/playlists/{id}` | One playlist with its snapshot id, `editable` (Flowkey may insert, remove and move) and `holdsOtherEntries` (the DJ's, but read-only for a local file, an episode or a track Spotify removed), `itemsKnown` (false for a followed playlist whose tracks Spotify keeps closed: no items, which does not mean that it is empty), every item (position, its `sourcePosition` in Spotify, title, artists, key, BPM, duration, labels, found year, source reference) and its `otherEntries` (`sourcePosition`, `kind` `local_file`/`episode`/`unavailable`, `name`, `by`), shown as greyed rows between the items. Serves the source playlist and an opened playlist in mode Playlists |
| `GET /api/playlists/{id}/items/{position}/suggestions?labels=…&sort=found\|release\|bpm` | Matches for the track at that position (Matching rules), each with its duration and release date (`released`, as precise as the source gives it: `2019`, `2019-03` or `2019-03-15`); a bad `labels` or `sort` answers `400 invalid_query` |
| `GET /api/playlists/{id}/library-tracks?q=` | `{tracks, total}`: searching the DJ's whole library (the *Pool*) for a track to put in this playlist, whatever the key and BPM. The first 50 tracks whose title and artists hold every word of `q` (in any order, whatever the case and accents, ’ as '; punctuation around a word does not count, so "Artist - Title" and "Artist, Artist" as the app shows them find the track; for the rest literal, and at most 20 different words), newest found first, and how many there are in all; without `q` the DJ's newest finds. Each as a suggestion, but with a `key` and `bpm` that can be null, plus `inPlaylist`: this playlist holds the recording already, under any of its references. It hangs under a playlist because a playlist only holds tracks with a reference in its own source. A `q` that is no UTF-8 or holds a NUL byte answers `400 invalid_query` (`SearchText`, shared with `GET /api/playlists`). Plain SQL (`DbalLibrarySearchQuery`) |
| `GET /api/playlists/{id}/items/{position}/playlists` | The other playlists containing that track: name, first position (and its `sourcePosition`), track count, alphabetical |
| `GET /api/labels` | Labels with their linked playlists |
| `GET /api/index` | Index status for the sidebar: tracks with key/BPM of all tracks, and `lookup: {state: idle\|looking_up\|waiting, resumesAt}` (a stalled lookup shows as idle) |
| `POST /api/commands/create-playlist` | `{playlistId, name}`: makes an empty playlist in the source and indexes it. The client makes the id, so a retry of a playlist that is indexed is a no-op, also with another name (not when the source's answer got lost: *Creating a playlist*); two playlists may have the same name. `400 invalid_command` for an empty string or a malformed body, `400 invalid_playlist_name` (1 to 100 characters once trimmed, no control characters), `409 change_refused`, `503 source_unavailable`; nothing is indexed then |
| `POST /api/commands/insert-track` | `{playlistId, snapshotId, position, source, reference}`: insert one track at a position, after checking the playlist in the source; `409 playlist_changed` (also when the source's items differ: the playlist is reloaded) / `playlist_not_editable` / `playlist_holds_other_entries` / `change_refused`, `503 source_unavailable`, `400 invalid_command` for a malformed body |
| `POST /api/commands/remove-track` | `{playlistId, snapshotId, position, source, reference}`: remove the one item at that position (the track must be the one there), checked as for insert; `409 playlist_changed` / `playlist_not_editable` / `playlist_holds_other_entries` / `change_refused`, `503 source_unavailable`, `404 no_item_at_position` |
| `POST /api/commands/move-track` | `{playlistId, snapshotId, from, to, source, reference}`: move the one item at `from` (the track must be the one there) so that it is at `to`, both 0-based positions of tracks, `to` counted after the move; checked as for insert. `from` equal to `to` is `204` without asking the source. `409 playlist_changed` / `playlist_not_editable` / `playlist_holds_other_entries` / `change_refused`, `503 source_unavailable`, `404 no_item_at_position`, `400 invalid_command` for a place outside the playlist |
| `POST /api/commands/like-track` | `{source, reference}`: adds the track to the DJ's Liked songs in the source, then to the index (recording, `liked_song`, found on) and queues the key/BPM lookup; one that is there already stays. `409 permission_missing` when the DJ's login is from before Flowkey asked for `user-library-modify` (logging in once more gives it), `409 change_refused`, `503 source_unavailable` |
| `POST /api/commands/refresh-source-playlist` | `{playlistId}`: sync 2, reload when the snapshot id or the items differ from the index |
| `POST /api/commands/refresh-index` | Queues a library read (sync 1 for all the DJ's playlists and Liked songs, by the worker) and answers `204` at once; none while one is queued, running or waiting |
| `POST /api/commands/create-label` | `{labelId, name}`, the id made by the client so a retry is a no-op |
| `POST /api/commands/link-label-playlist` / `unlink-label-playlist` | `{labelId, playlistId}` |
| `POST /api/commands/correct-bpm` | `{recordingId, factor}`: the DJ's BPM correction (slice 14, spec US10), factor 0.5 or 2, 1 takes it away; idempotent. Items and suggestions carry `recordingId` and `bpmFactor`, their `bpm` corrected |
| `POST /api/commands/play` | `{source, reference, positionMs, playlistId?}`: with `playlistId` (one of the DJ's playlists, else `404 unknown_playlist`) the track plays as part of that playlist, so the playlist and their transitions go on after it; without, on its own (a suggestion). `409 no_active_device` when there is none |
| `POST /api/commands/pause` / `seek` | `{}` / `{positionMs}` |
| `GET /api/player/devices` | The DJ's devices for the device menu: `[{id, name, kind, active, takesCommands, takesVolume, volumePercent}]` (`DeviceView`), empty when no Spotify app is open; `volumePercent` `null` and `takesVolume` false for a device that sets its own volume. Asked once each time the DJ opens the menu (`GetDevicesController` → `GetDevicesHandler`); logs `player.devices` |
| `POST /api/commands/play-on` | `{deviceId}` (an id from `GET /api/player/devices`): moves what plays to that device, playing or paused as it was; with nothing playing, the next play goes there. `404 unknown_device` when it went away (on the fake player also for one that takes no commands), `409 no_active_device`; logs `player.transferred` |
| `POST /api/commands/set-volume` | `{percent}` (0 to 100; another number, a fraction or text is `400 invalid_command`, `VolumePercent` refuses above 100): the volume of the device it plays on (`SetVolumeController` → `SetVolume` → `SetVolumeHandler` → `Player::setVolume`). `409 volume_not_allowed` when that device sets its own volume, `409 no_active_device`; logs `player.volume` (`percent`) |
| `POST /api/commands/resume` | `{}`: goes on where the DJ's player paused, in Spotify's own context and queue (play on a paused bar). `409 no_active_device` when there is none, without the wake-up play does |
| `GET /api/player?reason=focus\|track_end` | What the DJ's player plays: `{state: playing\|paused\|nothing, positionMs, track, playlist, device}`. `track` as the DJ sees it in their lists when it is in their library (`LibraryTrackQuery`: among their Liked songs or playlist items): `source`, `reference`, `title`, `artists`, `durationMs`, `inLibrary: true`, `recordingId`, `key`, `bpm` corrected, `bpmFactor` (`PlayerTrackView`); otherwise as Spotify names it, without recording, key or BPM: `source`, `reference`, `title`, `artists`, `durationMs`, `inLibrary: false` (`PlayerSourceTrackView`), `source` and `reference` `null` for an episode or a local file. A position at or past the shown track's duration is `nothing` (also a duration of 0, which Spotify never sends). `playlist` `{id, name}` when Spotify's context is a playlist in the DJ's index (`PlaylistsQuery::byReference`; also one of another Spotify user that the DJ follows and Flowkey read), `null` for a playlist not in their index (another Flowkey user's, or one Flowkey has not read), Liked songs, an album or no context, asked only when something plays for the bar (also for a track not in their library, an episode or a local file); `device` `{id, name, kind: computer\|phone\|speaker\|tv\|other, takesVolume, volumePercent}` whenever Spotify names one (also with `nothing` at the end of a track; `PlayerDeviceView`), `null` when nothing plays on any device. `reason` only feeds the log line `player.synced`; another one answers `400 invalid_query`. Asked once when the window gets focus back and once when a track runs out on the bar's clock (plus at most one follow-up of that end, below), never on a timer (`GetPlayerController`, composing `Playback`'s `GetPlayerHandler` with `Library`'s `LibraryTrackQuery` and `PlaylistsQuery`) |

Items are addressed by position, not by recording, because a playlist can hold the same track twice. That position is
the index's (0, 1, 2, … over the tracks); behind an other entry Spotify's is higher, so every list that numbers its
rows shows `sourcePosition` (`SourcePositions`: the tracks fill the positions the other entries leave free). The client
windows an opened playlist (2 before, 2 after, "Show all") from the full item list; the DJ's largest playlists hold a
few hundred items.

## Data

Global rows (no user) for recordings and key/BPM; every other row belongs to a user. `CamelotKey` and the BPM window
are computed in the domain and passed to SQL as parameters.

```mermaid
erDiagram
    recording ||--o{ source_reference : "known in a source as"
    recording ||--o| audio_features : has
    app_user ||--o{ source_account : "logs in as"
    app_user ||--o{ sync_run : "library reads"
    sync_run ||--o{ sync_run_playlist : "keeps its listing"
    app_user ||--o{ playlist : owns
    app_user ||--o{ liked_song : likes
    app_user ||--o{ label : defines
    app_user ||--o{ found_on : "found"
    recording ||--o{ found_on : "found"
    app_user ||--o{ bpm_correction : corrects
    recording ||--o{ bpm_correction : "corrected by"
    playlist ||--o{ playlist_item : contains
    playlist ||--o{ playlist_other_entry : "shows between its items"
    source_reference ||--o{ playlist_item : "appears as"
    source_reference ||--o{ liked_song : "appears as"
    label ||--o{ label_playlist : "fed by"
    playlist ||--o{ label_playlist : feeds

    recording {
        uuid id PK
        text title
        text_array artists
        int duration_ms
        text isrc "nullable, indexed"
        date release_date "nullable"
        text release_precision "year, month or day"
    }
    source_reference {
        text source PK "spotify, fake"
        text external_id PK
        uuid recording_id FK
    }
    audio_features {
        uuid recording_id PK
        text status "found or not_found"
        text camelot_key "nullable"
        text key_origin "the source that found it, or the sources that said no"
        numeric bpm "nullable"
        text bpm_origin "the source that found it, or the sources that said no"
        timestamptz fetched_at
    }
    audio_lookup {
        smallint id PK "always 1"
        text state "idle, queued, running or waiting"
        timestamptz resumes_at "while waiting"
        text wait_reason "source_busy or source_down, while waiting"
        timestamptz updated_at
    }
    app_user {
        uuid id PK
        text display_name "from the source's profile"
        timestamptz created_at
        timestamptz logged_out_at "in the remember-me signature"
    }
    source_account {
        uuid user_id PK
        text source PK "spotify, fake"
        text external_id "unique per source"
        bytea access_token "sealed: key id, nonce, ciphertext"
        bytea refresh_token "sealed the same way"
        timestamptz access_token_expires_at
    }
    sync_run {
        uuid id PK
        uuid user_id FK "one queued, running or waiting per user"
        text trigger "first_login, refresh or nightly"
        text state "queued, running, waiting, done or failed"
        timestamptz queued_at
        timestamptz started_at "nullable"
        timestamptz finished_at "set when done or failed"
        timestamptz resumes_at "set when waiting"
        text wait_reason "source_busy or budget, set when waiting"
        text error "set when failed"
        int listing_offset "where the next page starts in the source"
        int playlists_listed "how many the pages so far hold"
        int playlists_total "null until the listing is whole, then playlists_listed"
        int playlists_done "never above the total"
        bool liked_songs_done
        timestamptz updated_at "when it last moved"
    }
    sync_run_playlist {
        uuid sync_run_id PK "goes with its run, and when it ends"
        int n PK "place in the listing, 0 = first"
        text source
        text external_id
        text name
        text snapshot_id
        bool editable
        bool items_known
        int track_count
    }
    playlist {
        uuid id PK
        uuid user_id FK
        text source
        text external_id
        text name
        text snapshot_id
        bool editable "the DJ owns or collaborates"
        bool items_known "false for followed playlists"
        int track_count "every entry in the source, other entries too"
        bool holds_other_entries "a local file, episode or removed track: not changed"
        int source_position "place in their library (latest listing), null until a read places it"
        int version "optimistic lock"
    }
    playlist_item {
        int id PK "identity, never leaves the database"
        uuid playlist_id FK
        int position "unique per playlist, deferrable"
        text source FK
        text external_id FK
        timestamptz added_at "nullable"
    }
    playlist_other_entry {
        uuid playlist_id PK "goes with its playlist"
        int position PK "in the source, every entry counted"
        text kind "local_file, episode or unavailable"
        text name "nullable; none when unavailable"
        text made_by "nullable: artists or show"
    }
    liked_song {
        uuid user_id PK
        text source PK
        text external_id PK
        timestamptz added_at "nullable"
    }
    label {
        uuid id PK
        uuid user_id FK
        text name "unique per user, any case"
        int sort_order
        int version "optimistic lock"
    }
    label_playlist {
        int id PK "identity, like playlist_item"
        uuid label_id FK "unique with playlist_id"
        uuid playlist_id FK
    }
    found_on {
        uuid user_id PK
        uuid recording_id PK
        timestamptz found_on "only ever moves earlier"
    }
    bpm_correction {
        uuid user_id PK
        uuid recording_id PK
        float factor "0.5 or 2; no row is no correction"
        int version "optimistic lock"
    }
```

A playlist's *other entries* (`playlist_other_entry`, `OtherEntryStore`) are display rows, not items: a playlist only
holds tracks of its own source, so the `Playlist` aggregate does not know them. The index sync writes them with the
playlist, in its transaction, from the same `SourceItems` as `holds_other_entries`: rows exist exactly when the flag is
true (none while the items are closed). A playlist indexed before the table existed got a snapshot id no source hands
out (migration `Version20261216000003`), so the next library read or refresh reads it again and writes its rows.

Query outlines:

- **The DJ's source account** (`DbalSourceAccountRepository`, plain SQL so the sealing is explicit): only their
  `user_id` by `(source, external_id)` at the login, which seals new tokens and never opens the old ones; by
  `(user_id, source)` for a call to Spotify, first without a lock, and only when the access token has expired (or
  expires within a minute) again `FOR UPDATE` in a transaction of its own, re-checked, refreshed and saved: a web
  request and the worker never refresh at the same time, as a second refresh with a rotated refresh token would be
  refused. The refresh commits on its own, before the work that asked for the token: `AccessTokens` refuses to run
  inside an open transaction, so a rollback of that work cannot take a rotated refresh token with it (the index sync
  reads a playlist's items from the source before its transaction opens). Tokens are sealed by `TokenCipher`
  (XChaCha20-Poly1305, a random nonce per value, the key id in front and authenticated) with keys from
  `TOKEN_ENCRYPTION_KEYS`, never stored in the database; tokens no configured key opens are `TokensNotReadable`, which
  `AccessTokens` turns into `NotLoggedIn` (`401`): the DJ logs in again. A refresh the source refuses (`LoginRefused`:
  the refresh token is dead, or the DJ removed Flowkey's access) is `LoginNoLongerAccepted`, the `NotLoggedIn` of a
  refused login.
- **Suggestions**: `audio_features` with `status = found` and `camelot_key = ANY(:neighbours)` (the key part of index
  `audio_features_key_bpm`) → `recording`, left joined to the DJ's `bpm_correction`, filtered on the corrected BPM
  `af.bpm * coalesce(factor, 1) BETWEEN :low AND :high` (see *Corrected BPM*) → its `source_reference`s in the source
  playlist's source → the pool per reference (`PoolReferences::placesOf`: their `liked_song` rows and the
  `playlist_item`s of all their playlists, followed and read-only too); minus the recordings in the source playlist;
  left join `found_on` and the labels (`label_playlist` → `playlist_item` → `source_reference`, aggregated per
  recording). A recording under several references is picked once (`DISTINCT ON`): liked first, then the latest
  `added_at`, then the lowest external id. The label filter and the sort with its tie-breaks run in PHP
  (`Library\Domain`), on the candidates of one request (measured on the full library, 14.9k recordings: 750 for four keys and a 13 BPM window; the
  query takes 26 ms, it starts from `audio_features_key_bpm` and reaches the pool through the recording's references), so
  the matching rules are unit-tested.
- **Search in the DJ's library**: the whole pool (`PoolReferences::SUBQUERY`) in the source playlist's source →
  `source_reference` → `recording`, once each with the same reference rule → those whose title and artists hold every
  word (`position()`, so `%` and `_` are text; `SearchWords` says which words count). Both sides are folded in SQL first
  (`FoldedText`: lower case, NFD without its accents, ’ as '), the track's text once and not once per word → sorted by found on, title, id, the first 50, with the count of
  all. Only those 50 are joined to key/BPM, the DJ's correction, the labels and the playlist, so a word that nearly every track
  holds costs little more than a rare one. No search index: on a made-up library of 10,083 recordings and 19,500
  places it took 93 ms without a query, 94 ms for "e" (10,027 hits), 82 ms for two words and 98 ms for a pasted text,
  103 ms at most (2026-12-31).
- **Playlists of a track**: `playlist_item` → `source_reference` with the selected recording, grouped per playlist
  (`min(position)`, with the positions of its other entries for the source position), excluding the source playlist,
  ordered by name.
- **Playlist with items**: `playlist_item` ordered by position, joined to recording, key/BPM, found year and labels;
  its `playlist_other_entry` rows by position, which also give each item its source position.
- **Corrected BPM** (slice 14): the suggestions, the search and the playlist with items left join the DJ's `bpm_correction` and use `af.bpm * coalesce(factor, 1)`
  (`CorrectedBpm`) for what they hand out and, in the suggestions, for the BPM window; the window is then a filter
  after the `camelot_key` part of `audio_features_key_bpm`, not part of the index range (a few thousand rows at most).
- **Index status**: count of recordings in the DJ's playlists and Liked songs, and of those with `status = found`.
- **Next batch to look up** (`DbalAudioFeatureStore::missing`): the recordings in anyone's pool (every user's Liked
  songs and playlist items) without an `audio_features` row, each once, by its latest `added_at` over all of them,
  newest first, one without a date last, then by recording id, `LIMIT 20`; its reference is the one of that latest add.
  It sorts every add of a recording without a status in memory, about 85 ms per step at most (measured on 10,000
  recordings in 28,000 adds, none with a status), so it needs no index of its own. The answer goes in as one
  `INSERT … ON CONFLICT DO NOTHING`, so a step run twice stores nothing twice.
  Both origin columns hold one in every row: a value not found takes the other value's origin, a recording not found
  the names of the sources that said no (`none` when no enabled source could take it).
- **The lookup's state** (`audio_lookup`, `DoctrineAudioLookupRepository`): its one row, read anew `FOR UPDATE` by
  every queue and step (they run in php and the worker). `resumes_at` and `wait_reason` are set exactly while it is
  `waiting` for a busy or failing source (checked by the table too).
- **Found on, on sync**: `INSERT … ON CONFLICT DO UPDATE SET found_on = least(found_on.found_on, excluded.found_on)`.

Indexes beyond the keys: `source_reference(recording_id)`, `recording(isrc)`, `playlist(user_id, source,
external_id)` unique, `playlist_item(source, external_id)`, `audio_features(camelot_key, bpm)`, `source_account(source,
external_id)` unique, `sync_run(user_id) WHERE state IN ('queued', 'running', 'waiting')` unique (`sync_run_active`: a
second queue is a no-op, `INSERT … ON CONFLICT DO NOTHING`), `sync_run(user_id, queued_at)` (`sync_run_user_queued`:
the DJ's latest read). A queued or running read whose `updated_at` is more than 10 minutes old, or a waiting one whose
`resumes_at` is, has stalled (its worker died and its message is gone: longer than a step and than the transport's 5-minute
`redeliver_timeout`); the next request to queue one marks it `failed` with `error = stalled` and queues a new one in the
same transaction.

`messenger_messages` is Messenger's own table for the Doctrine transport (migration `Version20261215000002`,
`auto_setup` off); the worker reads queues `library_reads` and `audio_lookups` from it. `cache_items` is the table of Symfony's `doctrine_dbal` cache
adapter (migration `Version20261219000001`, the adapter's own columns), for the pool `spotify.block_cache`: one row
holding the moment the last block ends (`SpotifyBlock`); once it has passed the adapter no longer hands it out (it
filters expired rows on read), and the row stays until the next block replaces it. On fakes the pool
`fake_player.cache` adds a row per user who played something (`FakePlayer`), until the demo's reset clears them. A `sync_run` row is the `LibraryRead` aggregate;
`sync_run_playlist` is its listing while it runs (plain SQL, `DbalLibraryReadListing`): what `SourcePlaylist` holds,
by place, written page by page and deleted when the run ends. `source_call` holds one row per call to the music source
(`called_at`, indexed; migration `Version20261219000005`, plain SQL in `DbalSourceCalls`): the rolling 24-hour window
of `CallBudget`, shared by `php` and `worker`; each call deletes what left the window, so it holds about a day of calls.

## Flow

The main path: insert the candidate below the selected track. Remove, move and refresh follow the same shape.

```mermaid
sequenceDiagram
    autonumber
    actor DJ
    participant Web as web (Angular)
    participant Api as InsertTrack controller
    participant Bus as CommandBus
    participant Handler as InsertTrackHandler
    participant Repo as PlaylistRepository
    participant Source as MusicSource (Fake or Spotify)

    DJ->>Web: click "+ Insert here" below the selected track
    Web->>Api: POST /api/commands/insert-track {playlistId, snapshotId, position, source, reference}
    Api->>Bus: dispatch(InsertTrack)
    Bus->>Handler: InsertTrack
    Note over Handler: holds the playlist's lock (PlaylistLock) until the answer
    Handler->>Repo: get(playlistId)
    Repo-->>Handler: Playlist with items and snapshot id
    Handler->>Handler: Playlist.assertCanInsert(position, reference, expected snapshot)
    alt snapshot differs, not editable or other entries
        Handler-->>Web: 409 playlist_changed / playlist_not_editable / playlist_holds_other_entries
    else allowed
        Handler->>Source: items(playlist ref) (PlaylistIndexSync.ensureCurrent)
        opt the source's items differ from the index, also a second later
            Handler->>Source: snapshotOf and items (PlaylistIndexSync.syncOne)
            Handler->>Repo: save(playlist as the source has it)
            Handler-->>Web: 409 playlist_changed
        end
        Handler->>Source: insert(playlist ref, position, track ref)
        alt source refuses
            Handler->>Source: snapshotOf and items (PlaylistIndexSync.syncOne)
            Handler->>Repo: save(playlist as the source has it)
            Handler-->>Web: 409 change_refused
        else done
            Source-->>Handler: new snapshot id
            Handler->>Handler: Playlist.inserted(position, reference, now, new snapshot)
            Handler->>Repo: save(playlist), update found on
            Handler-->>Web: 204
        end
    end
    Web->>Api: GET /api/playlists/{id}
    Web->>DJ: inserted track is selected, opened playlist stays open around it
```

The source is changed first and the index second: if saving fails after the source changed, the next refresh sees
other items and reloads. A change holds its playlist's lock (`PlaylistLock`: a PostgreSQL advisory lock on the
playlist id, held by the connection) from loading the playlist to saving it, so a second change to the same playlist (a
double click, another tab, a retry) waits, then checks against the playlist as the first left it: its expected snapshot
id answers `409 playlist_changed` instead of changing Spotify twice. The lock is no transaction, because what the
change writes meanwhile (a reload, refreshed tokens) must stay when it fails. The
check before the write costs one read of the items (0.2–0.4 s on Spotify); a change the DJ makes in Spotify between that
read and the write is not seen, accepted for one DJ on their own set. A reload of one playlist (`syncOne`) reads its
snapshot id and items only, not the DJ's whole list of playlists: its name and editable flag follow at the next library
read.

**Creating a playlist** (`CreatePlaylistHandler`): the source first, then the index.

```mermaid
sequenceDiagram
    autonumber
    actor DJ
    participant Web as NewPlaylistComponent
    participant Handler as CreatePlaylistHandler
    participant DB
    participant Source as MusicSource (Fake or Spotify)

    DJ->>Web: "New playlist", a name, "Create"
    Web->>Handler: POST /api/commands/create-playlist {playlistId made by the web app, name}
    Handler->>DB: lock: one at a time adds a playlist to their index (PlaylistLock.adding)
    alt their index has this playlistId already (a double submit, a retry after 204 got lost)
        Handler-->>Web: 204
    else
        Handler->>Handler: new PlaylistName(name)
        Handler->>Source: create(name)
        Source-->>Handler: its reference and snapshot id
        Handler->>DB: save Playlist.createdEmpty(...)
        Handler-->>Web: 204
    end
    Web->>DJ: /set/<playlistId>: "Pick a first track"
```

A library read can list the new playlist before the index has it. So `PlaylistIndexSync` takes the same lock before it adds
any playlist, and looks again: by then the playlist is there under the id the DJ's screen knows, and the read leaves it
as it is. Without the lock one of the two would break on the unique reference: the DJ's create after Spotify had made
the playlist, or the read. The lock is per user and held during one call to the source; the read holds it only to write.
One id gives one playlist when the answer is lost between the browser and the API. It does not when it is lost between
the API and Spotify (the 10 s timeout, a 5xx, an answer without `id` or `snapshot_id`) or when we crash before the index
is saved: the playlist may be in Spotify then, the next library read adds it, and a retry makes a second one (accepted).
So the dialog says to look in Spotify before the DJ tries again, after a 5xx and without an answer. It does not after a
4xx or a `503` that names a `retryAt` (Spotify's rate limit): nothing was made then. The playlist has no
`source_position` until the next read, so under "All playlists" it comes last. On Spotify it is public: Spotify ignores
`public: false` (`docs/plans/archive/ui-refresh/spike.md`), so the adapter sends the name only and the dialog says so.

**The web app's shell** (`App`). Every screen after login is one frame as high as the window: the test-data banner, the
sidebar beside the screen, the player bar. The page itself does not scroll: the sidebar's list does, the set screen's two
columns each do, and any other screen scrolls in `main`. So a track far down a long playlist, its matches and the DJ's
other playlists are in view together. The login screen is
`bare` (`app.routes.ts`): only itself and the links of `SourceFooterComponent`.

```mermaid
flowchart TB
    App --> Sidebar[SidebarComponent<br/>Labels, Log out, source links]
    App --> State[SidebarState<br/>whole, collapsed, over the page]
    Sidebar --> State
    State --> Screen[Screen<br/>narrow or wide]
    Sidebar --> New[NewPlaylistComponent<br/>the dialog]
    Sidebar --> Nav[PlaylistNavComponent<br/>search, Recent, all playlists]
    Sidebar --> Status[LibraryStatusComponent<br/>key/BPM count, read progress, Refresh]
    Nav --> Pages[PlaylistPages]
    Nav --> Recent[RecentPlaylists]
    Status --> Index[IndexStore]
    App --> Home[HomePageComponent, /]
    Home --> Recent
    App --> SetPage[SetPageComponent, /set/:playlistId<br/>which column a narrow screen shows]
    SetPage --> Screen
    SetPage --> Store[SetStore]
    SetPage --> Search[LibrarySearchComponent<br/>mode Search, and Pick a first track]
    Search --> SearchStore[LibrarySearchStore]
    Search --> Store
    Store --> Recent
    App --> Labels[LabelsPageComponent, /labels]
    App --> Bar[PlayerBarComponent]
```

`RecentPlaylists` holds the ten playlists the DJ opened last: the ids in this browser's storage, their names and track
counts read from the API (`?ids=`) whenever one is opened or changes, and when a library read ends. The sidebar shows the first four. `/` goes on to the first of them that is still the DJ's;
without one it says to pick a playlist or make one. The track counts under "All playlists" can lag until that list loads again; the
open playlist is under "Recent" too, where they are right.

`NewPlaylistComponent` makes the id once each time its dialog opens. Its dialog is the browser's own (`<dialog>`,
`showModal`): that keeps the focus inside, closes on Escape and gives the focus back. The DJ can close it while the playlist is
being made; then the playlist comes in their lists but does not open, and when it fails the sidebar says so under the button (`MissedPlaylistComponent`; above the player bar while the sidebar does not show all of it), and the dialog when it is open again. The page behind it takes no click until at least 600 ms after "Create", so a double-click
ends on the dialog. After a create the sidebar reads its list again (`PlaylistNavComponent.playlistCreated`).

**Collapsed, and narrow screens.** `Screen` says whether the window is under 1000px, by the same media query as the styles. The
styles do the layout; the code only what they cannot: the focus, what is inert, and what to scroll to. `SidebarState` holds how the sidebar shows:

- *Wide*: beside the page, whole or collapsed to its icons, which `localStorage` keeps (`flowkey.sidebar-collapsed`); a browser that stores nothing
  has it until the DJ leaves. Collapsed hides the rest with CSS, so the DJ's search in it stays.
- *Narrow*: closed, or open over the page. `App` has the menu button that opens it, on top of `main`. While it is open the banner, `main` and the player bar are
  `inert`; the focus goes into the sidebar and back to that button. It closes when the DJ opens a playlist or Labels, logs out, presses Escape (unless that was
  for something in it: `defaultPrevented`, or its dialog) or clicks beside it, and when the screen gets wide. Closed it is `visibility: hidden`, not `display: none`: a dialog that is
  open in it stays in sight when a tablet is turned.

On a narrow screen `SetPageComponent.view` says which column shows. Both are always there, in the same place, and the one that does not show is
`visibility: hidden`: it keeps its scroll position, its search and its opened playlist, also across a change of width.

- *A pick* (`picked` of `SuggestionsComponent`, `PlaylistsModeComponent` and `LibrarySearchComponent`; not `played`) goes to the playlist, when the DJ may change it. The insert slots scroll to
  the middle and the focus goes to the selected track. Found in Search without a selected track, a line above the playlist asks for one (`SetStore.needsPlace`).
- *The second tap of a double-tap* would land on what took the place of the first: a slot, "×", play. So the shield of the first track (below) is over the columns for 600 ms after a pick,
  and slots that come into view wait their 400 ms again, also when they were there since the DJ played the track. The sidebar takes no click for its first 350 ms, and what is
  behind it none for half a second after it closed.
- *Enter that the DJ holds* clicks again and again. `IgnoreHeldEnterDirective` ignores that on the rows of the source playlist, where it would drop the pick that brought the DJ there, and on the
  buttons that open, close and collapse the sidebar.
- *What went wrong with the playlist* (`PlaylistAlertsComponent`) shows above the matches too, while those have the screen.

**An empty playlist** (`SetStore.empty`: no items and no other entries, and its items are known). One the DJ may change shows
"Pick a first track" in place of the matches: `LibrarySearchComponent` again, but `SetPageComponent` sends a pick to
`SetStore.insertFirst`, which inserts it at position 0, selects it and goes to mode Suggestions; playing a found track only
plays it. A read-only one only says that it is empty. The found tracks give way to the matches at the same place, so while the first track is
on its way, and for 600 ms after the pick and after the answer, a shield over the two columns takes the clicks: the second click of a
double-click does nothing. The focus was on the found track; it goes on to the new row, or, on a narrow screen, where the matches show, to the switch. Removing the last track leads back here.

**The modes of the set screen** (`SetStore.mode`). Suggestions and Playlists are about the selected track, so selecting
another one loads them again and drops the candidate. Search (`LibrarySearchComponent`) is about the DJ's whole library: it works
before the DJ selects a track too, and there the candidate stays when the DJ selects one, so the DJ can find a track first and then
the place for it. So there a click on a row can put the insert slots under the pointer, as picking a candidate can in any
mode; the second click of a double-click must not insert. `SourcePlaylistComponent` therefore lets slots that just came or
moved take no click for 400 ms (`aria-disabled`, no other look), nor the second click of a slower double-click. After an insert or a removal other rows
stand under the pointer, so the list takes no click for 600 ms from the moment it shows them; the keyboard does not wait. After an insert
the candidate goes, unless the DJ picked another one meanwhile. What it finds is `LibrarySearchStore`'s, one per search: it waits 200 ms after the DJ's last key, and only
the answer to the latest search counts. It searches again whenever the source playlist on screen is another
version (`SetStore.version`: an insert, a removal, a refresh, a corrected BPM; not a move, which changes nothing about what is in it), so "in set" stays right. The component only reports what the DJ picks; `SetPageComponent` makes it the
candidate, and the insert is the one of the other modes. Leaving the mode forgets the query.

**Moving a track** (US13). The DJ drags a row by its handle (Angular CDK, `@angular/cdk/drag-drop`) or shows the track
at another place with the arrow keys on the handle and moves it with Enter. `SetStore` keeps two lists apart: the
playlist as the API gave it, and what the page shows (`playlist`, `selected`: computed from it and the move, `withMove`
in `moving.ts`). Positions the page hands to the store are the shown ones; the store turns them into the API's.

- *Preview* (`previewMove`): on screen only. `cancelMove` (Escape, leaving the handle) puts the track back.
- *Move* (`move`): the new order shows at once and every change waits (`changing`) for the answer; then the playlist is read
  again. The selected track, the candidate and the list on the right stay, and no matches load: it is the same track at
  another place. A refusal shows the source's order again with its message. A move to its own place sends nothing.
- *A refresh or library read asked for or answered meanwhile* is held until the drag, preview or change is over (`held`), so the list never
  changes under the DJ's finger; so it is during an insert and a remove. A refresh is dropped then when the change was made or refused
  as `playlist_changed` or `change_refused`: the API compared the playlist with Spotify itself. A move waits for a read that is already on
  its way, and sends the snapshot id that one brings.
- *A held read that found another list* makes the one on screen `outdated`: no change is sent on it, as the API would have the new list
  already and could not tell (Spotify hands out a cached snapshot id for up to a minute). The store refuses it itself as `playlist_changed` and shows the new list.
- *After a refused change* the selected track is looked up in the new list (`follow`), nearest to where it was, and its matches load again; when it is gone,
  nothing is selected. A library read after it keeps the message and the candidate.
- *Rows* are tracked by a key that goes along with the item (`rowKeys` in `playlist-rows.ts`), not by position or reference (a track can be in the playlist
  twice): the moved row keeps its element, and its handle the focus.
- *The insert slots* are inside the row of the selected track, so they go along with it and a drop position counts tracks only.
- *A drop that counts for nothing* (`cancelMove`): a cancelled touch, a window that got another width since the drag started (the DJ turned the screen: the CDK still counts with the old
  places of the rows), a list that went out of sight.
- *At an edge of the list* the DJ scrolls it while the DJ drags (`edgeScroll` in `moving.ts`): within 40px inside it. The CDK's own does that within 5% of the list's height, some 12px on a phone on its side.

**The look** (`docs/design.md`): tokens in `web/src/styles.css`; a key shows through `KeyComponent` everywhere, on the colour
`keyColour` computes from its Camelot code (`web/src/app/key/`), nothing comes from the server for it. The font is a file of
the app (`web/public/fonts/`), so the page asks no other host.

The player bar's state is the client's: after `play` (or `resume`) it counts the progress itself and freezes on
`blur` and `visibilitychange`. Play on a paused bar sends `resume`, so Spotify goes on in its own context; on a stopped
or ended bar it sends `play` with the track from 0:00 (`PlayerStore.toggle`). On focus it sends `refresh-source-playlist` and asks Spotify once what plays (`PlayerStore.sync`,
below), and once more when a track runs out on its clock (with at most one follow-up for that end); never on a timer. `refresh-source-playlist` answers `204` whether or not the playlist changed (`404 unknown_playlist`); the web then
reads `GET /api/playlists/{id}` and changes nothing on screen when it is the version it shows: the same snapshot id,
tracks, other entries and editable flag (`sameVersion` in `SetStore`; the snapshot id alone can be a minute old on Spotify).
The source playlist and an opened playlist show their items and other entries in Spotify's order (`playlistRows`,
`web/src/app/set/playlist-rows.ts`), numbered by `sourcePosition`; an opened playlist's window counts tracks and keeps
the other entries between them (`playlistWindow`). `refresh-index` answers
`204` once the read is queued; the sidebar asks `GET /api/sync` until it is done (every 2 s, rarely while it waits: `readPollMs`), showing the playlists listed
so far while the read lists them, then the playlists read of all (`IndexStore.read`), or, while Spotify asks the read to wait, when it goes on (`waitingText`, the DJ's local
time rounded up to the minute, with the date when not today), then reads `GET /api/index` (`{tracks, withKeyAndBpm, lookup}`),
and again every minute while `lookup` says that key and BPM are looked up or wait for their source (`LOOKUP_POLL_MS`): the count in the sidebar moves with it.
When the app loads, once the DJ is known (`App`; never on the login screen), `IndexStore.load()` asks `GET /api/sync`
too and follows a read that is queued, running or waiting the same way: their first read after their first login (the DJ
lands in Flowkey at once; there is no waiting screen), or their refresh after a reload. A read that failed, then or
before the DJ came, shows "Reading your library did not work." in the sidebar, and the Refresh button says "Try again"
(it queues a read, which takes over a stalled one). While a read runs, the sidebar loads its first page again when
`playlistsDone` has moved (`PlaylistPages`, at most every 10 s, not while the DJ searches or has loaded more than the
first page), so it fills as their playlists are read; once the read has ended it loads every page the DJ had loaded
again, and "Recent" too, as the sidebar never closes. A read that ends `failed` / `login_required`, or that had ended so
when the app loads, sends the DJ to the login screen (`waitsForLogin`), as a
`401 not_logged_in` on any request does (`notLoggedInInterceptor`); their next login reads again. The login screen asks
nothing itself, so it cannot send the DJ there again. While that status says none of the DJ's tracks has a key and BPM
(`withKeyAndBpm = 0`: none looked up yet, or no source turned on), `IndexStore.noKeyOrBpm` is true: mode
Suggestions shows a notice instead of the selected track's matches and `SetStore` asks for no suggestions; once a refresh brings key and
BPM, it selects the track again and loads them. A single track without key or BPM gets a notice of its own, by its
`keyBpmStatus`: not looked up yet (`pending`), or not found.

**Back in Flowkey: the bar asks Spotify what plays** (follow-up player sync). Losing focus freezes the bar; when the
window gets focus back, `PlayerStore.sync('focus')` shows the frozen look with "Checking Spotify…" (`checking`) and
asks once. The answer applies: `playing` starts the bar's clock at `positionMs` from the moment the answer came,
`paused` holds there ("Paused"), `nothing` or a failed request (not shown as an error) stops the bar at 0:00 with its
track, and an ended bar stays ended. A focus change while the question is out drops its answer (the bar goes back to
how focus left it). Only a change of focus asks: not the start of the app, never a timer. The synced track plays on in
the playlist of the DJ's Spotify plays it from (`playlist`: its `playlistId`, so play after the end plays in it again),
and the bar shows "from <name>" under the artist line: a link to `/set/<id>?select=<source>:<reference>` (without
`select` for an episode or a local file, which has no reference). The set page
(`SetStore.open(id, select)`, `selectReference`) selects the first position of that track once the playlist is there,
then drops `select` from the URL; nothing opens on its own. Another playlist than the open one gets a new set screen
(`ParamsRouteReuseStrategy`: Angular would keep the screen and only change its `playlistId`); on the open one the page
stays and only selects. A track that is not in the DJ's library (`track.inLibrary: false`: `SourceTrack` in the web,
`PlayTrack` a union on `inLibrary`) shows Spotify's title and artists and "Not in your library" in place of key and
BPM, and a heart that adds it to the DJ's Liked songs (`PlayerStore.like`, `POST /api/commands/like-track`). Then the bar
says "Added to your Liked songs" and the sidebar's count is asked again; key and BPM come with Spotify's next answer, as
the bar asks Spotify nothing extra for it. Play, pause, ±10 and the progress work, a BPM correction does not touch it, and nothing in the set screen takes it
as a candidate or for labels (the bar's track never feeds those). An episode or a local file has no reference: once
stopped or ended its play button is disabled (`PlayerStore.canToggle`), and a `no_active_device` refusal comes without
the "Open … in Spotify" link. An answer that names the device it plays on replaces the bar's (`PlayerStore.device`);
one that names none (nothing plays, or a failed request) keeps it, as does an answer to a question asked before the DJ
chose a device (the later news; its track still applies). The device button on the right of the bar
(`DeviceMenuComponent`) shows its kind and is labelled "Play on: <name>". Opening its menu asks `GET
/api/player/devices` once (`PlayerStore.loadDevices`; only the last opening's answer shows, and it corrects a stale
name), with "Play on" and a status (`role="status"`) until the list is in, then the list as a `menu`; a device that
takes no commands is `aria-disabled`, still reachable by the arrows, and choosing it does nothing. Choosing another
device sends `play-on` (`PlayerStore.playOn`, one command at a time as the others, without dropping a question on its
way: it does not change what plays), and the bar shows that device.
The button is disabled, and an open menu closes, while the bar is frozen; pinned before anything was played it stays
enabled, so the DJ can choose where the first play goes. Next to it the volume button (`VolumePopupComponent`, labelled
"Volume <n>%") opens a vertical slider at the device's volume; the number follows the DJ's hand while the DJ drags, and
`set-volume` goes when the DJ lets go (the change event; `PlayerStore.setVolume`, without dropping a question on its
way). The newest wins: while a volume or another command is on its way only the last volume the DJ set waits, and goes
once that one is answered (the arrows let go at every press); the thumb stays where the DJ put it until then. Accepted,
the bar's device (by id) holds the new volume; refused, the slider goes back to the device's volume, and a
`volume_not_allowed` marks the device as setting its own volume, so the button greys at once. When the slider closes
by itself with the focus in it (the device came to set its own volume), the focus goes to the device button. A newer answer naming another volume moves the slider, not while the DJ drags; an answer to a question
asked before an accepted volume (or play-on) keeps the device as the DJ set it. On a device that sets its own volume the
button is greyed (titled "This device sets its own volume") but opens a note in place of the slider, "This device sets
its own volume. Change it on the device.", as a phone shows no title. Disabled, and closed, while Spotify named no
device and while the bar is frozen; closed when the device comes to take a volume or to set its own.

```mermaid
sequenceDiagram
    participant Bar as Player bar (PlayerStore)
    participant Api as GetPlayerController
    participant Player as Player port (SpotifyPlayer, FakePlayer)
    participant Spotify
    participant Lib as Library (LibraryTrackQuery, PlaylistsQuery)
    Bar->>Bar: focus back: "Checking Spotify…" (frozen look)
    Bar->>Api: GET /api/player?reason=focus
    Api->>Player: now() (GetPlayerHandler)
    Player->>Spotify: GET me/player
    Spotify-->>Player: item, progress_ms, is_playing, context (or 204)
    Player-->>Api: NowPlaying in source terms, or null
    Api->>Lib: byReference(user, source, id) of the track and of the context's playlist
    Lib-->>Api: the DJ's view of the track and their playlist's id and name, each null when not theirs
    Note over Api: a track not in their library: Spotify's title, artists, duration (inLibrary false)
    Api->>Api: log player.synced
    Api-->>Bar: state, positionMs, track, playlist, device
    Bar->>Bar: playing or paused at positionMs, the local clock counts on
```

**The end of a track** (follow-up player sync). When the bar's clock reaches the duration, the bar is `ended` ("Played
to its end", the restart button) and `PlayerStore.sync('track_end')` asks once, with `reason=track_end`; the ended look
stays meanwhile (no `checking`), so a track Spotify did not go on from does not flicker. An answer with another track,
playing or paused (also one not in the DJ's library), applies as on focus and forgets an error about the track that ran
out; a failed request leaves the bar ended (an earlier error stays). The bar's clock runs ahead of Spotify
(it starts when the play is sent; Spotify starts after the round trip and its own start-up), and Spotify can report the
next track a few seconds late. So it may still name the same track (same reference and title) with at most 5 s left or
paused, or `nothing`: the bar then stays ended and asks once more when the time left and 3 s have passed (`BEHIND_MS`, `AFTER_ITS_END_MS`): one follow-up per end, which
belongs to the same end, not a timer; its answer applies by the same rules, except that such an answer again leaves the bar ended. The same track with more than 5 s left (repeat, a restart) plays on at Spotify's
position. Focus going while the question is out, or while the follow-up waits, drops it, as
does a command Spotify accepts meanwhile (play on the ended bar: the later news). A seek sent before the end and
accepted after it plays on from its position.

`FakePlayer` keeps what it was told per user (`FakePlayerState`: the track, the playlist, where it was and when,
playing or paused, the device it plays on, the laptop's volume) in its own cache pool, `fake_player.cache` (`doctrine_dbal`, table `cache_items`, shared by `php`
and the `worker`, where the demo's nightly reset runs), because previews and the demo ask it across requests; its
position counts on with Symfony's clock, and `resume` plays on from where it paused. It is stored as a plain array with a version, as it outlives deploys: an
entry of another version reads as nothing played. It names what plays
as the fake source does: title, artists and duration from the fake source's catalog (`FakeCatalog`, handed to
`FakePlayer` as a closure in `services.yaml`, so Playback names nothing of Library), also for a track that is not, or no
longer, in the DJ's library (one the DJ removed after the DJ played it); a reference the catalog does not hold has no
name and duration 0. For a track of the DJ's the controller shows the library's view; at or past the shown track's
duration the controller answers `nothing`, so the fake stops at the end of the track (Spotify would go on with the next)
and the bar's two questions at the end leave it ended. It has three fixed devices: "Fake laptop" (computer, takes a volume,
where it plays until the DJ chooses another), "Fake phone" (sets its own volume) and "Fake TV" (takes no commands:
play-on refuses it as `UnknownDevice`); play-on moves the state to another device, also before anything was played, so
the next play goes there. The laptop keeps the volume the DJ sets (in the state, from 70); on the phone the volume is
refused as `VolumeNotAllowed`, as Spotify refuses it. Without an active device (`FAKE_PLAYER_ACTIVE_DEVICE=false`) it
lists none. The demo's reset clears the pool (`DemoReset`, `FakePlayer::forgetAll`).

**Login and the first read** (on fakes; with Spotify `GET /api/auth/login` sends the DJ to Spotify's authorize page,
which sends the DJ back to the callback with a code, and `LogIn` exchanges it and reads their profile there):

```mermaid
sequenceDiagram
    autonumber
    actor DJ
    participant Web as web (Angular)
    participant Auth as auth (LoginController, CallbackAuthenticator)
    participant Account as Account (LogIn)
    participant Library as Library (QueueLibraryRead)
    participant DB as db
    participant Worker as worker (ReadLibraryHandler)

    DJ->>Web: opens Flowkey
    Web->>Auth: GET /api/me (sessionGuard)
    Auth-->>Web: 401 not_logged_in
    Web->>DJ: /login
    DJ->>Auth: GET /api/auth/login
    Auth->>DJ: 302 /api/auth/callback?code=fake:fake-dj&state (fake identity)
    DJ->>Auth: GET /api/auth/callback
    Auth->>Account: LogIn(code, verifier): exchange, profile
    Account->>DB: app_user + source_account, tokens sealed
    Auth->>Library: QueueLibraryRead(user, first_login)
    Library->>DB: sync_run queued + ReadLibrary in messenger_messages (one transaction)
    Auth->>DJ: 302 / with session and remember-me cookie
    Web->>Auth: GET /api/me
    Auth-->>Web: their name
    Web->>DJ: Flowkey at once, the sidebar says how far the read is
    loop a step of about a minute, until their library is read
        Worker->>DB: ReadLibrary(runId), acting user = theirs, run running
        opt the listing is not whole yet
            Worker->>Worker: PlaylistIndexSync.readStep: playlistPage(listing_offset), a page per call, until the deadline
            Worker->>DB: each page into sync_run_playlist + listing_offset, playlists_listed (one transaction, the run locked), the last sets playlists_total
        end
        Note over Worker,DB: once the listing is whole, the same step goes on reading
        Worker->>DB: the kept listing from playlists_done on
        Worker->>Worker: PlaylistIndexSync.readStep: changed playlists until the deadline
        Worker->>DB: each playlist's source_position + playlists_done after each playlist
        alt Spotify asks to wait longer than a minute (Retry-After), or the reads' daily budget is used
            Worker->>DB: run waiting until resumes_at (wait_reason source_busy or budget) + the next ReadLibrary(runId) delayed until then (one transaction)
        else
            Worker->>DB: the next ReadLibrary(runId)
        end
    end
    Worker->>Worker: last step: Liked songs, queue the key/BPM lookup (AudioLookupQueue)
    Worker->>DB: run done, its listing deleted
    loop every 2 s while it runs (once a minute while it waits)
        Web->>Auth: GET /api/sync
        Web->>Library: GET /api/playlists (first page again when playlists_done moved, at most every 10 s)
    end
    Web->>DJ: the sidebar says nothing more and shows the first 20 of all
```

A read Spotify asks to wait longer than a minute is not failed: it waits (`waiting`, `resumes_at`) and its next step
comes at that moment, logged as `library_read.waiting`; so does a read whose daily budget is used, until enough calls
have left the 24-hour window (`wait_reason` `budget`). A failed read is marked `failed` with `error = source_busy`
(the source stayed busy after three waits of at most a minute) or `source_error` and logged; the message is not retried (`max_retries: 0`), "Try again" or "Refresh" queues a new one,
which skips the playlists already read. A read the source stops because it no longer accepts the DJ's login
(`LoginNoLongerAccepted`) is marked `failed` with `error = login_required`, without an error for Messenger; any
other `NotLoggedIn` (nobody acting) is a programming error and fails as `source_error`.

The key/BPM lookup after a read, one step per message on the worker's queue `audio_lookups`:

```mermaid
sequenceDiagram
    participant Q as AudioLookupQueue (end of a read, a reload)
    participant H as LookUpAudioFeaturesHandler (worker)
    participant R as AudioLookupRepository
    participant S as AudioFeatureStore
    participant C as AudioFeatureChain
    participant F as FakeAudioSource
    participant D as DeezerPreviewSource
    participant Z as Deezer
    participant A as analyser
    Q->>R: get (locked), idle to queued, save, LookUpAudioFeatures (one transaction)
    loop one step per message
        H->>R: get (locked), a left-over step (idle) or an early one (waits still) ends here
        H->>S: missing(20)
        alt none missing
            H->>R: done (idle)
        else a batch
            H->>R: started (running)
            H->>C: lookup(batch)
            C->>F: lookup(the recordings it can take, in its batches)
            F-->>C: SourceAnswer (found, not found)
            C->>D: lookup(those with an ISRC or artist and title, still missing a value)
            loop each recording, one at a time, until Deezer or the analyser is busy or down
                D->>Z: GET /track/isrc:{isrc}
                opt no ISRC, or no track with a preview for it
                    D->>Z: GET /search?q= artist and title (a hit with our artist and title, within 3 s)
                end
                D->>Z: GET the preview (calls 200 ms apart)
                D->>A: POST /analyse (the bytes, in memory)
                A-->>D: key and BPM, or 422 (not found)
            end
            D-->>C: SourceAnswer (found, not found, stopped)
            C-->>H: LookupAnswer (found with an origin per value, not found, stopped)
            alt every recording answered
                H->>S: save(answer) + the next LookUpAudioFeatures (one transaction)
            else a source stopped
                H->>S: save(answer) + waiting until its moment + the next LookUpAudioFeatures delayed until then (one transaction)
            end
        end
    end
    Note over H,R: when anything in a step fails, the lookup is idle again and the error goes to Messenger
```

## Debugging & observability

- Request id (`X-Request-Id`, taken from the request or generated) in every response, error body and log line.
- Monolog JSON to stderr; a Messenger middleware logs each command: name, payload (a property marked `#[NotLogged]` as
  "(not logged)": the name of a playlist the DJ makes is their text), duration, outcome (`queued` when it went to the worker's transport). The worker logs `index.playlists_listed` per page of the listing (`offset`,
  `count`, `total` as the source says, `ms`), `library_read.step` per step (read id, user, playlists done of
  all, Liked songs), `library_read.done` (read id, user, trigger, playlists, seconds), `library_read.failed` or
  `library_read.login_required`, `library_read.waiting` (warning: read id, user, `resumes_at`, `reason`: `source_busy` when
  Spotify asks it to wait longer than a minute, `budget` when the reads' daily budget is used), `library_read.gone` (info: the read was deleted while its step was queued, as the
  purge of fake data does), and `index.source_busy` per wait inside a step; `make worker-logs` follows it. On the
  demo it logs the nightly reset as `command handled` for `ResetDemo` and `demo.reset` (`playlists`). Each step of the
  key/BPM lookup logs `audio_lookup.step` (`batch`, `found`, `not_found`, `ms`), its end `audio_lookup.done`, and a
  step that came while it was idle `audio_lookup.left_over_step`. A lookup that starts to wait logs
  `audio_lookup.waiting` (warning: `source`, `reason`, `resumes_at`), a step that came before that moment
  `audio_lookup.early_step`; `select state, resumes_at, wait_reason, updated_at from audio_lookup` shows
  where it is. `deezer_preview` logs one line per recording: `deezer_preview.analysed` (recording, ISRC,
  `deezer_track`, `analysis`, key, BPM) or `deezer_preview.not_found` (`why`: no preview on Deezer, Deezer refused
  the preview, the analyser cannot analyse it, or found neither key nor BPM), and before it
  `deezer_preview.searched` when it searched by artist and title (`artist`, `title`, `duration_ms`, `hits`, `matched`,
  `matched_title`); a Deezer refusal is logged whole as `deezer.refused` (warning: URL, status, headers, body; audio left
  out), and what stopped a batch, with the recording it stopped at, as `deezer_preview.stopped` (warning: `why`,
  `retry_at`). The analyser logs one JSON line per analysis
  to its stderr (`analyser.analysed` or `analyser.refused`, with the `X-Request-Id` Flowkey sends, the `analysis` id
  of the source's line, `ms`, key and BPM or the error); `make analyser-logs`
  follows it. `make analyse ISRC=…` (or `TRACK="<artist> - <title>"`) runs one recording of the library through `deezer_preview` and prints the answer
  without storing it; `select key_origin, count(*) from audio_features group by 1` shows how far the lookup got.
- The fake adapters log every call at `info` (`fake_source.insert`, `fake_player.play`), so a session shows what
  Spotify would have received. Every `GET /api/player` logs `player.synced` with what Spotify played, whatever the bar
  is answered (`reason`; `state`: `playing`, `paused` or `nothing` as Spotify reports it; `in_library`: null when
  nothing plays; `context`: `playlist` when it plays from a playlist, `other` from another context such as an album or
  the DJ's Liked songs, `none` on its own or when nothing plays; `device_kind`: the kind of device it plays on, null
  when Spotify names none), one line per question: the success metric of the player sync counts them. Every `GET
  /api/player/devices` logs `player.devices` (`count`, `taking_commands`, `active_kind`), every accepted play-on
  `player.transferred` (`device`: the source's id of it), every accepted volume `player.volume` (`percent`). The Spotify adapter logs every call as `spotify.call` (method, path with ids and query,
  status, `duration_ms`, on a `429` or `5xx` Spotify's `retry_after` in seconds when it sends them); never a token, title
  or name. A block logs `spotify.blocked` (`until`, `seconds`, `default`: true for the 30 s of a `429` without a wait,
  `calls_in_window`: the calls Flowkey sent in the last 24 hours, so Spotify's daily quota) once, and each call it holds back `spotify.call_skipped` (`call`,
  `blocked_until`). A library read's call held back at the ceiling logs `read_budget.full` (`call`, `calls_in_window`,
  `ceiling`, `room_at`); a count that failed `read_budget.count_failed` (warning).
- Xdebug in trigger mode, on by default in dev; how to debug is in `docs/debugging.md`.
- A problem is reproduced locally on the made-up library: `make fixtures` starts the fake source over with it (the same
  library from its fixed seed every time) and reads it for Test DJ. On
  the VPS, `compose-deploy logs flowkey <branch>` (`main` for the DJ's) with the request id from the error message finds
  the request.

## External

At runtime the host nginx of compose-deploy on the VPS, without basic auth. CI needs the
repository variables `DEPLOY_SSH_HOST` and `DEPLOY_SSH_KNOWN_HOSTS` and the secret `DEPLOY_SSH_KEY` (a key that may
only run `compose-deploy ssh`), `docs/external/README.md`. The Spotify app in Spotify's developer dashboard holds the redirect
URI of `main` and the tester list (Development Mode: at most 5), `docs/external/README.md`. At runtime Flowkey
calls Deezer's public API (no key: `api.deezer.com` and the preview's CDN) wherever `FLOWKEY_AUDIO_SOURCES` names
`deezer_preview` (meant for `main`), paced at a call per 200 ms (`DEEZER_CALL_INTERVAL_MS`), and otherwise no
third-party API but Spotify on `main`: the accounts service (`accounts.spotify.com`, the login with PKCE and the token
refresh) and the Web API (`api.spotify.com/v1`), through the scoped HTTP clients `spotify.accounts` and `spotify.api`;
the test container's HTTP transport refuses every request, so no test reaches them. On the VPS only `main` and the
demo have their own settings file (the demo's `flowkey--demo.env`: `FLOWKEY_DEMO=true`, `FLOWKEY_COOKIE_SECURE=true`
and a fixed `APP_SECRET`; `main`'s `flowkey--main.env`: `FLOWKEY_SOURCE`, `FLOWKEY_COOKIE_SECURE`, `APP_SECRET`, the key of the
remember-me cookie, `SPOTIFY_CLIENT_ID`, `SPOTIFY_REDIRECT_URI`, and `TOKEN_ENCRYPTION_KEYS` with
`TOKEN_ENCRYPTION_CURRENT_KEY_ID`, the keys that seal the DJ's tokens; off fakes the entrypoint refuses to start without
them; `FLOWKEY_AUDIO_SOURCES` is `fake` from `api/.env` everywhere, which counts only on fakes); previews run on fakes, where the entrypoint makes an `APP_SECRET` when there is none and `api/.env`'s fixed
token key seals the fake tokens. Off fakes every start purges the fake source's data
(`flowkey:fake-data:purge`). The DJ's Exportify export stays outside the repo: `fixtures/` holds one made-up export,
`exportify-sample`, written by hand; the made-up library is made in PHP when the fake source is seeded
(`App\Library\Infrastructure\Fake\Sample`).

The Spotify adapter for `Playback` (phase 2) maps Spotify's `404 NO_ACTIVE_DEVICE` to the port's `NoActiveDevice`.

## One-way doors

1. **Recording identity.** A recording has our own UUID; source ids live only in `source_reference` (source +
   external id), and a recording can have several per source. On sync a new Spotify id joins an existing recording
   when the ISRC matches, else it becomes a new recording. Protects: other sources later, and key/BPM fetched once
   per recording, not per Spotify id. Cheapest form: one join table, no merging logic beyond ISRC.
2. **Global versus per-user rows.** Recordings, source references and key/BPM are global; playlists, items, Liked
   songs, labels and found on carry `user_id`. Protects: more users later without a data migration. Cheapest form:
   one seeded user, no accounts (phase 2 slice 1: real users from the login, `app_user` and `source_account`).
3. **Found on is stored and only moves earlier.** When the DJ removes a track from every playlist, Spotify forgets its
   `added_at`; recomputing found on from the current playlists would then make a classic look new. Protects: "a
   classic keeps the year it was found". Cheapest form: one table updated with `least()` on every sync.
4. **Key/BPM stored with origin per value and a not-found status.** The first indexing takes days to weeks on free
   tiers, and the providers' terms are still open (spec, *Open questions*). Protects: never asking twice, and removing
   one provider's values if its terms require it. Cheapest form: one row per recording, no history.
5. **Release date with its precision** (year, month or day). Spotify gives all three; the precision cannot be
   recovered once a date is stored as a full date. Protects: sort by newest release.
6. **Items addressed by position, not by recording.** A playlist can hold a track twice, and Spotify's targeted
   changes work on positions. An item row has its own id and a position that is unique per playlist (a deferred
   constraint, so an insert or a move can shift the positions between in one transaction). Protects: remove or move one
   occurrence; insert relative to the selected item.

Phase 2's (Gate 2):

7. **User identity.** A user has our own UUID (`app_user`); the DJ's Spotify user id lives only in
   `source_account (source, external_id)`, as a recording's ids live in `source_reference`. Protects: other sources
   later, and a user who logs in again after a disconnect getting the same labels. Cheapest form: one table, one row per
   user now.
8. **Tokens sealed with a key id.** Every sealed token starts with the id of the key that sealed it
   (`TOKEN_ENCRYPTION_KEYS`, `TOKEN_ENCRYPTION_CURRENT_KEY_ID`), so a key can be rotated without losing logins.
   Protects: rotating a leaked key. Cheapest form: one key now.
9. **Library reads as runs in the database** (`sync_run`, the `LibraryRead` aggregate), not as a process the web
   waits on: the run holds the progress and the one-read-per-user rule; the message only names it. Protects: the
   nightly read of phase 3 (the same queue, another trigger) and going on after a crash or a deploy mid-read.
10. **No "not found" without a provider.** `audio_features` rows with `status = not_found` are never asked again (door
    4). With no key/BPM source enabled (`FLOWKEY_AUDIO_SOURCES` empty, or only `fake` on an instance on Spotify, which
    `AudioSources` leaves out) the lookup is never queued, not run against an empty chain, which would store the DJ's
    whole library as not found. Protects: phase 3 filling every recording.

Phase 3's, continuing the numbering (`plans/phase-3-key-bpm/02-architecture.md`):

11. **Origin with method and version** (`deezer_preview/essentia-1`, `DeezerPreviewSource`). Protects: analysing again
    when the method improves (select by origin; a change to `docker/analyser` is a new version) and removing one
    source's values if its terms require it (door 4). Cheapest form: a convention in the existing origin columns.
12. **No audio is ever stored.** The analyser gets the preview's bytes over HTTP and decodes them in memory: no volume,
    no cache, no file; the preview's signed URL is fetched right before use and never stored, and its bytes are dropped
    when the recording's analysis returns. Protects: Deezer's terms (III.4, *Local Storage*) as far as Flowkey can keep
    them, and a clean removal if the maintainer stops the source. Cheapest form: the design itself.
13. **"Not found" only when every enabled source that could take a recording said no.** `AudioFeatureChain` marks a
    recording not found only then, or when no enabled source can take it, and its origin names those sources (`none`);
    the recordings a busy or failing source did not answer stay without a status and are asked again after a wait. A
    source that leaves one unanswered without saying why fails the step, which stores nothing. Protects: a Deezer outage,
    an analyser crash or a source's gap never marks the DJ's library not found for good.

Two-way doors, deliberately light: the HTTP API (only our own web client uses it), the Angular state, the fake
adapters, the fixture format, the host nginx config and the deploy.

## Decisions (phase 1)

1. One core context `Library`, plus `Playback` — matching reads recordings, Liked songs, labels and found on
   together; alternative: separate `Catalog` and `Collection` contexts, which would need a read model across both
   for every suggestion.
2. Fakes are real adapters of the ports, not test doubles only. `FakeMusicSource` keeps its state in a JSON file
   under `var/fake-source/`, seeded by `make fixtures`, so the app the DJ tries survives restarts and inserts persist;
   tests use the same class on an in-memory store. Its busy mode (`busyUntil` in that state, set by `bin/console
   flowkey:fake-source:busy <seconds>`) answers every call as busy until then, in every process, as Spotify's block:
   a preview shows a read that waits. On the worker it can pace a read's calls as `SpotifyApi` does
   (`FAKE_SOURCE_CALL_INTERVAL_MS`, the same `CallPacer`, `Shared\Infrastructure`): 0, but 1000 in `make e2e`, whose
   first login watches the sidebar fill while the read runs. Every call of the fake music source counts in the daily
   window as Spotify's do (`CallBudget`; the fake player's do not), so a read waits at the reads' ceiling on fakes too:
   `bin/console flowkey:read-budget:fill <seconds>` (refused unless `FLOWKEY_SOURCE=fake`) fills the window up to the
   ceiling with calls that leave it after that long. Alternative: fake tables in PostgreSQL, which would mix the
   fake Spotify with our own index.
3. The fixtures are loaded through the real index sync (fake source → sync 1 → index), so phase 1 already exercises
   the sync that phase 2 runs against Spotify. Alternative: SQL fixtures straight into the index, which skips that
   code.
4. Matching filters run in SQL as a pre-filter, the rules (label filter, sort, tie-breaks) in plain PHP — fast on
   a pool of 15,000 recordings (the DJ's real library: Liked songs plus every playlist; about 750 candidates at most, 26
   ms for the query) and still unit-testable. Alternative: everything in SQL, rules only covered by slower API tests.
5. Changes go to the source first, then the index; a refused change reloads the playlist from the source, so the app
   equals Spotify again (US8). Alternative: index first with a rollback, which can leave the two apart.
6. Index refresh is a synchronous command in phase 1 (the fake answers in milliseconds). Phase 2 decides between the
   cron container and a background run once a real sync of ~1,000 playlists is measured.
   Changed in phase 2 (Gate 2, 2026-12-15): a background run, the `ReadLibrary` message on Messenger's Doctrine
   transport, consumed by the `worker` container; every other command stays synchronous.
7. Errors: one exception → status + code map in `Library\UI` and `Playback\UI`: `playlist_changed` (409),
   `playlist_not_editable` (409), `playlist_holds_other_entries` (409), `change_refused` (409), `no_active_device` (409), `unknown_device` (404), `volume_not_allowed` (409), `unknown_label` (404),
   `label_name_taken` (409), `invalid_label_name` (400), `invalid_playlist_name` (400); `invalid_command` (400) for a command body of the wrong shape, `invalid_query` (400) for a bad query string, `not_logged_in` (401), `source_unavailable` (503) when the music source is busy or cannot be reached (with `retryAt` when it named the moment, phase 2 follow-up), and `unsupported_media_type` (415) for a POST that is not JSON (`Shared\UI`);
   `unknown_playlist` (404) and `no_item_at_position` (404) for a playlist or position that is not there.
8. No authentication in phase 1; a fixed seeded user behind `CurrentUser`. Phase 2 replaces it with the Spotify
   login. Changed in phase 2 slice 1: Symfony Security with a custom authenticator for the callback, remember-me for a
   year, the acting user behind `CurrentUser`; the seeded user and the phase 1 test data are gone (migration
   `Version20261215000001`).
9. The spike lived in `spike/`, outside `make quality`; `plans/archive/phase-1-interaction/spike.md` is the record.
   Removed at the end of phase 2 (2026-12-16), later than planned.
10. Opening a source playlist: a plain list of the DJ's editable playlists (`GET /api/playlists`), not mocked at Gate 1
    — the smallest screen that lets the DJ pick one. Changed in the phase 2 follow-up (F4, 2026-12-19): paged and
    searched by the server, the first 20 and "More", also while searching (libraries of 10,000 playlists). Changed by the
    UI refresh (2026-12-31): the list is in the sidebar of every screen, and `/` goes on to the playlist the DJ opened last.
11. The DJ tries phase 1 on the VPS behind basic auth (2026-11-23), so a minimal deploy moves forward from phase 3:
    the nginx already on the VPS does HTTPS and basic auth, `make deploy` by hand. Alternative: an own
    proxy container (Caddy), which would compete with the host nginx for ports 80 and 443. Phase 2's Spotify login
    replaces basic auth as the way in, but basic auth may stay as an outer gate while the app is in Spotify's
    development mode.
    Changed in slice 10 (2026-11-28): instead of `compose.vps.yaml`, a host server block and `make deploy` by
    hand, every branch is a preview made by the branch-previews tool, from images CI builds per commit. The host nginx
    still does HTTPS and basic auth; a push to `main` deploys what the DJ tries.
    Changed since (2026-12-03 and 2026-12-08): only pull requests get a preview, to save Actions minutes; `main` is an
    environment at `flowkey.example.com`, dumped before every deploy; branch-previews became compose-deploy, with
    `compose.deploy.yml`. Basic auth (2026-12-16): off on `main`, where the Spotify login and
    Spotify's tester list are the way in; on every preview, which runs on fakes with no login gate. compose-deploy
    sets it per repo only, so until it can do so per environment the htpasswd covers `main` too.
    Changed in phase 2 F8 (2026-12-21): no basic auth anywhere. The public demo (`demo-flowkey`) is an
    environment of the same repo, so the repo's one htpasswd would have asked its visitors for the previews' password.
    Changed since (2026-12-27): a pull request gets a preview only with the label `preview`, because too many
    previews at once ran the VPS out of memory.

## Decisions (phase 2)

From `plans/archive/phase-2-spotify/02-architecture.md`, `03-program-design.md` and its `00-status.md`, *Decisions*.

1. **The backend does the OAuth exchange and keeps the tokens** (Authorization Code with PKCE, no client secret); the
   browser only has our session cookie. The background read needs the DJ's tokens, and tokens in local storage are
   readable by any script on the page.
2. **Previews and local stacks stay on fakes**, with the test-data banner; only `main` runs on Spotify. Spotify sends a
   login back only to a registered redirect URI, and preview hosts change per branch. Alternative: a login relay on
   `main`, more to build and secure.
3. **Symfony Security**: one firewall over `/api`, a custom authenticator for the callback, remember-me for a year
   (a signed cookie, so a deploy does not log the DJ out), logout on `POST`. Against cross-site requests the session
   cookie is `SameSite=Lax` and every `POST` must be JSON. Alternative: our own cookie and middleware, the same code
   without the framework's tests.
4. **Messenger async for `ReadLibrary` only** (2026-12-15): a Doctrine transport and a `worker` container;
   every other command stays synchronous, as the DJ checks the result in Spotify right away. Reads start within seconds
   of the DJ's asking, and `messenger:consume` brings the loop, signals and restarts. No Messenger retries: a failed run
   is marked, and "Refresh" goes on from the index. Alternatives: an own worker, cron, a process started from PHP-FPM.
5. **The check before every change**: right before an insert, a remove or a move the playlist's items are read and compared
   with the index, as Spotify ignores the snapshot id (spike 2). One read (0.2–0.4 s) per change, a second one after a
   second only when they differ; trusting the index
   could remove or move the wrong track after a change the DJ made in Spotify.
6. **Play in the playlist's context** (`context_uri` + `offset.uri`) for a track played from a playlist, so the DJ's
   transitions play and the playlist goes on (spike 4); a suggestion plays as a bare track.
7. **The device retry**: on `404 NO_ACTIVE_DEVICE` play asks for the DJ's devices once and retries on the first one that
   is not restricted; else `409 no_active_device`. An open but idle Spotify app is the common case; one extra call,
   only after a refusal, is no polling.
8. **Logout keeps the tokens and data**: deleting them is the "disconnect with deletion" of a later phase. Logout
   ends every session and remember-me cookie of the DJ's (`app_user.logged_out_at`).
9. **One worker**, one message at a time: a step can outlast the transport's `redeliver_timeout` (waits for a busy
   Spotify), and a second worker would read the same run twice; two users never read at once, which keeps under the
   app-wide rate limit. More workers need a longer `redeliver_timeout` or a lock per run.
10. **Env keys instead of the secrets vault** (2026-12-15): `TOKEN_ENCRYPTION_KEYS` and
    `TOKEN_ENCRYPTION_CURRENT_KEY_ID` go straight into `flowkey--main.env` on the server, like `main`'s other values.
    The key stays outside the database and the repo and rotatable by key id, with one place for `main`'s settings
    instead of a vault and its decryption key.
11. **pcntl in the php image** (2026-12-16): `messenger:consume` then finishes the step it is on at a stop, so a
    deploy pauses a read for seconds instead of the 5-minute `redeliver_timeout`; a busy-wait is waited out whole
    and the worker's `stop_grace_period` is 120 s.
12. **symfony/scheduler for every scheduled task** (2026-12-21, phase 2 F8): schedules in the worker, each
    instance turning its tasks on through its environment (the schedule `demo` is empty unless `FLOWKEY_DEMO=true`),
    so a task never runs beside a read and the schedule's tests show which run where. The first is the demo's nightly
    reset; phase 3's nightly read comes the same way. Its time is `DailyAt` (04:00 Europe/Helsinki through summer time),
    not Symfony's `cron()`, which needs `dragonmantank/cron-expression`, a second package. Alternatives: a cron line on
    the host (app config on the server, against compose-deploy's rule), supercronic in a `cron` container on every
    instance, a service that sleeps until 04:00 (beside the worker's reads).

## Decisions (phase 3)

From `plans/phase-3-key-bpm/02-architecture.md` and `03-program-design.md`; what each slice chose on top is in its log
(`plans/phase-3-key-bpm/slices/`).

1. **Lookups are their own step on the worker's queue `audio_lookups`**, one batch of 20 per message, each step
   queueing the next, not part of a read: a real source takes about 0.7 s per track, far past a read's step of a
   minute. One lookup for the instance (`audio_lookup`), as key and BPM are global.
2. **One flow for every key/BPM source** (`AudioFeatureChain`): the enabled sources in order, each given only what it
   can take and what is still missing, never overwriting an earlier value; each value keeps its own origin.
3. **The fake key/BPM source counts only on the fake music source** (`AudioSources`): `FLOWKEY_AUDIO_SOURCES=fake` is the
   default of `api/.env`, which every instance shares; on Spotify the fake knows none of the DJ's tracks, so the chain
   would mark them all not found for good (doors 10 and 13). Leaving it out there keeps `main` as it was, with no
   lookups, until its settings name a real source.
4. **Own analysis of the Deezer preview is the main key/BPM source** (2026-12-29, at the maintainer's own risk: Deezer's terms
   do not clear it, `plans/phase-3-key-bpm/spike.md`); turning it off is one setting (`FLOWKEY_AUDIO_SOURCES`). Deezer
   is asked at half its limit (25 requests per 5 s) and a refusal is logged whole. A track not on Deezer by ISRC is
   searched for by artist and title, and a hit counts only with one of its artists, a duration within 3 s
   and the same title: another track by the same artist, as the spike's one wrong match was, is refused so. Titles are
   compared without what a version or a guest adds (2026-12-30), as services write those differently ("- Extended
   Mix", "(Extended Mix)", "feat. ..."); so another remix as long is still accepted.
5. **The analysis runs in its own `analyser` container** (Python, Essentia, NumPy, soundfile; a small HTTP server of
   the standard library), not in the PHP image: Essentia has no PHP binding, and Python in the PHP image would grow
   every php and worker container and every preview. On the VPS on `main` only (profile `analysis`); locally and in CI
   always, for the one test against it.
