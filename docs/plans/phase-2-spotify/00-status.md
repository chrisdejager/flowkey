# Status: phase 2 — Spotify

- Gate 1 — Product: APPROVED 2026-12-14
- Gate 2 — Architecture: APPROVED 2026-12-15
- Gate 3 — Program Design: APPROVED 2026-12-15
- Gate 4 — Slice plan: APPROVED 2026-12-15

Mode: autopilot (since 2026-12-15). Slices on the session branch `claude/modest-davinci-uerrrt` (a branch per slice
needs Chris's go-ahead in a cloud session).

## Resume here
Phase 2 is on `main`: slices 1–8 (PR 30), follow-up F1 (PR 31) and F2–F5 (PR 32, merged and deployed 2026-12-19):
large libraries read in steps from one listing, pacing, reads that wait in the queue, a daily call budget for reads
(600 in 24 hours, her own use never held back), and the app usable during a read with a paged picker in her
library's order. Logs per slice in `slices/`.

Left, in Chris's order (2026-12-19):
1. **After the deploy** (Chris, on `main`): read `calls_in_window` of the next `spotify.blocked` (the real quota;
   tune `SPOTIFY_READ_CEILING` in the server's shared `.env`) and check that `me/playlists` comes in her library's
   order, newest first (`docs/debugging.md`, *The daily budget*). 2026-12-23: no `spotify.blocked` since the deploy
   (`compose-deploy logs flowkey main | grep spotify.blocked` is empty), so nothing to tune yet.
2. **Made-up sample library**: done in F6–F7, made in PHP at seed time (`App\Library\Infrastructure\Fake\Sample`,
   fixed seed) and read for Test DJ by `make fixtures`, the first `make setup` and a preview's first start; the fake
   login is the demo login. Her real export is still in the history (4).
3. **Demo**: done. Plan F8–F9 [09-followup-demo.md](09-followup-demo.md), built in autopilot
   ([F8](slices/f8-demo-reset.md), [F9](slices/f9-release.md)): with `FLOWKEY_DEMO=true` the demo banner and a reset
   every night at 04:00 Finnish time (the schedule `demo` in the worker; by hand `flowkey:demo:reset`); a pushed tag
   `vX.Y.Z` makes a GitHub release and deploys the demo at that commit (`release.yml`, `docs/deploy.md`, *The
   release*). Chris set up the server and released `v0.1.0` (now in `flowkey-archive`); `v0.2.0` (2026-12-23, on
   `28820d9`) is the first release of the public repository and runs on `https://demo-flowkey.chrisdejager.nl`.
4. **Open source**: done. Plan O1–O4 [10-followup-open-source.md](10-followup-open-source.md), built in autopilot:
   [O1](slices/o1-licence.md) licence (AGPL-3.0-only) and the source link in every screen's footer,
   [O2](slices/o2-releases.md) version tags on the release images and *Run your own*, [O3](slices/o3-checks.md) the
   checks and `tools/clean-history.sh`, [O4](slices/o4-ci.md) `quality.yml` on every pull request again. Chris moved
   to the clean history on 2026-12-22 (the old repository is `flowkey-archive`, with her export and `v0.1.0`) and made
   the repository public on 2026-12-23. **Open (Chris)**: make the three GHCR packages public if not done yet
   (`docs/deploy.md`, *A clean history for the public repository*, step 8) and check it on a laptop
   (`docker logout ghcr.io && docker pull ghcr.io/chrisdejager/flowkey-prod-nginx:v0.2.0`); see the first `quality`
   run on a pull request.
5. **Player sync on focus, device and volume**: done. Plan [11-followup-player-sync.md](11-followup-player-sync.md),
   Gates 1–4 approved 2026-12-26 (Chris), built in autopilot on one branch: P1–P7 below, each reviewed and proven by
   one full run (logs in `slices/p<N>-*.md`). **Open (Chris)**, on `main`:
   check against the real Spotify what the fakes could not: resume while Spotify already plays (a 403?), play-on to a
   device that went away or takes no commands, a volume refused by a phone, and whether the end of a track picks up
   the next one (the one follow-up question, *Assumptions*).
6. **Later**: Sentry (SaaS, EU) for errors in Symfony and Angular with the request id.

Work goes in one git worktree on a local branch (`docs/debugging.md`, *A slice in a git worktree*); the orchestrator
fast-forwards the session branch to it. A cloud session pulls the php dev image from GHCR (the environment's token,
renewed 2026-12-23 after it expired). Only when CI has not pushed the tag yet does it build locally, and there `pecl`
answers `426` through the proxy: the workaround is in the [follow-up log](slices/followup-pcntl.md), or run
`dev-image.yml` by hand.

## Slices
Plan per slice in `04-slices.md`; the log per slice in `slices/`.

- [x] 1. Login and first read on fakes — [log](slices/01-login-and-first-read.md)
- [x] 2. Spotify login and reading her library — [log](slices/02-spotify-login-and-reading.md)
- [x] 3. Reading in steps, with progress — [log](slices/03-reading-in-steps.md)
- [x] 4. Insert and remove in her Spotify playlists — [log](slices/04-insert-and-remove.md)
- [x] 5. Playing in her Spotify app — [log](slices/05-playing.md)
- [x] 6. Suggestions notice — [log](slices/06-suggestions-notice.md)
- [x] 7. Expired and revoked access — [log](slices/07-expired-access.md)
- [x] 8. Other entries as greyed rows (added 2026-12-16) — [log](slices/08-other-entries.md)

## Follow-up slices (large libraries, `05-followup-large-libraries.md`)
- [x] F1. See the block — [log](slices/f1-see-the-block.md)
- [x] F2. Pacing and waiting — [log](slices/f2-pacing-and-waiting.md)
- [x] F3. One listing per read — [log](slices/f3-one-listing-per-read.md)
- [x] F4. Work during the read — [log](slices/f4-work-during-the-read.md)
- [x] F5. Daily call budget for reads — plan addition [06-followup-daily-budget.md](06-followup-daily-budget.md),
  approved 2026-12-19 — [log](slices/f5-daily-budget.md)

## Follow-up F6–F7 (made-up sample library)
- [x] F6. Made-up sample library — plan [07-followup-sample-library.md](07-followup-sample-library.md), approved
  2026-12-20 — [log](slices/f6-sample-library.md)
- [x] F7. A made-up library made at seed time, read ready — plan
  [08-followup-straight-in.md](08-followup-straight-in.md), approved 2026-12-20 — [log](slices/f7-seeded-library.md)

## Follow-up F8–F9 (the demo)
Plan [09-followup-demo.md](09-followup-demo.md), approved 2026-12-21.
- [x] F8. Demo instance with a nightly reset — [log](slices/f8-demo-reset.md)
- [x] F9. Release and deploy of the demo — [log](slices/f9-release.md)

## Follow-up O1–O4 (open source)
Plan [10-followup-open-source.md](10-followup-open-source.md), approved 2026-12-21. O4 waited for the public repository
(a pull-request trigger on a private repository spent the minutes that ran out); public since 2026-12-23.
- [x] O1. Licence and source link — [log](slices/o1-licence.md)
- [x] O2. Releases for others — [log](slices/o2-releases.md)
- [x] O3. Checks before going public — [log](slices/o3-checks.md)
- [x] O4. CI on pull requests — [log](slices/o4-ci.md)

## Follow-up P1–P7 (player sync on focus, device and volume)
Plan [11-followup-player-sync.md](11-followup-player-sync.md), approved 2026-12-26; autopilot, one branch.
- [x] P1. Back in Flowkey, the bar shows what plays — [log](slices/p1-back-in-flowkey.md)
- [x] P2. Play goes on where Spotify paused — [log](slices/p2-resume.md)
- [x] P3. The playlist it plays from — [log](slices/p3-playlist-context.md)
- [x] P4. A track not in her library — [log](slices/p4-not-in-library.md)
- [x] P5. The end of a track — [log](slices/p5-track-end.md)
- [x] P6. The device it plays on — [log](slices/p6-devices.md)
- [x] P7. Volume — [log](slices/p7-volume.md)

## Gate 1 inputs (Chris, 2026-12-10)
1. Two users log in, each with their own Spotify account: Chris and her, on the `main` environment
   (`flowkey.chrisdejager.nl`). Development Mode allows at most 5.
2. Suggestions mode stays visible on real data, with a notice that key and BPM come later (phase 3).
3. The first index sync (about 1,500 playlists) shows a waiting screen with progress; she does not work during it.
4. Privacy policy and end user terms, and disconnect with deletion within 5 days: a later phase (Chris). Tokens
   encrypted at rest: phase 2 (Chris), sketch in *Decisions*. MFA on the developer account: Chris, outside the code.
5. Success metric: her estimate of the hours per Friday set after the first real set she builds with Flowkey, against
   the baseline of about 8 hours (phase 1 decision, 2026-11-23).

## Decisions
- 2026-12-10 (Chris): Spotify tokens (refresh and access) are encrypted at rest in phase 2. Sketch for Gate 2:
  libsodium XChaCha20-Poly1305 (built into PHP, no new dependency), a random nonce per value, only in the
  infrastructure layer (the domain sees a plain token), a 32-byte key outside the database in Symfony's secrets vault
  (decryption key only on the VPS; a fixed key in tests), a key id in front of the ciphertext so the key can be
  rotated. Not pgcrypto: the key would travel to the database with every query.

- 2026-12-14 (Chris, Gate 1): the test data on `main` (fixture library and the labels made on it) goes when phase 2
  deploys, she starts clean; she stays logged in on her laptop until she logs out; the header shows "Signed in as
  <name>" and a plain "Log out" button, no account menu; "Refresh" in the header reads the library again in the
  background, unchanged playlists skipped, while she keeps working; the header index status stays as it is until
  phase 3 fills it; a login refused because the account is not an allowed tester says so and names Chris.
- 2026-12-15 (Chris, Gate 2): library reads (first read, "Refresh", later the nightly one) go through Messenger async
  on a Doctrine transport with a `worker` container, not cron and not an own worker; every other command stays
  synchronous. AGENTS.md updated. Reason: the DJ starts these reads and they should start within seconds; a job
  queue with a long-running worker is the standard, and `messenger:consume` brings the loop and restarts.
- 2026-12-15 (Chris, Gate 3): `source_account` is written through a DBAL repository that encrypts explicitly (no
  Doctrine type with a static cipher, no lifecycle listener); `LogIn` is a service the authenticator calls, not a bus
  command (it returns the user id); every step of a library read lists the playlists again (about 15% extra on the
  first read only, and it sees changes made meanwhile).
- 2026-12-15 (Chris, review of slice 1): (1) every start with `FLOWKEY_SOURCE` other than `fake` purges the data of
  source `fake` (idempotent), so the fixtures can never mix with her library, whenever slices reach `main`;
  (2) `FLOWKEY_COOKIE_SECURE=true` on `main` makes the session and remember-me cookies `Secure`; (3) logging out
  invalidates every remember-me cookie of that user (`app_user.logged_out_at` in the signature); (4) a read stuck in
  `running` is taken over by a new request in slice 3, which adds `updated_at` with the progress; until then a known
  gap. (5) compose-deploy has one `.env` per repo for all branches (its `docs/reference.md`); per-instance values go in
  an optional `${DEPLOY_CONFIG}/${DEPLOY_NAME}.env` (`env_file` with `required: false`), only `flowkey--main` has one.
- 2026-12-15 (Chris, before slice 2): no Symfony secrets vault. `TOKEN_ENCRYPTION_KEYS` (key id → 32-byte key, base64)
  and `TOKEN_ENCRYPTION_CURRENT_KEY_ID` go straight into `flowkey--main.env` on the server, like the other values of
  `main`; tests and fakes use a fixed key. Replaces the vault in the 2026-12-10 sketch and in Gate 2/3
  (`SYMFONY_DECRYPTION_SECRET`, `config/secrets/prod/`); the key is still outside the database and the repo, and
  rotatable by key id.
- 2026-12-15 (Chris, slice 2): `symfony/http-client` 8.1.x added for the calls to Spotify (named in Gate 2,
  *External*).
- 2026-12-15 (Chris): a slice-builder works in its own git worktree, so its work in progress stays out of the main
  checkout; one worktree, slices one after another (parallel slices would save about 1.5–2 hours over slices 3–7, not
  worth a per-worktree e2e preview and a branch per slice).
- 2026-12-16 (Chris, before slice 4): a playlist that holds a local file or an episode is refused for insert and
  remove for now (mapping its positions to Spotify's is out of scope); it still reads and shows as before.
- 2026-12-16 (Chris, slice 4): a playlist with an entry Spotify returns empty (a track it removed entirely) is
  read-only too, like local files and episodes. New slice 8: in such a read-only playlist every other entry (local
  file, episode, removed track) shows as a greyed, inert row at its position; she can copy the playlist in Spotify to
  work on it.
- 2026-12-16 (Chris, slice 5): at the end of a track the app does not know what Spotify plays (a track from a playlist
  goes on to her next one), so the bar greys out, keeps the track, says neither playing nor stopped, and its button
  visibly plays that track again from the start (restart icon, "Play again from the start").
- 2026-12-16 (Chris): pcntl in the php image (both stages), so a deploy stops the worker after the step it is on
  instead of killing it, and the read goes on with the next step at once. With it `SystemSleeper` waits out a busy
  source whole when a signal arrives, and the worker's `stop_grace_period` goes from 90 s to 120 s (a step plus a wait
  or two). [Follow-up log](slices/followup-pcntl.md).
- 2026-12-16 (Chris): the preview's sample gets one fixed playlist with greyed rows, so slice 8 can be seen and tried
  there: `Perjantaitanssit 26.9.2025` in `fixtures/library-sample/extra-playlists.json`, added by the seed next to the
  import (`ExtraPlaylists`; the Exportify importer is as it was). Slice 8 log, *Known gaps*.
- 2026-12-16 (Chris): the restart icon on the ended player bar stays as it is (label and title "Play again from the
  start", no visible text); tokens that can no longer be opened (a lost encryption key) stay a plain `NotLoggedIn`
  (slice 7 log).

- 2026-12-16 (Chris, closing review): basic auth off on `main` (the Spotify login and the tester list are the way
  in), still on every preview (fakes, no login gate); the test-data banner says it is a sample library and that
  `flowkey.chrisdejager.nl` runs on her Spotify; `spike/` is removed (findings stay in `spike.md`); the source
  playlist's card head keeps "N tracks" counting every entry, the number Spotify shows.
- 2026-12-19 (Chris): follow-up slices F2–F4 go together on branch `phase-2-spotify/large-libraries`, one pull request
  to `main` after F4; PR 31 (F1) stays on its own.
- 2026-12-19 (Chris, F4 review): the picker (its list and its search hits) follows her library's order, Spotify's
  listing, as she works most with her recent sets; each read keeps every listed playlist's place
  (`playlist.source_position`), a playlist no longer listed keeps its last place.

- 2026-12-20 (Chris, F6 review): an accidental match with a real artist name in the made-up sample does not matter; no
  check for it.

- 2026-12-20 (Chris, F7): the made-up library is made by a generator at seed time, not committed CSVs; the fake login
  stays as the demo login (no automatic login); tests on fake code can be light, `Fake/Sample` is out of Infection.
  Built so: every seed starts the fake source over (purge first), and the read for Test DJ clears the fake source's
  call window (fakes only).
- 2026-12-20 (Chris): other streaming services will follow; README and roadmap say so (*Later*).
- 2026-12-21 (Chris, F8–F9 plan): `symfony/scheduler` is the one way Flowkey runs scheduled tasks, in the worker:
  the demo's nightly reset first, phase 3's nightly sync next. Not cron on the host or supercronic in the image.
- 2026-12-21 (Chris, F8–F9 plan): the `htpasswd` goes: the demo, `main` and the previews are all public (the previews
  run on fakes like the demo, `main` has the Spotify login and the tester list); Chris removes the file on the server.
  The demo resets at 04:00 Finnish time (Europe/Helsinki).
- 2026-12-21 (Chris): the licence is AGPL-3.0. Why: open source, but a company that offers Flowkey as a service must
  open its own changes, while Chris, the only author, keeps every right himself (his own commercial service, or a
  separate commercial licence: dual licensing). So the copyright must stay his: no outside contributions for now; a CLA
  first if that changes. Alignerr: a project he alone owns, so the licence should not matter there (to check with
  them). Considered: MIT (anyone may make a closed service of it), GPL-3.0 (no network clause, so no protection for a
  web app).
- 2026-12-21 (Chris, O1–O4 plan): her data in the history goes: a clean history in a new repository (plan, *Open for
  Chris* 1, way (b)), not her consent.
- 2026-12-21 (Chris, O1–O4 plan approved): SPDX `AGPL-3.0-only` (Chris decides whether a later AGPL applies); CI back
  on pull requests once the repository is public (O4).
- 2026-12-27 (Chris, after P7): on her Android phone Spotify says the device sets its own volume, so the volume button
  was greyed and a tap did nothing: a phone shows no title. The button stays greyed but answers a tap with a note in
  its popup, "This device sets its own volume. Change it on the device." (option A; not a fixed text next to it). The
  bar's alert after a refused volume says the same.

## Assumptions and open questions
- Assumption (orchestrator, P5 review, 2026-12-26, reversible): at the end of a track, when Spotify still names the
  same track with at most 5 s left, the bar asks **once more** after that time plus 1 s (Gate 3 *Least confident* 5,
  built bounded); with more than 5 s left it plays on at Spotify's position. Why: after a play from Flowkey the bar's
  clock runs ahead of Spotify by the round trip, so the first question usually still finds the old track. AGENTS.md's
  rule says so. Cost to change: one store rule and its tests ([P5 log](slices/p5-track-end.md)).
- Assumption (orchestrator, F5 review, 2026-12-19, reversible): a read waiting for its daily budget goes on once the
  window has room for `SPOTIFY_READ_RESUME_MARGIN` (50) calls, not at the first call that leaves it; and a paged list a
  read started (items, Liked songs) finishes past the ceiling, only its first page is checked. Why: room coming back a
  call at a time made a list restart from page 1 on every try and never finish. Overshoot: at most one list, well
  inside the room above the ceiling.
- Closed 2026-12-21 (Chris): basic auth for the previews only. No basic auth anywhere (*Decisions*).
