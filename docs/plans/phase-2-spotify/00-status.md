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
4. Privacy policy and end user terms: a later phase (Chris). The rest the Developer Terms ask of a login (disconnect
   with deletion within 5 days, tokens encrypted at rest, MFA on the developer account) is not yet placed.
5. Success metric: her estimate of the hours per Friday set after the first real set she builds with Flowkey, against
   the baseline of about 8 hours (phase 1 decision, 2026-11-23).

## Assumptions and open questions
1. Open: do disconnect-with-deletion and encrypted tokens belong in phase 2? (Developer Terms; see the phase 1 status,
   decision 2026-12-10.)
