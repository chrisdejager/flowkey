# P6 — The device it plays on

Log of slice P6 of the follow-up player sync (`../11-followup-player-sync.md`, Gates 1–4 approved), built in autopilot
in the git worktree `../flowkey-slice` on `slice/player-sync`, from `1e60b7e`.

## What was built

1. **Domain and port** (`SpotifyPlayerTest`, `FakePlayerTest`, `VolumePercentTest`). `Device` (id, name, `DeviceKind`,
   active, takes commands, `?VolumePercent`: null when the device sets its own volume), `DeviceKind`
   (`computer | phone | speaker | tv | other`), `VolumePercent` (0–100, else `InvalidValue`). `NowPlaying` gained
   `?Device $device` (last, default null). `Player` gained `devices(): list<Device>` and `playOn(string $deviceId)`
   (`@throws UnknownDevice`); its docblock names the device menu as one of the DJ's moments. New `UnknownDevice`.
2. **Spotify adapter**. `now()` maps `device`; `devices()` is one `GET me/player/devices`: `type` folds into
   `DeviceKind` (`Computer`; `Smartphone`, `Tablet` → phone; `Speaker`, `AVR`, `AudioDongle`, `CastAudio` → speaker;
   `TV`, `STB`, `CastVideo` → tv; else other; case-insensitive), `is_restricted` → takes no commands, the volume only
   with `supports_volume` and a `volume_percent`; a device without an id is left out. Play's wake-up now reads
   `devices()` (the same mapping, as briefed). `playOn()` is `PUT me/player {device_ids: [id]}` without `play` (Spotify
   keeps playing or paused); `404 NO_ACTIVE_DEVICE` stays `NoActiveDevice`, any other `404` is `UnknownDevice`, other
   refusals stay `SpotifyRefused`.
3. **Fake player**. Three fixed devices (`FakePlayer::LAPTOP`, `PHONE`, `TV`): "Fake laptop" (computer, active until
   the DJ chooses another, volume 70), "Fake phone" (phone, sets its own volume), "Fake TV" (takes no commands).
   `FakePlayerState` holds the `deviceId` and a nullable track (play-on before anything played keeps only the device,
   so the next play goes there); `VERSION` 2. `playOn` logs `fake_player.play_on`, moves the state (playing or paused,
   position counting on as it was); a device it does not have or the TV logs `fake_player.refused` (`unknown_device`)
   and throws `UnknownDevice`. Without an active device it lists none and refuses play-on with `NoActiveDevice`. Test
   hook `deviceId()`.
4. **Endpoints** (`GetDevicesTest`, `PlayTest`, `GetPlayerTest`, `GetPlayerControllerTest`). `GET /api/player/devices`
   → `GetDevicesController` → `GetDevicesHandler` → list of `DeviceView` `{id, name, kind, active, takesCommands,
   takesVolume, volumePercent}`, one `player.devices` line (`count`, `taking_commands`, `active_kind`).
   `POST /api/commands/play-on {deviceId}` → `PlayOnController` → `PlayOn` + `PlayOnHandler`, one `player.transferred`
   line (`device`) when accepted; `PlaybackErrorCodes`: `UnknownDevice` → `404 unknown_device`. `GET /api/player`'s
   `device` is `PlayerDeviceView` `{id, name, kind, takesVolume, volumePercent}`; `player.synced` logs `device_kind`.
5. **Behat** (`player.feature`): "Play on another device" (open the list, the laptop checked, the TV takes no commands,
   choose "Fake phone", back in Flowkey the bar plays on there, a minute in).
6. **Web** (`player.store.spec.ts`, `device-menu.component.spec.ts`, `player-bar.component.spec.ts`). Types
   `DeviceKind`, `PlayerDevice` (the bar's), `ListedDevice` (the menu's), `PlayOnCommand`; `FlowkeyApi.devices()` and
   `playOn()`. `PlayerStore.device` (from each answer of `GET /api/player`; a failed one keeps it), `devices`
   (`DeviceList`: `'loading' | 'failed' | ListedDevice[]`), `loadDevices()` (one request, only the last opening's
   answer applies), `playOn(device)` (one command at a time with the others; the bar shows the device once accepted).
   `command()` now wraps a new `attempt()` (busy, error); play-on uses `attempt()` alone. `PlayerFailure.track` may be
   null. New `DeviceMenuComponent` (the button and its menu) and `DeviceIconComponent` (the kind icons of the mockup,
   a note for other and for no device). The bar shows the button in `.tools` on the right, disabled while frozen or
   checking; the `unknown_device` alert.
7. **e2e** (`web/e2e/set.spec.ts`): "play, then choose another device": the menu after one request, the laptop
   checked, the TV disabled, choose "Fake phone", the button says "Play on: Fake phone", and after blur and focus the
   track still plays on the phone. The existing play flow's `Play` button lookup is now `exact` (the device button's
   name holds "play").
8. **Docs**: `docs/architecture.md` (the Spotify adapter, the `Playback` row, the two endpoints, `GET /api/player`'s
   `device`, the bar's device button, the sequence diagram's answer, the fake devices, the log lines, the error list),
   `docs/debugging.md` (log lines, the fake devices), `docs/spec.md` (the bar paragraph, scenario "Play on another
   device", the Playback row), `docs/design.md` (menu details, the idle exception, the alert), `docs/glossary.md`
   (*Device*, *play on*).

## Decisions and deviations from Gate 3

- **`VolumePercent` now, not in P7**: Gate 3's `Device` holds `?VolumePercent`, and the brief asks for the volume
  fields now; the value object and its test came with this slice. P7 adds only the command. Cost to change: none.
- **The device whenever Spotify names one, also with `nothing`**: `PlayerView` carries the device when `NowPlaying`
  has one, also when the bar is answered `nothing` at or past the end of a track (the fake's end). *Changed by review
  fix 5* on the web side: an answer without a device keeps the bar's.
- **Two web types**, `PlayerDevice` (the snapshot's five fields) and `ListedDevice extends PlayerDevice` (+ `active`,
  `takesCommands`), where Gate 3 has one `PlayerDevice` with all seven: the snapshot has no `active` or
  `takesCommands` (Gate 2's endpoint table).
- **`devices` is `DeviceList`** (`'loading' | 'failed' | readonly ListedDevice[]`), not `PlayerDevice[] | null`: a
  failed question needs its own text ("Could not ask Spotify for your devices."), not "No Spotify app is open".
- **`loadDevices()` and `playOn()` return promises**, like every store command.
- **Play-on does not drop a question on its way**: unlike play, pause, seek and resume it does not change what plays,
  so an end's question out while the DJ chooses a device still applies (spec: "keeps the end's question …").
- **Choosing the device it plays on already sends nothing** and closes the menu.
- **The device button works on the idle pinned bar** (design: "every control disabled"): product item 8 says that with
  nothing playing the chosen device is where the next play goes, so the DJ can choose it before their first play.
  `docs/design.md` says so. Before Spotify named a device the button shows a note icon, labelled "Choose a device to
  play on" (not in the design; the kind icons only cover a known device).
- **Fake: "takes no commands" is `UnknownDevice`** (`404 unknown_device`): the menu never sends it (greyed and
  disabled); what Spotify answers for a restricted device is not known, the Spotify adapter leaves it a refusal.
- **Fake without an active device lists no device** ("No Spotify app is open"), so `FAKE_PLAYER_ACTIVE_DEVICE=false`
  keeps meaning what it meant, and previews can show that text.
- **A Spotify device without an id is left out** of the list and is no `NowPlaying` device: it cannot be addressed.
- **Logs in the controllers**, as `player.synced`: `player.devices` (`count`, `taking_commands`, `active_kind`) and
  `player.transferred` (`device`: the opaque id; the kind would need another call to Spotify).
- **No new `PlayOnTest`**: the play-on cases went into `PlayTest` (as P2 did for resume): moves and logs, nothing
  playing → the next play, `404 unknown_device` (gone, the TV), and play-on in the shared `409` and `400` providers.
- **The `unknown_device` alert**: "That device is no longer there. Open the device list and choose another one." (not
  in the plan); `no_active_device` after a play-on before anything played has no "Open … in Spotify" link.
- **`&ngsp;` before "takes no commands"**, so the row's accessible name is "Fake TV takes no commands".

## Review fixes (second commit, `0b4ecbd`)

The review approved with minor findings; the other deviations were accepted.

1. **A device the DJ chose outlives an older answer**: an answer to a question asked before an accepted play-on (an
   end's question or its follow-up) no longer sets the device; its track still applies. `PlayerStore.deviceChoice`, an
   object replaced at every accepted play-on, is captured when the question is sent (an object, not a counter: `++`
   and `--` were an equivalent mutant). Specs: the end's question answered after a play-on keeps "The DJ's phone"; a
   follow-up asked after it takes the answer's device.
2. **ArrowUp from the menu itself goes to the last device** (it went to the second-to-last), and from the first one to
   the last (the spec for this found that index 0 went nowhere once the item list includes every device).
3. **Lenient Spotify device mapping**: a device without `type` is Other, without `name` has an empty name, a
   `volume_percent` that is no number is no volume; play's wake-up and the question on focus no longer fail on such a
   device (`SpotifyPlayerTest`: the wake-up picks it, `now()` answers with it).
4. **Docs**: "takes no commands" as `unknown_device` is the fake player's, in `UnknownDevice` and the play-on row of
   `docs/architecture.md`.
5. **An answer that names no device keeps the bar's device** (the coordinator's call, reversible): only an answer that
   names a device replaces it; nothing plays or a failed request keeps the last known one. The menu asks Spotify afresh
   at every opening, so a stale name is corrected there. This keeps a device chosen on the idle bar after the next
   focus on fakes (spec). Cost to change: one condition in `ask()`.
6. **Menu accessibility**: a device that takes no commands is `aria-disabled="true"` instead of `disabled`, reachable
   by the arrows, so "takes no commands" is read out; choosing it does nothing and the menu stays open. The status
   texts ("Asking Spotify…", "Could not ask Spotify for your devices.", "No Spotify app is open. …") are
   `role="status"` and sit outside the `role="menu"` list, which exists only once there are devices; the popup around
   both holds the focus and the keys. Specs.

## Known gaps

- **An item-less answer hides the device**: `SpotifyPlayer::now()` answers null when Spotify names no item (an ad, a
  private session), so its device is not read either; with review fix 5 the bar keeps the device it knew. Left as it
  is (coordinator).
- **Spotify's answer to a play-on for an unknown or restricted device** is not known; the adapter treats any `404`
  other than `NO_ACTIVE_DEVICE` as `unknown_device` and leaves other refusals generic. Worth one check on `main`.

## Proof so far (fast checks)

- PHPUnit `Playback|Spotify`: 357 tests OK while building; then all of it: 1176 tests OK. PHPStan max: no errors.
  Behat: 17 scenarios, 17 passed.
- Infection on the changed PHP files with their tests (`SpotifyPlayer`, `FakePlayer`, `FakePlayerState`,
  `VolumePercent`, `Device`, `PlayOnHandler`, `GetDevicesHandler`, `GetDevicesController`, `PlayOnController`,
  `PlayerView`, `PlayerDeviceView`, `DeviceView`, `GetPlayerController`, `PlaybackErrorCodes`): 280 mutants, 1 escaped
  (`array_values` in `devices()`: the device without an id was last in the test list; moved to the middle), then
  `SpotifyPlayer` 86/86.
- Web: 575 tests pass; `ng lint`, strict `ng build`, the spec and e2e type checks clean. Stryker logic
  (`player.store.ts`, `flowkey-api.ts`, `types.ts`): first 2 survivors (the description of an initial `Symbol`,
  replaced by `null`; the initial `'loading'`, now asserted), then 920 mutants, 100%. Screens (reported):
  `device-menu.component.ts` 15 survivors on the first run (the keyboard handling); after sharper arrow, Tab and
  Escape specs 4 of 79 (the optional chains `menu()?.` and `items[…]?.`, the `viewChild` names);
  `player-bar.component.ts` changed lines 11 mutants, 0 survived; `device-icon.component.ts` none to mutate.
- `make e2e`: 4 passed (the first run found the play flow's `Play` lookup matching the device button; made exact).
- Mermaid: 23 diagrams parse.

## Full run (2026-12-27, on `0b4ecbd`, the review fixes; only this log changed after it)

- `make quality INFECTION_BASE=1e60b7e`: green. PHPStan max no errors; PHPUnit 1178 tests OK; CRAP all 870 methods
  below 10; Infection on the 19 changed files 283 mutants, 283 killed, MSI 100%; Behat 17/17; strict build, typed lint,
  580 Vitest tests; Stryker logic (`player.store.ts`, `flowkey-api.ts`, `types.ts`) 923 mutants, 100%; Mermaid 23
  diagrams parse.
- `make test`: green (PHPUnit 1178, Behat 17 scenarios, Vitest 580).
- `make e2e`: green, 4 passed, "play, then choose another device" among them.
- Reported, not failing: `device-menu.component.ts` (new screen component) 3 of 86 survived (the optional chain in the
  focus on opening, the two `viewChild` names); `player-bar.component.ts` changed lines 11 mutants, 0 survived;
  `set-page.component.ts` 6 survivors from an earlier slice's incremental results (not changed here).
