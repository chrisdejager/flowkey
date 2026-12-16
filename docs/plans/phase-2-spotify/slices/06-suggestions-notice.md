# Slice 6 — Suggestions notice

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`; plan in `../04-slices.md`, entry 6.
Gate 1 input 2: mode Suggestions stays visible on her real library, with a notice that key and BPM come later (phase
3). Program design, least confident decision 5: the notice depends on the index having no key/BPM at all
(`withKeyAndBpm = 0`), so phase 3 needs no change to drop it. Frontend only; no test calls Spotify. Built in the git
worktree `../flowkey-slice` on `slice/06-suggestions-notice` (`docs/debugging.md`, *A slice in a git worktree*).

- [x] 6a. `IndexStore.noKeyOrBpm`: a `computed`, true once `GET /api/index` says `withKeyAndBpm = 0`. A status not
  loaded yet (or that failed to load) is false, so the suggestions behave as before; a single track without key/BPM
  keeps phase 1's message ("No key or BPM known for this track, so no suggestions."). Tests: `index.store.spec.ts`
  (false before loading, with 7,412 of 10,083 and after a failed load; true with 0 of 10,083).
- [x] 6b. `SetStore.loadSuggestions` sends no request while `noKeyOrBpm()`: nothing could match. It keeps its target,
  so a label or sort she picks meanwhile sends nothing either, and the header's index refresh, which selects the track
  again after reloading the status, loads the suggestions once a read brings key and BPM. Mode Playlists is unchanged.
  Tests: `set.store.spec.ts` (selecting, a label and a sort ask for nothing; mode Playlists still loads), and
  `set.store.refresh.spec.ts` (from 0 to 3 of 3 after a refresh: the suggestions load).
- [x] 6c. `SuggestionsComponent` shows the notice of `mockups/set-without-key.html` in place of the filter, sort and
  matches: a `.card` `<p role="note">`, "**Suggestions by key and BPM are coming.**" and, muted, "Your tracks have no
  key and BPM yet; the next update adds them. Until then, Playlists shows every earlier set this track was in." Key
  and BPM already show "–" wherever they are unknown (source playlist, selected track, mode Playlists, `app-bpm`).
  Test: `set-page.component.spec.ts` (the notice before and after selecting a track, the selected track's "–", no
  filter or sort, no request). The screenshot showed "coming.Your": Angular drops the whitespace-only text node between
  `<strong>` and `<span>`, and the test read the text nodes joined by spaces; the test now reads `textContent` (it
  failed), and the space leads the span's text.
- [x] 6d. Docs: `docs/spec.md` (mode Suggestions), `docs/design.md` (`.notice` in `SuggestionsComponent`),
  `docs/architecture.md` (`IndexStore.noKeyOrBpm` next to `GET /api/index`).

Screenshot (deviceScaleFactor 2) of mode Suggestions with the notice: the preview on fakes, with `/api/index` and the
playlist answer rewritten in the browser to no key and BPM (a scratch Playwright script in the e2e container, not
kept).

## Decisions

- The notice shows in mode Suggestions whether or not a track is selected, as the slice line says ("mode Suggestions
  shows …"); before a selection the column used to be empty.
- The notice replaces the label filter and the sort too, as in the mockup: with nothing to match they would do
  nothing.

## Deviations from Gate 3

- Gate 3's *Files* names only `set/suggestions.component.ts`; the decision whether to ask for suggestions belongs to
  the store, so `index/index.store.ts` (`noKeyOrBpm`) and `set/set.store.ts` (no request) change too.
- Gate 3's test plan names `suggestions.component.spec.ts`; there is none, the suggestions are tested through the set
  page (the component needs the page's `SetStore`), so the test is in `set-page.component.spec.ts`, plus the store
  specs above.

## Assumptions

- The notice text is the mockup's (`set-without-key.html`).
- While the status is not loaded yet, a selection asks for suggestions as before; once the status says 0 the notice
  replaces them. In practice the header loads the status when the app starts, long before she selects a track.

## Known gaps

- The player bar leaves an unknown key and BPM out ("Nordvik Collective", phase 1 behaviour, tested in
  `player-bar.component.spec.ts`), where the mockup shows "Nordvik Collective · – · – BPM". Left as it is: the slice
  line covers `SuggestionsComponent` and the lists; a question for Chris.

## Proof

Fast checks while building: the affected Vitest specs (`index.store`, `set.store`, `set.store.refresh`,
`set-page.component`), `ng build`, `ng lint`, `make fe-mutation INFECTION_BASE=067e80a` (`index.store.ts` 63 killed +
1 timeout, `set.store.ts` 431 killed; no mutants on the changed lines of `suggestions.component.ts`).

Full run on commit f456ed3, `make quality INFECTION_BASE=067e80a` (PHPUnit cache and Stryker's incremental reports
cleared first): PHPStan max, no errors; PHPUnit 738 tests, 7234 assertions; CRAP all 609 methods below 10; Infection:
no changed PHP files, nothing to mutate; Behat 15 scenarios, 67 steps passed; lint clean; Vitest 408 tests in 32
files; Stryker logic `index.store.ts` 64 of 64 (63 killed, 1 timeout) and `set.store.ts` 431 of 431 killed, score
100%; screens: no mutants on the changed lines; Mermaid 21 diagrams in 42 files parse. `make e2e` on f456ed3: 2 of 2
passed (no new flow: the fake library has key and BPM, so the notice never shows there).

Reported, not failing: none.
