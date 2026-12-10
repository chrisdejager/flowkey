# Slice 14 — BPM correction

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`. Chris's feedback of 2026-12-03,
item 5; plan in `../04-slices.md`, entry 14. Spec: US10.

- [x] 14a. Domain. `BpmFactor` (Half, Double; `NONE = 1.0` is no correction; `fromNumber` refuses anything but 0.5
  and 2) and the aggregate `BpmCorrection\BpmCorrection` (user, recording, factor; `changeTo` is idempotent; version for
  Doctrine's optimistic lock) with `BpmCorrectionRepository` (find, save, remove). No row is no correction. `UserId`
  and `RecordingId` got `__toString`, because Doctrine's identity map joins a composite key's parts as strings.
  Tests: `BpmFactorTest`, `BpmCorrectionTest`, `IdsTest`, `ValuesTest`.
- [x] 14b. Persistence. Migration `Version20261210000001`: `bpm_correction (user_id, recording_id)` primary key,
  `factor double precision CHECK (factor IN (0.5, 2))`, `version`, foreign keys to `app_user` and `recording`. DBAL type
  `recording_id`, XML mapping `BpmCorrection.BpmCorrection.orm.xml`, `DoctrineBpmCorrectionRepository`. The test
  database hook truncates the table. Tests: `DoctrineBpmCorrectionRepositoryTest` (per user and recording, the stored
  number, a new version on change, remove leaves others, an unknown recording is refused), `TypesTest`.
- [x] 14c. Command. `POST /api/commands/correct-bpm` `{recordingId, factor}` → `CorrectBpm` → `CorrectBpmHandler`:
  factor 1 removes the correction (a no-op without one), 0.5 or 2 creates or changes it; 204 every time.
  `CommandBody::numberIn` reads the factor (a JSON integer counts: 1 is 1.0); anything else is 400 invalid_command.
  An unknown recording id is a client bug (500, logged), as assumption 9. Tests: `CorrectBpmTest` (API).
- [x] 14d. Read models. `CorrectedBpm` holds the SQL both queries share: a left join on her `bpm_correction` and
  `af.bpm * coalesce(bc.factor, 1)`. `DbalPlaylistDetailQuery` (source playlist, opened playlist, the selected track,
  so the window) and `DbalSuggestionCandidates` (the BPM window and the candidates' BPM, so the sort by closest BPM)
  hand out the corrected BPM. Items and suggestions carry `recordingId` and `bpmFactor` (1, 0.5 or 2); `Candidate` got
  `bpmCorrection`. Tests: `SuggestionCandidatesTest` (her correction counts for the window and the candidate,
  someone else's does not), `CorrectBpmTest` (playlist, the selected track's limits, a match dropping out, someone
  else's correction), `GetPlaylistTest` and `SuggestionsTest` with the two new fields.
- [x] 14e. Behat: `features/bpm-correction.feature`, "A corrected track becomes a match" (`BpmCorrectionContext`,
  through the API: the recording id from the playlist that holds the track, then correct-bpm, then the suggestions).
- [x] 14f. Frontend store. `SetStore.correctBpm(recordingId, factor)`: one at a time (`correcting`), then reads the
  source playlist and the suggestions again (in mode Playlists: the opened playlist, and the hidden suggestions are
  dropped so they load fresh), keeping the selection and the candidate; a source playlist with another snapshot by
  then is left to the refresh that changed it; a failure keeps the request id (`correctionError`). `PlayerStore.
  bpmCorrected` shows the corrected BPM of the track in the bar at once (bpm / old factor × new factor). Tests:
  `set.store.bpm-correction.spec.ts`, `player.store.spec.ts`.
- [x] 14g. Frontend UI. `BpmComponent` (`app-bpm`, in `bpm/`): the rounded BPM, with a marker when corrected; used in
  the source playlist, the suggestions, an opened playlist, the selected track's card and the player bar.
  `BpmCorrectionComponent` (`app-bpm-correction`): ×2 and ½, or ↺ once corrected, nothing without a BPM;
  `visibility: hidden` until its row is hovered or has keyboard focus (`:has(:focus-visible)`), in a 64px slot after
  the BPM (source row; a `td` with a visually hidden "Correct the BPM" header in both tables). A failed correction shows
  an alert above the columns. The specs' "words she reads" skip the hidden control. The e2e locator of a suggestion's
  choose button also leaves out the correction buttons. Tests: `bpm.component.spec.ts`,
  `set-page.bpm-correction.spec.ts` (control only with a BPM, hidden by default, in a read-only playlist too, ×2, ½
  and ↺ with what is sent and shown after, disabled while on its way, the failure alert, in the suggestions and in an
  opened playlist, the selected track's marker), `player-bar.component.spec.ts`.
- [x] 14h. Docs: spec (scope, not-in-v1 made precise, term, screen section, US10 with four scenarios, matching filter 2,
  what the index holds, "Later" half/double matching set apart), glossary, `docs/design.md` (`app-bpm`,
  `app-bpm-correction`, hover-only controls), `02-architecture.md` (ER diagram, endpoint, query outline; there is no
  `docs/architecture.md` until the phase is done, and earlier slices kept 02 current the same way).

Decisions and assumptions (also in `../00-status.md`, assumptions 14–16):
1. Marker: a 5px `--accent` dot at the top of the digits, with "corrected ×2 from 56" as label and title. Control: two
   small buttons (×2, ½; ↺ once corrected) of `--touch` height in a reserved 64px slot right after the BPM, hidden until
   hover or keyboard focus. Why: quiet but visible on every row colour; the slot keeps its place, so nothing shifts and
   nothing covers key or labels while she moves the mouse down a list. Cost: CSS and templates of the two components,
   the slot width in three rows.
2. Corrected, the control offers only ↺: factors do not stack, the stored factor is ½ or 2 of the provider's BPM.
3. The control shows in read-only playlists too: the correction belongs to her and the recording, not the playlist.
4. A correction keeps the selection and the candidate (a candidate that no longer matches can still be inserted, as
   after a filter change).

Deviations from Gate 3: none in shape (a new aggregate, command, controller and a shared SQL fragment in the existing
layers). The suggestions' BPM window is now a filter on the corrected BPM after the `camelot_key` part of
`audio_features_key_bpm`, not part of the index range (`02-architecture.md`, query outlines).

Proof so far (fast checks): PHPUnit with coverage 386 tests; Behat 14 scenarios; PHPStan max clean; CRAP all 375
methods below 10; Infection on the changed PHP files 135 mutants, MSI 100%; Vitest 322; strict build and typed lint
clean; Stryker on the 12 changed TypeScript files: 4 survivors at first (a null BPM with a factor in `BpmComponent`, and
three guards in `SetStore`: no playlist open, a playlist read meanwhile, an opened playlist closed meanwhile), each
killed by a new test, then 100% on both files; Mermaid 11 diagrams parse; `make e2e` 2 passed. The hidden-by-default
test was red with the `visibility` rule taken out. Screenshots (dev stack, `library-sample`, deviceScaleFactor 2): a
hovered source row with ×2 and ½ next to its BPM, a corrected BPM with its dot, the corrected row hovered with ↺.

Full run on `88ae9d3` (against `origin/main`): green.
- `make test`: PHPUnit 386 tests, 4968 assertions; Behat 14 scenarios, 61 steps; Vitest 323.
- `make quality INFECTION_BASE=origin/main`: PHPStan max clean; CRAP all 375 methods below 10; Infection 135 mutants
  in the changed PHP files, MSI 100%; Behat 14; strict build and typed lint clean; Stryker 654 mutants in the changed
  TypeScript files, 100% (one mutant in `suggestions.component.ts` does not compile, counted as an error, not a
  survivor); Mermaid 11 diagrams parse.
- `make e2e`: 2 passed (on the working tree just before the commit; the commit only added this log's proof lines).
