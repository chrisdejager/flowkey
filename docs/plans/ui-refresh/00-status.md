# Status: UI refresh

- Gate 1 — Product: in progress
- Gate 2 — Architecture: pending
- Gate 3 — Program Design: pending
- Gate 4 — Slice plan: pending

Mode: not chosen yet (Gate 4). Runs in parallel with phase 3 (`../phase-3-key-bpm/`).

## Resume here
[01-product.md](01-product.md) and the mockup ([mockups/app.html](mockups/app.html)) wait for Chris's approval of Gate 1.
Then update `docs/spec.md` (move and create are out of scope there today), the "targeted changes" constraint in
`AGENTS.md` and `docs/design.md`, and start Gate 2.

## Slices
None yet (Gate 4).

## Decisions
- 2026-12-30 (Chris): in scope are a more colourful look, columns that scroll on their own (a long playlist never pushes
  the rest away), easier switching, and creating a playlist; moving tracks in the source playlist too if it is easy.
- 2026-12-30 (Chris): every key gets its own colour; a sidebar holds search, recent playlists, "New playlist" and
  Labels; a new playlist starts empty and is created in Spotify; this runs in parallel with phase 3; being independent
  of Spotify comes later.
- 2026-12-30 (Chris): the Dusk style; an empty playlist lets her search her library for a first track.
- 2026-12-30: moving a track is in. The phase 1 spike (section 3 of `../phase-1-interaction/spike.md`) showed that
  inserts and removes keep every transition they do not touch, and that Spotify remembers a transition per pair.
- 2026-12-30 (Chris): in Suggestions key, BPM and label are hard filters, with a fixed distance for key and BPM (as
  today: neighbours on the wheel, 10 BPM); sorted by newest found (the first add anywhere). Choosing the distances comes later.
- 2026-12-30 (Chris): searching the library by name is there for every playlist, not only for an empty one.

## Assumptions and open questions
- Open, not blocking: which sorts help the DJ? Chris asks her. Until then today's sort menu stays, with newest found as
  the default; removing or adding a sort later is a small change.
- Spotify's own reorder call was not in that spike. Check at Gate 2, on a test playlist, that it keeps the other
  transitions and a track's added date. Moving by remove and insert is the fallback, but would give the track a new
  added date.
