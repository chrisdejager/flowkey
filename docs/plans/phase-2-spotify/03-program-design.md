# Program Design: phase 2 — Spotify

Built on Gate 2 (`02-architecture.md`) and the code of phase 1 (`docs/architecture.md`). Positions stay 0-based in
code and API. "Spotify" below is always the adapter; nothing outside `App\Spotify` knows a Spotify URL or JSON shape.

## Files

Repo root and docs.

| File | Why there |
| --- | --- |
| `compose.yaml` | New `worker` service (same dev image, `bin/console messenger:consume library_reads -vv`); `FLOWKEY_SOURCE=fake` |
| `compose.deploy.yml` | New `worker` service (prod php image, `restart: unless-stopped`, `stop_grace_period: 90s`); `FLOWKEY_SOURCE`, `SPOTIFY_CLIENT_ID`, `SPOTIFY_REDIRECT_URI`, `SYMFONY_DECRYPTION_SECRET` passed through from the server's `.env`, default `fake` |
| `docker/php/prod-entrypoint.sh` | Seeds the fake source only when `FLOWKEY_SOURCE=fake`; no index read at start any more (a read belongs to a logged-in user and runs on the worker) |
| `Makefile` | `fixtures` only seeds the fake source; `worker-logs` |
| `web/e2e/set.spec.ts`, `web/e2e/login.ts` | The flows log in first (fake login) and pass the waiting screen |
| `docs/deploy.md` | The variables of `main`, the Spotify dashboard (redirect URI, testers), the vault key, the worker |
| `docs/debugging.md` | Worker logs and the run id; real Spotify locally with `api/.env.local` |
| `docs/design.md` | Login and reading screens, the account part of the header, the suggestions notice; the banner only on fakes |
| `docs/glossary.md` | Library read, source account, acting user |
| `docs/architecture.md` | Gate 2's diagrams and tables, as each slice builds its part |

`api/src/` — new and changed files only.

```text
Shared/
  Domain/UserId.php                            moved from Library/Domain (every context uses it)
  Application/ActingUser.php                   who this request or worker step is for; set once, read by ports
  Application/NotLoggedIn.php                  no acting user, or the source refused the DJ's login
  Infrastructure/SourceAdapters.php            picks Fake or Spotify adapters at runtime from FLOWKEY_SOURCE
  UI/SharedErrorCodes.php                      + not_logged_in (401)
Account/                                       new, supporting
  Domain/SourceAccount.php                     aggregate: user, source, external id, display name, tokens
  Domain/Tokens.php, AccessToken.php, RefreshToken.php    plain values; encryption is infrastructure
  Domain/SourceAccountRepository.php
  Application/Port/IdentityProvider.php        authorize URL, code exchange, refresh, profile
  Application/Port/Profile.php, NotAllowedTester.php, LoginRefused.php
  Application/LogIn.php                        service: code → user id (+ whether new)
  Application/AccessTokens.php                 a valid access token for the acting user; refreshes under a row lock
  Infrastructure/TokenCipher.php               libsodium XChaCha20-Poly1305, key id + nonce + ciphertext
  Infrastructure/Dbal/DbalSourceAccountRepository.php    explicit encrypt/decrypt, row lock
  Infrastructure/Fake/FakeIdentityProvider.php           login without leaving the app
  UI/Security/SecurityUser.php, AccountUserProvider.php
  UI/Security/CallbackAuthenticator.php        /api/auth/callback: state, LogIn, queue the first read, redirect
  UI/Security/JsonEntryPoint.php               401 not_logged_in
  UI/Security/ActingUserSubscriber.php         token → ActingUser on every request
  UI/Http/LoginController.php                  GET /api/auth/login
  UI/Http/LogoutSubscriber.php                 POST /api/auth/logout → 204
  UI/Http/MeController.php                     GET /api/me (composes Account and Library)
  UI/AccountErrorCodes.php
Library/
  Domain/LibraryRead/LibraryRead.php           aggregate over sync_run: trigger, state, progress
  Domain/LibraryRead/LibraryReadId.php, ReadTrigger.php (enum), ReadState.php (enum), LibraryReadRepository.php
  Application/Command/QueueLibraryRead.php + Handler      a run, unless one is queued or running; dispatches ReadLibrary
  Application/Command/ReadLibrary.php + Handler           one step of a run, async; dispatches the next step
  Application/Command/RefreshIndexHandler.php  changed: queues (trigger refresh)
  Application/Command/InsertTrackHandler.php, RemoveTrackHandler.php   changed: ensureCurrent before the write
  Application/Port/MusicSource.php             changed: items() may throw ItemsNotReadable
  Application/Port/ItemsNotReadable.php, SourceBusy.php   new port exceptions
  Application/Port/Sleeper.php                 waits out Retry-After in a read (a fake in tests)
  Application/Sync/PlaylistIndexSync.php       changed: readStep, ensureCurrent, syncOne compares order
  Application/Sync/ReadProgress.php            what a step reports, per playlist
  Application/Sync/AudioFeatureFill.php        changed: nothing without a provider
  Application/Query/LibraryReadQuery.php       latest run of the user, for GET /api/sync and /api/me
  Infrastructure/Doctrine/DoctrineLibraryReadRepository.php + Mapping/LibraryRead.orm.xml
  Infrastructure/Dbal/Query/DbalLibraryReadQuery.php
  Infrastructure/ActingCurrentUser.php         replaces SeededCurrentUser
  Infrastructure/Console/ReadLibraryCommand.php replaces RefreshIndexCommand: a whole read in the foreground, by user id
  UI/Http/LibraryReadController.php            GET /api/sync
  UI/Http/LibraryErrorCodes.php                + source_unavailable (503)
Playback/
  Application/Command/Play.php + Handler       changed: optional playlist context
  Application/Port/Player.php                  changed: play(track, at, ?context)
  Domain/PlaylistContext.php                   source + external id of the playlist to play in
  UI/Http/PlayController.php                   changed: playlistId → PlaylistContext through a Library query
Spotify/                                       new, generic: Infrastructure only
  SpotifyApi.php                               HTTP: bearer from AccessTokens, paging, 429 → SourceBusy, logs each call
  SpotifyMusicSource.php                       implements MusicSource
  SpotifyPlayer.php                            implements Player; device retry
  SpotifyIdentityProvider.php                  implements IdentityProvider; PKCE
  SpotifyTrackMapper.php                       JSON item → SourceTrack (item vs track, ISRC, release precision)
migrations/Version2026121X…php                 app_user columns, source_account, sync_run, messenger_messages, test data gone
config/packages/security.yaml                  firewall, remember-me, logout, entry point
config/packages/messenger.yaml                 library_reads transport (Doctrine, redeliver_timeout 300, max_retries 0); routing
config/packages/framework.yaml                 scoped HTTP clients spotify.api, spotify.accounts
config/services.yaml                           adapters through SourceAdapters; vault parameters for TokenCipher
config/secrets/prod/                           TOKEN_ENCRYPTION_KEYS, TOKEN_ENCRYPTION_CURRENT_KEY_ID (encrypted, the decrypt key only on the VPS)
```

`web/src/app/` — new and changed.

```text
api/types.ts                     + Me, LibraryReadStatus; PlayTrack + playlistId?
api/flowkey-api.ts               + me(), libraryRead(), logout(); play() sends playlistId
api/not-logged-in.interceptor.ts 401 not_logged_in → /login
session/session.store.ts         me, load(), logout()
session/session.guard.ts         no session → /login; library reading → /reading
session/login-page.component.ts  /login, ?error=not_allowed|login_failed
session/reading-page.component.ts /reading, progress every 2 s, then the picker
app.routes.ts                    + /login, /reading; guard on the rest
app.ts                           banner only when me.testData; "Signed in as" + Log out; refresh progress
index/index.store.ts             refresh queues, then follows the read every 2 s
player/player.store.ts           play(track, atMs) passes track.playlistId
set/*.component.ts               rows hand their playlist id to play (source playlist, opened playlist)
set/suggestions.component.ts     the notice while the index has no key/BPM at all
```

```mermaid
flowchart LR
    subgraph ui[UI layer]
        auth[CallbackAuthenticator<br/>LoginController, MeController]
        http[Library and Playback controllers]
    end
    subgraph account[Account]
        login[LogIn]
        tokens[AccessTokens]
        idp[(IdentityProvider port)]
    end
    subgraph library[Library]
        queue[QueueLibraryRead]
        read[ReadLibraryHandler]
        sync[PlaylistIndexSync]
        ms[(MusicSource port)]
    end
    subgraph playback[Playback]
        play[PlayHandler]
        player[(Player port)]
    end
    subgraph spotify[Spotify adapter]
        api[SpotifyApi]
    end
    acting[Shared: ActingUser]
    auth --> login
    auth --> queue
    http --> queue
    http --> play
    queue -- "ReadLibrary, async" --> read
    read --> sync --> ms
    play --> player
    login --> idp
    api --> tokens
    spotify -. implements .-> ms
    spotify -. implements .-> player
    spotify -. implements .-> idp
    tokens --> acting
    read --> acting
    auth --> acting
```

## Types & signatures

Shared.

```php
final class ActingUser                              // a service, reset between requests and worker steps
{
    public function actAs(UserId $user): void;
    public function forget(): void;
    /** @throws NotLoggedIn */
    public function id(): UserId;
}
final class NotLoggedIn extends \RuntimeException {}

final readonly class SourceAdapters                 // factory for the container, by FLOWKEY_SOURCE
{
    public function __construct(private string $source, private ContainerInterface $locator) {}
    public function musicSource(): MusicSource;
    public function player(): Player;
    public function identityProvider(): IdentityProvider;
    public function audioFeatureProvider(): ?AudioFeatureProvider; // null on spotify (door 4)
    public function isFake(): bool;
}
```

Account.

```php
final class SourceAccount
{
    public static function opened(UserId $user, string $source, string $externalId, string $name, Tokens $tokens): self;
    public function loggedInAgain(string $name, Tokens $tokens): void;
    public function refreshed(Tokens $tokens): void;
    public function accessToken(\DateTimeImmutable $now): ?AccessToken;   // null when expired (a minute of margin)
    public function refreshToken(): RefreshToken;
    public function user(): UserId;
    public function displayName(): string;
}
final readonly class Tokens { public function __construct(public AccessToken $access, public RefreshToken $refresh, public \DateTimeImmutable $expiresAt) {} }

interface SourceAccountRepository
{
    public function byExternalId(string $source, string $externalId): ?SourceAccount;
    /** Locks the row until the surrounding transaction ends. */
    public function lockedFor(UserId $user, string $source): SourceAccount;
    public function save(SourceAccount $account): void;       // a new account also writes its app_user row
}

interface IdentityProvider
{
    public function source(): string;
    public function authorizeUrl(string $state, string $codeChallenge): string;
    /** @throws LoginRefused */
    public function exchange(string $code, string $codeVerifier): Tokens;
    /** @throws LoginRefused when the refresh token is no longer accepted */
    public function refresh(RefreshToken $token): Tokens;
    /** @throws NotAllowedTester */
    public function profile(AccessToken $token): Profile;
}
final readonly class Profile { public function __construct(public string $externalId, public string $displayName) {} }

final readonly class LogIn
{
    /** @return array{UserId, bool} the user, and whether the account is new */
    public function __invoke(string $code, string $codeVerifier): array;      // throws LoginRefused, NotAllowedTester
}
final readonly class AccessTokens
{
    /** For the acting user; refreshes when expired. @throws NotLoggedIn when the refresh is refused */
    public function current(string $source): AccessToken;
}
final readonly class TokenCipher
{
    /** @param array<string, string> $keys key id → 32 bytes, base64 in the vault */
    public function __construct(private array $keys, private string $currentKeyId) {}
    public function encrypt(string $plain): string;              // key id (1 byte length + id) . nonce (24) . ciphertext
    public function decrypt(string $sealed): string;             // throws on an unknown key id or a tampered value
}
```

Library.

```php
final class LibraryRead
{
    public static function queued(LibraryReadId $id, UserId $user, ReadTrigger $trigger, \DateTimeImmutable $now): self;
    public function started(\DateTimeImmutable $now): void;      // queued → running; running stays running (next step)
    public function listed(int $playlists): void;
    public function playlistDone(): void;                         // playlists_done + 1, never above the total
    public function likedSongsDone(): void;
    public function done(\DateTimeImmutable $now): void;
    public function failed(string $code, \DateTimeImmutable $now): void;   // login_required, source_error
    public function isFinished(): bool;
}
enum ReadTrigger: string { case FirstLogin = 'first_login'; case Refresh = 'refresh'; }
enum ReadState: string { case Queued = 'queued'; case Running = 'running'; case Done = 'done'; case Failed = 'failed'; }

interface LibraryReadRepository
{
    public function get(LibraryReadId $id): LibraryRead;
    public function active(UserId $user): ?LibraryRead;           // queued or running
    public function hasFinishedOnce(UserId $user): bool;          // a done run exists
    public function save(LibraryRead $read): void;
}

final readonly class QueueLibraryRead { public function __construct(public string $userId, public string $trigger) {} }
final readonly class ReadLibrary { public function __construct(public string $readId) {} }   // routed to library_reads

final readonly class ReadLibraryHandler
{
    public function __construct(LibraryReadRepository $reads, PlaylistIndexSync $sync, ActingUser $acting,
        CommandBus $bus, ClockInterface $clock, private int $stepSeconds = 60) {}
    public function __invoke(ReadLibrary $message): void;         // one step; dispatches the next unless finished
}

interface ReadProgress
{
    public function listed(int $playlists): void;
    public function playlistDone(): void;
    public function likedSongsDone(): void;
}

final readonly class PlaylistIndexSync                            // existing; new and changed public methods
{
    /** Reads until $until; true when the playlists and Liked songs are all read. */
    public function readStep(UserId $user, ReadProgress $progress, \DateTimeImmutable $until): bool;
    /** Reloads the playlist when its snapshot id or its item order differs from the index. */
    public function syncOne(UserId $user, PlaylistReference $reference): void;
    /** Before a change: @throws PlaylistChanged after reloading, when the source's items differ from the index */
    public function ensureCurrent(UserId $user, Playlist $playlist): void;
}

interface MusicSource                                             // changed method only
{
    /** @return list<SourceTrack> @throws ItemsNotReadable for a followed playlist the source keeps closed */
    public function items(PlaylistReference $playlist): array;
}
final class SourceBusy extends \RuntimeException { public function __construct(public readonly int $retryAfterSeconds) {} }
interface Sleeper { public function sleep(int $seconds): void; }
```

Playback.

```php
final readonly class PlaylistContext { public function __construct(public string $source, public string $externalId) {} }
interface Player { public function play(TrackReference $track, PositionMs $at, ?PlaylistContext $in = null): void; /* pause, seek unchanged */ }
final readonly class Play { public function __construct(public string $source, public string $reference, public int $positionMs,
    public ?string $contextSource = null, public ?string $contextReference = null) {} }
```

Spotify.

```php
final readonly class SpotifyApi
{
    public function __construct(HttpClientInterface $spotifyApi, AccessTokens $tokens, LoggerInterface $logger) {}
    /** @return array<string, mixed> @throws SourceBusy on 429 and 5xx, ChangeRefused on 400/403/404 of a write */
    public function get(string $path, array $query = []): array;
    /** @return iterable<array<string, mixed>> every item over the `next` links */
    public function pages(string $path, array $query = []): iterable;
    public function send(string $method, string $path, array $json): array;
}
final readonly class SpotifyMusicSource implements MusicSource { /* phase 1 port, /items only, remove by top-level positions */ }
final readonly class SpotifyPlayer implements Player { /* play with context_uri + offset.uri; 404 NO_ACTIVE_DEVICE → devices, one retry */ }
final readonly class SpotifyIdentityProvider implements IdentityProvider
{
    public function __construct(HttpClientInterface $spotifyAccounts, HttpClientInterface $spotifyApi, string $clientId, string $redirectUri) {}
}
final class SpotifyTrackMapper
{
    /** @param array<string, mixed> $entry a playlist entry (`item`) or a saved track (`track`) */
    public static function sourceTrack(array $entry, string $key): ?SourceTrack;   // null for a local file or an episode
}
```

Web.

```ts
export interface Me { readonly name: string; readonly testData: boolean; readonly library: 'reading' | 'ready'; }
export interface LibraryReadStatus {
  readonly state: 'queued' | 'running' | 'done' | 'failed';
  readonly playlistsDone: number; readonly playlistsTotal: number | null; readonly likedSongs: boolean;
  readonly finishedAt: string | null; readonly error: string | null;
}
export type PlayTrack = Pick<PlaylistItem, ...> & { readonly playlistId?: string };

class SessionStore { readonly me: Signal<Me | null>; load(): Promise<Me | null>; logout(): Promise<void>; }
const sessionGuard: CanActivateFn;      // waits for SessionStore.load()
class ReadingPageComponent {}           // polls libraryRead() every 2 s while on the page
class IndexStore { /* + */ readonly read: Signal<LibraryReadStatus | null>; }
```

## Call stack

**Login and first read** (the sequence diagram of Gate 2, in classes).

1. `GET /api/auth/login` → `LoginController`: `state` and `codeVerifier` (random, 32 bytes) into the session;
   `302` to `IdentityProvider::authorizeUrl(state, base64url(sha256(verifier)))`.
2. `GET /api/auth/callback` → firewall → `CallbackAuthenticator::authenticate`: compare `state` (else `LoginRefused`)
   → `LogIn(code, verifier)` → `IdentityProvider::exchange` → `profile` → `SourceAccountRepository::byExternalId` →
   `SourceAccount::opened` or `loggedInAgain` → `save` (tokens through `TokenCipher`) → `SelfValidatingPassport` with
   the user id and a `RememberMeBadge`.
3. `onAuthenticationSuccess`: `ActingUser::actAs` → `CommandBus::dispatch(QueueLibraryRead(user, first_login))` when
   `!LibraryReadRepository::hasFinishedOnce` → `302 /`. `onAuthenticationFailure`: `302 /login?error=…`.
4. `QueueLibraryReadHandler`, in `Transaction::run`: `active(user)` is null → `LibraryRead::queued` → `save` →
   `CommandBus::dispatch(ReadLibrary(id))` (routed to `library_reads`: an insert into `messenger_messages` in the same
   transaction). A unique violation from a parallel request is caught: a no-op.
5. `worker`: `messenger:consume library_reads` → `ReadLibraryHandler`: `get(id)`; finished → return; `ActingUser::actAs`
   (run's user) → `started` → `PlaylistIndexSync::readStep(user, progress, now + 60 s)`:
   `MusicSource::playlists()` → `progress.listed(n)` → per playlist (unchanged: `playlistDone` only; changed: its own
   transaction as today, then `playlistDone`) until `$until` → after the last playlist `likedSongs()` → fill (only with
   a provider) → `true`. The progress writes go through `LibraryReadRepository::save` after each playlist.
6. Not done → `CommandBus::dispatch(ReadLibrary(id))` again; done → `LibraryRead::done`. `NotLoggedIn` →
   `failed('login_required')`; any other throwable → `failed('source_error')`, logged with the run id, rethrown (no
   retries, so Messenger drops it after logging). `finally` → `ActingUser::forget`.
7. Inside a step: `SpotifyApi` gets `SourceBusy(retryAfter)` → `PlaylistIndexSync` calls `Sleeper::sleep(retryAfter)`
   and asks again, at most three times per call, then lets it through.

**A call to Spotify on behalf of the user.** `SpotifyApi::get` → `AccessTokens::current('spotify')` →
`ActingUser::id` → in `Transaction::run`: `SourceAccountRepository::lockedFor` → `accessToken(now)` or, expired,
`IdentityProvider::refresh` → `SourceAccount::refreshed` → `save` → the bearer token. `LoginRefused` on refresh →
`NotLoggedIn` → `401 not_logged_in` (web) or `failed('login_required')` (worker).

**Insert** (remove the same). `InsertTrackHandler`: `playlists->get` → `assertCanInsert` (the index, as in phase 1)
→ `PlaylistIndexSync::ensureCurrent(user, playlist)`: `MusicSource::items(ref)` → compare the track references in
order with `Playlist::items()` → differ: `syncOne` and throw `PlaylistChanged` (`409 playlist_changed`) →
`MusicSource::insert` → `Playlist::inserted(…, the returned snapshot)` → `save`.

**Refresh on return.** `RefreshSourcePlaylistHandler` → `syncOne`: `snapshotOf(ref)` and `items(ref)`; reload when
the snapshot or the order differs from the index; else nothing.

**Play in a playlist.** `PlayController`: `playlistId` → `PlaylistsQuery::reference(user, id)` (Library, read only) →
`Play(source, reference, positionMs, contextSource, contextReference)` → `PlayHandler` → `Player::play(track, at,
context)` → `SpotifyPlayer`: `PUT /me/player/play {context_uri, offset: {uri}, position_ms}` (no context: `{uris:
[uri]}`) → `404 NO_ACTIVE_DEVICE` → `GET /me/player/devices` → one device or more: retry with the first's `device_id`;
none → `NoActiveDevice`.

**Web start.** `sessionGuard` → `SessionStore.load()` → `GET /api/me`: `401` → `/login`; `library: reading` →
`/reading`; else the route. `ReadingPageComponent` → `libraryRead()` every 2 s → `done` → `SessionStore.load()` →
`/`. `failed` with `login_required` → `/login`; other → the error with the request id and a "Try again" that
calls `refreshIndex()`.

## Test plan

Backend, PHPUnit unless noted. Every Spotify test runs on `MockHttpClient` with JSON shaped like the spike's answers
(`tests/Fixtures/spotify/*.json`, invented titles); none calls Spotify.

Unit — `Account`:
- `SourceAccountTest`: `opened` keeps name and tokens; `accessToken` is null within a minute of expiry, the token
  before; `loggedInAgain` replaces name and tokens; `refreshed` replaces tokens only.
- `TokenCipherTest`: round trip; two encryptions of one value differ (nonce); a value made with an older key id
  still decrypts; an unknown key id throws; a flipped byte throws; a key that is not 32 bytes is refused at
  construction.
- `LogInTest` (fake provider, in-memory repository): a new external id makes a user (`true`); a known one returns
  its user (`false`) with new tokens; `NotAllowedTester` and `LoginRefused` pass through and store nothing.
- `AccessTokensTest`: a valid token comes from the store without a refresh; an expired one is refreshed and saved;
  a refused refresh throws `NotLoggedIn`; no acting user throws `NotLoggedIn`.

Unit — `Library`:
- `LibraryReadTest`: `queued` → `started` → `running`; a second `started` keeps it running; `playlistDone` never
  passes the total; `done` and `failed` set `finishedAt`; a finished read refuses `started`.
- `ReadLibraryHandlerTest` (fake source, in-memory stores, a fixed clock): a small library ends `done` in one step;
  a large one with a short step dispatches the next `ReadLibrary` and ends `done` after several, with the same index
  as one long step; `NotLoggedIn` ends `failed` `login_required`; a finished read is a no-op; the acting user is
  forgotten afterwards, also after a failure.
- `QueueLibraryReadHandlerTest`: queues and dispatches once; a second call while queued or running is a no-op;
  after `done` a new one queues.
- `AudioFeatureFillTest` + : without a provider it looks nothing up and stores nothing.

Unit — `Spotify`:
- `SpotifyTrackMapperTest`: a playlist entry under `item`, a saved track under `track`; ISRC from `external_ids`;
  release date with precision year, month, day; a local file or an episode is skipped.
- `SpotifyMusicSourceTest`: `playlists()` over two pages, editable for own and collaborative, not for followed;
  `items()` over pages via `/items`, never `/tracks`; `403` on items → `ItemsNotReadable`; `insert` sends `{uris,
  position}` and returns the response's snapshot id; `remove` sends top-level `positions: [i]`, never an uri-only
  item; `400`/`403`/`404` on a write → `ChangeRefused`; `429` → `SourceBusy` with `Retry-After`.
- `SpotifyPlayerTest`: play with a context sends `context_uri` and `offset.uri`; without, `uris`; `404
  NO_ACTIVE_DEVICE` with one device retries with its `device_id`; with none → `NoActiveDevice`; pause and seek paths.
- `SpotifyIdentityProviderTest`: the authorize URL holds client id, redirect URI, scopes, state, `S256` challenge;
  exchange posts code and verifier, no secret; `invalid_grant` → `LoginRefused`; `403` on `/me` →
  `NotAllowedTester`; refresh keeps the old refresh token when none comes back.
- `SpotifyApiTest`: bearer token from `AccessTokens`; follows `next`; logs method, path, status and duration and
  never the token.

Unit — `Shared` and wiring:
- `ActingUserTest`: `id` before `actAs` and after `forget` throws `NotLoggedIn`.
- `SourceAdaptersTest`: `fake` hands out the fakes and a provider; `spotify` the Spotify adapters and no provider; any
  other value is refused.
- `DomainIsPlainPhpTest` covers `Account\Domain` (already by folder).

Integration (database):
- `DbalSourceAccountRepositoryTest`: saved tokens are not stored as plain text; round trip; `lockedFor` holds a row
  lock (a second connection with `NOWAIT` fails).
- `DoctrineLibraryReadRepositoryTest`: `active` finds queued and running only; the partial unique index refuses a
  second active read; `hasFinishedOnce`.
- `PlaylistIndexSyncTest` + : `readStep` with a past deadline still finishes the playlist it began; resuming skips
  playlists already read; `syncOne` reloads on a changed order with an unchanged snapshot; `ensureCurrent` throws
  `PlaylistChanged` and reloads when the source differs, passes when equal; a followed playlist with
  `ItemsNotReadable` is indexed with `itemsKnown = false`; `SourceBusy` waits through `Sleeper` and retries; two users
  reading the same track share one recording.
- `MigrationTest`: after the phase 2 migration no row of source `fake` and no orphan recording is left (on a seeded
  database).

API (`WebTestCase`, real container, fakes):
- `LoginTest`: `/api/auth/login` redirects with a state; the callback with the wrong state → `/login?error=
  login_failed`; with a tester the fake refuses → `?error=not_allowed`; a first login queues one read and sets a
  remember-me cookie; a second login queues none; `POST /api/auth/logout` → `204` and `/api/me` → `401`.
- `MeTest`: `401 not_logged_in` without a session; `testData: true` on fakes; `library` is `reading` until a read is
  done.
- `LibraryReadTest`: `GET /api/sync` shows the queued read; after the worker step (consumed in the test with the
  in-memory transport) `done` with counts.
- `RefreshIndexTest` (changed): `204` at once and a queued read; a second request while queued is a no-op.
- `InsertTrackTest`, `RemoveTrackTest` + : the fake source changed behind the index → `409 playlist_changed` and the
  playlist reloaded; `SourceBusy` → `503 source_unavailable`.
- `PlayTest` + : with `playlistId` the fake player receives the playlist's context; another user's playlist id →
  `404 unknown_playlist`.
- `UserSeparationTest`: two users, each sees only their playlists, labels and corrections; a command on the other's
  playlist id → `404 unknown_playlist`.
- Every existing API test logs in with `ApiTestCase::logIn()` (`KernelBrowser::loginUser`); one test asserts that
  each `/api` route but the auth ones answers `401` without a session.

Behat (`api` suite, one new scenario, the spec's US1):
- `Scenario: First login` — not logged in → log in with the fake identity → the library read runs (consumed in
  process) → "I see my playlists".

Web (Vitest + TestBed, `HttpTestingController`):
- `session.store.spec.ts`: `load` keeps `me`; `401` gives `null`; `logout` posts and clears.
- `session.guard.spec.ts`: `null` → `/login`; `reading` → `/reading`; `ready` → passes.
- `not-logged-in.interceptor.spec.ts`: a `401 not_logged_in` on any call navigates to `/login`; other `401`s and
  errors pass through.
- `login-page.component.spec.ts`: the button links to `/api/auth/login`; `?error=not_allowed` shows the tester text
  naming the maintainer; `login_failed` a general one.
- `reading-page.component.spec.ts`: shows "n of m playlists" and the progress bar; polls every 2 s (fake timers);
  `done` reloads the session and goes to `/`; `failed` shows the request id and "Try again"; stops polling when left.
- `app.spec.ts` + : the banner only with `testData`; "Signed in as" and "Log out"; Log out goes to `/login`.
- `index.store.spec.ts` + : refresh queues, follows the read until `done`, then reloads the status and counts a
  refresh; `failed` sets the error.
- `player.store.spec.ts` + : a track with `playlistId` sends it; without, it does not.
- `suggestions.component.spec.ts` + : with `withKeyAndBpm = 0` the notice and no request for suggestions; otherwise
  as before.

Playwright (`make e2e`, the preview build on fakes): `set.spec.ts` logs in through the login screen, waits out the
reading screen, then runs its flow as before. No new flow.

## Least confident decisions

1. **`source_account` through DBAL, not the ORM.** Encryption stays explicit in the repository; with the ORM it
   would need a Doctrine type with a service in it or a lifecycle hook, which AGENTS.md rules out. Every other write
   stays on the ORM.
2. **`LogIn` is an application service the authenticator calls, not a command on the bus**: it has to return the
   user id to log in. The bus stays for the 204 commands.
3. **Every step lists the playlists again** (about 30 calls, ~10 s, of a 60 s step). Simpler than keeping the list
   in the run; if a first read turns out slow, the list goes into `sync_run` as `jsonb` or the step grows to 3 min.
4. **Adapters chosen at runtime** through `SourceAdapters` and a service locator, because the prod container is
   compiled in the image, before `FLOWKEY_SOURCE` is known. Alternative: a separate `APP_ENV` per mode, which doubles
   the configs.
5. **The suggestions notice depends on the index having no key/BPM at all** (`withKeyAndBpm = 0`), so phase 3 needs
   no change to drop it. A single track without key/BPM keeps phase 1's behaviour.
6. **`UserId` moves to `Shared\Domain`**: 35 files change their `use` line. Alternative: `Account` and `Playback` use
   a string, which loses the type at the boundary.
7. **Fake login logs in "Test DJ"** (`fake-dj`) without a Spotify page; the e2e flows and the previews use it. A second
   fake user exists only in tests (code `fake:<id>`).
8. **Rate limit inside a read: three waits per call**, then the step fails and the run is `failed`; "Refresh"
   resumes it. No backoff beyond `Retry-After`.
