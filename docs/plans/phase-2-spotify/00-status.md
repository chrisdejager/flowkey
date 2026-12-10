# Status: phase 2 — Spotify

- Gate 1 — Product: in progress
- Gate 2 — Architecture: pending
- Gate 3 — Program Design: pending
- Gate 4 — Slice plan: pending

Mode: not chosen yet.

## Resume here
Gate 1 inputs from Chris (2026-12-10) are below; `01-product.md` is next, after slice 14 of phase 1 is done. Gate 2
starts from `docs/architecture.md`, the code, and the *Summary* of `../phase-1-interaction/spike.md`.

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

## Assumptions and open questions
None yet.
