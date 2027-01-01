# Status: phase 1 — interaction (offline)

- Gate 1 — Product: APPROVED 2026-11-23
- Gate 2 — Architecture: APPROVED 2026-11-23
- Gate 3 — Program Design: APPROVED 2026-11-23
- Gate 4 — Slice plan: APPROVED 2026-11-23

Mode: autopilot (since 2026-11-23). Slices 1–5b on `phase-1-interaction/01-10` (PR #5, merged); slices 6–9 on
`phase-1-interaction/06-09` from `main` (2026-11-27); slice 10 (VPS) and slice 11 (spike) after that, with the maintainer.

## Resume here
Slices 1–13 are merged (slice 11, the spike, in PR #27). `main` runs as an environment at `flowkey.example.com`
(since 2026-12-03, dumped before every deploy; plan `docs/plans/archive/environments/plan.md`); other branches are previews. In
Claude cloud sessions `.claude/hooks/cloud-up.sh` starts docker and the gates run as they are (`docs/debugging.md`).
Open on the server: basic auth (`htpasswd`, `docs/deploy.md`); without it no instance is password protected. Slice 11
(spike) done 2026-12-10, findings in `spike.md`: nothing blocks phase 2; its *Summary* lists what the phase 2 adapter,
spec and Gate 2 decisions must take on. Slice 14 (BPM correction, feedback item 5) merged (PR #28). Next: phase 2, Gate 1 (`../phase-2-spotify/00-status.md`). Basic auth on the server: not needed.

## Slices
Plan per slice in `04-slices.md`; the log per slice in `slices/`.

- [x] 1. Tracer bullet — [log](slices/01-tracer-bullet.md)
- [x] 2. Source playlist and suggestions — [log](slices/02-source-playlist-and-suggestions.md)
- [x] 3. Insert — [log](slices/03-insert.md)
- [x] 4. Remove — [log](slices/04-remove.md)
- [x] 5. Labels — [log](slices/05-labels.md)
- [x] 5b. Visual design from the mockups
- [x] 6. Label filter and sort — [log](slices/06-label-filter-and-sort.md)
- [x] 7. Mode Playlists — [log](slices/07-mode-playlists.md)
- [x] 8. Player bar — [log](slices/08-player-bar.md)
- [x] 9. Sync on return and refresh — [log](slices/09-sync-on-return-and-refresh.md)
- [x] 10. VPS, as branch previews — [log](slices/10-vps.md) (first deploy: the maintainer)
- [x] 11. Spike (guided) — [findings](spike.md)
- [x] 12. Real-shaped library (autopilot, branch `phase-1-interaction/12-real-shaped-library`)
- [x] 13. Feedback round 1 — [log](slices/13-feedback-round-1.md) (autopilot; feedback 1–4 below)
- [x] 14. BPM correction — [log](slices/14-bpm-correction.md) (autopilot; feedback 5 below)

## Feedback from the maintainer, 2026-12-03
After trying `main`. 1–4 are slice 13; 5 is slice 14.

1. The player bar is always visible on the edit-playlist screen; with no track selected it is greyed out.
2. Hovering a track in the source playlist highlights the whole row, as in the playlist on the right.
3. The source playlist has column headers for BPM and key, as the playlist on the right has.
4. Editing labels from the edit screen offers a way back to it ("Back"); now the only way is "All playlists".
5. Later: a track's BPM is sometimes half or double the real one. The DJ can correct it per track (×2 or ½), saved
   per user. Phase 1, slice 14 (2026-12-10): the corrected BPM is used everywhere, matching included; a
   corrected BPM is marked; the control shows only on hover of a row.

## Assumptions and open questions
Each with its cost to change; details in the slice logs.
1. Fixtures: a fictional sample in Exportify's format, `fixtures/exportify-sample/`, until the DJ's own export (format
   read from Exportify's source: CSV per playlist, no snapshot, owner or collaborative flag; the converter fills those
   in).
2. Slice 1: the picker shows 12 playlists (the manifest's 13 rows minus Liked songs), read-only ones marked.
3. Slice 1: "sync transport" = Messenger without routing (one line in `messenger.yaml`).
4. Slice 1: host ports 8080 (nginx) and 4300 (web), db not published; override with `FLOWKEY_HTTP_PORT` /
   `FLOWKEY_WEB_PORT`.
5. Slice 2: `docs/dependencies.md` exists; a CI audit workflow is left for whoever owns the harness.
6. Slice 2: a read-only playlist can be opened (marked); slice 3 hides the insert slots there.
7. Slice 2: found year is the year in UTC; the fake takes a track's details from its first row (Liked songs first);
   `LikedSongStore::replace` replaces all the DJ's Liked songs (one source in v1); a key without BPM is found with a
   null BPM and gets no suggestions; BPM shown rounded, with key relation and BPM difference.
8. Slice 3: a refused or stale insert keeps the selection and the candidate, so the DJ can retry on the reloaded
   playlist. Cost: two lines in `SetStore.insert`.
9. Slice 3: a track outside the index, a foreign track or a position out of range is a client bug (500, logged), not
   a refusal code. Cost: a line per exception in `LibraryErrorCodes`.
10. Slice 3: the fake source refuses what Spotify would (not the DJ's, past the end, unknown track); Spotify's own
    answers are for the spike (slice 11). Cost: none.
11. Slice 13 (confirmed by the maintainer, 2026-12-03: "grey until something plays"): "no track selected" for the player bar
    means nothing played yet — the bar plays what the DJ pressed play on, not the selected row. Pinned on the set screen
    only.
12. Slice 13 (confirmed by the maintainer, 2026-12-03): the source playlist keeps its list of row buttons and gets a header row
    on the same grid, rather than becoming a `<table>`.
13. Slice 13 (2026-12-03): Back from labels is a query param `?from=<playlistId>` (survives a reload); with
    `from` the labels screen shows only "Back", which replaces "All playlists" there; without `from` it is unchanged.
14. Slice 14 (the marker chosen by the slice-builder, for the maintainer to confirm; the menu the maintainer's, 2026-12-10): the marker
    of a corrected BPM is a 5px `--accent` dot at the top of the digits, labelled "corrected ×2 from 56". The
    correction sits in a more-options menu: a ⋯ button at the very end of every track row (source playlist after the
    remove button, suggestions and an opened playlist in a last column), hidden until the row is hovered or has
    keyboard focus, keeping its slot. Its menu, a plain element fixed to the viewport (no CDK overlay), holds "BPM ×2"
    and "BPM ½". Placement at the end of the row chosen by the slice-builder: play and remove stay where they are, and
    the menu has room for later options. Cost: CSS and a template in `BpmComponent` and `TrackOptionsComponent`, a
    44px column in three rows.
15. Slice 14: a corrected BPM offers only "Reset BPM (56)", not ×2 or ½ again: factors do not stack (×4 is never
    right), so the stored factor is ½ or 2 of the provider's BPM. The menu also shows in read-only playlists (the
    correction is the DJ's, not the playlist's). Cost: the template of `TrackOptionsComponent`.
16. Slice 14: a correction reads the source playlist and the suggestions (or the opened playlist) again and keeps the
    selection and the candidate; the bar shows the corrected BPM at once. Corrections, refreshes and changes do not
    overlap: a correction waits for the other two, a refresh asked for during a correction runs after it. An unknown
    recording id is a client bug (a foreign-key violation, so a generic 500, logged), as assumption 9. Cost:
    `SetStore.correctBpm`.

## Decisions during the gates
- 2026-11-23: rhythms became generic **labels** (user-defined, each fed by one or more playlists), because the DJ's
  rhythm playlists are per year ("Flowing 2026") and Flowkey should suit other DJs too. **Found on** = earliest
  `added_at` over the DJ's playlists and Liked songs; suggestions sort newest found first by default; newest release and
  closest BPM are the other choices. No "found this year" filter (sorting is enough), no fallback year per playlist.
  Suggesting new label playlists during sync and label groups: later.
- 2026-11-23: success metric baseline is the DJ's own estimate, about 8 hours per Friday set; target about 4. Not
  measured before phase 1 (the DJ is sure it saves a lot of time).
- 2026-11-23: fixtures come from one **Exportify "Export all"** (exportify.app, CSV per playlist, Liked songs
  included, with added-at dates). All playlists, not a few, because found on is the earliest added-at over all of
  them and Playlists mode needs the DJ's earlier sets. The export stays out of the repo; the fixtures are a small,
  chosen subset of it (repo is private). Key/BPM in the fixtures: from the export if it has them, otherwise filled in.
- 2026-11-23: mockups updated: labels instead of rhythms, found and release year, sort choice, a labels screen.
- 2026-11-23 (Gate 2): the DJ tries phase 1 on the VPS behind basic auth, so a minimal deploy (HTTPS, basic auth,
  `make deploy`) moves from phase 3 to phase 1. The VPS already runs nginx: it does HTTPS and basic auth in front of
  the stack (Gate 2, decision 11; a doc edit inside the approved decision).
- 2026-11-23 (autopilot, to save usage): slices 4–10 are built by Sonnet subagents in bundles (4+5, 6+7, 8+9, 10)
  with short briefs; mutation testing only on the changed files (`INFECTION_BASE`, default uncommitted), no full runs.
- 2026-11-27: the slice-builder role (`.agents/agents/slice-builder.md`) runs on Sonnet, the reviewer on Opus.
  Skills synced from another project: one slice-builder per slice in both modes, CI runs `make test` + `make quality` on
  every pull request and push to `main`.

- 2026-11-28 (slice 10, the maintainer): every branch is a preview on the VPS, made by the branch-previews tool (a reusable
  workflow plus a script on the server), instead of `compose.vps.yaml` and `make deploy` by hand. CI builds the prod
  images per commit; the preview of `main` is what the DJ tries; basic auth is branch-previews' htpasswd. Gate 2,
  decision 11 is updated.

- 2026-12-01 (with the DJ): suggestions come from Liked songs **plus all tracks in the playlists of their library**,
  their own and the ones the DJ follows (the DJ does not like every track the DJ uses; 723 of the 5832 tracks in their
  sets are liked). Per-user choice of which playlists count: later. Copying playlists to Liked songs (one or all at
  once): later, needs phase 2. Slice 12 also adds a search field to "Open a playlist" and multi-select linking with
  select all on the labels screen. Spike (slice 11) must check that tracks of followed playlists are readable in
  development mode.
- 2026-12-01: the quality gates run locally only; `quality.yml` is a manual run. The free Actions minutes ran
  out. Every PR body says which gates ran green on which commit (code-quality skill).

- 2026-12-02: `main` becomes an **environment** on its own hostname (`flowkey.example.com`), dumped
  before every deploy and never pruned; previews stay disposable and start empty. Built in branch-previews, so it
  suits any app; plan in `docs/plans/archive/environments/plan.md`. The rename away from "preview" names comes later.

- 2026-12-10 (spike): Spotify allows a Development Mode app at most 5 users (owner needs Premium); extended
  quota needs a business with 250k monthly users. So Flowkey stays one app for the maintainer and the DJ, no per-user apps: the
  Developer Terms allow one client id per app and forbid sharing it. The maintainer read the Developer Terms (2026-12-08) and
  accepts the risk of the parts Flowkey stretches (small and non-commercial): storing Spotify content in the
  database beyond a cache (IV.3), Spotify content seen by an AI coding tool (IV.4). Kept cheap anyway: spike scripts
  print statuses, counts and timings, no titles. Phase 2 still owes what the terms ask of a login: privacy policy and
  end user terms, disconnect with deletion within 5 days, tokens encrypted at rest, MFA on the developer account.

## Notes for a fresh session
- Chat with the maintainer in Dutch; number open questions. The repo is English.
- v1 scope: `docs/spec.md`; this phase builds the interaction offline, on fakes and fixtures (`docs/roadmap.md`).
- Decided before the gates: stack and domain constraints in `AGENTS.md` (don't reopen).
- Behat: the ~10 scenarios chosen at Gate 3 (program design, *Test plan*); the rest are PHPUnit or web tests.
- Mockups: the static copies in `mockups/` are leading (the claude.ai Design canvas is not updated).
- The spike against the real Spotify API (insert at position, mix transitions, latency) goes to `spike.md`.
