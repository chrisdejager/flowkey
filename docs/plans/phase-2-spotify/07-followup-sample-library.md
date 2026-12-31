# Follow-up F6 — a made-up sample library

An addition to phase 2, approved by the maintainer on 2026-12-20 (*Resume here*, 2, in `00-status.md`): `fixtures/library-sample` is a subset of the DJ's real
Exportify export (real titles, artists, albums, album art, their playlist names). The demo and the open-source release
need a library that is nobody's. The maintainer, 2026-12-20: fully fictional, from a committed generator, the same shape as now,
a short plan and then autopilot. Built as slice F6.

## Product

1. **Nobody's music.** Every title, artist, album, ISRC and Spotify id in `fixtures/library-sample` is made up. No album
   art (`Album Image URL` empty; the app shows none). No playlist named after a person or a real artist.
2. **The same shape as now**, so the previews look and behave as they do today: 158 playlists in the export plus the
   greyed-rows set (159), 13 read-only, and
   - `liked_songs.csv`: 300 Liked songs, added over 2014–2026;
   - 7 complete Friday sets (`10.1.2025` … `23.1.2026`), 30–75 tracks each;
   - 10 rhythm playlists for 2025 and 2026 (Chaos, Flowing, Lyrical, Staccato, Stillness), 40–170 tracks: the label
     playlists;
   - 3 followed playlists of other curators (40 tracks, read-only);
   - 138 other playlists of 1–8 tracks with names as messy as a real DJ's: dates in every format, `(1)` copies,
     "backup list", "warming up", Finnish and English words, Camelot notes like `4a - f minor - …`.
3. **Like a real library inside**: tracks recur across sets and rhythm playlists (so "earlier sets" shows something), a
   handful of artists dominate, an Ecstatic Dance arc in the sets (slow start, peak, stillness at the end). Key and
   BPM as now: 88–130 BPM, about 3% without.
4. **The cases the previews show today stay**: a track twice in a set, the same recording under a second Spotify id
   (same ISRC), a row without `Added At`, a track with a comma in its title and two artists, a track without BPM.
   `extra-playlists.json` keeps `Perjantaitanssit 26.9.2025` (local file, episode, removed track between tracks of a
   set), now on made-up track ids.

## How it is made

- **`tools/library-sample/`**: a small Node package without dependencies, like `tools/docs-check`. `generate.mjs`
  writes the whole directory (CSVs in Exportify's exact header, `playlists.csv`, `extra-playlists.json`, `README.md`)
  from word lists and a seeded random generator: the same code always writes the same bytes.
- **`make library-sample`** regenerates `fixtures/library-sample`; the output is committed, so nothing changes for the
  seed, the previews or `make fixtures`.
- **`make library-sample-check`** (part of `make quality`, next to `docs-check`): generates into a temporary directory
  and fails when it differs from the committed fixtures, so a hand edit or a changed generator without regenerating is
  caught.
- Names are built from invented syllables and plain words, not picked from real artists. A built name can still match
  a real one by accident; the word lists avoid famous names, and nothing claims it is real.

## Tests (no call to Spotify)

- `node --test` in `tools/library-sample`: determinism (two runs, same bytes), the shape (counts per kind, 13 read-only,
  track counts within the ranges), the cases of *Product* 4, every row parses as Exportify's header, `extra-playlists`
  only names tracks that exist, no `i.scdn.co` or other real URL in any file.
- PHPUnit: `FixtureCommandsTest` seeds the new directory (still 159 playlists).
- By hand: `make fixtures`, log in on the dev stack, look at the picker, a set, a rhythm playlist and the greyed set
  (screenshots in the slice log).

## Not in this slice

- **The git history** still holds the DJ's real export; *Resume here*, 4 (open source) decides: their consent or a clean
  history.
- **Previews made before this merge** keep the old seeded state (the seed runs the first time only,
  `docs/deploy.md`); removing such a preview, or a new one, gets the made-up library.
- The demo itself (*Resume here*, 3).
