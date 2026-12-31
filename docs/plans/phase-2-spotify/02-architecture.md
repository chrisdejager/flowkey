# Architecture: phase 2 — Spotify

Starts from the code of phase 1 (`docs/architecture.md`, the state after phase 1) and the spike's *Summary*
(`../phase-1-interaction/spike.md`). Phase 2 adds a login, a Spotify adapter behind the ports phase 1 already has
(`MusicSource`, `Player`, `CurrentUser`), and a worker that reads the library in the background. Key/BPM providers
and the nightly sync (phase 3) get no design here, only the one-way door that keeps them open (door 4).

## Fit

```mermaid
flowchart LR
    dj([DJ in their browser])
    edge[host nginx on the VPS<br/>compose-deploy: HTTPS]
    subgraph compose[docker compose, on the VPS and locally]
        web[web<br/>Angular 22]
        api[api<br/>nginx + PHP-FPM, Symfony 8.1]
        worker[worker<br/>same php image,<br/>bin/console messenger:consume sync]
        db[(db<br/>PostgreSQL 18)]
    end
    subgraph adapters[adapters, chosen per environment]
        spotifyAdapter[Spotify adapter<br/>main]
        fakes[Fake adapters<br/>previews, local, tests]
    end
    spotify[(Spotify Web API<br/>and accounts service)]

    dj -- HTTPS --> edge
    edge -- unix socket --> api
    api -- serves the built app --> web
    api --> db
    worker --> db
    api -- MusicSource, Player, IdentityProvider --> adapters
    worker -- MusicSource --> adapters
    spotifyAdapter --> spotify
    dj -. "login: redirect to accounts.spotify.com and back" .-> spotify
```

- **Two sources of truth for "which adapters"**: `FLOWKEY_SOURCE=spotify` on `main`, `fake` everywhere else
  (previews, local, CI, tests). Spotify only redirects back to URIs registered in its dashboard, so the previews,
  whose host names change per branch, cannot log in with Spotify; they keep the fakes and the test-data banner
  (decision 2).
- **A worker container** runs the library reads (sync 1): the first one after the first login, and "Refresh" in the
  header. It is the same php image running `messenger:consume`: one message, `ReadLibrary`, is routed to an async
  Doctrine transport (a table in the same database); every other command stays on the sync transport (decision 4).
  The nightly sync of phase 3 dispatches the same message, from Symfony Scheduler or cron.
- **The web app** gets two screens before the set screen: login and "Reading your Spotify library". It asks
  `GET /api/me` at start: no session → login, library not read yet → the waiting screen, else the app.
- **Basic auth** stays off (2026-12-10); the Spotify login is the way in, and Spotify's tester list (at most 5)
  is the list of who can log in.

## Domain map

| Context | Kind | Holds |
| --- | --- | --- |
| `Library` | core | Unchanged in shape. The index sync gets progress and a run record; changes check the playlist in the source first |
| `Playback` | supporting | Unchanged; `play` gets an optional playlist to play in (spike 4: the mix transitions) |
| `Account` | supporting, new | Users, their source account (Spotify id, display name, tokens encrypted at rest), login and logout |
| Source adapters | generic | `Fake` and, new, `Spotify`: `MusicSource`, `Player`, and `IdentityProvider` for `Account` |
| Key/BPM providers | generic | `Fake` only; on `main` no provider is wired, so the fill step is skipped (door 4) |
| `Shared` | technical | Request id, logging, `CommandBus`, error codes, and the acting user (who a request or a worker run is for) |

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
        provider[Key/BPM providers<br/>Fake]
    end
    shared[Shared: acting user]
    ui[UI layer<br/>composes responses]
    ui --> library
    ui --> playback
    ui --> account
    source -- implements MusicSource --> library
    source -- implements Player --> playback
    source -- "implements IdentityProvider,<br/>asks AccessTokens" --> account
    provider -- implements AudioFeatureProvider --> library
    library --> shared
    playback --> shared
    account --> shared
```

`Library`, `Playback` and `Account` do not depend on each other. Who a request is for is the **acting user**, a small
holder in `Shared` with a `UserId` (moved there from `Library\Domain`, it is an identity every context uses): the
security layer sets it from the session on every request, the worker sets it per run. `Library`'s `CurrentUser` and
the Spotify adapter read it. The Spotify adapter asks `Account`'s `AccessTokens` for a valid token for the acting user;
`Account` refreshes it through `IdentityProvider` when it has expired.

## Endpoints

Unchanged from phase 1 unless listed. Every `/api` route except the three under `/api/auth` answers `401
not_logged_in` without a session.

| Verb + route | Purpose |
| --- | --- |
| `GET /api/auth/login` | Starts the login: a new `state` and PKCE verifier in the session, `302` to Spotify's authorize page (fake: straight to the callback) |
| `GET /api/auth/callback?code&state` | Checks `state`, exchanges the code (with the verifier), reads the Spotify profile, makes or finds the user, stores the tokens encrypted, logs in with remember-me, queues the first library read if the user has none, `302 /`. A refusal goes `302 /login?error=not_allowed` (not on Spotify's tester list) or `?error=login_failed` (state mismatch, denied, any other error) |
| `POST /api/auth/logout` | Ends the session and the remember-me cookie; `204`. The tokens stay (Gate 1: labels and corrections kept; deletion is the later "disconnect") |
| `GET /api/me` | `{name, testData, library: {state: reading\|ready, ...}}`: who is logged in, whether this environment runs on fakes (the banner), and whether the first read is done |
| `GET /api/sync` | The latest library read of the user: `{state: queued\|running\|done\|failed, playlistsDone, playlistsTotal, likedSongs: bool, finishedAt}`. The waiting screen and the header read it every 2 s while a read is on its way |
| `POST /api/commands/refresh-index` | **Changed:** queues a library read and answers `204` at once; a second request while one is queued or running is a no-op |
| `POST /api/commands/refresh-source-playlist` | **Changed:** compares the item order too, not only the snapshot id (spike: the snapshot id is cached for up to a minute) |
| `POST /api/commands/insert-track` / `remove-track` | **Changed:** check the playlist in Spotify right before the write (flow below). New refusal `503 source_unavailable` when Spotify rate-limits or fails |
| `POST /api/commands/play` | **Changed:** `{source, reference, positionMs, playlistId?}`: with `playlistId` the track plays in that playlist, so the DJ's transitions play |

## Data

New and changed tables only; the rest is as in `docs/architecture.md`.

```mermaid
erDiagram
    app_user ||--o{ source_account : "logs in with"
    app_user ||--o{ sync_run : "has"

    app_user {
        uuid id PK
        text display_name "new; from the source profile"
        timestamptz created_at "new"
    }
    source_account {
        uuid user_id PK "FK app_user"
        text source PK "spotify, fake"
        text external_id "unique with source: the DJ's Spotify user id"
        bytea refresh_token "encrypted: key id + nonce + ciphertext"
        bytea access_token "encrypted, the same way"
        timestamptz access_token_expires_at
        text scopes
        int version "optimistic lock"
    }
    sync_run {
        uuid id PK
        uuid user_id FK
        text trigger "first_login, refresh; nightly in phase 3"
        text state "queued, running, done, failed"
        int playlists_total "nullable until listed"
        int playlists_done
        bool liked_songs_done
        timestamptz queued_at
        timestamptz started_at "nullable"
        timestamptz finished_at "nullable"
        text error "nullable; a code, no Spotify content"
    }
```

Query outlines:

- **Log in**: `source_account` by `(source, external_id)` → its `user_id`; none → a new `app_user` and
  `source_account` in one transaction.
- **Token for a call**: `source_account` by `(user_id, source)` `FOR UPDATE` when it has expired, so a web request and
  the worker never refresh at the same time (Spotify may rotate the refresh token; the second refresh would use a dead
  one).
- **Queue a read**: insert a `sync_run` in `queued`; a unique partial index on `user_id WHERE state IN ('queued',
  'running')` makes a second one a no-op (`ON CONFLICT DO NOTHING`). Only a new row dispatches `ReadLibrary(runId)`,
  in the same transaction (the Doctrine transport writes to the same database).
- **Worker handles a run in steps**: `ReadLibrary` sets the run `running` and reads for at most about a minute (whole
  playlists), then dispatches `ReadLibrary(runId)` again to go on, until Liked songs are done and the run is `done`.
  The sync skips playlists whose snapshot it already has, so the next step, a redelivered step or a new run resumes
  where the last one stopped. Short steps keep the transport's `redeliver_timeout` short (5 min) and a deploy waits
  for at most one step.
- **Messenger's table**: `messenger_messages`, made by the Doctrine transport (a migration of ours, not
  `auto_setup`).
- **Progress**: the sync updates `playlists_done` after each playlist's own transaction (it already commits per
  playlist), so `GET /api/sync` reads committed numbers.
- **Library state** for `GET /api/me`: `ready` once the user has a `sync_run` in `done`, else `reading`.

Indexes: `source_account(source, external_id)` unique; `sync_run(user_id) WHERE state IN ('queued', 'running')`
unique; `sync_run(user_id, queued_at)`.

**Test data on `main` goes** (Gate 1): one migration deletes the rows of source `fake` and what hangs on them (the
seeded user with its playlists, Liked songs, labels, found on and corrections; `fake` source references; recordings
left without a reference, with their key/BPM). `main` is dumped before the deploy. Previews and local stacks seed the
fake source again at start, as now.

## Flow

The new main path: the DJ's first login and the first read of their library.

```mermaid
sequenceDiagram
    autonumber
    actor DJ
    participant Web as web (Angular)
    participant Auth as auth controllers
    participant Spotify as Spotify accounts + Web API
    participant Account as Account (LogIn)
    participant DB as db
    participant Worker as worker (messenger:consume)
    participant Sync as PlaylistIndexSync

    DJ->>Web: opens flowkey.example.com
    Web->>Auth: GET /api/me
    Auth-->>Web: 401 not_logged_in
    Web->>DJ: login screen
    DJ->>Auth: GET /api/auth/login
    Auth->>DJ: 302 to accounts.spotify.com/authorize (state, code_challenge)
    DJ->>Spotify: grants access
    Spotify->>Auth: 302 /api/auth/callback?code&state
    Auth->>Spotify: exchange code + verifier for tokens
    Auth->>Spotify: GET /me (id, display name)
    alt not on the tester list (403)
        Auth->>DJ: 302 /login?error=not_allowed
    else allowed
        Auth->>Account: LogIn(spotify id, name, tokens)
        Account->>DB: user + source_account (tokens encrypted), sync_run queued
        Auth->>DJ: 302 / with session and remember-me cookie
    end
    Web->>Auth: GET /api/me
    Auth-->>Web: library reading
    Web->>DJ: "Reading your Spotify library"
    Worker->>DB: ReadLibrary(runId) from the Doctrine transport, acting user = theirs
    Worker->>Sync: syncAll(user, progress), in steps of about a minute
    loop every playlist (about 1,500)
        Sync->>Spotify: items when the snapshot changed (429: wait Retry-After)
        Sync->>DB: playlist, items and found on in one transaction, then playlists_done plus one
    end
    Sync->>Spotify: Liked songs
    Sync->>DB: Liked songs, found on, run done
    loop every 2 s while reading
        Web->>Auth: GET /api/sync
    end
    Web->>DJ: open a playlist
```

**Insert and remove** keep the phase 1 flow, with one step before the write: the handler reads the playlist's items
from Spotify and compares their order with the index. When they differ, it reloads the playlist (`syncOne`) and
answers `409 playlist_changed`, so the DJ sees the playlist as it is and tries again (Gate 1 rule). Then the write:
insert with `position`, remove with a top-level `positions: [i]` (never by uri alone: that removes every copy). The
snapshot id the write returns is stored; it is never read back right after a write (cached for up to a minute). A
race between the check and the write remains; accepted for one DJ on their own set (spike 2).

**Refresh on return** (`refresh-source-playlist`) reads the items and compares snapshot id and order; it reloads when
either differs. One request for a set of 30 tracks.

**Expired or revoked access**: the Spotify adapter refreshes an expired access token; when the refresh token is
refused (`invalid_grant`), it throws `NotLoggedIn`, the API answers `401 not_logged_in`, the web goes to the login
screen. A worker run for that user ends `failed` with `error = login_required`; the next login queues a new run.

## Debugging & observability

- Unchanged: request id on every response and log line, a log line per command, Xdebug in trigger mode.
- The Spotify adapter logs every call at `info`: method, path with ids, status, duration, attempt; never a token,
  title or name (the spike's rule, *Decisions* 2026-12-10).
- The worker logs a line per run (`sync_run.id`, user id, trigger, outcome, counts, duration) and, as now, one per
  playlist; every line carries the run id in place of a request id.
- Locally and in previews everything runs on fakes; `FakeIdentityProvider` logs in a fixture user without leaving the
  app, so the login and waiting screens work offline. A problem seen on `main` is reproduced on fakes first; against
  real Spotify locally with an own `api/.env.local` (`FLOWKEY_SOURCE=spotify`, the client id, redirect
  `http://127.0.0.1:4300/api/auth/callback`, registered in the dashboard).

## External

- **Spotify accounts service** (`accounts.spotify.com`): Authorization Code with PKCE (spike: no client secret
  needed). Scopes as the spike: `playlist-read-private`, `playlist-read-collaborative`, `playlist-modify-private`,
  `playlist-modify-public`, `user-library-read`, `user-read-playback-state`, `user-modify-playback-state`.
- **Spotify Web API** (`api.spotify.com/v1`): `/me`, `/me/playlists`, `/playlists/{id}/items` (never `/tracks`),
  `/me/tracks`, `/me/player/play|pause|seek`, `/me/player/devices`. A `403` on a followed playlist's items means
  "items not known", not an error (spike 1). Rate limit per app over a 30 s window: the sync waits out `Retry-After`;
  an interactive call answers `503 source_unavailable`.
- **Environment variables**: `FLOWKEY_SOURCE` (`fake` or `spotify`), `SPOTIFY_CLIENT_ID`, `SPOTIFY_REDIRECT_URI`,
  `SYMFONY_DECRYPTION_SECRET` (the vault's key, `main` only), `APP_SECRET` (signs remember-me; already exists). Secrets
  in Symfony's vault: `TOKEN_ENCRYPTION_KEYS` (key id → 32-byte key) and `TOKEN_ENCRYPTION_CURRENT_KEY_ID`.
- **New dependencies**: `symfony/security-bundle` (firewall, remember-me, logout) and `symfony/http-client` (calls to
  Spotify; `MockHttpClient` in the adapter's tests). No OAuth library: PKCE is a hash and two requests.

## One-way doors

1. **User identity.** A user has our own UUID; the Spotify user id lives only in `source_account (source,
   external_id)`, as a recording's ids live in `source_reference`. Protects: other sources later, and a user who
   logs in again after a disconnect getting the same labels. Cheapest form: one table, one row per user now.
2. **Tokens encrypted with a key id.** Ciphertext carries the id of the key it was made with, so a key can be
   rotated without losing logins (decision 2026-12-10). Protects: rotating a leaked key. Cheapest form: one key now.
3. **Global recordings shared between users.** the maintainer and the DJ share recordings and their source references; a
   recording found by both is one row. Already door 2 of phase 1; phase 2 is the first time two users fill it, so the
   recording resolver must treat another user's recording as found, not as new.
4. **No "not found" without a provider.** Key/BPM rows with `status = not_found` are never asked again (phase 1, door
   4). On `main` phase 2 has no provider, so the fill step is skipped, not run against an empty provider; otherwise
   the DJ's whole library would be stored as "not found" before phase 3. Protects: phase 3 filling every recording.
5. **Library reads as runs in the database**, not as a process the web waits on. Protects: the nightly sync of phase 3
   (the same queue, `trigger = nightly`) and resuming after a crash or a deploy mid-read.

Two-way doors: the auth routes, the remember-me lifetime, the 2 s progress poll, the step length, the
`source_unavailable` code, the device retry (decision 8).

## Decisions

1. **The backend does the OAuth exchange and keeps the tokens**; the browser only ever has our session cookie.
   Alternative: PKCE in the browser with tokens in local storage, which the background read cannot use and which
   puts tokens where any script on the page can read them.
2. **Previews and local stacks stay on fakes** (`FLOWKEY_SOURCE=fake`), with the test-data banner; only `main` runs
   on Spotify. Spotify needs every redirect URI registered, and preview hosts change per branch. Alternative: one
   registered callback on `main` that hands logins on to previews, which is a login relay to build and secure.
3. **Symfony Security**: one firewall over `/api`, a custom authenticator for the callback, remember-me for "logged in
   until the DJ logs out" (a signed cookie, one year, so a deploy does not log the DJ out), logout on `POST`. CSRF: the
   session cookie is `SameSite=Lax` and commands only accept `application/json`, which a cross-site form cannot send.
   Alternative: our own session cookie and middleware, which is the same code without the framework's tests.
4. **Library reads go through Messenger async** (2026-12-15; AGENTS.md updated): `ReadLibrary` is routed to a
   Doctrine transport, a `worker` container runs `messenger:consume sync --time-limit=3600 --memory-limit=128M` with
   `restart: unless-stopped`, and a `stop_grace_period` longer than one step. All other commands stay synchronous. The
   industry standard for jobs a user starts, and `messenger:consume` brings the loop, the signal handling and the
   restarts we would otherwise write. `sync_run` stays: it holds the progress and the one-run-per-user rule; the
   message only names the run. No Messenger retries (`max_retries: 0`): a failing step marks the run `failed` with an
   error code, and the next "Refresh" resumes; 429s are waited out inside the step. Alternatives: an own worker
   polling `sync_run` (rebuilds `messenger:consume`), cron every minute (up to a minute before a read starts), or
   starting a process from PHP-FPM (cut off by deploys and timeouts).
5. **The fill step needs a configured provider** (door 4): `AudioFeatureFill` runs only when an `AudioFeatureProvider`
   is wired; `main` wires none in phase 2. The header keeps saying "0 of n tracks with key/BPM" (Gate 1).
6. **Flowkey checks the playlist before every change** by re-reading its items (spike 2: Spotify ignores the snapshot
   id). Costs one request (0.2–0.4 s) per change. Alternative: trust the index, which lets a change the DJ made in
   Spotify a minute ago send a removal to the wrong track.
7. **Play in the playlist's context** when the track is played from a playlist (the source playlist or an opened
   one): `context_uri` + `offset.uri`, so the DJ's custom transitions play (spike 4). A suggestion not in the set yet
   plays as a bare track.
8. **No active device**: on Spotify's `404 NO_ACTIVE_DEVICE` the adapter asks for the DJ's devices once and, when there
   is one, retries on it; otherwise `409 no_active_device` as in phase 1. An open but idle Spotify app is the common
   case. This is no polling: one extra call only after a refusal.
9. **One user per worker run, one run at a time.** About 1,500 playlists: one list call per 50, one items call per
   changed playlist per 100 items, Liked songs per 50; a first read of the DJ's library is a few thousand calls, minutes
   at 0.2–0.4 s each. Two users never read at once, which keeps under the app-wide rate limit.
10. **Logout keeps the tokens and data.** Deleting them is the "disconnect with deletion within 5 days" of a later
    phase (Gate 1 input 4).
11. **`docs/architecture.md` is created from phase 1's Gate 2 doc** at the start of phase 2: phase 1 kept its
    `02-architecture.md` current and never brought it over. Phase 2's slices then update `docs/architecture.md`.

### Least confident
1. Decision 2: previews without Spotify. If the maintainer wants to try a branch on real Spotify before it merges, that needs
   the relay or a local stack with an own `.env.local`.
2. Decision 4: the worker container must be started and stopped by compose-deploy like the others (to check
   against compose-deploy's README in slice 1), and its steps must stay short enough for a deploy to wait for.
3. Per-environment variables on the server: `main` needs `FLOWKEY_SOURCE=spotify` and the vault key, previews must not
   get them. Whether compose-deploy's config takes per-environment `.env` files is to check in slice 1.
4. Decision 8: the device retry is a guess at the common case; without it the DJ presses play in Spotify first.
