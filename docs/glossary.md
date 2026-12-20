# Glossary

Domain terms as used in code and conversation. Keep in sync with the code.

| Term | Meaning |
| --- | --- |
| Recording | The track itself, independent of any music source. Holds title, artists, duration, ISRC, key and BPM. |
| Source | A music service or library that holds playlists and can play tracks. v1: Spotify. |
| Source reference | The id of a recording in one source (a Spotify track id). |
| Playlist | An ordered list of source references in one source. |
| Source playlist | The playlist the DJ has open and builds in. |
| Picker | "Open a playlist" (`/`): her playlists that are read (the index holds a playlist only once it is read with its items), in her library's order (as Spotify lists them, from the latest read), the first 20 and "More" for the next, searched on the name by the server; without a query the recently opened ones first. While a library read runs it fills as the read goes on. |
| Selected track | The track in the source playlist the active mode is about. |
| Candidate | The one track in Suggestions or an opened playlist the DJ is considering. |
| Insert slot | A dashed row above or below the selected track that inserts the candidate there. |
| Liked songs | The DJ's standard Spotify Liked list; part of the pool. |
| Pool | Where suggestions come from: Liked songs plus every track in any of her playlists (her own and followed, editable or not), each recording once. |
| Label | A name the DJ defines to classify tracks, e.g. a rhythm (Flowing, Staccato, Chaos, Lyrisch, Stilte). A recording can have several. |
| Label playlist | A playlist the DJ links to a label; its tracks have that label. A label can have several (e.g. one per year). |
| Found on | The earliest date the DJ added a recording to any of her playlists or Liked songs (Spotify's `added_at`). |
| Rhythm | Our first user's labels for how a track moves. Not a code term: in code it is a label. |
| Set | A playlist the DJ played at an event, e.g. "Perjantaitanssit 12.9.2025" (Friday dances). |
| Camelot key | Harmonic key as 1–12 plus A (minor) or B (major), e.g. 8A. |
| Camelot neighbours | Same code, ±1 number, or the same number with the other letter. |
| Match | A track of the pool within the key and BPM limits of the selected track. |
| BPM correction | The DJ's ×2 or ½ on a recording whose provider BPM is half or double the real one (`BpmCorrection`, a `BpmFactor`; `correct-bpm` with factor 1 takes it away). Per user, a factor rather than a BPM, so it holds when the provider's BPM is fetched again. The corrected BPM (provider's × factor) is what every list shows, with a marker, and what matching uses. Not entering a BPM by hand. |
| Mode | Suggestions or Playlists: the two views next to the source playlist. |
| Snapshot id | Spotify's version stamp of a playlist; changes whenever the playlist changes. Spotify hands out a cached one for up to a minute after a change and ignores it on a write, so Flowkey compares a playlist's items too. |
| Mix transition | A transition the DJ set between two adjacent tracks in Spotify's Mix feature. |
| Index | The local copy of playlists, their items, and key/BPM per recording. |
| Playlist reference | A playlist as its source knows it: the source plus the source's own id (`PlaylistReference`). Our own id is the `PlaylistId`. |
| Fake source | The music source everywhere except `main` (`FakeMusicSource`, `FLOWKEY_SOURCE=fake`: previews, local stacks, tests; phase 1's only one): a real adapter of `MusicSource` whose state is one JSON file, seeded from the fixtures. Stands in for Spotify. |
| Fixtures | An Exportify export (one CSV per playlist) plus our `playlists.csv` manifest, and optionally `extra-playlists.json` with playlists an export cannot hold (local files, episodes, removed tracks; `ExtraPlaylists`). Two sets: `fixtures/exportify-sample` (fictional, for all tests and `make e2e`) and `fixtures/library-sample` (made up and real-shaped, written by `tools/library-sample` with `make library-sample`, for `make fixtures` and the previews). `make fixtures` resets the fake source to the second; a login or Refresh reads it into the index. |
| Refresh source playlist | Sync 2: `RefreshSourcePlaylist` → `PlaylistIndexSync::syncOne`; compares the snapshot id and the items, in order, with the source and reloads when either differs. Sent on focus and by the source playlist's Refresh button. |
| Refresh index | Sync 1: brings the index in line with the source (`PlaylistIndexSync::readStep` step by step in the worker, `syncAll` in one go on the console); a playlist with an unchanged snapshot id is skipped. The header's Refresh (`RefreshIndex`) queues a *library read* for it. |
| Library read | One run of sync 1 for one user, by the `worker` container (`LibraryRead`, table `sync_run`): queued by her first login, Refresh, or the login after a read stopped because Spotify refused her login (`QueueLibraryRead`), run in *steps* of about a minute, each a `ReadLibrary` message; queued, running, waiting (until the moment Spotify named, or until its *daily budget* has room again: `resumes_at`, `wait_reason`), done or failed (with a code such as `login_required`). It lists her playlists once (its *listing*), then reads them; its progress: playlists listed, then read of all, and whether her Liked songs are read. At most one is queued, running or waiting per user. The header follows it while she works, her first read too. |
| Listing | The playlists a library read found in the source, in the source's order, listed once a page at a time over its first steps and kept with the read until it ends (`sync_run_playlist`); the read's steps read the playlists of this listing. What changes in the source meanwhile is seen by the next read. |
| Step | One `ReadLibrary` message of a library read: lists pages of her playlists until the listing is whole, or reads the changed ones of the listing, until its deadline, writes the progress and queues the next step; the last one reads her Liked songs. |
| Stalled | A queued or running library read that has not moved (`updated_at`) for 10 minutes, or a waiting one 10 minutes after its `resumes_at`: its worker died and its message is gone. The next request to queue a read marks it failed (`stalled`) and queues a new one. |
| Acting user | Who a request or a worker run is for (`Shared\Application\ActingUser`): set from the session on every request, and per run by the worker, which also marks the run's calls as a library read's (`actAsLibraryRead`). `CurrentUser` reads it. |
| Daily budget | The calls to the source a library read may use: reads call only while all calls of the last 24 hours (hers, Chris's and the reads') stay under the ceiling `SPOTIFY_READ_CEILING` (600), so the rest of Spotify's daily quota stays free for her own actions (`CallBudget`, table `source_call`). At the ceiling a read waits until the window has room for `SPOTIFY_READ_RESUME_MARGIN` (50) calls again (`wait_reason` `budget`). |
| Source account | A user's account in a music source: the source, its own id of her, her display name and the tokens Flowkey acts for her with, sealed at rest (`SourceAccount`). Logging in with it makes or finds the user. |
| Identity provider | Where she logs in (`IdentityProvider`): the source's login, or on fakes `FakeIdentityProvider`, which logs in "Test DJ" without leaving the app. |
| Test data | The app runs on the fake source (`FLOWKEY_SOURCE=fake`): the banner says so, `GET /api/me` answers `testData: true`. |
| Playlist item | One entry of a playlist: a source reference at a position (`PlaylistItem`). Addressed by position, since a playlist can hold a track twice. |
| Key/BPM status | Per recording: found (with the key and BPM the provider knew, each with its origin) or not found. A recording with a status is never looked up again (`audio_features`, `AudioFeatureFill`). |
| Audio feature provider | Where key and BPM come from (`AudioFeatureProvider`): on fakes the fake one, which knows the fixtures' Key, Mode and Tempo; `main` has none until phase 3, so its fill step is skipped. |
| Suggestion candidate | In code `Matching\Candidate`: a track of the pool that passed the SQL pre-filter (key, BPM, source, not double), before the `Matcher` sorts it. Not the same as *Candidate* above, the one track she is considering. |
| Targeted change | Inserting or removing one track at a position, sent with the snapshot id the page showed (`InsertTrack`, `RemoveTrack`); never replacing a whole playlist. A stale snapshot id answers `409 playlist_changed`, so a double click inserts or removes once; a remove also names the track it expects at that position. Right before the change the playlist's items in the source are compared with the index (`PlaylistIndexSync::ensureCurrent`); when they differ it is reloaded and the change answers `409 playlist_changed` too. |
| Other entries | Entries of a playlist in its source that are no track of it: in Spotify a local file, an episode, a track Spotify removed, or an empty entry (`OtherEntry`, at its position in the source, in `SourceItems::$otherEntries`). The index leaves them out of the playlist's items and keeps them as rows to show (`playlist_other_entry`): greyed and inert between the tracks, numbered as in the source. Behind the first one the index's positions are lower than the source's (an item's `sourcePosition` is the source's); such a playlist of hers (`Playlist::holdsOtherEntries`) is read and shown but not changed from Flowkey (`409 playlist_holds_other_entries`, "read-only: it holds a local file, an episode or a track Spotify removed"; a followed one just says "read-only"). |
| Refused change | The source said no to a targeted change (`ChangeRefused`, `409 change_refused`); the playlist is then reloaded from the source (`PlaylistIndexSync::syncOne`), so the app equals the source again. |
| Request id | The id of one HTTP request (`X-Request-Id`), in the response, the error body and every log line of that request. |
