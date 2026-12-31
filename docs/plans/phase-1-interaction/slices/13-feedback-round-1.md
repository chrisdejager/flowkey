# Slice 13 — Feedback round 1

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`. The maintainer's feedback of 2026-12-03,
items 1–4 (`../00-status.md`). Frontend only.

- [x] 13a. Player bar always on the set screen. `PlayerBarComponent` got a `pinned` input; `App` sets it while a
  `/set/:playlistId` route is open (the deepest route's `playlistId` after every `NavigationEnd`). Pinned and nothing
  played yet, the bar is idle: "Nothing playing" / "Play a track from a list.", 0:00 / 0:00, −10, Play, +10 and the
  slider disabled, `grayscale(1)` and 55% opacity on everything but a refusal (which stays readable). Other screens:
  as before, only there once something was played or refused. Tests: `player-bar.component.spec.ts` (pinned idle,
  pinned then played, pinned with a refused first play), `app.spec.ts` (set screen pins the bar; none before the
  first navigation; none on the labels screen).
- [x] 13b. Hovering a source row highlights all of it: the hover moved from the row's own button to the `li`, so the
  play and remove buttons are inside it; `--surface-hover` as the right column's tables, a selected row keeps
  `--accent-bg`. Proof: a Playwright screenshot of a hovered row on the preview build (see below), checked by eye.
- [x] 13c. Column headers #, Track, Key, BPM above the source playlist: a `.head` row on the same grid as the rows
  (spacers for the play column and, when editable, the remove column), styled as the right column's `th`
  (`--text-muted`, 500, `--text-sm`, `--border` below), `aria-hidden` because each row's button already reads its
  values. Tests: `set-page.component.spec.ts` (headers and their order, the remove spacer only when editable).
- [x] 13d. Back from labels: on a set screen the header's `Labels` opens `/labels?from=<playlistId>`; the labels
  screen reads `from` as an input (`withComponentInputBinding`) and shows "Back" to `/set/<id>` instead of "All
  playlists" (2026-12-03). On the labels screen itself `Labels` keeps `?from=`, so clicking it does not lose Back. Without `from`
  the screen is as before. A query param survives a reload. Tests: `labels-page.component.spec.ts` (only Back with
  `from`, only All playlists with an empty one), `app.spec.ts` (the href on the set screen and on the labels screen, Back's href).
- [x] 13e. `docs/design.md`: player bar (pinned, idle), rows (full-row hover, column headers), layout (the Back nav).

Decisions and assumptions (also in `../00-status.md`, assumptions 11–13):
1. "No track selected" means nothing played yet: the bar plays what the DJ pressed play on, not the selected row.
   Confirmed by the maintainer, 2026-12-03: "grey until something plays".
2. The source playlist stays a list of row buttons with a header row on the same grid, not a `<table>`: a table would
   rewrite the row, slot and remove markup and many tests for the same look. Confirmed by the maintainer, 2026-12-03.
3. Back is the query param `?from=<playlistId>`. First built next to "All playlists"; the maintainer (2026-12-03): with `from`
   only "Back", which replaces "All playlists"; without `from` unchanged. Changed after the full run, see below.

Known gap: an unknown `?from=` id gives a Back to a set screen that shows its load error ("Could not open this
playlist"). Only a hand-typed URL can do that; accepted.

Proof so far (fast checks): Vitest 294 passed, every new test red first; `make fe-build` and `make fe-lint` clean;
Stryker on the four changed files against `origin/main`: one survivor (`initialValue: null` in `App`), killed by the
test before the first navigation, then 100% on `app.ts`. `make e2e`: 2 passed. Screenshots of the preview build: a
hovered source row lit across its full width with play and remove buttons, the headers in line with their columns,
the idle bar, the labels screen with Back.

Cloud session only: the preview images (`make preview-images`) cannot be built here, because the prod Dockerfile's
`composer install` and the nginx build's `npm ci` do not trust the session proxy's CA. They were built from copies of
both Dockerfiles that add the CA for that one step, then `make -o preview-images e2e`. The repo is unchanged; on a
laptop and in CI `make e2e` builds them as is.

Full run on `bec8309` (against `origin/main`): green.
- `make test`: PHPUnit 355 tests, 4656 assertions; Behat 13 scenarios, 56 steps; Vitest 294.
- `make quality INFECTION_BASE=origin/main`: PHPStan max clean; CRAP all 352 methods below 10; Infection nothing to
  mutate (no PHP changed); Behat 13; strict build and typed lint clean; Stryker 78 mutants in the 4 changed files,
  100%; Mermaid 11 diagrams parse.
- `make e2e` (preview images built with the CA workaround above): 2 passed.

Cloud session only: the session runs as root, so the containers do (`UID` from `id -u`), and root ignores the
read-only directory of two `StoresTest` cases (`a_change_that_cannot_lock_says_where`, `a_write_that_fails_says_where`),
which then fail. Both pass as uid 1000 (`docker compose exec -u 1000:1000 php vendor/bin/phpunit --filter StoresTest`);
this slice changes no PHP. `make coverage` therefore exits non-zero here with exactly those two failures and still
writes its reports; the rest of the gates ran on them with `make -o coverage quality INFECTION_BASE=origin/main`.

## After the full run: Back replaces All playlists

The maintainer (2026-12-03): with `?from=` the labels screen shows only "Back"; without it, only "All playlists" as before.
`labels-page.component.spec.ts` changed first (red), then the template (`@if … @else`). Proof: Vitest 294; strict
build and typed lint clean; Stryker on the 4 changed files against `origin/main` 100% (78 mutants); `make e2e`
(preview images with the CA workaround) 2 passed.
