# Slice 5 — Labels

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`.

- [x] 5a. Domain and storage — done 2026-11-24: `LabelId`, `LabelName` (trimmed, 1..40, `InvalidLabelName`), `Label`
  (aggregate; `link` / `unlink` idempotent) with `LabelLink` entities, `LabelTag`, `LabelRepository`, `UnknownLabel`,
  `LabelNameTaken`; migration `Version20261123000003` (`label`, `label_playlist`); Doctrine XML mapping and
  `DoctrineLabelRepository`; `Database::empty` truncates the new tables. Proven: `LabelTest`, `IdsTest`, `TypesTest`,
  `DoctrineLabelRepositoryTest` (reload, link/unlink after reload, name taken in any case, sort order, the unique index).
- [x] 5b. Commands and `GET /api/labels` — done: `CreateLabel` (same id again = no-op; `409 label_name_taken`;
  `400 invalid_label_name`), `LinkLabelPlaylist` (`404 unknown_label` / `unknown_playlist`), `UnlinkLabelPlaylist`
  (idempotent), `LabelsQuery` (labels in creation order, their playlists by name). Proven: `LabelsTest` (19).
- [x] 5c. Labels on tracks — done: `RecordingLabels` (one SQL column, shared): a recording has a label when it is in
  a playlist linked to it, under any of its source references, per user, in label order. `PlaylistItemView.labels`,
  `SuggestionView.labels` (names), `Candidate.labels` (`LabelTag`s, for the filter of slice 6). Proven:
  `SuggestionCandidatesTest::collects_labels_over_all_linked_playlists`, `a_label_of_someone_else_is_not_shown`,
  `GetPlaylistTest`, `SuggestionsTest`.
- [x] 5d. Behat — done: `features/labels.feature`, US2 "Several playlists feed one label" in the spec's wording;
  `LabelsContext` builds a small source and does create/link through the API. Honesty check: letting only the last
  linked playlist count in `RecordingLabels` turns the scenario red; reverted.
- [x] 5e. Web — done: route `/labels` and a "Labels" link in the header; `LabelsStore` (load, create with a
  client-made id kept for a retry of the same name, link, unlink, each followed by a reload) and
  `LabelsPageComponent` (create form, a cross per linked playlist, a select to link another); `LabelChipsComponent`
  shows labels on source-playlist rows, the selected track and suggestions. Plain styling; the design slice follows.
  Proven: `labels.store.spec.ts`, `labels-page.component.spec.ts`, `set-page.component.spec.ts`, `app.spec.ts`.
- [x] 5f. Click-through — see the build report; state reset with `make fixtures`.

Results (`make quality INFECTION_BASE=a21a60e`): PHPUnit 297 tests, 1883 assertions; Behat 6 scenarios; PHPStan max
clean; CRAP all 289 methods below 10; Infection MSI 100%; web 89 tests; Stryker 111 mutants, 100%; lint clean;
Mermaid parses.

Decisions and deviations for slice 5:
1. `label_playlist` has an identity `id` plus a unique pair (architecture said a composite key), like `playlist_item`.
2. Label names are unique per user regardless of case (unique index on `lower(name)`); architecture said "unique".
3. `InvalidLabelName` is a normal refusal (`400 invalid_label_name`), not `InvalidValue`, since the DJ types the name.
4. Linking checks the playlist is the DJ's (`unknown_playlist`); unlinking does not check it.
5. A label's chips are one neutral style; colours per label belong to the design slice.
6. Labels are shown as names; filter and sort by label are slice 6 (`Candidate.labels` carries ids for it).
