# Slice 7 — Expired and revoked access

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`; plan in `../04-slices.md`, entry 7.
Gate 1: if Spotify no longer accepts her login (she removed access, or it expired), she lands on the login screen;
her labels and corrections are kept. Gate 2/3 (*Expired or revoked access*, *A call to Spotify on behalf of the
user*): `LoginRefused` on refresh → `NotLoggedIn` → `401 not_logged_in` in the web, `failed('login_required')` in the
worker; the next login queues a new run. No test calls Spotify. Built in the git worktree `../flowkey-slice` on
`slice/07-expired-access` (`docs/debugging.md`, *A slice in a git worktree*).

Already in place from slices 1–2: `AccessTokens` turns a refused refresh (`LoginRefused`, Spotify's `invalid_grant`)
into `NotLoggedIn`, `SharedErrorCodes` maps it to `401 not_logged_in`, and `notLoggedInInterceptor` sends any screen to
`/login` on it. This slice closes the known gaps of slices 2, 3 and 5 below.

- [x] 7a. A Web API `401` is `NotLoggedIn`. Slices 2, 4 and 5 left it `SpotifyRefused` (`500`) until her stored access
  token expired: after she removed Flowkey's access in her Spotify account, every call failed with a 500 for up to an
  hour. `SpotifyApi` now turns a `401` on any call (read, change, player command) into `NotLoggedIn` with the
  `SpotifyRefused` as its cause, so a web request answers `401 not_logged_in` and a read stops with
  `login_required`; `SpotifyMusicSource` and `SpotifyPlayer` only catch `SpotifyRefused`, so it passes through them.
  Tests: `SpotifyApiTest` (a `401` on `get`, `send` and `put` is `NotLoggedIn`, its cause names the call),
  `SpotifyMusicSourceTest` (a `401` on a change is no `ChangeRefused`; "another refusal stays a refusal" now uses a
  `409`).
- [x] 7b. The worker. `ReadLibraryHandler` marks a read the source stops with `NotLoggedIn` `failed` with
  `login_required` (`LibraryRead::LOGIN_REQUIRED`), logs `library_read.login_required` as a warning (read, user,
  trigger) and ends the step without an exception: nothing in the worker went wrong, so Messenger logs no failure.
  Tests: `ReadLibraryHandlerTest` (failed `login_required`, nothing queued, no `library_read.failed`, nobody acts
  afterwards).
- [x] 7c. The next login reads again. Before, a login read nothing once her library had been read, so a "Refresh"
  stopped for her login stayed stopped. `QueueLibraryReadHandler::readAtLogin`: a login reads her library until it has
  been read once (`first_login`, as before); after that only when her latest read waits for her login
  (`LibraryRead::waitsForLogin`), again with that read's trigger, so a stopped "Refresh" is a `refresh` read that goes
  on where the index stopped and the header follows it. `LibraryReadRepository::latest(user)`: the read queued last;
  `queued_at` keeps whole seconds (Doctrine's `datetimetz_immutable`), so a tie is broken by the time-ordered id
  (UUIDv7). `FakeMusicSource::refuseLoginNext` makes the next call of any kind throw `NotLoggedIn`, as `busyNext` does
  `SourceBusy`. Tests: `LibraryReadTest` (only a `login_required` read waits for a login),
  `DoctrineLibraryReadRepositoryTest` (latest; within one second by id, stored against the id order: red without the
  id in the `ORDER BY`), `LibraryReadsTest` (after a stopped refresh the next login reads again, once; after another
  failure a login reads nothing), `FakeMusicSourceTest` (refuses one call of each kind, changes nothing), and
  `LoginTest` through the API: a request that asks the source answers `401 not_logged_in`, a refresh read ends
  `failed` / `login_required` in `GET /api/sync`, the next login redirects to `/` and reads again (`refresh`), her
  label is kept.
- [x] 7d. The web. A read that ends `failed` / `login_required` showed "Reading your library did not work." on the
  reading screen and a refresh error in the header, though only a new login helps. `waitsForLogin`
  (`session/login-required.ts`) names the rule once; `ReadingPageComponent` and `IndexStore.follow` (its `readEnded`
  now returns the ended read) send her to `/login`, without an error, as `notLoggedInInterceptor` does for a `401`.
  Tests: `reading-page.component.spec.ts` (to `/login`, no alert, no further question), `index.store.spec.ts` (to
  `/login`, no error, no refresh counted).
- [x] 7e. Docs: `docs/spec.md` (US1: what she sees when Spotify no longer accepts her login), `docs/architecture.md`
  (the `401`, the refused refresh, `login_required` in `GET /api/sync`, the callback's read at login, the web side),
  `docs/debugging.md` (the `401`, `library_read.login_required`, what a `login_required` read means),
  `docs/glossary.md` (*Library read*).

## Decisions

- **A `401` is `NotLoggedIn` at once, without a forced refresh and retry.** `AccessTokens` refreshes a minute before
  expiry, so a `401` means Spotify no longer accepts her token (she removed the access); a refresh would be refused
  too. As the plan says (`04-slices.md`, slice 2's log).
- **The read after the next login carries the stopped read's trigger.** A stopped first read is a `first_login` read
  again (she waits on the reading screen, as before); a stopped "Refresh" a `refresh` read, which the header follows
  while she works. No new trigger value, so no migration and no change to Gate 3's `ReadTrigger`.
- **A `login_required` read ends quietly in the worker** (a warning, no exception for Messenger): it is no failure of
  the worker, and Messenger would not retry it anyway (`max_retries: 0`).
- **Her Flowkey session is not ended** when Spotify refuses her login: the screen goes to `/login`, and the login
  replaces her tokens. A screen that only reads the index (the picker, the labels) keeps working until something asks
  Spotify; Gate 2/3 name no logout here.

## Deviations from Gate 3

- `LibraryReadRepository::latest` and `LibraryRead::waitsForLogin` are new; Gate 3's *Types & signatures* names
  neither. Gate 2 says "the next login queues a new run", which needs to know how her latest read ended.
- `FakeMusicSource::refuseLoginNext` is new: the fakes never ask `AccessTokens`, so without it no API test could show
  the chain on fakes.
- `session/login-required.ts` is a new web file (Gate 3's *Files* names none for this slice); `IndexStore` now
  injects the `Router`.

## Assumptions

- The re-login read for a stopped "Refresh" is followed in the header (`IndexStore.load` follows a read on its way),
  not on the reading screen: her library was read once, so `/api/me` says `ready`.
- The spec's wording for US1 is a rule under the scenario, not a new Gherkin scenario: Gate 3's test plan adds no
  Behat scenario for this slice, and the API test covers the chain.

## Proof

Fast checks while building: the narrowest PHPUnit filters per step, PHPStan max, the two Vitest specs and then all
411, `ng build`, `ng lint`, `make fe-mutation INFECTION_BASE=f63f5e6` (`index.store.ts` 64 killed + 1 timeout,
`login-required.ts` 5 of 5, `reading-page.component.ts` 3 of 3 on its changed lines).

Full run on commit cbcf999, `make quality INFECTION_BASE=f63f5e6` (PHPUnit cache and Stryker's incremental reports
cleared first): PHPStan max, no errors; PHPUnit 754 tests, 7339 assertions; CRAP all 613 methods below 10; Infection
on the 8 changed PHP files (`QueueLibraryRead`, `QueueLibraryReadHandler`, `ReadLibraryHandler`, `LibraryRead`,
`LibraryReadRepository`, `DoctrineLibraryReadRepository`, `FakeMusicSource`, `SpotifyApi`): 294 mutants killed, MSI
100%, covered MSI 100%; Behat 15 scenarios, 67 steps passed; lint clean; Vitest 411 tests in 32 files; Stryker logic
`index.store.ts` 65 of 65 (64 killed, 1 timeout) and `login-required.ts` 5 of 5 killed, score 100% (`types.ts`: a
comment only, no mutants); screens: `reading-page.component.ts` 3 of 3 killed on its changed lines; Mermaid 21
diagrams in 43 files parse. `make e2e` on cbcf999: 2 of 2 passed (no new flow, as Gate 3's test plan says).

Reported, not failing: none.
