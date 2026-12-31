# Slice 7 — Expired and revoked access

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`; plan in `../04-slices.md`, entry 7.
Gate 1: if Spotify no longer accepts the DJ's login (the DJ removed access, or it expired), the DJ lands on the login
screen; their labels and corrections are kept. Gate 2/3 (*Expired or revoked access*, *A call to Spotify on behalf of
the user*): `LoginRefused` on refresh → `NotLoggedIn` → `401 not_logged_in` in the web, `failed('login_required')` in
the worker; the next login queues a new run. No test calls Spotify. Built in the git worktree `../flowkey-slice` on
`slice/07-expired-access` (`docs/debugging.md`, *A slice in a git worktree*).

Already in place from slices 1–2: `AccessTokens` turns a refused refresh (`LoginRefused`, Spotify's `invalid_grant`)
into `NotLoggedIn`, `SharedErrorCodes` maps it to `401 not_logged_in`, and `notLoggedInInterceptor` sends any screen to
`/login` on it. This slice closes the known gaps of slices 2, 3 and 5 below.

- [x] 7a. A Web API `401` is `NotLoggedIn`. Slices 2, 4 and 5 left it `SpotifyRefused` (`500`) until the DJ's stored
  access token expired: after the DJ removed Flowkey's access in their Spotify account, every call failed with a 500 for
  up to an hour. `SpotifyApi` now turns a `401` on any call (read, change, player command) into `NotLoggedIn` with the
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
- [x] 7c. The next login reads again. Before, a login read nothing once the DJ's library had been read, so a "Refresh"
  stopped for their login stayed stopped. `QueueLibraryReadHandler::readAtLogin`: a login reads the DJ's library until
  it has been read once (`first_login`, as before); after that only when their latest read waits for their login
  (`LibraryRead::waitsForLogin`), again with that read's trigger, so a stopped "Refresh" is a `refresh` read that goes
  on where the index stopped and the header follows it. `LibraryReadRepository::latest(user)`: the read queued last;
  `queued_at` keeps whole seconds (Doctrine's `datetimetz_immutable`), so a tie is broken by the time-ordered id
  (UUIDv7). `FakeMusicSource::refuseLoginNext` makes the next call of any kind throw `NotLoggedIn`, as `busyNext` does
  `SourceBusy`. Tests: `LibraryReadTest` (only a `login_required` read waits for a login),
  `DoctrineLibraryReadRepositoryTest` (latest; within one second by id, stored against the id order: red without the
  id in the `ORDER BY`), `LibraryReadsTest` (after a stopped refresh the next login reads again, once; after another
  failure a login reads nothing), `FakeMusicSourceTest` (refuses one call of each kind, changes nothing), and
  `LoginTest` through the API: a request that asks the source answers `401 not_logged_in`, a refresh read ends
  `failed` / `login_required` in `GET /api/sync`, the next login redirects to `/` and reads again (`refresh`), the DJ's
  label is kept.
- [x] 7d. The web. A read that ends `failed` / `login_required` showed "Reading your library did not work." on the
  reading screen and a refresh error in the header, though only a new login helps. `waitsForLogin`
  (`session/login-required.ts`) names the rule once; `ReadingPageComponent` and `IndexStore.follow` (its `readEnded`
  now returns the ended read) send the DJ to `/login`, without an error, as `notLoggedInInterceptor` does for a `401`.
  Tests: `reading-page.component.spec.ts` (to `/login`, no alert, no further question), `index.store.spec.ts` (to
  `/login`, no error, no refresh counted).
- [x] 7f. Review fixes.
  - A Spotify `401` refreshes the DJ's token once and retries the call (7a sent the DJ to `/login` at once): Spotify can
    reject a token early while their refresh token still works, and a needless login lost the screen the DJ was on.
    `AccessTokens::refreshedAfter(refused)` refreshes under the same lock and re-check as `current()`, and does not
    refresh again when another process replaced the refused token meanwhile. `SpotifyApi` sends the same call once
    more with the new token (a `401` applied nothing, so a change is safe to repeat). A refused refresh or a second
    `401` is `LoginNoLongerAccepted`, a new subclass of `NotLoggedIn` (no longer `final`) for a login the source
    refused. Tests: `AccessTokensTest` (6 new), `SpotifyApiTest` (for a read, a change and a player command: retried
    with the new token, one refresh; a refused refresh, one request; a second `401`).
  - Only a refused login is `login_required`: `ReadLibraryHandler` matches `LoginNoLongerAccepted`. Any other
    `NotLoggedIn` (nobody acting: a programming error) fails as `source_error` and goes to Messenger, which records
    it. `FakeMusicSource::refuseLoginNext` throws `LoginNoLongerAccepted`. Test: `ReadLibraryHandlerTest`.
  - Opening the app while the DJ's latest read waits for their login sends the DJ to `/login` (`IndexStore.load`), as a
    followed read does; before, a Refresh stopped while the tab was closed went unnoticed. No loop: `App` calls
    `load()` only once the DJ is known with a ready library, and the login screen asks nothing. Tests:
    `index.store.spec.ts`, `app.spec.ts` (from `/` to the login screen, nothing asked there). `docs/spec.md`'s US1 rule
    says so.
  - `QueueLibraryReadHandler`'s docblock reflowed to the line width, the login rule apart from the stalled take-over.
    The take-over holds for a login's read too: a login before the DJ's first read was done, while that read has
    stalled, takes it over, as "Refresh" does.
- [x] 7e. Docs: `docs/spec.md` (US1: what the DJ sees when Spotify no longer accepts their login),
  `docs/architecture.md` (the `401`, the refused refresh, `login_required` in `GET /api/sync`, the callback's read at
  login, the web side), `docs/debugging.md` (the `401`, `library_read.login_required`, what a `login_required` read
  means), `docs/glossary.md` (*Library read*).

## Decisions

- **A `401` refreshes once and retries** (review fix, 7f), instead of `NotLoggedIn` at once as the plan said: Spotify
  can reject a token early, so only a refused refresh or a second `401` means it no longer accepts the DJ's login.
- **`LoginNoLongerAccepted` tells a refused login from nobody acting**: both stay `NotLoggedIn` (`401` in the web),
  but only the first is `login_required` in a read. Unreadable tokens and a missing account stay plain `NotLoggedIn`.
- **The read after the next login carries the stopped read's trigger.** A stopped first read is a `first_login` read
  again (the DJ waits on the reading screen, as before); a stopped "Refresh" a `refresh` read, which the header follows
  while the DJ works. No new trigger value, so no migration and no change to Gate 3's `ReadTrigger`.
- **A `login_required` read ends quietly in the worker** (a warning, no exception for Messenger): it is no failure of
  the worker, and Messenger would not retry it anyway (`max_retries: 0`).
- **The DJ's Flowkey session is not ended** when Spotify refuses their login: the screen goes to `/login`, and the login
  replaces their tokens. A screen that only reads the index (the picker, the labels) keeps working until something asks
  Spotify; Gate 2/3 name no logout here.

## Deviations from Gate 3

- `LibraryReadRepository::latest` and `LibraryRead::waitsForLogin` are new; Gate 3's *Types & signatures* names
  neither. Gate 2 says "the next login queues a new run", which needs to know how the DJ's latest read ended.
- `FakeMusicSource::refuseLoginNext` is new: the fakes never ask `AccessTokens`, so without it no API test could show
  the chain on fakes.
- `AccessTokens::refreshedAfter(AccessToken)` and `Shared\Application\LoginNoLongerAccepted` are new (review fix
  7f), and `NotLoggedIn` is no longer `final`; Gate 3's *Types* has `AccessTokens::current` only.
- `session/login-required.ts` is a new web file (Gate 3's *Files* names none for this slice); `IndexStore` now
  injects the `Router`.

## Assumptions

- The re-login read for a stopped "Refresh" is followed in the header (`IndexStore.load` follows a read on its way),
  not on the reading screen: the DJ's library was read once, so `/api/me` says `ready`.
- The spec's wording for US1 is a rule under the scenario, not a new Gherkin scenario: Gate 3's test plan adds no
  Behat scenario for this slice, and the API test covers the chain.

## Known gaps

- **A login during a read about to fail.** If the DJ's login callback runs while a read is still running (so it queues
  none) and that read then fails with `login_required` (its step held a token from before the login), their latest read
  waits for their login although the DJ just logged in: the next app load sends the DJ to `/login` once more, and that
  login reads again. Unlikely (a running step asks `AccessTokens` per call and so picks up the new tokens); no code for
  it.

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

First full run after the review fixes, on f8bb3f1: Infection red, one escaped mutant (`>= 300` → `> 300` in
`SpotifyApi`): the rewrite of the 401 tests had cut `another_refusal_is_refused_with_its_status` out of
`SpotifyApiTest`. Restored in f31ad4b.

Final full run on commit f31ad4b (after the review fixes), `make quality INFECTION_BASE=f63f5e6`, caches cleared
first: PHPStan max, no errors; PHPUnit 767 tests, 7391 assertions; CRAP all 616 methods below 10; Infection on the 11
changed PHP files (the 8 above plus `AccessTokens`, `LoginNoLongerAccepted`, `NotLoggedIn`): 319 mutants killed, MSI
100%; Behat 15 scenarios, 67 steps passed; lint clean; Vitest 413 tests in 32 files; Stryker logic `index.store.ts`
69 of 69 (68 killed, 1 timeout) and `login-required.ts` 5 of 5 killed, score 100%; screens: `reading-page.component.ts`
3 of 3 killed on its changed lines; Mermaid 21 diagrams in 43 files parse. `make e2e` on f31ad4b: 2 of 2 passed.

Reported, not failing: none.
