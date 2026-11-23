# Status: phase 1 — interaction (offline)

- Gate 1 — Product: APPROVED 2026-11-23
- Gate 2 — Architecture: APPROVED 2026-11-23
- Gate 3 — Program Design: APPROVED 2026-11-23
- Gate 4 — Slice plan: APPROVED 2026-11-23

Mode: autopilot (since 2026-11-23, slices 1–10, branch `phase-1-interaction/01-10` from `00-gates`; slice 11 guided)

## Resume here
Build the first open slice in autopilot (one fresh subagent per slice, see software-factory).

## Slices
Plan per slice in `04-slices.md`; the log per slice in `slices/`.

- [ ] 1. Tracer bullet
- [ ] 2. Source playlist and suggestions
- [ ] 3. Insert
- [ ] 4. Remove
- [ ] 5. Labels
- [ ] 6. Label filter and sort
- [ ] 7. Mode Playlists
- [ ] 8. Player bar
- [ ] 9. Sync on return and refresh
- [ ] 10. VPS
- [ ] 11. Spike (guided)

## Assumptions and open questions
1. Fixtures: waiting for her Exportify export (see decision 2026-11-23 below). Gate 1 does not wait for it; the
   fixtures are needed from the first slice that shows real tracks.
   Format, read from Exportify's source (2026-11-23): one CSV per playlist, rows in playlist order (duplicates kept),
   columns include Track URI, names, Album Release Date (`2019`, `2019-03` or `2019-03-15`), Track Duration (ms),
   ISRC, Added At; Key, Mode and Tempo only when "audio features" is ticked in its settings. No snapshot id, owner or
   collaborative flag: the converter fills those in. Until her export: a fictional sample in that format,
   `fixtures/exportify-sample/` (Chris, 2026-11-23).

## Decisions during the gates
- 2026-11-23: rhythms became generic **labels** (user-defined, each fed by one or more playlists), because her rhythm
  playlists are per year ("Flowing 2026") and Flowkey should suit other DJs too. **Found on** = earliest `added_at`
  over her playlists and Liked songs; suggestions sort newest found first by default; newest release and closest
  BPM are the other choices. No "found this year" filter (Chris: sorting is enough). No fallback year per playlist
  for now. Suggesting new label
  playlists during sync and label groups: later.
- 2026-11-23: success metric baseline is her own estimate, about 8 hours per Friday set; target about 4. Not measured
  before phase 1 (Chris: she is sure it saves a lot of time).
- 2026-11-23: fixtures come from one **Exportify "Export all"** (exportify.app, CSV per playlist, Liked songs
  included, with added-at dates). All playlists, not a few, because found on is the earliest added-at over all of
  them and Playlists mode needs her earlier sets. The export stays out of the repo; the fixtures are a small, chosen
  subset of it (repo is private). Key/BPM in the fixtures: from the export if it has them, otherwise filled in.
- 2026-11-23: mockups updated: labels instead of rhythms, found and release year, sort choice, and a labels screen
  (`mockups/labels.html`). The interactive Design canvas in claude.ai is not updated; the static copies are leading.
- 2026-11-23 (Gate 2): she tries phase 1 on the VPS behind basic auth, so a minimal deploy (HTTPS, basic auth,
  `make deploy`) moves from phase 3 to phase 1. The VPS already runs nginx: it does HTTPS and basic auth in front of
  the stack (Gate 2, decision 11; a doc edit inside the approved decision).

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
