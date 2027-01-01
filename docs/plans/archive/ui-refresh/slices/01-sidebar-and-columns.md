# Slice 1 — Sidebar and columns that scroll

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`. Built in autopilot on
`claude/trusting-ptolemy-15f016`, from `1de9221`, on 2026-12-31.

- [x] 1a. `RecentPlaylists` in place of the functions in `playlist-search.ts` (unit spec first): ids as before in the
  browser's storage, the playlists read again whenever one is opened or changes. `SetStore` remembers through it.
- [x] 1b. `HomePageComponent` on `/`: goes on to the last opened playlist that is still the DJ's, else explains.
- [x] 1c. `PlaylistNavComponent` (from the picker), `LibraryStatusComponent` (from the header of `app.ts`) and
  `SidebarComponent`. The picker's spec moved to `playlist-nav.component.spec.ts`, the header's index and read tests to
  `library-status.component.spec.ts`; `app.spec.ts` keeps the banner, log out, Labels, the source links and the routes.
- [x] 1d. The shell in `app.ts` (100dvh) and the set page's two scrolling columns; stacked under 1000px.
- [x] 1e. End to end: the success metric, on a new playlist of 64 tracks in the e2e sample (`All night 2026`; the longest
  playlist there had about 20). Its first login now reads 25 playlists.
- [x] 1f. The review's findings, test first (below).

Decisions for slice 1:

1. **The search field does not take the focus.** In the picker it did, as that screen had no other purpose; in a sidebar
   on every screen it would take the focus from the set. `autofocus` is gone from `PlaylistSearchComponent`.
2. **"Flowkey" is text, not a link**, as in the mockup: `/` goes on to the last playlist, so on a set screen the link would
   only lose the DJ's selection. "All playlists" above the set and labels screens is gone for the same reason; "Back"
   stays.
3. **A search stays after the DJ opens a hit** (as in the mockup), so the DJ can look at several; Escape or an empty
   field brings "Recent" back.
4. **A recent playlist is also in "All playlists"**, as in the picker, so that list is whole and in the DJ's library's
   order. The mockup left the recent ones out there; it could, as it had no pages.
5. **Once a library read has ended, the sidebar loads every page the DJ had loaded again** (`PlaylistPages`). The picker did
   not need it, as it started anew at each visit; the sidebar never closes, so after "More" a playlist that Refresh
   found would never have shown. While the read runs nothing changed.
6. **An answer that comes after the DJ went on to another playlist does not put the older one first** under "Recent".
7. **The heads stay, the lists scroll**: card head and column headers left; selected track, tabs and filters right, as in
   the mockup. On a low window the right column scrolls as a whole, so the list keeps at least 220px.
8. **A source playlist narrower than 480px puts the labels under the title** (container query), so at 1100px the titles
   stay readable without scrolling sideways. The suggestions table still scrolls sideways in a narrow column, until slice
   2 replaces it with rows.

Deviations from Gate 3: `RecentPlaylists` also has `known` (home must tell "none" from "not read yet") and `load()` (a read
that ended, a playlist that changed); `PlaylistPages` changed (5) and takes a `ReadMark` in place of a string. The test
library of the success metric is the e2e sample with the new playlist, not the made-up library of `make fixtures`.

## Review

Approved with minor findings, all fixed in the commit after the slice's:

1. A failed first load of the DJ's playlists could not be recovered. Now "Try again" beside the error
   (`PlaylistPages.retry`: the query wanted, with as many pages as the DJ had loaded of it), also after a failed reload
   when a library read ended; the search field and "Recent" show whatever happens to that list.
2. "Could not open this playlist." had no way on, as a click on the same playlist does nothing. Now "Try again"; it still
   selects the track of a `?select=` that has left the URL by then.
3. On a low, wide window the list of playlists shrank to nothing. It keeps 160px, and the sidebar scrolls as a whole.
4. "Recent" showed ten; now four, as in the mockup. Ten stay remembered.
5. A tablet has no Escape: a "Clear search" button in the search field, also where playlists are linked to a label.
6. "Skip to content" first in the tab order, as the sidebar puts some 35 links before the set.
7. When a library read ended with a set open, "Recent" was read twice. `SetStore` leaves it to the sidebar then.

Known gap, left as it is: when the recent playlists cannot be read, `/` shows the text for a first visit ("Open a
playlist"), though the DJ has opened playlists before.

## Proof

Proof while building: 635 Vitest tests, lint, strict build, every mutant that unit specs reach killed in the changed
logic (848 of 848), `FixtureCommandsTest`, `make docs-check`, the new end-to-end test; looked at in Chromium at 1440x900,
1100x800, 390x844 and 1280x600.

The one full run, on `5f693c4` (after the review's fixes), against `1de9221`:

- `make quality`: green. PHPStan no errors; PHPUnit 1,215 tests; CRAP all 880 methods below 10; every line of `api/src`
  run by a test; Infection made no mutants (the PHP changes are comments); Behat 17 scenarios, 80 steps; strict build and
  lint; Vitest 647 tests, every line of `web/src` run by one; Stryker 857 of 857 mutants killed; 27 Mermaid diagrams parse.
  Reported without failing: 18 mutants in `app.routes.ts`, which no unit spec covers.
- `make e2e`: 5 of 5 passed.
