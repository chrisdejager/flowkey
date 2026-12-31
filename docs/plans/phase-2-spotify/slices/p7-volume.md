# P7 — Volume

Log of slice P7 of the follow-up player sync (`../11-followup-player-sync.md`, Gates 1–4 approved), built in autopilot
in the git worktree `../flowkey-slice` on `slice/player-sync`, from `a1dcdcf`.

## What was built

1. **Port and command** (`SpotifyPlayerTest`, `FakePlayerTest`, `PlayTest`). `Player::setVolume(VolumePercent)`
   (`@throws VolumeNotAllowed`; `NoActiveDevice` as every command). New `VolumeNotAllowed`, `SetVolume(int $percent)` and
   `SetVolumeHandler` (makes the `VolumePercent`). `VolumePercent` itself came with P6.
2. **Spotify adapter**. `setVolume()` is `PUT me/player/volume?volume_percent=<n>` without a body; `403` with the reason
   `VOLUME_CONTROL_DISALLOW` is `VolumeNotAllowed`, `404 NO_ACTIVE_DEVICE` stays `NoActiveDevice` (no wake-up, as pause,
   seek and resume), any other refusal stays `SpotifyRefused`.
3. **Fake player**. The laptop keeps the volume the DJ sets (`FakePlayerState::volume`, from `FIRST_VOLUME` 70;
   `VERSION` 3), also across instances and after the music went to the phone and back; `devices()` and `now()` report
   it. On a device that sets its own volume (the phone) it logs `fake_player.refused` (`volume_not_allowed`) and throws
   `VolumeNotAllowed`, as Spotify refuses it; without an active device it is `NoActiveDevice` like every command. An
   accepted volume logs `fake_player.volume` (`percent`). A volume before anything played plays nothing. The state's
   copies go through two new helpers, `played()` and `atVolume()`; `FakePlayer::current()` is the state or "nothing
   played on the laptop".
4. **Endpoint** (`PlayTest`). `POST /api/commands/set-volume {percent}` → `SetVolumeController` → 204 and one
   `player.volume` line (`percent`) when accepted. A missing, negative, fractional or text `percent` is
   `400 invalid_command` (`CommandBody::count`), above 100 too: the controller makes a `VolumePercent` and turns its
   refusal into `InvalidCommand`. `PlaybackErrorCodes`: `VolumeNotAllowed` → `409 volume_not_allowed`.
5. **Web** (`player.store.spec.ts`, `volume-popup.component.spec.ts`, `player-bar.component.spec.ts`). Type
   `SetVolumeCommand`, `FlowkeyApi.setVolume()`. `PlayerStore.setVolume(percent)`: nothing without a device or on one
   that sets its own volume; one command at a time with the others (`attempt()`, it does not change what plays, so a
   question on its way stays); accepted, the bar's device holds the new volume and `deviceChoice` is replaced, so an
   answer to a question asked before keeps the volume the DJ set; refused, the device keeps its volume and the error
   shows. *Changed by review fixes 1, 3 and 4*: the newest volume wins, the device is matched by id, and
   `volume_not_allowed` marks it as setting its own volume. New
   `VolumePopupComponent` (the speaker button and its vertical slider): labelled and titled "Volume <n>%"; the slider
   at the device's volume with the number under it, the focus on it when it opens; the number follows the DJ's hand
   while the DJ drags (`input`), the volume goes once when the DJ lets go (`change`), then the slider shows the device's
   volume (theirs when accepted, the old one when refused); a newer answer moves it, not while the DJ drags; disabled
   and closed without a device ("Volume"), on a device that sets its own volume ("This device sets its own volume",
   label and title) and with the frozen bar; Escape (focus back on the button), Tab and a click outside close it. The
   bar shows it in `.tools` after the device button, and the `volume_not_allowed` alert.
6. **e2e** (`web/e2e/set.spec.ts`): "play, then choose another device" checks that on "Fake phone" the volume button
   ("This device sets its own volume") is disabled.
7. **Docs**: `docs/architecture.md` (the Spotify adapter, the `Playback` row, the endpoint row, the bar's volume
   button, the fake player's volume and state, the log lines, the error list), `docs/debugging.md` (`fake_player.volume`,
   the refusal, `player.volume`), `docs/spec.md` (the bar's volume paragraph, the Playback row), `docs/design.md` (the
   popup's details, the "Volume" before a device, the alert), `docs/glossary.md` (*Volume* under *Device*).

## Decisions and deviations from Gate 3

- **No new `SetVolumeTest`**: the set-volume cases went into `PlayTest`, as P2 did for resume and P6 for play-on (set and
  logged; `409 volume_not_allowed` on the phone; set-volume in the shared `409 no_active_device` and `400` providers:
  missing, below 0, above 100, text, a fraction).
- **No `FakePlayer::volume()` test hook** (Gate 3 lists one): `devices()` already reports the laptop's volume, so the
  tests read it there.
- **The controller asks `VolumePercent`** whether a number is a volume and answers `400 invalid_command` for one it
  refuses, rather than mapping Playback's `InvalidValue` to 400 everywhere (an `InvalidValue` from an adapter's data
  stays a 500). The handler makes it again; cheap and keeps the command of primitives.
- **The fake state holds one volume, the laptop's**: the only fake device that takes one. Cost to change: a map per
  device if a second fake device ever takes a volume.
- **An accepted volume replaces `deviceChoice`** (P6's guard for play-on): an answer to a question asked before names
  the device at its older volume. A newer answer's volume applies.
- **The volume button before Spotify named a device** is disabled and labelled "Volume" (not in the design; the bar
  does not know a volume then). Pinned before anything was played it stays so until a focus question or a play-on
  names a device that takes a volume.
- **The `volume_not_allowed` alert**: "This device sets its own volume. Change it in Spotify." (not in the plan).
  *Changed by review fix 4*: the refusal also marks the bar's device as setting its own volume.
- **The popup's markup**: a `div` (`tabindex="-1"`, the target of `aria-controls` on the button while open) holding the
  range input (`aria-label="Volume"`) and the number; no `role="dialog"` (one control, not a dialog). The arrows are the
  slider's own; only Escape and Tab are handled.
- **No Behat scenario and no spec Gherkin for the volume** (the plan has none); the spec gained a paragraph.

## Review fixes (second commit, `5155db2`)

The review asked for changes; the other deviations were accepted and the Spotify mapping is right.

1. **The newest volume wins** (major: the arrows fire `change` at every press, and a release while a command was out
   was dropped, so ArrowUp ×5 from 70 ended at 71). `PlayerStore.setVolume` keeps only the newest value
   (`volumeWanted`) and sends it in a loop (`sendVolumes`) once the volume on its way, or another command
   (`attempt()` now calls the waiting `idle` callbacks when it is done), is answered. Every `setVolume` of one run
   resolves when no volume waits any more. A refusal drops what waits; a device that came to set its own volume
   meanwhile gets nothing. `attempt()` answers the failure (or null). The popup keeps the thumb where the DJ put it
   until that run is answered, and where the DJ dragged on after letting go. Specs: five releases before the first
   answer → exactly two requests, 71 and 75, the slider at 75 throughout; a volume set while a pause was out goes after
   it; nothing more after a refusal; a new run after the last one. Failed first in the store spec (3 of the 4 new store
   specs, with fix 3).
2. **Closing forgets a drag the DJ did not let go of** (Escape, Tab, the button, a click outside, the frozen bar),
   through one `close()`; a volume on its way keeps the thumb until it is answered. Specs (the closing ones failed
   first).
3. **The accepted volume goes to the device with the same id** (`deviceVolume`), on the current device object, so a
   same-id answer landing meanwhile no longer drops it. Spec.
4. **`409 volume_not_allowed` marks the device** (same id) as `takesVolume: false, volumePercent: null`: the button greys
   and disables at once, and the popup closes; the alert stays. Another refusal keeps the volume. Specs.
5. **`docs/design.md`**: the idle pinned bar's sentence names the volume button, usable once a device that takes a
   volume is known.
6. **Focus when the popup closes by itself** with the focus in it while the window has focus (the device came to set
   its own volume, e.g. a `track_end` answer naming a phone): `VolumePopupComponent.focusLost` → the bar calls
   `DeviceMenuComponent.focus()`. Not when the window lost focus (the bar froze). Spec in the bar (failed first).

Decisions in the fixes: a refusal drops what waits (the next would most likely be refused too; the DJ can set it again).
The store's guard "no device or none that takes a volume" moved into the loop (a separate guard in `setVolume` was an
equivalent mutant). `deviceVolume` reads the bar's device with `!`: once known, it is never cleared.

## Known gaps

- **Spotify's exact answer** to a volume on a device that sets its own volume (`403 VOLUME_CONTROL_DISALLOW`, per
  Spotify's documented reasons) and to one without an active device (`404 NO_ACTIVE_DEVICE`) is not checked against the
  real API; worth one check on `main`.

## Proof so far (fast checks)

- PHPUnit `SpotifyPlayerTest|FakePlayerTest|PlayTest|VolumePercent`: 19 new or extended cases failed first (no route,
  no method), then 116 tests OK; `Playback|Spotify|Demo|Architecture` 394 tests OK. PHPStan max: no errors (after the
  `GetPlayerControllerTest` double gained `setVolume`). Behat `player.feature`: 4 scenarios passed.
- Infection on the changed PHP files (`SpotifyPlayer`, `FakePlayer`, `FakePlayerState`, `SetVolumeController`,
  `SetVolume`, `SetVolumeHandler`, `PlaybackErrorCodes`) with their tests: 234 mutants, 234 killed, MSI 100%.
- Web: the six new store specs failed without `setVolume` in the store, then passed; all 597 Vitest tests pass;
  `ng lint` (after `tabindex="-1"` on the popup), strict `ng build`, the spec and e2e type checks clean. Stryker logic
  (`player.store.ts`, `flowkey-api.ts`, `types.ts`): 100% (365 mutants in the store). Screens (reported):
  `volume-popup.component.ts` 6 survivors on the first run, 4 of 70 after the id assertion (the initial `open` true,
  which the effect closes at once without a device; the two `viewChild` names; the optional chain on the slider);
  `player-bar.component.ts` changed lines 11 mutants, 0 survived.
- `make e2e`: 4 passed, "play, then choose another device: …, without a volume on the phone" among them.
- Mermaid: 23 diagrams parse.

## Full run (2026-12-27, on `5155db2`, the review fixes; only this log changed after it)

- `make quality INFECTION_BASE=a1dcdcf`: green. PHPStan max no errors; PHPUnit 1192 tests OK; CRAP all 881 methods
  below 10; Infection on the 7 changed PHP files 234 mutants, 234 killed, MSI 100%; Behat 17/17; typed lint, strict
  build, 611 Vitest tests; Stryker logic (`player.store.ts`, `flowkey-api.ts`, `types.ts`) 100% (396 killed and 1
  timeout in the store); Mermaid 23 diagrams parse.
- `make test`: green (PHPUnit 1192, Behat 17 scenarios, Vitest 611).
- `make e2e`: green, 4 passed, "play, then choose another device: …, without a volume on the phone" among them.
- Reported, not failing: `volume-popup.component.ts` (new screen component) 4 of 89 survived (the initial `open` true,
  which the effect closes at once without a device; the two `viewChild` names; the optional chain on the slider);
  `device-menu.component.ts` 3 survivors as in P6 (the new `focus()` is covered); `player-bar.component.ts` changed
  lines 11 mutants, 0 survived; `set-page.component.ts` 6 survivors from an earlier slice's results (not changed here).
