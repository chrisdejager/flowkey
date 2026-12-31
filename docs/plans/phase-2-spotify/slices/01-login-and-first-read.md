# Slice 1 — Login and first read on fakes (walking skeleton)

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`; plan in `../04-slices.md`, entry 1.
Spec: US1 (first login). Everything runs on fakes: no tokens, nothing of Spotify.

- [x] 1a. Shared. `UserId` moved from `Library\Domain` to `Shared\Domain` (with `Shared\Domain\InvalidValue`);
  `ActingUser` (`actAs`, `forget`, `id()` throws `NotLoggedIn`), `NotLoggedIn` → `401 not_logged_in`
  (`SharedErrorCodes`). `Library\Infrastructure\ActingCurrentUser` replaces `SeededCurrentUser`. `SourceAdapters`
  picks the adapters by `FLOWKEY_SOURCE` (`fake` or `spotify`, default `fake`; only the fake branch is wired, the
  spotify branch throws "No … adapter for the source spotify yet."). Without an `AudioFeatureProvider` for the source,
  `AudioFeatureFill` does nothing. `CommandLoggingMiddleware` logs `command queued` for a message sent to a transport.
  Tests: `UserIdTest`, `ActingUserTest`, `SharedErrorCodesTest`, `SourceAdaptersTest`, `ActingCurrentUserTest`,
  `AudioFeatureFillTest`, `CommandLoggingMiddlewareTest`.
- [x] 1b. Account. `SourceAccount` (`opened`, `loggedInAgain`) and `SourceAccountRepository` (DBAL: `app_user` and
  `source_account` upserted in one transaction), `IdentityProvider` port with `Profile`, `LoginRefused`,
  `NotAllowedTester`; `FakeIdentityProvider` ("Test DJ", `fake-dj`; codes `fake:<id>`; `not-a-tester` is refused as a
  tester would be); `LogIn` (code + verifier → user id); `UserQuery`. Token value objects exist but nothing stores them
  yet (slice 2). Tests: `SourceAccountTest`, `LogInTest`, `FakeIdentityProviderTest`, `DbalSourceAccountRepositoryTest`;
  the architecture test keeps `Account` independent but for its UI.
- [x] 1c. Security. `symfony/security-bundle` (approved in the brief). One firewall over `^/api/`, lazy:
  `CallbackAuthenticator` (route `api_auth_callback`; `state` and PKCE verifier taken out of the session once,
  compared with `hash_equals`; `LogIn`; success queues the first read and redirects to `/`, failure to
  `/login?error=not_allowed|login_failed`), remember-me for a year (signature on the user identifier, `samesite lax`),
  `POST /api/auth/logout` → `204` (`LogoutSubscriber`), `JsonEntryPoint` → `401 not_logged_in` with the request id,
  `AccountUserProvider`, `ActingUserSubscriber` (sets the acting user from the security token on every request).
  `GET /api/auth/login` (`LoginController`), `GET /api/me` (`MeController`: `{name, testData, library}`).
  Tests: `LoginTest` (14), `MeTest`, `LoginRequiredTest` (every route but `/api/auth/*` answers 401 without a
  session), `UserSeparationTest`, `AccountUserProviderTest`, `SubscribersTest`.
- [x] 1d. Library reads. `LibraryRead` aggregate over `sync_run` (queued → running → done | failed; a finished read
  refuses to start again), `LibraryReadRepository` (Doctrine; `add` is `INSERT … ON CONFLICT DO NOTHING` on the
  partial unique index, so a second queue is a no-op), `QueueLibraryRead` (sync bus; a first-login read only when none
  is done yet) and `ReadLibrary` (routed to the `library_reads` transport, `max_retries: 0`): one step that reads the
  whole library, marks the run done or `failed` with `source_error`, logs `library_read.done|failed`.
  `RefreshIndex` now queues a read and answers `204` at once. `GET /api/sync` (`{state, finishedAt, error}`, 404 before
  the first). `RefreshIndexCommand` became `ReadLibraryCommand` (`flowkey:library:read <user id>`), which reads in the
  foreground without a run. Tests: `LibraryReadTest`, `LibraryReadsTest`, `DoctrineLibraryReadRepositoryTest`,
  `RefreshIndexTest`, `FixtureCommandsTest`.
- [x] 1e. Migrations. `Version20261215000001`: the phase 1 test data and the seeded user go (labels, corrections,
  found on, Liked songs, playlists, fake references, orphaned recordings); `app_user` gets `display_name` and
  `created_at`; new `source_account` and `sync_run`. `Version20261215000002`: `messenger_messages`.
  Test: `TestDataRemovalTest` (a database as phase 1 left it, migrated).
- [x] 1f. Ops. `worker` service in `compose.yaml` (dev, `--limit=1`) and `compose.deploy.yml` (prod image,
  `--time-limit=3600`, `stop_grace_period: 90s`); php and worker get `FLOWKEY_SOURCE` and `APP_SECRET`.
  `prod-entrypoint.sh` no longer reads the index, seeds the fake source only on fakes, and makes an `APP_SECRET` on
  fakes when it is empty. `make fixtures` only seeds; `make worker-logs`; `make e2e` starts the preview from empty.
- [x] 1g. Tests logged in. `ApiTestCase` logs in `TestUser` before every test (`logIn()`, `logOut()`);
  `Database` truncates the new tables and inserts the test user; `Worker` runs the in-memory transport in tests.
  Behat: `TestApi` sends every request with a logged-in session; `login.feature` "First login" (US1,
  `LoginContext`).
- [x] 1h. Web. `SessionStore` (`me`, `load`: null on 401, `logout`), `sessionGuard` (nobody → `/login`, reading →
  `/reading`, a known ready user passes without asking again), `notLoggedInInterceptor` (any `401 not_logged_in` →
  `/login`), `LoginPageComponent` (`/login`, the closed-test text naming the maintainer), `ReadingPageComponent` (`/reading`,
  a spinner, asks `GET /api/sync` every 2 s, then loads the session and opens the picker; a failure shows "Try
  again"). `App`: login and reading are bare screens (route data `bare`); the banner only with `testData`; "Signed
  in as <name>" and "Log out"; the index status loads once the DJ is known with a ready library. `IndexStore.refresh`
  queues, follows `/api/sync` until done, then reads the status. e2e: `web/e2e/login.ts`, used by both flows.
  Tests: `session.store.spec.ts`, `session.guard.spec.ts`, `not-logged-in.interceptor.spec.ts`,
  `login-page.component.spec.ts`, `reading-page.component.spec.ts`, `app.spec.ts`, `index.store.spec.ts`,
  `set.store.refresh.spec.ts`.
- [x] 1i. Docs: `docs/architecture.md` (fit, domain map, endpoints, data, the login flow, decisions 6 and 8),
  `docs/design.md`, `docs/glossary.md`, `docs/debugging.md` (worker logs, `flowkey:library:read`), `docs/deploy.md`
  (worker, `FLOWKEY_SOURCE`, `APP_SECRET`, `make e2e`).

## Dependencies

- `symfony/security-bundle` 8.1.14 (approved in the brief): the firewall, the custom authenticator, remember-me.
- `symfony/doctrine-messenger` 8.1.12 (approved by the maintainer, 2026-12-15): Messenger's Doctrine transport for
  `doctrine://default`, which Gate 2 decision 4 and `AGENTS.md` name for the library reads. Its table
  `messenger_messages` comes from our migration `Version20261215000002` (`auto_setup: false`). Tests keep the
  `in-memory://` transport (`api/.env.test`) and run the worker in process (`tests/Support/Worker.php`), as Gate 3
  plans; the dev stack, the previews and `make e2e` use the Doctrine transport.

## Proofs (fast checks, before the full run)

PHPUnit 473 tests OK; CRAP all 478 methods below 10; Infection on the 86 changed PHP files MSI 100% (628 killed);
PHPStan max clean; Behat 15 scenarios; Vitest 370 tests; Stryker on the changed logic files 100%; strict build and
typed lint clean; `make docs-check` (21 diagrams).

With the Doctrine transport:
- Dev stack: `/api/me` 401 → `/api/auth/login` → callback `302 /` → `/api/me` `library: reading` → `/api/sync`
  queued, running, done (158 playlists, 300 Liked songs from `fixtures/library-sample`) → `library: ready`. php logs
  `command queued` for `ReadLibrary`, the worker (`make worker-logs`) `command handled` and `library_read.done`.
- `make e2e`: 2 of 2 flows pass, each logging in through the login screen; the first waits out the reading screen
  while the preview's worker reads the fixtures (`library_read.done`, no errors in its log).

## Deviations from Gate 3

- `GET /api/sync` exists already, in a thin form (`{state, finishedAt, error}`; no progress fields until slice 3), so
  the reading screen and "Refresh" can follow a read.
- `/api/me` answers `library: 'reading' | 'ready'` as in `03-program-design.md` (Gate 2 sketched an object).
- "Only the first login queues a read when none is done yet" lives in `QueueLibraryReadHandler`, not in the
  authenticator; `LogIn` returns only the `UserId` (no "is new" flag: the read decides by `hasFinishedOnce`).
- `LibraryReadRepository::add(): bool` (`ON CONFLICT DO NOTHING`) instead of `active()` plus a caught unique
  violation; `SourceAccountRepository::nextUserId()` added.
- `sync_run` has no progress columns yet (slice 3); `source_account` no token or version columns (slice 2).
- A failed read is marked `failed` with `source_error`; `login_required` comes with slice 7. The log lines carry the
  run id in their context, not in place of the request id on every line.
- `ReadLibraryCommand` records no run; it is the foreground read for debugging.
- On fakes the prod entrypoint makes an `APP_SECRET` when none is set; any other source refuses to start without one
  (the maintainer sets it in the server's `.env` for `main` before slice 2).
- `make e2e` removes the preview's volumes first, so every run logs in for the first time.
- The dev worker handles one message per start (`--limit=1`) and restarts, so it never runs stale code.
- The login and reading screens are bare (no banner, header or player bar), as in the mockups; the app shows nothing
  around the outlet until the first navigation is decided.
- The guard lets a failed `GET /api/me` (other than 401) through, so the screen's own requests show the failure with
  their request id.

## Review

- CSRF leg of Gate 2 decision 3 enforced: `Shared\UI\JsonOnlySubscriber` (kernel.request 16: after the router and
  the request id, before the firewall, so it covers the logout too) refuses every `POST /api/*` whose Content-Type is
  not JSON (`Request::getContentTypeFormat()`, so `; charset=utf-8` passes) with `UnsupportedMediaType` →
  `415 unsupported_media_type` (`SharedErrorCodes`). Before, `CommandBody::of` decoded any body, and refresh-index and
  logout read none. The web sends `application/json` on every POST (`HttpClient` with an object body); two tests
  that posted without a Content-Type now send it (`PlayTest`, Behat `PlayerContext`). Tests: `JsonOnlyTest` (text,
  form, multipart and no type → 415 and no label made; JSON with a charset → 204; a form logout → 415 and the DJ stays
  logged in; a GET needs no JSON), `JsonOnlySubscriberTest`, `SharedErrorCodesTest`. The comment in `security.yaml`
  names the subscriber; `docs/architecture.md` (endpoints, decision 7) has the rule.
- `README.md`: `make fixtures` only seeds the fake source; the first login (or Refresh) reads it.
- `docs/architecture.md`, Fit: the worker's two ports are two edges, as for the api.
- Proofs: API suite 147 OK, narrow unit tests OK, Behat 15, PHPStan clean, Infection on the changed files 100%
  (26 killed), `make docs-check`, `make e2e` 2 of 2.

Second round (the maintainer's decisions of 2026-12-15, `../00-status.md`):

- Fake-data purge: `flowkey:fake-data:purge` (`Shared\Infrastructure\FakeData\FakeDataPurge`, plain SQL in one
  transaction, idempotent) removes the users whose only source account is `fake` with all their rows (reads, labels,
  corrections, found on, Liked songs, playlists), every row of source `fake` (also a real user's fake account,
  playlists and Liked songs), the fake source references, and the recordings no reference is left for (with their
  key/BPM, found on and corrections). `prod-entrypoint.sh` runs it on every start with `FLOWKEY_SOURCE` other than
  `fake`. The one-off migration `Version20261215000001` stays as it is: it has run everywhere, and a migration must not
  change once run. Test: `FakeDataPurgeTest` (fake and real data side by side, only the fake goes, a second run
  removes nothing). Checked by hand: the prod image started with `FLOWKEY_SOURCE=spotify` purges the preview's fake
  data, and refuses to start without `APP_SECRET`.
- Secure cookies: `FLOWKEY_COOKIE_SECURE` (`api/.env`: false) sets `cookie_secure` of the session and `secure` of
  remember-me. Test: `SecureCookiesTest` (both cookies `Secure` when true, neither by default).
- Logout ends remember-me: migration `Version20261215000003` adds `app_user.logged_out_at`; `LogoutSubscriber`
  records it (`UserSessions` port, `DbalUserSessions`); `UserQuery::user()` returns a `UserView` (name and last
  logout) instead of `displayName()`; `SecurityUser::getLoggedOutAt()` is in `signature_properties`. Also
  `SecurityUser` is an `EquatableInterface` on id and last logout, so a session of the DJ's on another device ends at
  the logout too (one line; without it only the cookies would). Tests in `LoginTest`: a remember-me cookie copied
  before the logout gets 401 after it (red with the old signature), a session on another device ends, another user
  stays logged in; `DbalSourceAccountRepositoryTest` (the logout is recorded for the DJ only),
  `AccountUserProviderTest`.
- Known gap: a read stuck in `running` (the worker died, or marking it failed failed) blocks the next one, as
  `sync_run_active` allows one queued or running read per user. Slice 3 adds `updated_at` with the progress and lets a
  new request take over a stale run; until then it needs `UPDATE sync_run SET state = 'failed', ...` by hand.
- Per-instance settings: compose-deploy has one `.env` per repo, shared by every branch. `compose.deploy.yml` now
  loads `${DEPLOY_CONFIG}/${DEPLOY_NAME}.env` into php and the worker (`env_file`, `required: false`; locally a
  path that never exists), and no longer sets `FLOWKEY_SOURCE` or `APP_SECRET` in `environment:`, which would
  override the file. Only `flowkey--main.env` exists, so previews stay on fakes. `docs/deploy.md` describes both files
  and what `main`'s holds (`FLOWKEY_SOURCE`, `FLOWKEY_COOKIE_SECURE`, `APP_SECRET`); `docs/architecture.md` follows.
- Proofs: PHPUnit 491 OK; CRAP all below 10; Infection on the 11 files changed since 60bc8ce MSI 100% (46 killed);
  PHPStan clean; Behat 15; `make docs-check`; `make e2e` 2 of 2.

## Proof

The one full run, on commit `e485b4851d4745d9dc4c1a3d7452ca90a7352525` against the slice's base `a11194a` (test
cache cleared first), with no change needed:

- `make test`: PHPUnit 491 tests (5779 assertions) OK; Behat 15 scenarios, 65 steps; Vitest 31 files, 370 tests.
- `make quality INFECTION_BASE=a11194a811ed6836d87908e2ce79badfb7079e96`: PHPStan max no errors; CRAP all 491
  methods below 10; Infection on the 94 PHP files changed in the slice MSI 100% (674 killed); Behat green; strict
  build, typed lint ("All files pass linting"), Vitest 370; Stryker on the changed logic files 100% (560 killed, 1
  timeout); `make docs-check` 21 diagrams parse.
- `make e2e`: 2 of 2 flows, each logging in through the login screen.
- Reported, not failing (Stryker, changed lines of screen components): `reading-page.component.ts` 1 survivor;
  `track-options.component.ts` 2 (a file this slice did not change, in the incremental report).
