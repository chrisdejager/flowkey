# Status: phase 2 — Spotify

- Gate 1 — Product: APPROVED 2026-12-14
- Gate 2 — Architecture: in progress
- Gate 3 — Program Design: pending
- Gate 4 — Slice plan: pending

Mode: not chosen yet.

## Resume here
Gate 1 approved (`01-product.md`, `mockups/`). Gate 2: `02-architecture.md` drafted (2026-12-14), waiting for Chris. It starts from `docs/architecture.md`, the code, and the *Summary* of
`../phase-1-interaction/spike.md`.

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

## Assumptions and open questions
None open.
