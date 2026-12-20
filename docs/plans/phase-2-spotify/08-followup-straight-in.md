# Follow-up F7 — straight in, on a made-up library made at seed time

An addition to phase 2, after F6 ([07-followup-sample-library.md](07-followup-sample-library.md)). Chris, 2026-12-20,
on PR 33: a made-up library should need no login ("straight in, read ready"), and it should not be ~160 committed CSV
files but be made by a generator when the stack is set up. Short plan, then autopilot; built on the session branch
after F6, in the same pull request (PR 33).

## Product

1. **Straight in on fakes.** On the fake source (`make setup`, the previews, later the demo) the app opens in the
   picker as "Test DJ": no login screen, no waiting screen; her made-up library is already read. Spotify (`main`) is
   unchanged: the Spotify login, her first read, everything else.
2. **The header on fakes shows neither "Signed in as Test DJ" nor "Log out"**: there is nothing to log out of, and the
   test-data banner already says it is a sample library. (Proposal, Chris to confirm with this plan.)
3. **The made-up library itself is F6's**: the same shape (159 playlists, 13 read-only, 300 Liked songs, the sets, the
   rhythm playlists, the followed ones, the messy names), the same cases, the greyed-rows set, nobody's music. Made
   from a **fixed seed**, so every stack, preview and screenshot shows the same library and a bug can be replayed.
4. **"Refresh" on fakes still reads the fake source again**, as today; inserts and removes on a preview still survive
   a redeploy (the seed runs the first time only).

## Architecture

- **The generator moves into PHP**: `App\Library\Infrastructure\Fake\Sample\` builds a `FakeSourceState` straight from
  word lists and a seeded `Random\Randomizer` (an engine that gives the same numbers on every platform, e.g.
  `Xoshiro256StarStar` with a fixed seed); no CSV in between. It ports `tools/library-sample` (catalogue, names, shape,
  cases; the local file, episode and removed track as the fake source's other entries, so `ExtraPlaylists` is not
  needed for it). Infrastructure, next to the other fakes: the domain does not know it.
- **`flowkey:fake-source:seed`** without a directory seeds the made-up library; with a directory it imports an
  Exportify export as now (`fixtures/exportify-sample` for the tests and `make e2e`).
- **Read ready**: the seed (or a step right after it, `make fixtures` and the prod entrypoint run both) opens Test DJ's
  account and reads the library in the foreground, unpaced, as a recorded, finished read: so the header says the
  library is ready and the login's first-read check (`hasFinishedOnce`) queues nothing. Reuse the read the worker
  does; no second way of reading.
- **Automatic login on fakes**: a Symfony authenticator, active only when `FLOWKEY_AUTO_LOGIN=true`, logs a request
  without a session in as Test DJ (through `LogIn` with the fake identity, as the callback does) and starts the
  session and remember-me cookie as a normal login. The container refuses `FLOWKEY_AUTO_LOGIN=true` with any source
  but `fake`. On in `api/.env` for dev and in the preview/demo settings; off in the test environment (API tests keep
  testing `401`) and in `make e2e` (which keeps testing the login flow and the first read on `exportify-sample`).
- **`GET /api/me`** says whether the login is automatic (e.g. `autoLogin: true`), so the header hides its two items.
- **Removed**: `fixtures/library-sample`, `tools/library-sample`, `make library-sample` and `make library-sample-check`
  (and its place in `make quality` and in `AGENTS.md`), the `./fixtures` mount on `web`, the `fixtures` chown in
  `.claude/hooks/cloud-up.sh`. `fixtures/exportify-sample` stays.
- **The made-up library replaces `library-sample` everywhere it was used**: `make fixtures`, `make setup`, the prod
  entrypoint (first start of a preview), the docs (`deploy.md`, `debugging.md`, `glossary.md`, `architecture.md`,
  README).

## Tests (no call to Spotify)

- PHPUnit, the generator: the same state from the same seed (two runs equal), the shape (counts per kind, 13
  read-only, track counts in range), the cases, the greyed set's other entries, key and BPM in 88–130 with about 3%
  without (ported from `tools/library-sample`'s tests).
- PHPUnit, the seed: without a directory the fake source holds the made-up library (159 playlists), Test DJ exists and
  has a finished read, the index holds the library; with a directory as now (`FixtureCommandsTest`).
- PHPUnit API: with auto login a request without a session is Test DJ (`/api/me` 200, `autoLogin: true`, a session
  cookie); without it `401` as now; the container refuses auto login off fakes; a login after the seeded read queues no
  read.
- Vitest/TestBed: the header without "Signed in as" and "Log out" when `autoLogin` is true, with them otherwise.
- `make e2e` unchanged (login screen, first read on `exportify-sample`); by hand: `make setup`, open the app, land in
  the picker with the library ready (screenshots in the slice log).

## Least confident

1. A generator under mutation testing: random choices make equivalent mutants likely (a changed constant still gives
   a valid library). Expect to keep the shape tests strict and to report the few that cannot be killed.
2. Auto login through the real `LogIn` and session/remember-me, rather than a lighter "always Test DJ" user provider:
   chosen so the rest of the app sees an ordinary logged-in user.
3. The seeded read as a recorded run: needs a foreground path through the worker's read that records the run, without
   a second way of reading.

## Not in this slice

- Previews seeded before this merge keep their old state until removed (as in F6).
- The demo itself (*Resume here*, 3); this makes it need no login.
