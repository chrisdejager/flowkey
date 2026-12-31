# Exportify sample (fictional)

Made-up tracks in the exact CSV format of an Exportify "Export all" with audio features ticked
(github.com/watsonbox/exportify). It stands in for the DJ's real export until the DJ has made one; the format, not the
music, is what matters here.

- One CSV per playlist, rows in playlist order; `liked_songs.csv` is the DJ's Liked songs.
- `playlists.csv` is ours, not Exportify's: Exportify's file names lose the real playlist name
  (`Perjantaitanssit 12.9.2025` → `perjantaitanssit_12_9_2025.csv`) and the export has no editable flag.
- Cases on purpose: a classic in `Flowing 2023` and `Flowing 2026`; "Basalt Choir" under a second Spotify id with the
  same ISRC in `Perjantaitanssit 12.9.2025`; a track twice in that set; "Moss & Ember" without any Added At and not
  liked; "Unknown Signal" without key and BPM, "Half Light" without BPM; "Drift, Return" with a comma in its title and two artists.
- `extra-playlists.json` (read by `flowkey:fake-source:seed`, not by the tests that import the CSVs) adds playlists for
  `make e2e`: `All night 2026`, 64 tracks to scroll far down in, with "Copper Wire" at 40 and none of its matches in the
  list (a match that is in the playlist already is no suggestion); and twelve empty ones, `Warm-up 01` to `Warm-up 12`,
  for more than one page of 20 in the sidebar ("More").
