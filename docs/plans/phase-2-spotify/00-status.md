# Status: phase 2 — Spotify

- Gate 1 — Product: APPROVED 2026-12-14
- Gate 2 — Architecture: APPROVED 2026-12-15
- Gate 3 — Program Design: APPROVED 2026-12-15
- Gate 4 — Slice plan: APPROVED 2026-12-15

Mode: autopilot (since 2026-12-15). Slices on the session branch `claude/modest-davinci-uerrrt` (a branch per slice
needs Chris's go-ahead in a cloud session).

## Resume here
**Next: the pull request of F2–F5 to `main`** (branch `phase-2-spotify/large-libraries`; deploy when no read runs,
F3's *Known gaps*; after the deploy, `SPOTIFY_READ_CEILING` can be tuned in the server's shared `.env` from
`calls_in_window` of the next `spotify.blocked`, `docs/debugging.md`, *The daily budget*). F5 done 2026-12-19: reads
stop when all calls to Spotify in the last 24 hours reach 600 and wait for room ("Daily Spotify budget used; reading
goes on at HH:MM."); her own actions are never held back by it. F4 done 2026-12-19: no waiting screen, she lands in the picker at once and it fills as the read goes on; the picker is paged
and searched by the server (the first 20 and "More"); a failed read shows in the header with "Try again"; the header
asks rarely while a read waits. F3 done 2026-12-19: a read lists her playlists once and reads on from that listing.
F2 done 2026-12-19: pacing (1 s on the worker) and the read that waits in the queue. F1 merged into `main` (PR 31) and deployed 2026-12-19.

Gates 1–4 approved. Slices 1–8 done, plus the pcntl follow-up and the preview's greyed-rows playlist. Closing review
done (2026-12-16, approve with minor findings; Chris's answers in *Decisions*) and its fixes in
([log](slices/closing-review.md); `make quality` and `make e2e` green on `2f8a0d0`); `docs/architecture.md` now
describes the phase's architecture. Left to close the phase:
1. Done 2026-12-16: the full mutation run (`make infection-all`, `make fe-mutation-all`, what `quality` with
   `full=true` adds), locally. Backend 100% MSI on `18e4074` (one mutant in `SystemSleeper` was caught only half the
   time, its test now calls twenty times; Infection gets 512M); frontend logic 100%, screens 98.8% (reported only).
2. PR 30 merged into `main` on 2026-12-19. Before `main` runs on Spotify, Chris: the Spotify dashboard and
   `flowkey--main.env` (`docs/deploy.md`, *Spotify, before `main` leaves the fakes*), then a redeploy of `main`.
3. Basic auth (checked 2026-12-19): no htpasswd on the server, so `main` **and** every preview are public (200, no
   prompt). Chris wants it on the previews and off on `main`, but compose-deploy installs its one htpasswd per repo
   into every instance (`bin/compose-deploy` ~274, `docs/reference.md`: "every preview and environment"). Open:
   per-environment auth in compose-deploy (its repo, `chrisdejager/compose-deploy`), or previews stay public. Then
   fix `docs/deploy.md` (*Basic auth*, step 4), `docs/architecture.md` (basic-auth bullet), the header of
   `compose.deploy.yml` and `docs/external/README.md`: they still say the htpasswd exists and covers `main`.

4. Chris's points after the merge (2026-12-19), not started; order: the read failure first, then the list, then
   open source and the demo together (both need a made-up sample library):
   - **Read failure** (cause found in the logs: Spotify blocks the whole app, `429 QUOTA_EXCEEDED`; plan for Chris's
     APPROVED 2026-12-19, autopilot: [05-followup-large-libraries.md](05-followup-large-libraries.md), slices under
     *Follow-up slices*): reading her library fails (fine at first, not on the refresh after it; her girlfriend's
     ~10,000 playlists fail fast); the frontend shows a general error. Chris pastes the worker's logs from `main`.
     Suspects: every step lists all playlists again (200 calls per step at 10,000, so Spotify answers 429), or one
     playlist Spotify returns in an unexpected shape (`UnexpectedSpotifyAnswer`, `source_error`).
   - **Playlist list**: always the first 20 with "More", also while searching.
   - **Open source**: no business model, so open source. Needs: a licence (MIT or AGPL), `fixtures/library-sample`
     replaced (an export of her real playlists, also in the history: her consent, or made-up data and a clean history),
     a README for others (each self-hoster brings their own Spotify app: Development Mode allows 5 users), a secrets
     scan of the history.
   - **Demo**: a public demo on the VPS, on fakes with made-up data; `flowkey.chrisdejager.nl` stays for invitees.
     Chris, 2026-12-19: `demo-flowkey.chrisdejager.nl`, deployed from the latest release tag (no tags exist yet: a
     release workflow comes with it), one shared demo reset every night. Chris, 2026-12-19: semver from `v0.1.0`,
     the first release after F4 and the made-up data.
   - **Player sync on focus**: when the window gets focus back, read once what Spotify plays and update the bar (no
     polling; changes the "one-way remote control" rule in AGENTS.md). Open: a track not in the library (proposal: its
     title and artist from Spotify, "Not in your library"), and whether a known playlist opens.
   - **Error tracking**: Sentry later (SaaS, EU), for errors in Symfony and Angular with the request id; centralised
     logs (Loki) only if needed, per server.

Work goes in one git worktree on a local branch (`docs/debugging.md`, *A slice in a git worktree*); the orchestrator
fast-forwards the session branch to it. In this cloud session `pecl` answers `426` through the proxy, so a local build
of the php dev image needs the workaround in the [follow-up log](slices/followup-pcntl.md); CI builds it as it is.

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

## Assumptions and open questions
- Assumption (orchestrator, F5 review, 2026-12-19, reversible): a read waiting for its daily budget goes on once the
  window has room for `SPOTIFY_READ_RESUME_MARGIN` (50) calls, not at the first call that leaves it; and a paged list a
  read started (items, Liked songs) finishes past the ceiling, only its first page is checked. Why: room coming back a
  call at a time made a list restart from page 1 on every try and never finish. Overshoot: at most one list, well
  inside the room above the ceiling.
- Open (Chris): basic auth for the previews only — per-environment auth in compose-deploy, or previews stay public (*Resume here*, 3).
