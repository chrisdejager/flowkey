# Slice 6 — Narrow screens and collapsing

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`. Built in autopilot on
`claude/trusting-ptolemy-15f016`, from `0e45657`, on 2026-12-31.

- [x] 6a. `Screen` (narrow or wide) and `SidebarState` (collapsed, open over the page), unit specs first.
- [x] 6b. Wide: the sidebar collapses to its icons and back. Narrow: it slides in over the page, with the focus, `inert`, Escape and a click
  beside it (`sidebar.component.spec.ts`).
- [x] 6c. The set screen on a narrow screen: the switch, a pick that brings the DJ to the insert slots, an insert that stays there
  (`set-page.narrow.spec.ts`).
- [x] 6d. The player bar, menus, dialog, messages, labels screen and rows for a finger, at 390x844, 360x640, 768x1024, 844x390 and 1000–1100 wide.
- [x] 6e. Dragging with a finger, with edge scrolling of our own (`edgeScroll`, unit specs first).
- [x] 6f. `web/e2e/phone.spec.ts`: a phone with touch, from the sidebar to an inserted track.
- [x] 6g. The docs of all six slices against the code: spec, architecture, design, glossary, roadmap, README.

Decisions for slice 6:

1. **The column that does not show is hidden, not removed** (`visibility: hidden`), and so is the closed sidebar. So the scroll position, the search and
   the opened playlist stay when the DJ switches or turns the screen, without code that keeps them.
2. **A second tap never lands on what took the place of the first.** After a pick a shield takes every tap for 600 ms (the one of the first track, slice 4), and slots
   that come into view wait their 400 ms again, also when they were there since the DJ played the track. The sidebar takes no tap for its first 350 ms, and the page behind it none for
   half a second after it closed. Tried with pairs of taps 0 to 550 ms apart: nothing was inserted, removed or moved.
   **After an insert or a removal the list takes no click for 600 ms, counted from the moment the new list shows**, on every width: with a quick answer the second tap on a slot could land on "×",
   and a double-click on "×" removed two tracks (older than this slice). The keyboard does not wait, and the list scrolls. Not after a move: no click is on its way then.
3. **After a pick the focus goes to the selected track**, not to a slot: Enter or Space held a moment too long would insert.
4. **A pick in a playlist the DJ may not change stays with the matches**: there are no slots to go to. The same for an empty one, which shows "First track".
5. **The switch says how many matches there are** ("Matches 172"), for Suggestions and Playlists. Not in Search: that is not about the selected track.
6. **A track found in Search before the DJ selected one** brings the DJ to the playlist too, with a line above it: "Select the track that “…” goes next to."
7. **Messages do not hide with the thing they are in.** What went wrong with the playlist shows above the matches too. A create that failed after
   its dialog closed shows above the player bar while the sidebar is collapsed or closed. A message about the DJ's library gives the menu button a red dot and a name that says so.
8. **For a finger a row gives its title the full width**, with the number, key, BPM and labels under it, as five targets of 40px leave no room beside it. With a
   mouse the rows are as they were.
9. **On a phone the right column scrolls as a whole**: with the track, modes and filters fixed above it, 360x640 had room for one match.
10. **Edge scrolling is our own.** The CDK starts it within 5% of the list's height, some 12px on a phone on its side; ours starts 40px from the edge.
11. **A drag does not survive a turn of the screen.** Another window width at the drop, or a list that is out of sight by then, puts the track back, as a cancelled touch does.
12. **Escape in a search field with text clears it and does no more**; the next one closes the sidebar.

Deviations from Gate 3:

- `Screen` and `SidebarState` are services of their own; Gate 3 named none for this slice.
- `MissedPlaylistComponent` (out of `NewPlaylistComponent`) and `PlaylistAlertsComponent` (out of `SourcePlaylistComponent`), for decision 7.
- `SetStore.needsPlace` and `SetStore.matchCount`; `edgeScroll` in `moving.ts`.
- A setup file for the specs, `web/src/setup.testing.ts` (`angular.json`, `web/tools/stryker/vitest.config.mts`): jsdom has no `matchMedia`, so every spec gets a
  fresh wide window.

Findings of the review, all fixed, each with a spec that failed first:

- Turning the screen in the middle of a drag sent a wrong move (decision 11).
- With a candidate the list jumped back to the selected track when another track was moved across it or removed above it. It follows the row now, not the position.
- The second tap after an insert or a removal (decision 2).
- Enter held down undid the pick, and opened and closed the sidebar (`IgnoreHeldEnterDirective`).
- Matches that could not load were not visible from the playlist: the switch has a mark now.

Known gaps:

- Tried with touch emulation in Chromium and WebKit, not on a real iPhone or iPad. Safari's own bars, the notch and the keyboard over a field are only there. An older
  Safari may put the ⋯ menu in a wrong place: it is `position: fixed` inside a container for container queries.
- A tap within 350 ms after the sidebar opens does nothing.
- Two deliberate taps on the same spot, 650 to 800 ms apart, count as two: after a pick the second one can insert, after a removal it can remove the next track. The page has
  visibly changed by then.
- On 360x640 with an error in the bar and one above the playlist some 160px is left for the list.

Proof, the one full run after the review, for the whole branch (against `origin/main`, `ec80644`, which had nothing new):

- `make quality INFECTION_BASE=origin/main` on `944598d`: passes. PHPStan no errors; PHPUnit 1364 tests, every line of `api/src` run, all 920 methods below CRAP 10; Infection 629 mutants,
  628 killed and 1 timed out, none escaped; Behat 23 scenarios; Vitest 897 tests in 59 files, every line of `web/src` run; Stryker 1402 of 1402 killed; build, lint and 28 diagrams pass.
- `make e2e`: failed once on `944598d`, in `phone.spec.ts`: it tapped beside the sidebar within the 350 ms that take no tap. The spec waits now, as the DJ does; no code of the app changed after
  the full run. Then 7 of 7 passed, twice; build and lint again pass.
- Reported without failing: the first bundle is 507 kB, over the 500 kB that warns (487 kB before this slice, 379 kB on `main`; the limit that fails is 1 MB). 27 mutants in code only component specs cover
  (`app.routes.ts` and `ignore-held-enter.directive.ts`) are not run.
- By script in Chromium, with touch: at seven sizes nothing scrolls sideways or is off the screen, and every target is at least 40px; drags in five sizes, to both edges and cancelled, with the same order
  from the API; the double taps of decision 2. After the review: a turn in the middle of a drag, three ways; two taps on "×" and on a slot, 0 to 800 ms apart, with an answer at once and after half a second, at four
  sizes: one change each up to 700 ms. The sizes and the taps on a match in WebKit too, before the review; not the drags.
