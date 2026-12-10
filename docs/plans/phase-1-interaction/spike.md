# Spike: the real Spotify Web API (slice 11)

Throwaway scripts in `spike/` (outside `make quality`, removed at the end of the phase), run with Chris's Spotify app
in Development Mode and his own Premium account. They print statuses, counts and timings only.

## Setup (2026-12-10)

- **Login: Authorization Code with PKCE**, so only the client id is needed; no client secret anywhere.
  Redirect URI `http://127.0.0.1:8888/callback`: Chris opens the login URL, the browser lands on a page that does not
  load, and the code in its address is exchanged for an access token (1 hour) and a refresh token.
  `spike/spotify.py login-url <client-id>`, `exchange '<url>'`, `whoami`.
- Scopes: `playlist-read-private`, `playlist-read-collaborative`, `playlist-modify-private`,
  `playlist-modify-public`, `user-library-read`, `user-read-playback-state`, `user-modify-playback-state`. All granted.
- Development Mode limits (Spotify, February 2026): at most 5 users per app, the owner needs Premium; extended quota
  only for businesses with 250k monthly users. See *Decisions* in `00-status.md`.

## 1. Read access (2026-12-10, `spike/read_access.py`)

Chris's library: 29 own playlists, 15 followed (another user's), 1 collaborative, 2067 Liked songs.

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
