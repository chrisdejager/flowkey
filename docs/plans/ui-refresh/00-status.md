# Status: UI refresh

- Gate 1 — Product: APPROVED 2026-12-30
- Gate 2 — Architecture: APPROVED 2026-12-30 (with `@angular/cdk`)
- Gate 3 — Program Design: in progress
- Gate 4 — Slice plan: pending

Mode: not chosen yet (Gate 4). Runs in parallel with phase 3 (`../phase-3-key-bpm/`).

## Resume here
[03-program-design.md](03-program-design.md) waits for Chris's approval of Gate 3; then Gate 4, the slices. Still open: the
move test with his Spotify account (`spike/reorder.py`, needs his app's client id); do it before the slice that builds
moving, and remove `spike/` once the result is in the plan. The Dusk tokens and new components go into `docs/design.md`
with the slice that builds them; until then the mockup is the reference.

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
- Spotify's own reorder call was not in the phase 1 spike: `spike/reorder.py` tests it (02-architecture.md, External).
- Spike, 2026-12-30: a playlist that was just made can be read at once, and the create answer holds its snapshot id. But
  Spotify ignored `public: false`: the playlist reads back as public, also after changing its details to
  `public: false` (answered 200, still public 30 s later). So decision 4 of 02-architecture.md (new playlists are private)
  does not hold as written. Open: what the Spotify app shows, and what Chris wants when it cannot be private.
  Chris sees it as public in the app too. The script only had `playlist-modify-private`, where Flowkey also has
  `playlist-modify-public`; a move in "Flowkey spike: mix" failed on that (403, nothing changed). Test both again with both.
  Again with both scopes: `PUT /playlists/{id}` `{public: false}` answers 200 and the playlist stays public. The
  playlist of the December spike, made as private with both scopes, is public too. So the API cannot make one private.
- Spike, 2026-12-30: the reorder call works and keeps every `added_at`. In "Flowkey spike: mix" track 4 went to the front
  (order 4 1 2 3 5 6). Still to do: Chris looks which transitions are left, then `python3 spike/reorder.py back`, and
  looks again.
