# Status: phase 2 — Spotify

- Gate 1 — Product: APPROVED 2026-12-14
- Gate 2 — Architecture: APPROVED 2026-12-15
- Gate 3 — Program Design: APPROVED 2026-12-15
- Gate 4 — Slice plan: APPROVED 2026-12-15

Mode: autopilot (since 2026-12-15). Slices on the session branch `claude/modest-davinci-uerrrt` (a branch per slice
needs Chris's go-ahead in a cloud session).

## Resume here
Gate 1 approved (`01-product.md`, `mockups/`). Gate 2 approved (`02-architecture.md`). Gate 3 approved (`03-program-design.md`).
Gate 4 approved (`04-slices.md`). Slice 1 done (reviewed, full run green on `e485b48`). Next: slice 2, built on fakes
and mocked HTTP; before it goes live Chris sets up the Spotify dashboard, the prod vault and `flowkey--main.env`
(`docs/deploy.md`).

## Slices
Plan per slice in `04-slices.md`; the log per slice in `slices/`.

- [x] 1. Login and first read on fakes — [log](slices/01-login-and-first-read.md)
- [ ] 2. Spotify login and reading her library
- [ ] 3. Reading in steps, with progress
- [ ] 4. Insert and remove in her Spotify playlists
- [ ] 5. Playing in her Spotify app
- [ ] 6. Suggestions notice
- [ ] 7. Expired and revoked access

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

## Assumptions and open questions
None open.
