# Slice 2 — Spotify login and reading the DJ's library (real happy path)

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`; plan in `../04-slices.md`, entry 2.
Spec: US1 (first login) on Spotify. Every test runs on fakes or `MockHttpClient`; no test calls Spotify.

- [x] 2a. Dependency: `symfony/http-client` 8.1.14 (approved by the maintainer, 2026-12-15), its own commit.
- [x] 2b. Tokens at rest. `TokenCipher` (`Account\Infrastructure`): libsodium XChaCha20-Poly1305, sealed value =
  key id length (1 byte) . key id . nonce (24) . ciphertext, the key id authenticated as associated data; keys from
  `TOKEN_ENCRYPTION_KEYS` (JSON, key id → 32 bytes base64) and `TOKEN_ENCRYPTION_CURRENT_KEY_ID`, refused at the
  start when a key is not 32 bytes, an id is empty or longer than 255, or the current id is unknown; a value that does
  not open is `TokenNotDecryptable`. `api/.env` holds a fixed key (id `fake`) for the fake source's fake tokens;
  `prod-entrypoint.sh` refuses to start off fakes without the two key settings and `SPOTIFY_CLIENT_ID` /
  `SPOTIFY_REDIRECT_URI`. `AccessToken` and `RefreshToken` refuse an empty value and are `#[\SensitiveParameter]`.
  `SourceAccount` carries `Tokens` (`opened` takes them, `refreshed`, `accessToken(now)` is null from a minute before
  expiry, `refreshToken`, `tokens`; `loggedInAgain` is gone after the review: a login opens the account afresh for the
  user `userOf` found). `DbalSourceAccountRepository` seals and opens them, with
  `forUser` (no lock) and `lockedFor` (`FOR UPDATE OF a`). `AccessTokens` (`Account\Application`): the acting user's
  token without a lock while valid; expired, in a `Transaction`, locked, re-checked (another process may have
  refreshed it), refreshed through `IdentityProvider::refresh` and saved; a refused refresh (`LoginRefused`), no
  acting user or no account is `NotLoggedIn` (which now takes a message and the cause). `IdentityProvider` gets
  `refresh()`; `FakeIdentityProvider` implements it. `Transaction` and `DbalTransaction` move from `Library` to
  `Shared` (Account needs them too). Migration `Version20261215000004` adds `access_token`, `refresh_token` (bytea)
  and `access_token_expires_at` and deletes the token-less accounts made before it (only fake ones can exist: `main`
  runs no phase 2 migration before this one); their users stay, and the next fake login opens a new account.
  Tests: `TokenCipherTest`, `TokensTest`, `SourceAccountTest`, `AccessTokensTest`, `LogInTest`,
  `FakeIdentityProviderTest`, `DbalSourceAccountRepositoryTest` (sealed in the table, round trip, a second connection
  waits for the lock), `FakeDataPurgeTest` (inserts sealed bytes now).
- [x] 2c. The Spotify adapter, `App\Spotify` (generic, infrastructure only). `SpotifyApi`: the DJ's bearer token from
  `AccessTokens`, `get` and `pages` (every item over the `next` links), `429`/`5xx` → `SourceBusy` with Spotify's
  `Retry-After` (at least 1 s; `SpotifyBusy`), any other non-success → `SpotifyRefused` with its status, one
  `spotify.call` log line per call (method, path with ids and query, status, `duration_ms` from the clock; never a
  token, title or name; `SpotifyCallLog`). `SpotifyJson` reads the JSON once, typed, and names a wrong field without its
  value (`UnexpectedSpotifyAnswer`). `SpotifyTrackMapper`: `item` in a playlist entry, `track` in a saved track; ISRC;
  the release date cut to the precision Spotify names (`0000` or garbage is none); local files, episodes and tracks
  Spotify took away (null) are left out. `SpotifyMusicSource`: `playlists()` asks `/me` once and lists
  `/me/playlists` (50 per page), editable when the DJ's or collaborative, the count from `items.total` (or
  `tracks.total`, the name before February 2026); `items()` from `/playlists/{id}/items` (100 per page), a `403` →
  `ItemsNotReadable`; `likedSongs()` from `/me/tracks` (50 per page); `snapshotOf()` with `fields=snapshot_id`;
  `insert`/`remove` refuse with `ChangeRefused` until slice 4. `SpotifyIdentityProvider`: the authorize URL (client id,
  redirect URI, `S256` challenge, state, the spike's seven scopes), the code exchange with the verifier and no secret,
  the refresh (keeps the refresh token when Spotify sends none), the profile from `/me` (`403` → `NotAllowedTester`,
  no display name → the id); a refused code or refresh token is `LoginRefused`; a busy accounts service is
  `LoginRefused` at the login but `SourceBusy` at a refresh, so a busy Spotify never logs the DJ out. Library ports:
  `SourceBusy` (in `Shared\Application` after the review), `ItemsNotReadable` (documented on `MusicSource::items`); `PlaylistIndexSync` indexes a playlist whose
  items are closed with `itemsKnown = false` and no items. Wiring: scoped clients `spotify.api` and `spotify.accounts`
  (`framework.yaml`, timeout 10 s, no cache), the `spotify.music_source` and `spotify.identity_provider` entries of
  `SourceAdapters` (no key/BPM provider: the fill step is skipped, door 4), `SPOTIFY_CLIENT_ID` and
  `SPOTIFY_REDIRECT_URI` into `SpotifyIdentityProvider`; the test container's HTTP transport is `NoSpotifyInTests`,
  which fails any request. An architecture rule keeps `App\Spotify` out of `Library`, `Playback`, `Account` and
  `Shared`. Tests: `SpotifyJsonTest`, `SpotifyTrackMapperTest`, `SpotifyApiTest`, `SpotifyMusicSourceTest`,
  `SpotifyIdentityProviderTest` (all on `MockHttpClient`, fixtures in `tests/Fixtures/spotify/` shaped like the spike's
  answers, invented titles), `SourceAdaptersWiringTest` (the container on `spotify` and on `fake`; no test reaches
  Spotify), `PlaylistIndexSyncTest` + (closed items), `DomainIsPlainPhpTest` +.
- [x] 2d. Docs: `docs/deploy.md` (*Spotify, before `main` leaves the fakes*: the dashboard's redirect URI and tester
  list, `flowkey--main.env` with the Spotify and token settings, rotating the token key), `docs/architecture.md` (fit
  with the Spotify adapters, domain map, `source_account` tokens, the token query, call logs, external),
  `docs/debugging.md` (`spotify.call`, real Spotify locally with `api/.env.local`), `docs/glossary.md` (source account).

## Dependencies

- `symfony/http-client` 8.1.14 (approved by the maintainer, 2026-12-15; with `symfony/http-client-contracts` 3.8.1): the calls to
  Spotify through two scoped clients, `MockHttpClient` in the tests. `composer audit` lists 8 advisories in packages
  that were there before (none in http-client); one is about scoped clients *with caching*, which Flowkey does not
  enable.

## Deviations from Gate 3

- **No Symfony secrets vault** (2026-12-15, before slice 2): `TOKEN_ENCRYPTION_KEYS` and
  `TOKEN_ENCRYPTION_CURRENT_KEY_ID` come from env (`flowkey--main.env` on the server), not from `config/secrets/prod/`
  with `SYMFONY_DECRYPTION_SECRET`. Tests and fakes use the fixed key in `api/.env`. The keys map is JSON
  (`%env(json:…)%`).
- `SourceAccountRepository` has `forUser` besides `lockedFor`, and `lockedFor` returns `?SourceAccount`: the lock is
  taken only when the token has expired (Gate 2's query outline), and a user without an account at the source is
  `NotLoggedIn` in `AccessTokens`, not an exception of the domain.
- `AccessTokens::current()` takes no source: it is the source of the environment's `IdentityProvider`, the only one
  that can refresh.
- `source_account` has no `version` and no `scopes` column. The row lock serialises refreshes; a login writes a whole
  new grant, so the last writer is right. Nothing reads the scopes yet.
- `Transaction` (and `DbalTransaction`) moved to `Shared`; Gate 3 has it in `Library\Application\Sync`.
- `SpotifyApi` takes a `SpotifyCallLog` (logger and clock) instead of a `LoggerInterface`, and has no `send()` yet
  (writes are slice 4). `SpotifyIdentityProvider` also takes the call log and a clock. Added helpers: `SpotifyJson`,
  `SpotifyBusy`, `SpotifyRefused`, `UnexpectedSpotifyAnswer`, `TokenNotDecryptable`.
- A refresh against a busy or unreachable accounts service is `SourceBusy`, not `LoginRefused`, and
  `IdentityProvider::refresh` declares it.
- `SourceBusy` lives in `Shared\Application` (Gate 3: `Library\Application\Port`), because `Account`'s port throws it
  too, and `Shared\UI` maps it to `503 source_unavailable` now (Gate 3: slice 4). A read in the worker still ends
  `failed` `source_error`.
- `SourceAccountRepository::byExternalId` is `userOf(source, externalId): ?UserId`, and `SourceAccount::loggedInAgain`
  is gone: the login never opens the old tokens, so a key that was dropped cannot stop the DJ's logging in (review). The
  repository's `forUser` and `lockedFor` throw `TokensNotReadable` (`Account\Domain`) for tokens no key opens.
- `Transaction` has `isOpen()`: `AccessTokens` refuses to run inside an open transaction, so its refresh commits on its
  own (review).
- The migration deletes the fake source accounts made before it (no tokens can be sealed in SQL).

## Assumptions

- `TOKEN_ENCRYPTION_KEYS` is JSON; `api/.env`'s fixed key has the id `fake`. The entrypoint checks that the four
  Spotify settings are set off fakes, not their values.
- Editable on Spotify = the DJ's own playlist or a collaborative one (Gate 3's test plan).
- A Retry-After of 0 or none counts as 1 s; both scoped clients time out after 10 s.
- A `null` entry in a list page (`items`, `artists`, a playlist list) is skipped, as Spotify leaves a removed entry
  `null`; an empty playlist, track or artist name is kept as `''` (Spotify allows both). Only a missing or non-string
  name is an `UnexpectedSpotifyAnswer`.

## Known gaps

- **Local files, episodes and positions: blocks slice 4** (a decision for the maintainer at its start). The index leaves local
  files and episodes out of a playlist, as a playlist only holds tracks with a reference in its source, so in a
  playlist with one of them the index positions after it are lower than Spotify's. An insert or remove by the index's
  position would hit a different track in Spotify: slice 4 must map the positions, or refuse such a playlist.
- **A Web API `401`** (the DJ removed Flowkey's access in their Spotify account) is `SpotifyRefused`, answered `500`,
  until the stored access token expires and the refresh is refused (`NotLoggedIn`). Slice 7 maps the `401` to
  `NotLoggedIn`.
- **`main` before slices 4 and 5** reads only: insert and remove answer `409 change_refused` and play answers `500`
  (no Spotify player yet), so it is not handed to the DJ before then (`docs/deploy.md`).

## Review

Findings of the slice review and what was done (commit "Phase 2 slice 2, review fixes").

1. *(major)* The token refresh ran inside the playlist's transaction, so a rollback of the index could take a rotated
   refresh token with it. `PlaylistIndexSync` now reads a playlist's items from the source before its transaction
   opens; `AccessTokens` refuses inside an open transaction (`Transaction::isOpen`), so the refresh always commits in a
   transaction of its own. Tests: `PlaylistIndexSyncTest::the_source_is_read_before_the_playlists_transaction_opens`,
   `AccessTokensTest` (unit: refuses before it reads or refreshes) and a new integration `AccessTokensTest` (a refresh
   is committed, seen from a second connection; inside other work it refuses). `docs/architecture.md` corrected.
2. *(major)* Every read opened the tokens, the login's lookup too, so a dropped key made the DJ unable to log in again.
   The login asks only `userOf` and seals new tokens; `forUser`/`lockedFor` turn tokens no key opens into
   `TokensNotReadable`, which `AccessTokens` turns into `NotLoggedIn` (`401`). Tests: an account sealed with an unknown
   key id logs in again as the same user (`LoginTest`), its reads are `TokensNotReadable`
   (`DbalSourceAccountRepositoryTest`), and `AccessTokens` answers `NotLoggedIn`. `docs/deploy.md` *Rotating the token
   key* now says what happens.
3. `index.playlist_synced` logged the playlist's name; it logs `n`/`total` and the playlist's id in the source.
4. `#[\SensitiveParameter]` on `TokenCipher`'s keys and plain values, the code, verifier and form of
   `SpotifyIdentityProvider`, and `LogIn`'s code and verifier.
5. `SpotifyApi` refuses a `next` link outside `https://api.spotify.com/v1/` (`UnexpectedSpotifyAnswer`), so the DJ's
   token is never sent elsewhere.
6. `SpotifyIdentityProvider`: a refresh that does not get through is `SourceBusy`; the status is checked before the body
   is decoded (any non-`200` is `LoginRefused`, with Spotify's `error` when the body has one); `IdentityProvider::refresh`
   declares `@throws SourceBusy`.
7. `null` entries in a list page are skipped and empty names kept (*Assumptions*).
8. `SourceBusy` → `503 source_unavailable` (`SharedErrorCodes`, test).
9. The gaps above are written down (*Known gaps*), and `docs/deploy.md` says `main` is not handed to the DJ before
   slices 4 and 5.

## Proofs (fast checks, before the full run)

PHPUnit 611 tests OK; Behat 15 scenarios; PHPStan max clean; CRAP all 548 methods below 10; Infection on the PHP
files changed since `a7391f2` MSI 100% (447 killed); `make docs-check` (21 diagrams). No frontend change, so no
Vitest or Stryker run. `make e2e` 2 of 2 on the preview build (fakes: migration `Version20261215000004` and the
entrypoint on the fake source). By hand: the prod image with `FLOWKEY_SOURCE=spotify` refuses to start without
`TOKEN_ENCRYPTION_KEYS`, and without `SPOTIFY_REDIRECT_URI` when the rest is set. Nothing ran against real Spotify:
the first real login is the maintainer's, on `main`, after the steps in `docs/deploy.md`.

After the review fixes: PHPUnit 627 tests OK; Behat 15 scenarios; PHPStan max clean; CRAP all 551 methods below 10;
Infection on the PHP files changed since `a7391f2` MSI 100% (478 killed); `make docs-check` (21 diagrams).

## Proof

The one full run, on commit `d311f6131995193934ab1fe43f3a552864f6a507` against the slice's base `a7391f2` (test
cache cleared first), with no change needed:

- `make test`: PHPUnit 627 tests (6365 assertions) OK; Behat 15 scenarios, 65 steps; Vitest 31 files, 370 tests.
- `make quality INFECTION_BASE=a7391f244071b044d7ac6f9bfeb8668654b2257b`: PHPStan max no errors; CRAP all 551
  methods below 10; Infection on the 31 files changed in `api/src` MSI 100% (478 killed); Behat green; strict build,
  typed lint ("All files pass linting"), Vitest 370; Stryker: no TypeScript changed, nothing to mutate;
  `make docs-check` 21 diagrams parse.
- `make e2e`: 2 of 2 flows (on fakes).
- Reported, not failing: none.
