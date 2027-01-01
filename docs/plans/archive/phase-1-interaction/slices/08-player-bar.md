# Slice 8 — Player bar

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`.

- [x] 8a. Playback context — done 2026-11-27: `POST /api/commands/play {source, reference, positionMs}`, `pause`, `seek
  {positionMs}`, each `204`, or `409 no_active_device`. `Playback` has its own `TrackReference` (source name + id) and
  `PositionMs`, so it still does not know `Library`; `Player` port, `NoActiveDevice`, `Play`/`Pause`/`Seek` with their
  handlers (registered for the command bus in `services.yaml`), `FakePlayer` and `PlaybackErrorCodes`. `FakePlayer`
  logs every accepted command at info (`fake_player.play` with source, reference and `position_ms`, `fake_player.pause`,
  `fake_player.seek`); without an active device (`FAKE_PLAYER_ACTIVE_DEVICE=false`, default `true` in `api/.env`) it logs
  `fake_player.refused` with the command and throws `NoActiveDevice` for all three. It also keeps the names of the
  commands it played (`commands()`) and `setActiveDevice()`, like `FakeMusicSource::refuseNextChange`, so API tests and
  Behat see what it received without parsing a log. Proven: `PositionMsTest` (3), `FakePlayerTest` (3), `PlayTest` (9,
  through the kernel: 204 and the command played; 409 for each of the three without a device and nothing played; 400 for
  three malformed bodies).
- [x] 8b. Duration in the answers — `PlaylistItem` and `Suggestion` now carry `durationMs` (the recording's, from the
  index): the bar needs it for the end of the track. `Candidate` got `durationMs` (before `labels`, which has a default),
  `PlaylistItemView` and `SuggestionView` too; both SQL queries select `r.duration_ms`. Proven: `GetPlaylistTest`,
  `SuggestionsTest`, `SuggestionCandidatesTest` and `MatcherTest` expect it.
- [x] 8c. Behat — `features/player.feature` with US7 "Play a track from the source playlist" and "No active Spotify
  device" in the spec's wording (the message and its link are the web's; the scenario checks the `409 no_active_device`
  and that nothing was played). `PlayerContext` plays the API through the kernel. The other US7 scenarios (local
  progress, seek, +10 s, end of track, focus) are the player bar's own and are proven by the component tests with a
  fake clock.
- [x] 8d. Web — done:
  - `FlowkeyApi.play/pause/seek`; `PlayTrack` (title, artists, key, bpm, durationMs, source, reference: an item or a
    suggestion fits it).
  - `player/player-clock.ts` (pure): `elapsedMs(offset, startedAt, now, duration)` kept inside the track, `clampMs`,
    `formatTime` (m:ss).
  - `player/focus.service.ts`: `focused` signal from `blur`, `focus` and `visibilitychange`, removed again on destroy.
    This is slice 9's seam: `SetStore` will read the same signal to send `refresh-source-playlist` on the way back.
  - `player/player.store.ts` (`providedIn: 'root'`, so the bar outlives the page): `state`, `track`, `positionMs`,
    `busy`, `error`; `play`, `pause`, `seek`, `skip`, `toggle`, `freeze`, `reset`. The position is counted from the
    moment the play request was sent plus the offset, ticked every 250 ms; at the duration it stops by itself. One
    command at a time (`busy`), and the bar only changes when Spotify accepted the command. An effect on
    `FocusService.focused` calls `freeze()` / `reset()`, neither sends anything.
  - `player/player-bar.component.ts` in `App` under `main` (sticky): title, artists · key · BPM, −10, play/pause, +10,
    the progress (`input[type=range]`) and the times; frozen = grey and disabled with "Frozen"; stopped says "Stopped";
    the refusal sits above the controls, `no_active_device` with "Open <title> in Spotify".
  - `player/play-button.component.ts`: the play button of a row, in the source playlist, in the suggestions and in an
    opened playlist (also on the selected track there). Mode tables got an empty first header "Play" (visually hidden).
  - Proven: `player-clock.spec.ts` (6), `focus.service.spec.ts` (4), `player.store.spec.ts` (36 on vi fake timers: Date.now
    and the 250 ms tick move together), `player-bar.component.spec.ts` (16 through the DOM), `play-button.component.spec.ts`
    (2), `set-page.player.spec.ts` (4: the three lists), `app.spec.ts` (the bar sits in `App`). Honesty check: calling
    the pause request from `reset()` turns 52 tests red (the `HttpTestingController` finds the unexpected request), so
    "none on focus" is held by the specs; reverted.
- [x] 8e. Click-through — see the build report; the fake player's log: `docker compose logs php | grep fake_player`.

Decisions and deviations for slice 8:
1. Seek is sent when the DJ lets go of the progress bar (`change`), not on every move while dragging (`input`): the
   thumb follows their hand locally, one request is sent. A click on the bar is the same event.
2. Stopped (end of track, or reset on focus) shows 0:00 and the track stays in the bar, so the play button plays it
   again from the start. The bar never shows "3:41 / 3:41".
3. The play button of the bar resumes a paused track with `play` at the paused position (Spotify's resume takes
   `position_ms`), pauses with `pause`, and from stopped plays from 0:00.
4. ±10 s and seek are kept inside the track (0 … duration); +10 s near the end seeks to the duration and the next tick
   stops the bar. They work while playing or paused, not while stopped or frozen.
5. Reset on focus also clears a shown error: the DJ opens Spotify, comes back, the message is gone and the DJ plays
   again.
6. A refused command leaves the bar as it was (a refused `play` while another track plays keeps that one) and shows the
   message; the failure remembers which track it was about, for the link.
7. The Spotify link is `https://open.spotify.com/track/<reference>` for every source; the fake sample's ids look like
   Spotify's, so the click-through opens a real page or a "not found". Replace with a per-source link when a second
   source exists.
8. `FocusService` assumes focus at start (`!document.hidden`); a window opened without focus freezes only on its first
   blur/focus change. Nothing plays at that moment, so it costs nothing.
9. `FAKE_PLAYER_ACTIVE_DEVICE` is read per request in dev: put it in `api/.env.local` (ignored by git), no restart;
   delete the file to switch back.
10. `Playback` keeps no `Source` enum: the UI hands over the source as a string and the command validates only that it
    is not empty; the adapter of that source decides what it can play.

Results (`make quality INFECTION_BASE=HEAD`): PHPUnit 333 tests, 2147 assertions; Behat 11 scenarios; PHPStan max clean; CRAP all 330 methods below 10; Infection MSI 100%; web 228 tests; Stryker 240 mutants, 100% (3 timeouts counted killed, 1 compile error in an untouched template mutant); lint clean; Mermaid parses.

## Review fixes

- A blur or focus while a play/pause/seek request is on its way is no longer overwritten when the answer lands: `PlayerStore` counts freezes and resets, and after `applied()` ends as the focus change left it (frozen when blurred, stopped when focused).
- The play button's `played` output makes lists able to set the candidate (see slices 6 and 7); the source playlist stays play-only.
