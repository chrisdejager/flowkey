# Slice 12 — Real-shaped library

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`.

- [x] 12a. Suggestion pool = Liked songs plus every track in any playlist of hers (followed and read-only too).
  `DbalSuggestionCandidates`: a `pool` CTE (`liked_song` and `playlist_item` of her playlists, both in the source
  playlist's source, so a Spotify playlist still gets Spotify references). One reference per recording
  (`DISTINCT ON (recording)`): the one she liked last; if never liked, the one most recently added to a playlist;
  then the lowest external id. Found on is untouched. Tests: `SuggestionCandidatesTest` (a track in no playlist and
  not liked is out, one in a playlist or only in a followed read-only playlist is in, the choice among several
  references), Behat scenario "Suggestions come from my whole library". Docs: spec (scope, glossary table, US4,
  matching rule 3, new "One reference per recording"), glossary (new term *Pool*, Liked songs, Match, Suggestion
  candidate), architecture query outline, program design. Spec, glossary and test names no longer say "Liked" for the
  source of suggestions.
- [x] 12b. `make fixtures` and the first seed of the prod image (`prod-entrypoint.sh`) use
  `fixtures/library-sample`; tests and `make e2e` keep `exportify-sample`. Seeding the sample and refreshing the index
  found one real problem and no importer bug: in dev, `flowkey:index:refresh` ran out of memory (128 MB) because
  Doctrine's profiler kept a backtrace of every query (`profiling_collect_backtrace: '%kernel.debug%'`). Set to
  `false` (the SQL stays in the profiler); the refresh now takes about 25 s from empty for 158 playlists and 2105
  items, 1 s when nothing changed. The dev image tag changes (it hashes `docker/php/`): one rebuild.
- [x] 12c. "Open a playlist": `app-playlist-search` (autofocus, case-insensitive substring, Enter opens the first hit
  and remembers it, Escape clears). Without a query: the recently opened playlists (ids in `localStorage`,
  `flowkey.recent-playlists`, max 10, most recent first, a two-way door), else the first 10 alphabetically with a
  hint to search. "No playlists match “…”." for no hits. Track count and "read-only" kept. Enter with no query does
  nothing. Shared code: `playlists/playlist-search.ts` (`matchPlaylists`, the recent ids) and the component.
- [x] 12d. Labels screen: the `<select>` is replaced by `LinkPlaylistsComponent` (same search component): a checkbox
  per hit, linked playlists shown as "linked" with a disabled checked box, "Select all" / "Deselect all" over the
  current hits, one "Link N playlists" button. Without a query it lists nothing (1500 playlists). **Several link
  calls from the store** (`LabelsStore.linkMany`: the existing, idempotent link command once per playlist, labels
  reloaded once at the end, and also after a failure so she sees which got linked) instead of a new API command:
  a loop over a command that already exists, no new endpoint to test and keep idempotent.
- [x] 12e. `docs/design.md`: the search field and the checkbox list. Playwright opens its playlist through the search.

Assumptions: "first playlists alphabetically" = the API order (`lower(name)`); recents are not shared between
browsers; the hits are not capped.
