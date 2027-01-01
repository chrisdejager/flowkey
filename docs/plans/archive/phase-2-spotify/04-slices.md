# Slices: phase 2 — Spotify

Build order. Every slice ends with `make quality` green (and `make e2e` when it touches a flow) and a feedback moment.
Slice 1 sets the structure on fakes; from slice 2 on, `main` runs on Spotify.

### 1. Login and first read on fakes (walking skeleton)
After it, on a preview or locally: the login screen, "Log in" (fake identity, "Test DJ"), the waiting screen until
the worker has read the fake library, then the app as in phase 1; "Signed in as Test DJ" and "Log out"; the banner
only on fakes. The whole new structure, thin: `UserId` in `Shared`, `ActingUser`, `Account` (fake
`IdentityProvider`, no tokens yet), Symfony Security with remember-me and the `401` entry point, `/api/me`, the
`sync_run` table and `LibraryRead`, `QueueLibraryRead` and `ReadLibrary` on the async Doctrine transport (one step,
no progress), the `worker` container in both compose files, the migration (test data gone, seeded user gone),
`SourceAdapters` with the fake branch only, web: session store, guard, interceptor, login and reading pages (a
spinner, no numbers), every API test logged in, `UserSeparationTest`, the e2e flow logging in, Behat US1.
- Depends on: none

### 2. Spotify login and reading the DJ's library (real happy path)
After it, on `main`: the maintainer logs in with their Spotify account and their real playlists and Liked songs are read; they
open a playlist and see it in mode Playlists; the header refresh reads again. `SpotifyIdentityProvider` (PKCE),
`TokenCipher` and the vault keys, `DbalSourceAccountRepository`, `AccessTokens` with refresh under a row lock,
`SpotifyApi` (paging, `429` → `SourceBusy`, call logs), `SpotifyMusicSource` reading (playlists, `/items`, Liked
songs, `ItemsNotReadable`), `SpotifyTrackMapper`, the Spotify branch of `SourceAdapters` without a key/BPM provider
(door 4), `docs/deploy.md`. Needs the maintainer before it goes live: the redirect URI and the DJ's account in the
Spotify dashboard, the vault decryption key and the variables of `main` on the server (*Stop and ask*).
- Depends on: 1

### 3. Reading in steps, with progress
After it: the waiting screen shows "612 of 1,503 playlists" and a progress bar; "Refresh" in the header shows its
progress and the DJ keeps working; a deploy during a read only pauses it. `readStep` with a deadline and the next
`ReadLibrary`, `ReadProgress` counts, `GET /api/sync`, `Sleeper` waiting out `Retry-After` (three times per call),
`failed` runs with a "Try again", `IndexStore` following the read.
- Depends on: 1 (and 2 for the proof on the DJ's real library)

### 4. Insert and remove in the DJ's Spotify playlists
After it: the DJ inserts a track above or below and removes one, and finds the change in Spotify at once, transitions
of untouched pairs intact; a playlist changed in Spotify meanwhile is reloaded and refused with "try again";
coming back to the app picks up their Spotify changes even within the snapshot's cache minute. `insert`, `remove` by
top-level `positions`, `ensureCurrent`, `syncOne` comparing order, `503 source_unavailable`.
- Depends on: 2, 3 (both change `PlaylistIndexSync`)

### 5. Playing in the DJ's Spotify app
After it: play, pause, ±10 s and seek control their Spotify app; a track of the set or an opened playlist plays in
that playlist, so their custom transitions play; an open but idle Spotify app is woken by the device retry; no
device at all shows the phase 1 message. `SpotifyPlayer`, `PlaylistContext` through `Play`, `PlayController` and the
web player store, rows passing their playlist id.
- Depends on: 2 (independent of 3 and 4: can be built at the same time)

### 6. Suggestions notice
After it: mode Suggestions shows "Suggestions by key and BPM are coming" while the index has no key/BPM at all;
key and BPM show "–". `SuggestionsComponent`, `docs/design.md`.
- Depends on: 1 (independent of 2–5)

### 7. Expired and revoked access
After it: when Spotify no longer accepts the DJ's login (the DJ removed access, or the refresh token is dead), any
screen goes to the login screen and the labels stay; a read for the DJ ends `failed` with `login_required` and the next
login starts a new one. `LoginRefused` on refresh → `NotLoggedIn` → `401` in the web, `login_required` in the worker.
- Depends on: 3 (changes `ReadLibraryHandler`)

### 8. Other entries as greyed rows
Added by the maintainer, 2026-12-16 (before slice 6). After it: a playlist that holds a local file, an episode or a track
Spotify removed (an empty entry) stays read-only (slice 4) and shows those entries at their own positions as greyed,
inert rows: a local file or an episode with its name, an empty entry as "Unavailable track"; no play, insert, remove
or label on them. They are display rows in the index's read side, not tracks of the playlist (a playlist only holds
tracks with a reference in its own source), so the domain stays as it is. The DJ can copy such a playlist in Spotify to
work on it in Flowkey.
- Depends on: 4 (`holds_other_entries`, `SourceItems`)
