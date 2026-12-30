# Status: UI refresh

- Gate 1 — Product: in progress
- Gate 2 — Architecture: pending
- Gate 3 — Program Design: pending
- Gate 4 — Slice plan: pending

Mode: not chosen yet (Gate 4). Runs in parallel with phase 3 (`../phase-3-key-bpm/`).

## Resume here
Chris picks a style from the clickable mockup ([mockups/app.html](mockups/app.html): A Dusk, B Forest, C Stage) and
answers the open questions below; then write `01-product.md` and ask for Gate 1.

## Slices
None yet (Gate 4).

## Decisions
- 2026-12-30 (Chris): in scope are a more colourful look, columns that scroll on their own (a long playlist never pushes
  the rest away), easier switching, and creating a playlist; moving tracks in the source playlist too if it is easy.
- 2026-12-30 (Chris): every key gets its own colour; a sidebar holds search, recent playlists, "New playlist" and
  Labels; a new playlist starts empty and is created in Spotify; this runs in parallel with phase 3; being independent
  of Spotify comes later.

## Assumptions and open questions
- Open: which style (A, B or C)?
- Open: an empty playlist has no selected track, so no suggestions. The mockup lets her search her library for a first
  track.
- Open: does moving a track in Spotify keep the mix transitions? To be tested on a test playlist before Gate 2 decides
  on it. `AGENTS.md` and the spec allow only insert and remove today, so moving changes a domain constraint.
