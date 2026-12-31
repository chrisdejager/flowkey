# Slices: phase 1 — interaction (offline)

Build order. Every slice ends in a working, testable state with `make quality` green and a feedback moment: a screen
the DJ or the maintainer can click through on the fixture sample (`fixtures/exportify-sample/`).

1. **Tracer bullet** — the stack (compose, Makefile, php image, nginx, PostgreSQL, Angular), the quality gates
   (`make quality`, `make fe-quality`, `make docs-check`), request ids and command logging, `docs/debugging.md`.
   End to end, thin: `make fixtures` imports the sample into the fake source and runs `refresh-index` for playlist
   names only; `GET /api/playlists`; the picker page lists them. Proof: `make setup && make fixtures`, the picker
   shows the 12 sample playlists (the manifest's 13 rows minus Liked songs, which is not a playlist); an API test and one component test; all gates green.
2. **Source playlist and suggestions** — the real index sync (recordings by ISRC, items, Liked songs, found on,
   key/BPM from the fake provider), the set page with the source playlist, selecting a track, mode Suggestions with
   the Matcher's default sort (newest found), "no key or BPM". Proof: open "Perjantaitanssit 21.11.2026", select
   "Copper Wire", see its matches newest found first; Behat 1–3.
3. **Insert** — candidate (click or play-less select), insert slots above and below, `insert-track` on the fake
   source, the inserted track becomes selected; `playlist_changed` and `change_refused` with the reload. Proof:
   insert "Basalt Choir" below "Copper Wire" and see it at position 7 in the fake source's state; Behat 8–9.
4. **Remove** — remove button, the selected track's predecessor becomes selected, a removed track can be suggested
   again. Proof: API and store tests; click-through.
5. **Labels** — the labels screen (create, link, unlink), labels on every track and suggestion. Proof: link
   "Flowing 2025" and "Flowing 2026" to Flowing and see it on "Warm Field" and "Red Clay Dance"; Behat 5.
5b. **Visual design from the mockups** (added 2026-11-24, the maintainer: the app had no styling) — the Gate 1 mockups'
   look becomes design tokens in `web/src/styles.css` (dark theme, colours, radii, chips per label, dashed insert
   slots, selected and candidate rows, cards, header) and a short `docs/design.md`; the picker, set page, suggestions
   and labels screen use them. Later slices style their parts from `docs/design.md`. Proof: screenshots next to the
   mockups at desktop and phone width; existing tests stay green.
6. **Label filter and sort** — the multi-select label filter, the sort choice (newest found, newest release, closest
   BPM), found and release years in the list. Proof: Matcher unit tests; Behat 4; click-through of all three sorts.
7. **Mode Playlists** — the alphabetical list with position and count, the window of 2 before and after, "Show all",
   the "already in source playlist" marker, "in no other playlist", and taking over a sequence (the playlist stays
   open after insert). Proof: Behat 6–7; take over three tracks from "Perjantaitanssit 12.9.2025".
8. **Player bar** — play from every list, pause, seek, ±10 s, the local clock, end of track, grey and frozen on blur,
   reset on focus, `no_active_device` with the Spotify link (`FAKE_PLAYER_ACTIVE_DEVICE=false`). Proof: component
   tests with a fake clock; the fake player's log shows exactly the commands sent, none on focus.
9. **Sync on return and refresh** — `refresh-source-playlist` on focus and on the list's button (no reload when the
   snapshot is unchanged), the header's index refresh and index status. Proof: change the fake source behind the
   app's back in a test, return focus, see the change; Behat 10.
10. **VPS** — changed 2026-11-28: every branch is a preview made by branch-previews, not `compose.vps.yaml`
    with `make deploy`. Prod images (php `prod` stage, nginx with the built web app) built in CI per commit
    (`prod-images.yml`), `compose.preview.yml` with named volumes for the database and the fake source, the preview job,
    `docs/deploy.md`, the two Playwright flows against that build (`make e2e`, also in CI). Proof: the preview build
    runs locally (`make preview`); Playwright green. Basic auth is branch-previews' htpasswd on the server. The maintainer sets
    up the server and the repository variables; the first push to `main` after that deploys.
11. **Spike** (guided, with the maintainer; outside autopilot) — `spike/` scripts with their Spotify app: insert at a position,
    insert and remove in a mixed playlist and which transitions survive, latency of play and seek. Proof:
    `spike.md` with the findings. Added 2026-12-01: can the app read the tracks of a playlist the DJ follows but does
    not own (slice 12 counts them as suggestions)?
12. **Real-shaped library** — added 2026-12-01 (after the DJ's real Exportify export: 1567 playlists, ~16k tracks,
    Liked holds only 723 of the 5832 tracks in their sets). (a) Suggestions come from Liked songs **plus every track in
    the playlists of the DJ's library** (their own and the ones the DJ follows); spec, glossary and the SQL pre-filter
    change. (b) `fixtures/library-sample/`: an anonymised subset of the DJ's export (158 playlists, 13 read-only, 3 of
    them followed), seeded on the previews and by `make fixtures`; tests and `make e2e` keep the fictional
    `exportify-sample`. (c) "Open a playlist" gets a centred search field (autofocus, case-insensitive substring, Enter
    opens the first hit); without a query it shows the recently opened playlists. (d) Linking playlists to a label uses
    the same search, with a checkbox per hit and "Select all / Deselect all" over the hits, linked in one action. Proof:
    Behat for the pool, component tests for both search fields, the Playwright flow opens its playlist through the
    search.
13. **Feedback round 1** — added 2026-12-03 (after trying `main`; depends on: 12). (a) The player bar is
    always visible on the edit-playlist screen; with no track selected its controls are greyed out (disabled).
    (b) Hovering a track in the source playlist highlights the whole row, as in the playlist on the right. (c) The
    source playlist gets column headers for BPM and key, as the playlist on the right has. (d) Opening the labels
    screen from the edit screen offers a "Back" to that playlist; now the only way back is "All playlists". Proof:
    component tests for (a), (c) and (d); (b) by a screenshot of the hover; the Playwright flow still green.
14. **BPM correction** — added 2026-12-10 (feedback item 5; depends on: 13). A track's BPM is sometimes half
    or double the real one. The DJ corrects it per track: ×2, ½, or back to the original; saved per user, as a factor
    (½, 2) on the recording, not as a new BPM, so it stays right when the provider's BPM is fetched again in phase 3.
    The corrected BPM is used everywhere: every list that shows a BPM (source playlist, Suggestions, Playlists mode,
    the playlist on the right, the player bar if it shows one) and matching (the selected track's window, the
    candidates, sort by closest BPM). A corrected BPM carries a small marker. The control appears only on hover of a
    row (keep the interface clean), next to the BPM; a track without a BPM has none. One command
    (`correct-bpm`, recording id and factor; factor 1 removes the correction). Spec, glossary and `docs/design.md`
    change with it. Proof: Behat for a corrected track that becomes a match, component tests for the control and the
    marker, a screenshot of the hover for the maintainer; the Playwright flow still green.
