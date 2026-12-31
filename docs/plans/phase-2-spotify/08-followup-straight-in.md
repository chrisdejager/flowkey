# Follow-up F7 — a made-up library made at seed time, read ready

An addition to phase 2, approved by the maintainer on 2026-12-20, after F6 ([07-followup-sample-library.md](07-followup-sample-library.md)). On 2026-12-20,
on PR 33: a made-up library should be ready to use ("straight in, read ready"), and it should not be ~160 committed
CSV files but be made by a generator when the stack is set up. Then (same day): no automatic login, the fake login
stays as the demo login, nothing else to build for it; tests on fake code can be light. Short plan, then autopilot; built on the session branch
after F6, in the same pull request (PR 33).

## Product

1. **Read ready on fakes.** On the fake source (`make setup`, the previews, later the demo) the login stays as it is
   today, the demo login: one click and the DJ is "Test DJ", without leaving Flowkey. Then no waiting screen: the
   made-up library is already read. Header, login screen and Spotify (`main`) are unchanged.
2. **The made-up library itself is F6's**: the same shape (159 playlists, 13 read-only, 300 Liked songs, the sets, the
   rhythm playlists, the followed ones, the messy names), the same cases, the greyed-rows set, nobody's music. Made
   from a **fixed seed**, so every stack, preview and screenshot shows the same library and a bug can be replayed.
3. **"Refresh" on fakes still reads the fake source again**, as today; inserts and removes on a preview still survive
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
  library is ready and the demo login's first-read check (`hasFinishedOnce`) queues nothing. Reuse the read the worker
  does; no second way of reading.
- **Removed**: `fixtures/library-sample`, `tools/library-sample`, `make library-sample` and `make library-sample-check`
  (and its place in `make quality` and in `AGENTS.md`), the `./fixtures` mount on `web`, the `fixtures` chown in
  `.claude/hooks/cloud-up.sh`. `fixtures/exportify-sample` stays.
- **The made-up library replaces `library-sample` everywhere it was used**: `make fixtures`, `make setup`, the prod
  entrypoint (first start of a preview), the docs (`deploy.md`, `debugging.md`, `glossary.md`, `architecture.md`,
  README).

## Tests (no call to Spotify; light on fake code, the maintainer)

- PHPUnit, the generator, a few tests: the same state from the same seed, the shape (playlist count, 13 read-only),
  the greyed set's other entries.
- PHPUnit, the seed: without a directory the fake source holds the made-up library (159 playlists), Test DJ exists and
  has a finished read; a demo login after it queues no read; with a directory as now (`FixtureCommandsTest`).
- The generator (`Fake\Sample\`) is left out of Infection's mutation gate (word lists and random choices: equivalent
  mutants, and light tests by decision); PHPStan max and CRAP still apply.
- `make e2e` unchanged (login screen, first read on `exportify-sample`); by hand: `make setup`, the demo login, land in
  the picker with the library ready (screenshots in the slice log).

## Least confident

1. The seeded read as a recorded run: needs a foreground path through the worker's read that records the run, without
   a second way of reading.

## Not in this slice

- Previews seeded before this merge keep their old state until removed (as in F6).
- The demo itself (*Resume here*, 3).
