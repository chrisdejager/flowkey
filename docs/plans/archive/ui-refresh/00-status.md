# Status: UI refresh

- Gate 1 — Product: APPROVED 2026-12-30
- Gate 2 — Architecture: APPROVED 2026-12-30 (with `@angular/cdk`)
- Gate 3 — Program Design: APPROVED 2026-12-31
- Gate 4 — Slice plan: APPROVED 2026-12-31

Mode: autopilot since 2026-12-31, all six slices, one after another on one branch, with one pull request at the end
(the maintainer). Runs in parallel with phase 3 (`../../phase-3-key-bpm/`).

## Resume here
All six slices are done. What is left is for the maintainer: the checks after the deploy and the questions for the DJ, both below.
Known gaps are in the slice logs.

## Slices
Plan per slice in `04-slices.md`; the log per slice in `slices/`.

- [x] 1. Sidebar and columns that scroll — [log](slices/01-sidebar-and-columns.md)
- [x] 2. The Dusk look and a colour per key — [log](slices/02-dusk-look.md)
- [x] 3. Search the DJ's library — [log](slices/03-search.md)
- [x] 4. Create a playlist — [log](slices/04-create-playlist.md)
- [x] 5. Move a track — [log](slices/05-move.md)
- [x] 6. Narrow screens and collapsing — [log](slices/06-narrow-screens.md)

## Decisions
- 2026-12-30: in scope are a more colourful look, columns that scroll on their own (a long playlist never pushes
  the rest away), easier switching, and creating a playlist; moving tracks in the source playlist too if it is easy.
- 2026-12-30: every key gets its own colour; a sidebar holds search, recent playlists, "New playlist" and
  Labels; a new playlist starts empty and is created in Spotify; this runs in parallel with phase 3; being independent
  of Spotify comes later.
- 2026-12-30: the Dusk style; an empty playlist lets the DJ search their library for a first track.
- 2026-12-30: moving a track is in. The phase 1 spike (section 3 of `../phase-1-interaction/spike.md`) showed that
  inserts and removes keep every transition they do not touch, and that Spotify remembers a transition per pair.
- 2026-12-30: in Suggestions key, BPM and label are hard filters, with a fixed distance for key and BPM (as
  today: neighbours on the wheel, 10 BPM); sorted by newest found (the first add anywhere). Choosing the distances comes later.
- 2026-12-30: searching the library by name is there for every playlist, not only for an empty one.
- 2026-12-31: new playlists are public, as Spotify cannot make them private through the API; the dialog says so.
- 2026-12-31: the spike on moving is done ([spike.md](spike.md)): transitions and added dates stay, so moving is in.

## Assumptions and open questions
- Open, not blocking: which sorts help the DJ? The maintainer asks the DJ. Until then today's sort menu stays, with newest found as
  the default; removing or adding a sort later is a small change.
- Open, not blocking: does the DJ miss the four keys and the exact BPM range above the suggestions? The line now says
  "191 matches in key, within 10 BPM", as in the mockup. Putting them back is a small change.
- Assumed: in Search the candidate stays when the DJ selects another track (the mockup dropped it), so the DJ can find a
  track first and then choose its place. Changing it back is small, but Search before a selection then needs another
  answer.
- Assumed: searching ignores accents, apostrophe variants and punctuation around words; `ø` and `ß` are not folded.
- For the maintainer, outside this work: what the DJ types in "Search playlists" is in nginx's access log (`?q=`), which can be a
  playlist's name. It was so before; since slice 3 the same holds for what the DJ types in the library search.
- After the deploy: the maintainer moves two tracks quickly one after the other in a test playlist on their own account and looks
  whether Spotify and Flowkey show the same order.
- After the deploy: the maintainer tries it on a real phone and tablet (Safari's bars, the keyboard over a search field, dragging).
- Open, not blocking: the first bundle is 507 kB, just over the 500 kB warning (the limit that fails is 1 MB).
