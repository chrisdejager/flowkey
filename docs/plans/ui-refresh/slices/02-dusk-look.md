# Slice 2 — The Dusk look and a colour per key

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`. Built in autopilot on
`claude/trusting-ptolemy-15f016`, from `7fad402`, on 2026-12-31.

- [x] 2a. `keyColour` and `KeyComponent` (`web/src/app/key/`, unit spec first), used in the source playlist, the selected
  track, the suggestions, an opened playlist and the player bar.
- [x] 2b. The Dusk tokens in `styles.css`; Figtree in `web/public/fonts/` with its licence; no literal colour left in a component.
- [x] 2c. Suggestions as rows with the filters and the line with the count and the sort; `matchSummary` says how the matches
  were chosen.
- [x] 2d. The set screen as in the mockup: name, count and Refresh on top, two columns that run on to the player bar, the
  tabs on their own line. Labels, home, login, sidebar, menus and player bar in the new look.
- [x] 2e. Contrast measured in Chromium, all 24 keys and every chip (`docs/design.md`, *Contrast*).

Decisions for slice 2:

1. **Borders of inputs and label filters are lighter than in the mockup** (#a87b90 for #5a374c): there they had 1.5:1 on
   the card, and a border that marks a control needs 3:1.
2. **The colours of selected and candidate are one, coral, as in the mockup**; amber is gone. In an opened playlist, where
   both can show, only the candidate has the ring; the selected track has the background and the word "selected".
3. **What the mockup leaves out and the app had stays**: the number of a track as in Spotify, artists and labels of the
   selected track, ⋯, Refresh of the playlist (now beside its name), the read-only reason (now under the name).
4. **The column headers are gone**, as in the mockup. A suggestion has a visually hidden word before each value instead,
   and "rel." before the release year, as there are two years in the row. An unknown release year is left out.
5. **The line with the matches says "in key, within 10 BPM"** in place of the four keys and the BPM range. The 10 comes from
   the answer of the API, not from a second constant in the web.
6. **An opened playlist stays a table**, but its labels moved into the Track column, as in every other list: at 1100px it
   scrolled sideways, with the BPM out of view.
7. **Long titles end in "…"** in the source playlist and the suggestions, as in the mockup; a row is
   taller only with its labels under or above each other. The selected and the candidate row show them whole.
8. **Colours outside sRGB**: some key colours are stronger than an sRGB screen can show; the browser takes the nearest, at
   most 9° of hue away. Kept, as it is the approved look; a weaker colour for all would make the wheel paler.
9. **The frozen player bar keeps its plum background**; only what is in it turns grey.
10. **A hovered or focused menu item** has the selection background and, with the keyboard, the focus ring: the old hover
    colour is now the menu's own.

For phase 3, which changes the notices: the `@if` with the notice in `suggestions.component.ts` is as it was; its line "From
the 2,140 of 10,083 tracks…" goes after the `.meta` div, inside `.controls`; the list keeps its height then.

Deviations from Gate 3: `set/matching.ts` also has `matchSummary`; the count, Refresh and read-only text moved from
`SourcePlaylistComponent` to `SetPageComponent`. Otherwise none.

## Review

Approved with minor findings, fixed in the commit after the slice's:

1. A cut-off title could not be read before inserting. It now wraps on the selected and the candidate row and in the insert
   slots, and every title, artist line and slot has it whole in its `title`.
2. Many labels pushed the matches out of view (12 labels at 1280x600 left a list of 12px, 20 at 1100x800 one of 43px). The
   filters scroll in two rows and a bit, and the list keeps 180px, for which the column scrolls: now 180px and 262px.
3. A label of 40 characters left 24px for the title at 1440px. The chips take at most 45% and a long one ends in "…".
4. The BPM column was too narrow (30px) for a corrected BPM of three digits: 36px everywhere.
5. `docs/design.md` and this log said a few things that were not so (weights, a mono font, the height of the list).
6. The keyboard could not reach ⋯, in all three lists, since phase 1. It is now hidden with opacity: Tab comes there and shows
   it, and on a touch screen it always shows. The end-to-end test checks both.
7. `role="list"` on the two lists of tracks, for Safari with VoiceOver.
8. The open playlist was marked twice in the sidebar. Now once: under "Recent" when it shows there, else in the other list.

## Proof

Fast checks while building: 669 Vitest tests, lint, strict build, 59 of 59 mutants killed in the changed logic
(`key-colour.ts`, `matching.ts`), `make docs-check`. Looked at beside the mockup in Chromium at 1440x900, 1100x800, 390x844
and 1280x600: set (selected track, candidate, filters), Playlists, labels, home, login (also refused), read-only with other
entries, a track without a key, the menus, volume and the frozen bar. At 1100px no list scrolls sideways, and the page asks no host
but its own. The end-to-end test of the long playlist now also checks the suggestions at 1100px; it runs with the full run.

The one full run, on `34c1e62` (after the review's fixes), against `7fad402`:

- `make quality`: green. PHPStan no errors; PHPUnit 1,215 tests; CRAP all 880 methods below 10; every line of `api/src`
  run by a test; Infection had nothing to mutate (no PHP changed); Behat 17 scenarios, 80 steps; strict build and lint;
  Vitest 670 tests, all 1,768 lines of `web/src` run by one; Stryker 59 of 59 mutants killed in the changed logic; 27
  Mermaid diagrams parse. Reported without failing: 18 mutants in `app.routes.ts`, which no unit spec covers, as in slice 1.
- `make e2e`: 5 of 5 passed, with ⋯ reached by Tab and the suggestions at 1100px.
- On that preview build: both font files and `OFL.txt` answer 200, Figtree loads, and login, set, Playlists and labels ask no
  other host.
- Looked at again at 1440x900, 1100x800, 390x844 and 1280x600, also with 12 and 20 labels, one of 40 characters, a title of 90
  characters and corrected BPMs.
