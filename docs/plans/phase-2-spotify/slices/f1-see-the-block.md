# Follow-up slice F1 — See the block

Log of slice 1 of the follow-up plan [05-followup-large-libraries.md](../05-followup-large-libraries.md) (approved by
the maintainer on 2026-12-19, built in autopilot). Why: on `main` Spotify answered every call `429` with reason `QUOTA_EXCEEDED`
for over an hour, for every user (the limit is per app); Flowkey kept calling, never logged `Retry-After`, and the web
showed a general error. Built in the git worktree `../flowkey-slice` on `slice/f1-see-the-block`
(`docs/debugging.md`, *A slice in a git worktree*).

## What changed

Backend (`api/`):

- **`retry_after` in `spotify.call`** (`SpotifyCallLog`): on a `429` or `5xx` the seconds of Spotify's `Retry-After`
  when it sends them; not on a success or another refusal, and not when the header is a date (Spotify sends seconds).
  `SpotifyBusy::retryAfter()` reads the header for both the log and `SourceBusy`. The identity provider's token calls
  go through the same log, so a rate-limited refresh logs it too.
- **`SpotifyBlock`** (`App\Spotify`), a collaborator of `SpotifyApi`: after every answer, a `429` stores "blocked
  until" (now + its `Retry-After`, or 30 s when it names none; rounded up to a whole second) in the cache pool
  `spotify.block_cache`
  (`config/packages/cache.yaml`, Symfony's `doctrine_dbal` adapter on the app's own connection: shared by `php` and
  `worker`, no new service, no new dependency). Before every call (`get`, `send`, `put`, every page of a list)
  `SpotifyApi` asks it first: during a block the call is `SourceBusy` with the seconds left (rounded up) and `retryAt`,
  without a request and without refreshing the DJ's token, so Flowkey's own calls never make a block longer. A shorter
  block does not end a longer one (php and worker can meet 429s at once). The item expires at the block's end: the
  adapter then no longer hands it out, but its row stays in `cache_items` until the next block replaces it. Logs:
  `spotify.blocked` (`until`, `seconds`, `default`) when a block is stored, `spotify.call_skipped` (`call`,
  `blocked_until`) per call held back.
- **Table `cache_items`**: migration `Version20261219000001`, the columns of the adapter's own `createTable()` on
  PostgreSQL. A migration and not the adapter's table creation on first write: the project changes its schema only
  through migrations (as for `messenger_messages`, `auto_setup` off). Tests empty it with the rest
  (`tests/Support/Database.php`), so no block leaks from one test to the next; unit tests use an `ArrayAdapter` on the
  test's `MockClock`.
- **`SourceBusy::$retryAt`** (nullable): the moment the source named. `SpotifyBusy::check` sets it for every `429` (its
  wait, or the 30 s default) and for a `5xx` with a `Retry-After`, rounded up to a whole second; `SpotifyBlock` sets it
  to the block's end. The 503 body (`ApiExceptionSubscriber`, the `Shared\UI` refusal path; the status map
  `SharedErrorCodes` is unchanged) gets `retryAt` in ISO 8601, UTC (`2026-12-19T13:30:00+00:00`), also rounded up to
  the second, when it is known, nothing otherwise.
- **`FakeMusicSource::busyNext(?until)`**: with a moment, the next call is `SourceBusy` with that `retryAt`, as a 429
  with a `Retry-After`. Only for the API test of `retryAt`; the fake's preview "busy mode" stays with F2.

Frontend (`web/`):

- `api/source-busy.ts`: `retryAtOf(failure)` (the `retryAt` of a `source_unavailable` error, or null) and
  `limitedText(retryAt)`: "Spotify is limiting Flowkey right now; try again after 14:30." in the DJ's local time.
- `SetStore` (insert, remove, the source playlist's refresh) and `PlayerStore` (play, pause, seek) keep `retryAt` on
  their failures; the source playlist and the player bar show the limit text with it, and their existing texts
  without it ("Spotify is busy. Try again in a moment.", "Could not refresh the playlist.", "Could not control
  Spotify."), each with the request id as before.

Docs: `docs/architecture.md` (Spotify adapter, `cache_items`, logs, error codes), `docs/debugging.md` (`retry_after`,
what a block looks like in the log, how to see its end in `cache_items`, how to end it early), this log.

## Decisions

- **Only a 429 blocks.** A `5xx` with a `Retry-After` is Spotify failing, not a per-app limit; it gives `retryAt` on
  its own `SourceBusy` but blocks nothing.
- **A 429 that names no wait blocks for 30 s** (no `Retry-After`, `0`, or a date form; orchestrator's decision after
  the review): Spotify's rate limit is a rolling 30-second window, and Flowkey must never keep calling on a bare 429 as
  `main` did. Its `SourceBusy` waits 30 s too (a read's busy-wait sleeps it out instead of hitting the block after 1 s),
  with that `retryAt`. `spotify.call` still logs only what Spotify sent (no `retry_after`); `spotify.blocked` says
  `"default": true`.
- **`retryAt` only when there is a moment.** A 5xx without the header, or an unreachable Spotify, keeps the old 503
  without `retryAt` (its `retryAfterSeconds` of 1 is a guess, not a moment to show the DJ).
- **Moments are rounded up to a whole second** where they are stored (`SpotifyBlock`) and where they are named (the
  503), so the log, the cache and the 503 agree, and a retry at the second named never meets the block (review: the
  block ending at 14:30:00.6 while the 503 said 14:30:00).
- **The time is rounded up to the minute** (14:30:20 → "14:31"), so the time the DJ reads is never early; **the date is
  added when the moment is not today** ("14:30 on 20 Dec"): a daily quota (the plan's *Open* question) would otherwise
  say a time that has already passed today.
- **The block is checked before the DJ's token is read**, so a block also holds back a token refresh it would need
  (`SpotifyApiTest::a_block_holds_back_the_refresh_of_an_expired_token_too`).

## Deviations from the plan

- Two log lines more than the plan names (`spotify.blocked`, `spotify.call_skipped`): with them the log shows when a
  block began, until when, and that nothing was sent meanwhile (`docs/debugging.md`).
- The plan's frontend item "the 503 message uses `retryAt`" covers more than one message: the change error, the source
  playlist's refresh error and the player bar's error, the three places that show a refusal of a call that needs
  Spotify.
- Not in F1 (as the brief says): the header or reading screen for a read that failed with `source_busy`, because
  `GET /api/sync` gives no time yet (F2 adds `resumesAt`); the fake source's busy mode for a preview (F2).

## Known gaps

- `SpotifyBlock` reads the stored moment and then saves the new one, not atomically: two 429s at the same moment in php
  and the worker with different waits can let the shorter overwrite the longer. The harm is at most one call too early
  (which meets a 429 again and stores the longer block). Noted, not fixed (review, 2026-12-19).

- `SpotifyIdentityProvider` talks to Spotify outside `SpotifyApi`: the token exchange and refresh go to the accounts
  service (a separate service, so not checked against the block), and the profile at login is one `GET /v1/me` that
  neither checks nor stores a block. A login during a block therefore sends that one call (and fails as before, "could
  not finish the login"). Left as it is: one call per login, and the plan names `SpotifyApi` only.

## Proof

Test first throughout. New and changed tests: `SpotifyBlockTest` (block, rounding up to a whole second, remaining
seconds, end, shared pool, a shorter block, expiry, the 30 s default for a 429 without a wait, answers that block
nothing), `SpotifyApiTest` (`retry_after` per status, `retryAt` per status and rounded up, no request during a block
from another instance on the same pool, no refresh of an expired token during a block, calls go again at its end, the
skipped-call log), `SpotifyBlockStorageTest` (integration: the row in `cache_items`, seen after a kernel reboot,
emptied by the test reset), `ApiExceptionSubscriberTest` (`retryAt` in UTC, rounded up) and `InsertTrackTest`
(`retryAt` in the 503; none without it), `FakeMusicSourceTest`; Vitest `source-busy.spec.ts`, the stores' and the
components' specs (set page change and refresh, player bar).

First commit (`1115e1f`): `make quality INFECTION_BASE=claude/modest-davinci-uerrrt` green (PHPUnit 869, PHPStan max,
CRAP all below 10, Infection 100% MSI on 344 mutants, Behat 15/15, Vitest 434, Stryker logic 100%, screens' changed
lines 4/4 killed, Mermaid parses) and `make e2e` 2/2. The review fixes come in a second commit; its full run is in the
report to the orchestrator.
