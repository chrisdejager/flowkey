# 3 — From now back into the past

Log of slice 3 of phase 3 (`../04-slices.md`, Gates 1–4 approved), built in autopilot on
`phase-3-key-bpm/03-newest-first`, stacked on `phase-3-key-bpm/02-deezer-previews` (`8879ea1`).

## What was built

1. **Store** (`DbalAudioFeatureStoreTest`). `DbalAudioFeatureStore::missing(int)` orders by the latest `added_at` of a
   recording over every user's playlist items and Liked songs, newest first, nulls last, then by recording id. A Liked
   song no longer goes before a playlist item. Each recording still comes once, one with a status not at all. Only the
   `added_at` column and the two `ORDER BY`s changed; the signature, the row mapping and `recordingWithIsrc` did not.
2. **Tests.** The order test now has two DJs, a track liked years ago that the other DJ added last week (first), one
   listed twice, two added at the same moment (by id), one with a status added last of all (skipped), and two without a
   date (last, by id, the liked one not first). A second test: of several references of one recording, the one added
   last is handed out, then the lowest external id.
3. **Docs.** The order in `docs/architecture.md` (the lookup bullet and *Next batch to look up*) and `docs/spec.md`
   (step 4 of sync 1).

## The query's cost

Measured with `EXPLAIN (ANALYZE, BUFFERS)` in a scratch database with the real schema (dropped afterwards), generated
data in the size of the DJ's library: 10,000 recordings, 25,000 playlist items in 200 playlists of two users, 3,000
Liked songs; everything in Postgres' cache.

| Recordings with a status | Time |
| --- | --- |
| none (the first step) | 80–85 ms |
| half | 85 ms |
| all (nothing left) | 4 ms |

The old order costs the same on this data (77–95 ms, none with a status). The plan reads `liked_song` and
`playlist_item` whole, joins `source_reference` (hash) and `recording` (its primary key, over a third of the time),
sorts the 28,000 adds in memory (3.8 MB) to keep one per recording, and takes the first 20 of those.

**No new index**: a step looks up 20 recordings in about 15 s, so the query is about half a percent of it, and the
latest add over two tables cannot be read from one index anyway. Gate 2 asks for none.

## Decisions

- **The reference handed out is the one of the latest add** (it was the liked one): the row that decides the order is
  the row that is used. For the Deezer source it makes no difference, as it asks by ISRC.

## Deviations from Gate 3

- None in the code. Gate 2's outline expected a few thousand candidate rows through three indexes; until most
  recordings have a status it is the whole pool (28,000 adds here), and Postgres chooses to read the tables whole.

## Assumptions

- None.
