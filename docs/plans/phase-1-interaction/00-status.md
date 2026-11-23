# Status: phase 1 — interaction (offline)

- Gate 1 — Product: in progress (draft in `01-product.md`, waiting for Chris)
- Gate 2 — Architecture: pending
- Gate 3 — Program Design: pending
- Gate 4 — Slice plan: pending

Mode: autopilot (chosen in advance by Chris; confirm at Gate 4)

## Resume here
Ask Chris to approve Gate 1 or say what should change. Open first: the success metric's baseline (question 1 below).

## Slices
Not planned yet (Gate 4).

## Assumptions and open questions
1. Success metric baseline: how long does building a Friday set take her today? Chris to ask her.
2. Fixtures: a one-off export of a few of her real playlists needs Spotify access — part of the spike, or Chris
   exports them by hand?

3. Mockups in `mockups/` still say "rhythm" and show no found year or sort choice; update them before Gate 1 is
   approved, or accept the spec as leading.

## Decisions during Gate 1
- 2026-11-23: rhythms became generic **labels** (user-defined, each fed by one or more playlists), because her rhythm
  playlists are per year ("Flowing 2026") and Flowkey should suit other DJs too. **Found on** = earliest `added_at`
  over her playlists and Liked songs; suggestions sort newest found first by default; newest release and closest
  BPM are the other choices. No "found this year" filter (Chris: sorting is enough). No fallback year per playlist
  for now. Suggesting new label
  playlists during sync and label groups: later.

## Notes for a fresh session
- Chat with Chris in Dutch; number open questions. The repo is English.
- The whole v1 scope is in `docs/spec.md`; this phase only builds the interaction, offline, on fakes and fixtures.
  See `docs/roadmap.md`.
- Decided before the gates: stack and domain constraints in `AGENTS.md` (don't reopen).
- Behat: at Gate 3, propose which ~10 of the spec's scenarios stay Behat (readable by a non-technical person);
  the rest become PHPUnit tests.
- Interactive mockup (Design canvas, not in the repo): "DJ Set Tool mockups" in Chris's claude.ai artifacts; the
  static copies in `mockups/` are the Gate 1 record.
- The spike against the real Spotify API (insert at position, mix transitions, player latency) belongs to this phase;
  findings go to `spike.md`.
