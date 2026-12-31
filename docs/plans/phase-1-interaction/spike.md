# Spike: the real Spotify Web API (slice 11)

Throwaway scripts in `spike/` (outside `make quality`, removed at the end of the phase), run with the maintainer's Spotify app
in Development Mode and their own Premium account. They print statuses, counts and timings only.

The scripts were removed at the end of phase 2 (2026-12-16); this page is the record. They are in git history up to
commit `39756fb` (`git show 39756fb:spike/insert.py`).

## Setup (2026-12-10)

- **Login: Authorization Code with PKCE**, so only the client id is needed; no client secret anywhere.
  Redirect URI `http://127.0.0.1:8888/callback`: the maintainer opens the login URL, the browser lands on a page that does not
  load, and the code in its address is exchanged for an access token (1 hour) and a refresh token.
  `spike/spotify.py login-url <client-id>`, `exchange '<url>'`, `whoami`.
- Scopes: `playlist-read-private`, `playlist-read-collaborative`, `playlist-modify-private`,
  `playlist-modify-public`, `user-library-read`, `user-read-playback-state`, `user-modify-playback-state`. All granted.
- Development Mode limits (Spotify, February 2026): at most 5 users per app, the owner needs Premium; extended quota
  only for businesses with 250k monthly users. See *Decisions* in `00-status.md`.

## 1. Read access (2026-12-10, `spike/read_access.py`)

The maintainer's library: 29 own playlists, 15 followed (another user's), 1 collaborative, 2067 Liked songs.

| What | Endpoint | Result |
|---|---|---|
| Items of an own playlist | `GET /playlists/{id}/items` | 200, all 29 |
| Items of a followed playlist | `GET /playlists/{id}/items` | 200, all 15 |
| Items of a collaborative playlist | `GET /playlists/{id}/items` | 200 |
| Any playlist, old endpoint | `GET /playlists/{id}/tracks` | 403 Forbidden |
| Liked songs | `GET /me/tracks` | 200 |

- **Followed playlists are readable** in Development Mode for this (new) app, so slice 12's suggestions from
  followed playlists hold. Reports elsewhere say Spotify may still restrict this to own and collaborative
  playlists; the adapter should treat a 403 on a followed playlist as "not readable", not as an error.
- Every item has the track's id, `added_at` and the ISRC (`external_ids.isrc`), which found on and recording identity
  need.
- The item sits under **`item`**, not `track` (renamed in the February 2026 changes), and the old `/tracks`
  endpoint is closed: the adapter uses `/items` only.
- Latency of a one-item read: 0.2–0.4 s.
- Liked songs (`GET /me/tracks`) still put the entry under `track`; playlist items use `item`.

## 2. Insert and remove (2026-12-10, `spike/insert.py`, `remove_probe.py`, `snapshot_probe.py`)

A private test playlist "Flowkey spike: insert" in the maintainer's account, tracks from their Liked songs labelled A–F.

| What | Request | Result |
|---|---|---|
| Create a playlist | `POST /me/playlists` | 201 |
| Insert at a position | `POST /playlists/{id}/items` `{uris, position}` | 201, lands exactly there (ABCDE → ABFCDE), new snapshot id |
| Insert with a stale `snapshot_id` | same, plus `snapshot_id` | 201: the snapshot id is ignored on insert |
| Insert past the end | `position: 99` on 6 items | 400 `Index out of bounds` |
| Remove by uri, no snapshot | `DELETE …/items` `{items: [{uri}]}` | removes **every** occurrence (ABCAD → BCD) |
| Remove by uri with a snapshot id | `{items: [{uri}], snapshot_id}` | removes the occurrences that were in **that snapshot's version**; with a snapshot of a version without the track: 200 and nothing removed |
| Remove one occurrence | `{positions: [3]}` (top level, uri optional) | removes exactly that index (ABCAD → ABCD) |
| `positions` inside the item | `{items: [{uri, positions: [3]}]}` | 200 and **nothing removed**: silently ignored |
| Old body key | `{tracks: [{uri}]}` | 400 `No uris provided` |
| Remove by position with a stale or made-up snapshot | `{positions: [3], snapshot_id: <old or invented>}` | 200; the index is applied to the **current** playlist: after someone inserted at 0 it removed the neighbour, not the intended track |

- Every write answers in 0.2–0.5 s.
- **`GET /playlists/{id}` returns a cached snapshot id for 30–60 s after a write**, while `GET …/items` already shows the
  new order after a second. The adapter keeps the snapshot id that a write returns and never reads it back right
  after a write.
- **The snapshot id is no guard.** Spotify ignores it on insert and on removal by position, and accepts an invented
  one. So "targeted changes with the snapshot id" (spec, *Constraints*) cannot lean on Spotify to refuse a stale
  change: Flowkey has to check itself, right before the write, that the playlist is still the one the DJ sees
  (re-read the items; compare the order or the track at the position), and refuse as stale otherwise. A small race
  remains between that read and the write; acceptable for one DJ editing their own set.
- Removing one track of a set where it appears once: `{positions: [i]}` after that check. A track in the set twice
  needs positions too; removal by uri would take out both.
- A Spotify 400 on an insert past the end is the "position out of range" refusal the fake source already models.
- The spec compares a playlist's snapshot id on focus return, on refresh and in the sync (spec, *Sync*). With the
  snapshot cached for up to a minute, a change the DJ made in Spotify just before switching back can be missed until
  the next check, and right after Flowkey's own write the read-back snapshot is the old one. So after its own write
  Flowkey stores the snapshot id the write returned, and on focus return a changed snapshot or a changed item order
  both count as changed (phase 2 adapter).

## 3. Mix transitions (2026-12-10, `spike/mix.py`)

The maintainer's playlist "Flowkey spike: mix": 6 tracks, automatic transitions by default, custom transitions 1→2, 3→4 and
5→6 made in the Spotify app. One change per run through the API; the maintainer checked the app after each.

| Change (by the API) | Order after | What the app showed |
|---|---|---|
| Insert X between 2 and 3 (outside a transition) | 1 2 X 3 4 5 6 | all custom transitions unchanged; 2→X and X→3 automatic |
| Insert Y between 3 and 4 (inside the custom 3→4) | 1 2 X 3 Y 4 5 6 | 3→Y and Y→4 automatic; 1→2 and 5→6 still custom |
| Remove 6 by position (second half of 5→6) | 1 2 X 3 Y 4 5 | 5→6 gone, nothing after 5; 1→2 still custom |
| Remove X and Y by position | 1 2 3 4 5 | **3→4 custom again** |
| Add 6 at the end | 1 2 3 4 5 6 | **5→6 custom again** |

- **Targeted inserts and removes keep every transition they do not touch.** Only the pair a track is inserted into
  loses its custom transition (both new neighbours get automatic ones), and removing a track drops the transitions
  on its sides. This confirms the spec's rule: never replace the whole playlist.
- **Spotify remembers a custom transition per pair of tracks**, not per position: once two tracks are neighbours
  again, their custom transition comes back. So trying a candidate in a transition and removing it again restores
  the mix exactly; the DJ loses nothing by trying.
- The API shows no transitions: no field on the playlist or on an item mentions them. Flowkey cannot read or show
  them, and does not need to.
- Not tested: how long Spotify keeps a pair's transition while the tracks are apart, and whether it is kept per
  playlist or per user.

## 4. Player latency (2026-12-10, `spike/playback.py`)

The maintainer's Spotify desktop app open and active (the one device: type Computer). One command per run; the maintainer said what
they heard.

| Command | Request | Spotify answered | Visible in `GET /me/player` | What the maintainer heard |
|---|---|---|---|---|
| Devices | `GET /me/player/devices` | 0.57 s | | |
| Play track 3 at 1:00 in the playlist | `PUT /me/player/play` `{context_uri, offset: {uri}, position_ms}` | 0.49 s (204) | 0.96 s | started at once, at 1:00, in the playlist |
| Seek to 2:00 | `PUT /me/player/seek?position_ms` | 0.43 s | 0.35 s | jumped at once, no stutter |
| Pause | `PUT /me/player/pause` | 0.51 s | 0.39 s | stopped at once |
| Play track 3 at 4:52 (30 s before its end) | as play | 0.38 s | 0.35 s | **their custom 3→4 transition played** |

- **The player bar as a one-way remote control works**: every command answers within half a second and is heard
  at once. No need to read player state back; the bar counts the progress itself, as the spec says.
- Playing a track **in its playlist** (`context_uri` plus `offset.uri`, not a bare track uri) keeps the DJ's mix: the
  custom transition into the next track plays. So the player bar starts tracks of a set in the context of that set's
  playlist; for a suggestion that is not in the set yet, a bare track uri.
- The commands take `device_id`; the spike used the active device. `404 NO_ACTIVE_DEVICE` (no Spotify open) was not
  provoked; the adapter maps it as Gate 2 decided.

## Summary

The three questions of the roadmap and the one added on 2026-12-01 are answered; nothing blocks phase 2.

1. **Insert at a position** in the DJ's own playlist works exactly (`POST /playlists/{id}/items` with `position`).
2. **Mix transitions survive** targeted inserts and removes, except the pair a change touches; Spotify remembers a
   custom transition per pair of tracks, so undoing a try restores it.
3. **Player latency** is about half a second per command, heard at once; playing in the playlist's context keeps
   the transitions.
4. **Followed playlists are readable** in Development Mode.

What phase 2 must design for (adapter, spec and Gate 2 decisions to update when phase 2 starts):

- Use `/playlists/{id}/items` only (old `/tracks` is 403); playlist entries under `item`, Liked songs under `track`.
- The snapshot id is no guard (ignored on insert and on removal by position, invented ones accepted): Flowkey checks
  the playlist itself right before a change and refuses a stale one.
- Remove by top-level `positions`, never by uri alone (that takes out every occurrence); `positions` inside an item
  is silently ignored.
- `GET /playlists/{id}` serves a cached snapshot id for 30–60 s after a write: keep the snapshot id a write returns,
  and treat a changed item order as changed too.
- Development Mode: at most 5 users per app, the owner on Premium; login with PKCE needs no client secret.

Test data left in the maintainer's account: the playlists "Flowkey spike: insert" (private, made by the spike) and
"Flowkey spike: mix" (theirs). The tokens stay in `spike/.state/`, outside git.
