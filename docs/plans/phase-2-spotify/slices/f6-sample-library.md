# Follow-up slice F6 — A made-up sample library

Log of slice F6, the plan [07-followup-sample-library.md](../07-followup-sample-library.md) (approved by Chris on
2026-12-20, built in autopilot). Why: `fixtures/library-sample` was a subset of the DJ's real Exportify export (real
titles, artists, albums, album art, her playlist names); the demo and the open-source release need a library that is
nobody's. Built in the git worktree `../flowkey-slice` on `slice/f6-sample-library`, from `6432ac6`.

## What changed

- **`tools/library-sample/`**, a Node package without dependencies (`package.json` only has `"test": "node --test"`),
  modelled on `tools/docs-check`:
  - `random.mjs`: a seeded generator (mulberry32, 32-bit integer steps only), with `pick`, `weighted`, `shuffled`,
    `id` (22 base-62 characters) and `decimal` (three decimals, `toFixed`), so the same seed writes the same bytes on
    every machine and Node version (checked: Node 22 on the host and Node 24 in the `web` container agree).
  - `words.mjs`: invented syllables, plain English and Finnish words, playlist words (dances, warm-ups, work lists,
    moods, short rhythm names, Camelot moods) and the names of other curators' playlists.
  - `catalogue.mjs`: 240 artists (invented names, band names from plain words; weight `1/(i+3)`, so a handful
    dominate; each has a home rhythm), albums, tracks. A track belongs to one of the five rhythms, which sets its
    energy and tempo (Flowing 96–112 BPM, Staccato 104–120, Chaos 114–130, Lyrical 100–118, Stillness 88–100); 3%
    have no audio features. Collaborations, remixes (`Title - Artist Remix`, a single `Title (Remixes)`), album tracks
    and singles; ISRCs `XX…` (a code no country has); release dates before the track's first Added At.
  - `names.mjs`: the small playlists' names (dates as `d m`, `d m yy`, `d.m.yyyy`, `dd mm yy`, month words, `(n)`
    copies, a trailing space that leaves `_` in the file name, Camelot notes with the right key per code) and the
    rule that reads a name back from the file name.
  - `library.mjs`: the whole library. Rhythm playlists first (2026 keeps the favourites of 2025 and a few more),
    then the seven sets: each a wave of Flowing 22%, Staccato 20%, Chaos 20%, Lyrical 18%, Stillness 20%, three
    quarters of each segment from that rhythm's playlists (favourites five times as likely), energy rising to the
    peak and sinking after it. Then the followed playlists, the 138 others (10 read-only, rows by `curator4`…`9`) and
    the Liked songs (evenly over 2014–2026, 40% tracks she already has, if released by then).
  - `files.mjs`: the CSVs in Exportify's exact header and quoting, `playlists.csv`, `extra-playlists.json` (the
    greyed-rows set, its texts as before) and `README.md`, whose counts and case names come from the model.
  - `disk.mjs` (`writeFiles` removes files it no longer writes; `differences` names changed, missing and not
    generated files), `sample.mjs` (the seed, `20261220`), `generate.mjs` and `check.mjs` (the two CLIs).
- **`fixtures/library-sample/`** regenerated: 158 playlists in the export plus the greyed-rows set, 2,910 rows,
  1,895 track ids (1,893 recordings: two ids share an ISRC with another), 63 without key and BPM.
- **`Makefile`**: `make library-sample` (`node generate.mjs /fixtures/library-sample` in the `web` container) and
  `make library-sample-check` (the tool's tests, then `node check.mjs`), in `.PHONY` and `make help`;
  `make quality` runs the check after `docs-check`.
- **`compose.yaml`**: the `web` service mounts `./fixtures:/fixtures` (read-write: `make library-sample` writes it).
- **`.claude/hooks/cloud-up.sh`** and `docs/debugging.md` (*Claude cloud sessions*, *A slice in a git worktree*): in a
  cloud session `fixtures/` goes to uid 1000 too, or the container cannot write the sample (first run: `EACCES`).
- Docs: `docs/glossary.md` (*Fixtures*: made up and real-shaped, written by the tool), `docs/debugging.md` (`make
  fixtures`, the gates of `make quality`), `docs/architecture.md` (the container diagram's `fixtures/` node and
  *External*: `fixtures/` holds made-up exports only).

## Cases on purpose (Product 4)

All in the generated README with the names the seed gave them: a track twice in `12.9.2025` (three places apart, in
the Lyrical part); in that set a second Spotify id of a recording from `Lyrical 2025` (same ISRC, title and artists,
another album), and one more such pair in the Liked songs; one row without Added At (the first row of the
oldest small playlist); a title with a comma and two artists; a track with a key but no BPM; an artist with a comma
in the name (written `\,`, as in the old sample); 3% without key and BPM. The comma, no-BPM and comma-artist tracks
are in `12.9.2025` and in their 2025 rhythm playlist. `Perjantaitanssit 26.9.2025` holds the first seven tracks of
`12.9.2025` with the local file, the episode and the removed track at 2, 5 and 8, as before.

## Tests

`node --test` in `tools/library-sample` (23 tests, run by `make library-sample-check`), reading the files back with
their own RFC 4180 reader (`parse-csv.mjs`), not the writer:

- determinism (two runs, same files; another seed, other files);
- the manifest lists every CSV once, Liked songs first, nothing else; 158 = 7 sets (by name) + 10 rhythm playlists +
  3 followed + 138 others; 13 read-only;
- counts: 300 Liked songs over 2014–2026 oldest first, sets 30–75, rhythm playlists 40–170, others 1–8;
- every CSV has Exportify's header and 31 columns per row; every value parses as `ExportifyImporter` reads it
  (URIs, duration, release date, Added At, ISRC, key, mode, tempo 88–130, artist names line up with their URIs);
  album image and preview URL empty; a track has the same details in every row;
- her playlists hold rows she added, the read-only ones only rows of `curatorN`;
- the cases above; recurrence (30+ tracks in more than one set, over half the set rows from rhythm playlists, the top
  8 artists over four times the average); the arc (the middle fifth of each set has more energy than the first, the
  last fifth less than the first);
- names read back from file names, no two alike; `extra-playlists.json` exactly as `ExtraPlaylists` reads it, its
  tracks in `12_9_2025.csv`, its id no CSV; no `://`, `scdn` or `www.` in any file; the README states the shape;
- no artist, album artist, album or playlist named, case-insensitively, after one of about 70 real acts of the scene
  (`REAL_ACTS`: Blue Stone, Deep Forest, Pale Waves, Enigma, Karunesh, Desert Dwellers, Bonobo, Nils Frahm, Liquid
  Bloom, Slow Meadow, Rising Appalachia, East Forest, …) (review);
- `disk.mjs`: writes and removes, refuses a directory not named `library-sample` (and leaves its files), finds no
  difference in what it wrote, names a changed, missing and extra file, a missing directory.

PHPUnit: `FixtureCommandsTest` seeds the new directory unchanged (159 playlists, the greyed-rows set's kinds at 1, 4
and 7, its tracks in the export).

## By hand

`make fixtures` on the worktree's stack (after `down -v` and `make setup`, see *Known gaps*), log in on the fake source
(a scratch Playwright script in the official image, `deviceScaleFactor` 1, not kept):

1. Picker: the seven sets, then the rhythm playlists (Chaos 2025 … Stillness 2026), header "Index: 1,830 of 1,893
   tracks with key/BPM".
2. `12.9.2025` (62 tracks), track 3 selected: 1A–12B keys, BPM rising from about 100; suggestions by key and BPM with
   found and release years.
3. `Chaos 2025` (60 tracks): BPM 117–129 in the first rows, remixes and collaborations among them.
4. `Perjantaitanssit 26.9.2025`: read-only note; the local file, the episode and "Unavailable track" greyed at 2, 5, 8.
5. `23.1.2026`, track 13 (`Moroom`), tab Playlists: "in 5 other playlists": `11.4.2025`, `17.1.2025`, `19.9.2025`,
   `Flowing 2025`, `Flowing 2026`.

Checked once against the old (real) sample before it left the tree, by a scratch script: no artist name in common,
no Spotify id in common, and no playlist name in common except the names the plan keeps (Liked Songs, the seven set
dates, the ten rhythm playlists; "Latin", which a word list had, is gone). Five titles and a few album names are the
same single common words (Spiral, Echo, Ritual, Thunder, Horizon; Dawn, Clay, Bloom…): built from plain words, as the
plan allows. That check only knows her library; real acts she never had are what the `REAL_ACTS` test is for.

## Decisions

- **The plan's ranges, not the old sizes.** The old sets had 1–90 tracks and the rhythm playlists 2–167 (cut from her
  real ones); the plan says 30–75 and 40–170, and the generator keeps to it (sets 32–72 before the rounding of the
  segments and the duplicate; this seed: 50–70 and 60–156).
- **`check.mjs` compares in memory** with what the generator would write, rather than writing a temporary directory
  and diffing it: the same check, no temp files to clean up, and it names each file that differs.
- **The generator owns the directory**: `make library-sample` removes any file in `fixtures/library-sample` it does
  not write, and the check fails on such a file ("not generated").
- **The README is generated** with a line saying so, so its counts and case names can never go stale.
- **The cases set is `12.9.2025`** as before (the greyed-rows set takes its first seven tracks); the duplicate and
  the second id sit in its Lyrical part.
- **Rows added by others** follow the old sample: followed playlists by `curator1`…`3`, read-only small ones by
  `curator4`…`9`; Liked songs have no Added By.
- **ISRCs start with `XX`**, a country code nobody has, so no made-up ISRC is a real one.
- **Release dates** come before the track's first Added At (a set only reuses tracks released by then), mostly to
  the day, now and then only the year or the month, as Spotify writes them.

## Review fixes

The independent review approved F6 with three findings, fixed on this branch:

1. **A real act's name.** "Blue Stone" (a real chill-out act) came out of the adjective + noun template, and "Deep
   Forest" could (there was an album "Deep Forests"). Test first: `REAL_ACTS` in `sample.test.mjs` (red on
   "blue stone"). Fix: `deep`, `blue`, `pale`, `liquid` and `meadow` left the word lists (they build Deep Forest,
   Blue Stone, Pale Waves, Liquid Bloom, Slow Meadow), with a note in `words.mjs`; the curated playlist "Deep forest
   journey" became "Old forest journey". The fixtures were regenerated: the same shape, counts and cases (the cases set
   still `12.9.2025`, 63 of 1,895 tracks without key and BPM), some names changed.
2. **`writeFiles` removed every file it did not write**, so `node generate.mjs .` in the repository would have removed
   the Makefile and the rest. It now refuses a directory whose name is not `library-sample`, with a clear message
   (`generate.mjs` prints it and exits 2, no stack trace); a test checks the refusal leaves the files there.
3. **`AGENTS.md`** should name `make library-sample-check` among what `make quality` includes. Not edited here: the
   file is the project's agent instructions (`CLAUDE.md` imports it), and a change to it needs Chris's own go-ahead;
   the line is in the report.

After the fixes: `make fixtures` on a reset stack (159 playlists), the greyed-rows set as before (local file,
episode and unavailable track at 2, 5 and 8, between tracks of `12.9.2025`).

## Deviations from the plan

- `check.mjs` generates in memory, not into a temporary directory (above).
- Besides the plan's cases, an artist with a comma in the name (`\,`), which the old sample had.

## Known gaps

- **The git history** still holds her real export (plan, *Not in this slice*).
- **A dev index that read an earlier generation** keeps that generation's details for track ids that come back with
  other details (the seed's first ids stay the same when the generator changes later on): on this slice's stack the
  index kept an earlier generation's BPM and artists for such an id after `make fixtures` and a read. After changing the generator, reset the dev database
  (`docker compose down -v`, `make setup`, `make fixtures`). Previews made before this merge keep the old seeded state
  until they are removed (plan, *Not in this slice*); the old sample's ids are all gone, so they do not mix.
- `make help` prints `Makefile` instead of the target names when `local.mk` exists (every Claude cloud session):
  `grep` names the file once `MAKEFILE_LIST` holds two. Not from this slice.

## Proof

Fast checks: `node --test` (21 pass), `make library-sample-check` green and red on a hand edit (a changed, a missing
and an extra file named), `FixtureCommandsTest` (7 tests), `make docs-check`.

Full run on `8dbcd1b` (`make quality INFECTION_BASE=6432ac6`, then `make test`), both green: PHPStan no errors;
PHPUnit 1009 tests, 8695 assertions; CRAP all 705 methods below 10; Infection and Stryker nothing to mutate (no PHP or
TypeScript in `api/src` or `web/src` changed); Behat 15 scenarios, 67 steps; `ng build` and `ng lint` clean; Vitest 34
files, 462 tests; Mermaid 21 diagrams in 55 files parse; `library-sample-check` 21 tests and the fixtures as written.
`make e2e` not run: it seeds `fixtures/exportify-sample`, which this slice does not touch, and no flow changed.
