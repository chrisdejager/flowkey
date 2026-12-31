# Slice 5 — Playing in the DJ's Spotify app

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`; plan in `../04-slices.md`, entry 5.
Spec: US7 (control Spotify from the app) on Spotify, with the transitions of the playlist a track is played from
(architecture decisions 7 and 8). Every test runs on fakes or `MockHttpClient`; no test calls Spotify. Built in the git
worktree `../flowkey-slice` on `slice/05-playing` (`docs/debugging.md`, *A slice in a git worktree*).

The scopes the player needs (`user-read-playback-state` for the device list, `user-modify-playback-state` for the
commands) are in the login's scopes since slice 2 (`SpotifyIdentityProvider::SCOPES`): nobody logs in again.

- [x] 5a. Playing in a playlist. `POST /api/commands/play` takes an optional `playlistId` (`CommandBody::optionalUuid`:
  left out or `null` is none, anything else must be a UUID). `PlayController` looks the playlist up with the new
  `PlaylistsQuery::reference(user, id)` (`DbalPlaylistsQuery`: the DJ's playlists only, else `UnknownPlaylist`, `404
  unknown_playlist`) and hands its source and external id to `Play` (`contextSource`, `contextReference`).
  `PlayHandler` makes them a `PlaylistContext` (new in `Playback\Domain`: source and id, neither empty) and
  `Player::play(track, at, ?in)` gets it. `FakePlayer` logs it (`fake_player.play` with `playlist`) and keeps it for
  tests (`playedIn()`). The architecture test now lets Playback's UI layer read Library, as Gate 3's
  `PlayController` does; Playback's domain, application and infrastructure still know nothing of Library. Tests:
  `PlayTest` (the context of a sample playlist, `404` for an id not in the DJ's index, `400` for a `playlistId` that is
  no UUID, none without one), `UserSeparationTest` (the other user's playlist id: `404`), `DbalPlaylistsQueryTest`
  (their playlist's reference; another user's is unknown), `FakePlayerTest`, `PositionMsTest` (the context's
  invariants), `DomainIsPlainPhpTest`, the Behat scenario "Play a track from the source playlist" (now also "it plays
  as part of the source playlist, so my transitions follow").
- [x] 5b. `SpotifyPlayer`. `play` sends `PUT /me/player/play` with `{context_uri: "spotify:playlist:<id>", offset:
  {uri: "spotify:track:<id>"}, position_ms}` in a playlist, `{uris: ["spotify:track:<id>"], position_ms}` on its own;
  `pause` sends `PUT /me/player/pause`, `seek` `PUT /me/player/seek?position_ms=<ms>`. A `404` is `NoActiveDevice`;
  on play it first asks `GET /me/player/devices` once and retries with `device_id` of the first device that has an id
  and is not restricted (a restricted device accepts no Web API commands); none, or a second `404`, is
  `NoActiveDevice` (`409 no_active_device`, the phase 1 message). Any other refusal stays `SpotifyRefused`, a `429` or
  `5xx` is `SourceBusy` (`503 source_unavailable`). The new `SpotifyApi::put(path, query, ?json)` shares the call path
  of `get` and `send` (bearer, call log, busy check, refusal) but reads no answer (Spotify answers `204` without a
  body), and sends an empty body with `Content-Length: 0` when there is no JSON. Wired as `spotify.player` in
  `SourceAdapters`. Tests: `SpotifyPlayerTest` (exact URL and JSON of play in a playlist and on its own; the device
  retry past an id-less and a restricted device to the first usable one, with the same body; no usable device: two
  calls and `NoActiveDevice`; a second `404` after the retry; pause and seek URLs and no body; their `404` without a
  device lookup; a `403` stays a refusal; a `429` is `SourceBusy`), `SpotifyApiTest` (put: query, JSON, bearer; an
  empty body with its length; a refusal; a `503`), `SourceAdaptersWiringTest` (the player per source).
- [x] 5c. The web. `PlayTrack` and `PlayCommand` get an optional `playlistId`. `PlayButtonComponent` takes the row's
  `playlistId` and plays `{...track, playlistId}`; `SourcePlaylistComponent` and `PlaylistsModeComponent` hand it the
  playlist they show, the suggestions none. `PlayerStore.play` sends `playlistId` only when the track has one and keeps
  it with the track in the bar, so play after a pause (the play/pause button) plays in the playlist again. Tests:
  `player.store.spec.ts` (with a playlist, also on resume; without, no `playlistId` key), `play-button.component.spec.ts`,
  `set-page.player.spec.ts` (source playlist `p-1`, opened playlist `p-2`, a suggestion none).
- [x] 5d. Docs: `docs/spec.md` (US7: the track plays as part of the source playlist, a track of an opened playlist,
  a suggestion on its own, an open but idle app; "Spotify is not open on any of my devices" for the message; the
  playback constraint), `docs/architecture.md` (the adapters diagram and the Spotify paragraph with the player, the
  play endpoint, the UI layers that compose), `docs/design.md` (the play button's `playlistId`), `docs/debugging.md`
  (`fake_player.play` with its playlist, a player `404`, the three log lines of a woken app), `docs/deploy.md` (`main`
  plays now).
- [x] 5e. Review fixes.
  - A `403` on pause is done: Spotify is paused already (the DJ paused it outside Flowkey while the bar played), and
    before, every pause click answered `500` with the bar stuck on "playing". It cannot be a missing Premium, since
    play would have been refused first. A `403` on play or seek stays a refusal. Test: `SpotifyPlayerTest`.
  - Spotify's reason is read: `SpotifyRefused::$reason` from the body's `error.reason` (`SpotifyJson::errorReason`,
    never throws), and `reason` in the `spotify.call` log line of a refusal that names one. Only `NO_ACTIVE_DEVICE`
    is `NoActiveDevice` and starts the device retry; any other `404` stays a refusal with its reason. Spotify's Web
    API reference lists the player's error reasons (`NO_ACTIVE_DEVICE`, `PREMIUM_REQUIRED`, `UNKNOWN`, …); the
    spikes did not record one. Tests: `SpotifyPlayerTest`, `SpotifyApiTest`, `SpotifyJsonTest`.
  - `PlayerStore`'s comment and the end-of-track test no longer said honestly what Spotify does at the end of a
    track; replaced by the next item (the maintainer's decision).
  - The end of a track (2026-12-16). `PlayerState` gets `ended`: when the bar's clock reaches the duration,
    the track stays at its end, the clock stops, ±10 and seek do nothing, and play/pause plays it again from 0:00 in
    its playlist when it had one; losing and getting back focus leave it ended (the message is still cleared). The
    bar greys title, progress and time, says "Played to its end", and keeps the main button in full colour with a
    restart icon, labelled and titled "Play again from the start". The labels per state are a logic rule
    (`player-labels.ts`: `mainButtonLabel`, `stateText`), so Stryker mutates them whole. `docs/design.md` (the ended
    bar) and `docs/spec.md` (US7: "End of track", the end of a track played in a playlist, playing again after the
    end; the bar's description). Tests: `player.store.spec.ts`, `player-bar.component.spec.ts`,
    `player-labels.spec.ts`.
  - The architecture test lets Playback's UI use only `Library\Application\Query\*`, `CurrentUser` and `PlaylistId`
    (what `PlayController` uses), no longer all of Library.
  - The Behat setup moved out of the When step into `"Track A" is in my source playlist` (feature and spec).

## Decisions

- **Only play wakes a device.** Decision 8 is about an open but idle app at the start of a session; play is the
  command that starts something there. A `404` on pause or seek means nothing plays, and a seek or pause sent to an
  idle device with its `device_id` would at best do nothing; the phase 1 message ("open Spotify") fits better.
- **Only the reason `NO_ACTIVE_DEVICE` is "no active device"** (review fix; Gate 2 decision 8 names it), not every
  `404`: a refusal for another reason keeps its status and reason in the exception and the log.
- **A `403` on pause counts as done** (review fix): the paused state holds, so pause stays idempotent when Spotify was
  paused outside Flowkey.
- **The device to wake skips restricted devices and devices without an id**: Spotify's device object says a
  restricted one accepts no Web API commands (its id may then be `null`); retrying on it would fail for certain.
- **`Content-Length: 0` on a PUT without JSON** (pause, seek): Spotify has answered `411 Length Required` to a PUT
  without a length, and Symfony's HTTP client does not state one for an empty body.
- **Half a context is refused**: `PlayHandler` makes a `PlaylistContext` whenever `contextReference` is set, so a
  context reference without a source is `InvalidValue`, not a silently bare play. The controller always sets both or
  neither.

- **The bar at the end of a track** (2026-12-16): after the end the app does not know what Spotify plays (a
  track played in a playlist goes on with the DJ's next track, one on its own stops), so the bar is greyed with the
  track still shown, never claims playing or stopped, and its play button plays the track again from the start, in the
  same playlist. The same for every end of a track, playlist or suggestion. Focus back does not turn an ended bar into
  "Stopped": it would claim what the app does not know.

## Deviations from Gate 3

- The architecture test allowed only Account's UI layer to use another context; Gate 3's `PlayController` (in
  `Playback\UI`) reads `Library`'s `PlaylistsQuery`, so the test now allows Playback's UI layer exactly that much
  (`Library`'s queries, `CurrentUser`, `PlaylistId`), and `docs/architecture.md` says so. `PlayController` reads the user with `Library`'s `CurrentUser`,
  as the other readers of `Library`'s queries do.
- New: `SpotifyApi::put`, `CommandBody::optionalUuid`, `FakePlayer::playedIn()`, `SpotifyRefused::$reason`,
  `SpotifyJson::errorReason`, the player state `ended` and `player-labels.ts` (the maintainer's decision on the end of a
  track, after Gate 3).
- The device retry applies to play only (*Decisions*); Gate 3's test plan listed "pause and seek paths" without saying
  whether they retry.

## Assumptions

- The spec's new Gherkin (a track of an opened playlist, a suggestion on its own, an open but idle app, "Spotify is
  not open on any of my devices") is my wording of the slice plan's line. Only the source playlist scenario is in
  Behat: the idle app is adapter behaviour (`SpotifyPlayerTest`), and the opened playlist goes the same way through
  the API (`PlayTest`, `set-page.player.spec.ts`).

## Known gaps

- **Device order.** Which device wakes is Spotify's order of the DJ's devices: with Spotify open but idle on their
  laptop and their phone, the track can start on the phone. Decision 8 says the first device. The playback spike
  preferred an active device, then a `Computer`; that would be a small later change if it matters to the DJ.
- **Duplicate tracks (`offset.uri`).** A track played from a playlist that holds it twice starts at its first copy,
  so the transitions after the first copy play. A later option: send `offset.position` for a playlist without other
  entries (there the index's positions are Spotify's; with other entries they differ, slice 4), keeping `offset.uri`
  for the rest.
- **A track no longer in the Spotify playlist** (the DJ removed it there, the index has not seen it yet): Spotify's
  answer to an `offset.uri` outside the context is not known from the spikes; unless its reason is
  `NO_ACTIVE_DEVICE`, it is a `500` with the reason in the log. Refresh on return makes this rare.
- **A `403` on play** (no Premium, `PREMIUM_REQUIRED`) or on seek is `SpotifyRefused`: `500`, the player bar's
  general message with the request id; the reason is in the log. A clear message for `PREMIUM_REQUIRED` is for later.
- **A Web API `401`** is still `SpotifyRefused` (`500`) until slice 7.

## Proof

Fast checks while building: the narrowest PHPUnit filters, the US7 Behat feature, PHPStan max, `ng lint`, `ng build`,
the affected Vitest specs, `make infection INFECTION_BASE=31bd7a1` on 85c7992 (166 mutants killed, MSI 100%) and
`make fe-mutation INFECTION_BASE=31bd7a1` on the web changes (`player.store.ts` 135 of 135 killed).

Full run on commit dbb5454, `make quality INFECTION_BASE=31bd7a1` (PHPUnit cache and Stryker's incremental reports
cleared first): PHPStan max, no errors; PHPUnit 725 tests, 7208 assertions; CRAP all 608 methods below 10; Infection
166 mutants killed, MSI 100%, covered MSI 100%; Behat 15 scenarios, 66 steps passed; lint clean; Vitest 389 tests in
31 files; Stryker logic `player.store.ts` 135 of 135 killed, screens `play-button.component.ts` 2 of 2 killed;
Mermaid 21 diagrams in 41 files parse. `make e2e` on dbb5454: 2 of 2 passed. The e2e play flow does not assert the
`playlistId` it sends; that the rows send it is proven by `set-page.player.spec.ts`.

After the review fixes 1–6: the full run on 600a083 found one escaped mutant (`status >= 400` in `SpotifyCallLog`,
killed by a test in 03d5d22); the full run on 03d5d22 was green (PHPUnit 738 tests, 7234 assertions; CRAP all 609
methods below 10; Infection 272 killed, MSI 100%; Behat 15 scenarios, 67 steps; Vitest 389 tests; Stryker 100%;
`make e2e` 2 of 2). The maintainer's decision on the end of a track came after that run.

Final full run on commit 4e1bf08 (after the review fixes and the end of a track), `make quality
INFECTION_BASE=31bd7a1`, caches cleared first: PHPStan max, no errors; PHPUnit 738 tests, 7234 assertions; CRAP all
609 methods below 10; Infection 272 mutants killed, MSI 100%, covered MSI 100%; Behat 15 scenarios, 67 steps passed;
lint clean; Vitest 403 tests in 32 files; Stryker logic `player-labels.ts` 20 of 20 and `player.store.ts` 144 of 144
killed, screens `play-button.component.ts` 2 of 2 and `player-bar.component.ts` 2 of 2 killed; Mermaid 21 diagrams in
41 files parse. `make e2e` on 4e1bf08: 2 of 2 passed.

Reported, not failing: none.
