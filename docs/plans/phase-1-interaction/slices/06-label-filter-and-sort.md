# Slice 6 — Label filter and sort

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`.

- [x] 6a. Matcher — done 2026-11-27: `SuggestionSort` (enum `found` / `release` / `bpm`), `LabelFilter` (`none()`,
  `of(LabelId ...)`, `keeps()`: any chosen label, unlabelled dropped, no label chosen keeps all) and
  `Matcher::rank(Bpm, candidates, LabelFilter, SuggestionSort)`. Newest found: newest found, then BPM distance, artist,
  title. Newest release: `ReleaseDate::compareTo` (year, month or day, as precise as the source gives), then the same
  tie-breaks. Closest BPM: BPM distance, then newest found, artist, title. A missing sorted date goes last in each.
  Proven: `MatcherTest` (13): the three sorts with their tie-breaks, unknown dates last, filter with any of several
  labels, no filter.
- [x] 6b. Endpoint — `GET …/suggestions?labels=<id>,<id>&sort=found|release|bpm`: `GetSuggestions` takes the filter and
  sort, `SuggestionsController` parses them. `labels` empty or missing = no filter, `sort` missing = `found`; an
  unknown sort or a label that is no id answers `400 invalid_query` (`Shared\UI\InvalidQuery`, mapped next to
  `invalid_command`). The SQL pre-filter is untouched. Proven: `SuggestionsTest` (sort release, sort bpm, filter on two
  labels and on one, empty `labels`, five bad queries).
- [x] 6c. Behat — done: `features/label-filter.feature`, US5 "Filter on multiple labels" in the spec's wording;
  `LabelFilterContext` builds a small source (Track D in Staccato, E in Flowing, G in Lyrisch, F in none), creates and
  links the labels through the API and asks for the suggestions with the labels Flowing and Lyrisch. Honesty check:
  letting `LabelFilter::keeps` keep everything turns the scenario red; reverted.
- [x] 6d. Web — done: `SetStore.labelFilter` (label ids), `sort`, `toggleLabel`, `setSort`; each reloads the selected
  track's suggestions, keeps the old list until the new one is there, and keeps the candidate. The choice stays when the
  DJ selects another track. A load counter is not needed: the latest load is the `target` object, an older answer is
  dropped, and removing the last track clears it. `FlowkeyApi.suggestions` leaves the defaults out of the URL.
  `LabelPalette` now also exposes `labels` (id and name, the DJ's order), so the page still asks `/api/labels` once.
  `SuggestionsComponent`: a pill per label (`aria-pressed`) and a `Sort` select above the table, as in the mockup;
  found and release year were already in the table (slice 2). Proven: `set.store.spec.ts`,
  `set-page.component.spec.ts`, `label-palette.spec.ts`.
- [x] 6e. Click-through — see the build report; state reset with `make fixtures`.

Results (`make quality INFECTION_BASE=origin/main`): PHPUnit 312 tests, 1980 assertions; Behat 7 scenarios; PHPStan max
clean; CRAP all 301 methods below 10; Infection MSI 100%; web 110 tests; Stryker 195 mutants, 100%; lint clean; Mermaid
parses.

Decisions and deviations for slice 6:
1. The filter holds label ids, not names: names can be renamed later, ids are what `Candidate.labels` carries.
2. `labels` is one comma-separated query parameter (ids are UUIDs, so no escaping), as architecture's `labels=…`.
3. A bad `labels` or `sort` is `400 invalid_query`, not a silent default: a client bug should show.
4. Closest BPM breaks its ties on newest found (spec), then artist, then title (the same last tie-breaks as the others).
5. Choosing a filter or sort keeps the candidate: it can still be inserted, even when it is no longer in the list.
6. The filter and sort controls show for every selected track, also one without key or BPM (no result then).

## Review fixes

- Playing a suggestion (its play button) now also makes it the candidate, as the spec says; the play button has a `played` output the list binds to `setCandidate`.
