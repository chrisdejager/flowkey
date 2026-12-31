# Slice 14 — BPM correction

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`. The maintainer's feedback of 2026-12-03,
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
- [x] 14d. Read models. `CorrectedBpm` holds the SQL both queries share: a left join on the DJ's `bpm_correction` and
  `af.bpm * coalesce(bc.factor, 1)`. `DbalPlaylistDetailQuery` (source playlist, opened playlist, the selected track,
  so the window) and `DbalSuggestionCandidates` (the BPM window and the candidates' BPM, so the sort by closest BPM)
  hand out the corrected BPM. Items and suggestions carry `recordingId` and `bpmFactor` (1, 0.5 or 2); `Candidate` got
  `bpmCorrection`. Tests: `SuggestionCandidatesTest` (the DJ's correction counts for the window and the candidate,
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
  the source playlist, the suggestions, an opened playlist, the selected track's card and the player bar. First an
  inline control of small buttons ×2, ½ and ↺ in a slot after the BPM; replaced by the ⋯ menu in 14j. A failed
  correction shows an alert above the columns. Tests: `bpm.component.spec.ts`, `player-bar.component.spec.ts`.
- [x] 14h. Docs: spec (scope, not-in-v1 made precise, term, screen section, US10 with four scenarios, matching filter 2,
  what the index holds, "Later" half/double matching set apart), glossary, `docs/design.md` (`app-bpm`, the row
  options menu since 14j, hover-only controls), `02-architecture.md` (ER diagram, endpoint, query outline; there is no
  `docs/architecture.md` until the phase is done, and earlier slices kept 02 current the same way).

- [x] 14i. Review fixes. Corrections, refreshes and changes no longer overlap, in either direction: the correction
  waits while a refresh or a change is on its way (`SetStore.correctionWaits`, which also greys the menu items out),
  and a refresh asked for during a correction (focus, the list's button, the index refresh) is held and runs after it,
  so the newer playlist of the refresh is not hidden by the correction's reread. Only a refused POST sets
  `correctionError`; a source playlist that cannot be read again afterwards is reported as a failed refresh
  (`refreshError`, the list stays), an opened playlist as its load would (`openedError`). Tests in
  `set.store.bpm-correction.spec.ts`: no correction during a refresh, none during a change, a refresh during a
  correction held and run after (each red with its guard taken out), the two failed rereads, and one for an opened
  playlist closed meanwhile. Docs: assumption 16 (cost line), the Suggestions query outline in `02-architecture.md`.
  `make e2e` hovers a source row: ⋯ hidden before, visible on hover (14j).
- [x] 14j. The ⋯ menu (2026-12-10: no ×2 / ½ next to the BPM, a more-options menu instead).
  `TrackOptionsComponent` (`app-track-options`, replaces `BpmCorrectionComponent`): a ⋯ button at the very end of each
  track row (source playlist after the remove button, with a spacer in its head row; a last 44px column under a
  visually hidden "More options" header in the suggestions and an opened playlist). Hidden (`visibility`, keeping its
  slot) until the row is hovered or has keyboard focus, and while its menu is open. The menu is a plain element fixed
  to the viewport (no CDK overlay, no new dependency), below ⋯ or above it when there is no room, its right edge in
  line with ⋯: "BPM ×2" and "BPM ½", or "Reset BPM (56)" once corrected; no ⋯ without a BPM. `aria-haspopup="menu"`,
  `aria-expanded`, `role="menu"`/`menuitem`; opening focuses the first item, the arrows move to the other item (two at
  most); Escape, a click outside, Tab, scrolling and resizing close it; Escape, a choice and ⋯ again give the focus back
  to ⋯. The specs' "words the DJ reads" skip it; the e2e locator of a suggestion's choose button leaves out "More
  options for …". Tests: `set-page.track-options.spec.ts` (renamed from `set-page.bpm-correction.spec.ts`: ⋯ only with a
  BPM, at the end of the row, hidden by default, in a read-only playlist too; the menu's items per state, focus, Escape,
  outside click, Tab, scroll, resize, arrows, placement above and below, one menu at a time, no listener left; the
  choices with what is sent and shown after, disabled while waiting, the failure alert; in the suggestions and an
  opened playlist; the selected track's marker), `make e2e` (hover, open the menu, the two BPM items, Escape).
  Proof: Vitest 339; strict build and typed lint clean; Stryker on `set.store.ts` and `track-options.component.ts`:
  first 19 survivors, mostly dead guards in the menu (closing a closed menu, optional chains on what is always there,
  an arrow direction that two items cannot show), removed or killed by a test, then 100%; `make e2e` 2 passed; Mermaid
  parses. Screenshots (dev stack, `library-sample`, deviceScaleFactor 2): a hovered source row with ⋯ at its end, its
  open menu with "BPM ×2" and "BPM ½", and after ×2 the corrected row (245 with its dot) with "Reset BPM (123)".

Decisions and assumptions (also in `../00-status.md`, assumptions 14–16):
1. Marker: a 5px `--accent` dot at the top of the digits, with "corrected ×2 from 56" as label and title. The
   correction sits in the ⋯ menu (the maintainer's choice); placing ⋯ at the very end of the row is the slice-builder's: play and
   remove stay where they are, and the menu has room for later options. Hidden until hover or keyboard focus, keeping
   its slot, so nothing shifts. Cost: CSS and templates of `BpmComponent` and `TrackOptionsComponent`, a 44px column in
   three rows.
2. Corrected, the menu offers only "Reset BPM (56)": factors do not stack, the stored factor is ½ or 2 of the
   provider's BPM.
3. The menu shows in read-only playlists too: the correction belongs to the DJ and the recording, not the playlist.
4. A correction keeps the selection and the candidate (a candidate that no longer matches can still be inserted, as
   after a filter change).

Deviations from Gate 3: none in shape (a new aggregate, command, controller and a shared SQL fragment in the existing
layers). Details:
- The suggestions' BPM window is now a filter on the corrected BPM after the `camelot_key` part of
  `audio_features_key_bpm`, not part of the index range (`02-architecture.md`, query outlines).
- `SetStore` now injects `PlayerStore`, so a correction shows in the bar at once (`PlayerStore.bpmCorrected`).
- `PlayTrack` (what a play button hands the bar) gained `recordingId` and `bpmFactor`, so the bar can mark and update a
  corrected BPM.

Proof so far (fast checks): PHPUnit with coverage 386 tests; Behat 14 scenarios; PHPStan max clean; CRAP all 375
methods below 10; Infection on the changed PHP files 135 mutants, MSI 100%; Vitest 322; strict build and typed lint
clean; Stryker on the 12 changed TypeScript files: 4 survivors at first (a null BPM with a factor in `BpmComponent`, and
three guards in `SetStore`: no playlist open, a playlist read meanwhile, an opened playlist closed meanwhile), each
killed by a new test, then 100% on both files; Mermaid 11 diagrams parse; `make e2e` 2 passed. The hidden-by-default
test was red with the `visibility` rule taken out. Screenshots (dev stack, `library-sample`, deviceScaleFactor 2): a
hovered source row with ×2 and ½ next to its BPM, a corrected BPM with its dot, the corrected row hovered with ↺ (the
inline control before 14j; new screenshots of the ⋯ menu below).

Full run on `88ae9d3` (against `origin/main`): green.
- `make test`: PHPUnit 386 tests, 4968 assertions; Behat 14 scenarios, 61 steps; Vitest 323.
- `make quality INFECTION_BASE=origin/main`: PHPStan max clean; CRAP all 375 methods below 10; Infection 135 mutants
  in the changed PHP files, MSI 100%; Behat 14; strict build and typed lint clean; Stryker 654 mutants in the changed
  TypeScript files, 100% (one mutant in `suggestions.component.ts` does not compile, counted as an error, not a
  survivor); Mermaid 11 diagrams parse.
- `make e2e`: 2 passed (on the working tree just before the commit; the commit only added this log's proof lines).

Full run on `c33501f` (review fixes and the ⋯ menu, against `origin/main`): green.
- `make test`: PHPUnit 386 tests, 4968 assertions; Behat 14 scenarios, 61 steps; Vitest 339.
- `make quality INFECTION_BASE=origin/main`: PHPStan max clean; CRAP all 375 methods below 10; Infection 135 mutants,
  MSI 100%; Behat 14; strict build and typed lint clean; Stryker 752 mutants in the changed TypeScript files, 751
  killed, 100% (the one mutant in `suggestions.component.ts` that does not compile is counted as an error, as before);
  Mermaid 11 diagrams parse.
- `make e2e`: 2 passed. The commit after `c33501f` only adds these lines.
