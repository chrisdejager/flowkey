# Follow-up P1– — player sync on focus, device and volume

An addition to phase 2, *Resume here* item 5: when she comes back to Flowkey, the player bar shows what her Spotify app
plays, instead of a stopped bar. Chris, 2026-12-24: the four choices under *Product* (a track not in her library, a
known playlist, a paused track, the end of a track). Short plan, gate by gate; this changes the "one-way remote
control" rule in AGENTS.md, which Gate 2 rewrites. Chris, 2026-12-26: Gate 1 approved, then reopened to add choosing
the device Spotify plays on and a volume slider (items 8–10), in this plan because the one question on focus also
gives the device and its volume.

## Product

### The problem, in her words

"I switch to Spotify to hear a track through, skip one, or let the set play on. When I come back to Flowkey the bar
says *Stopped*, while the music is still playing. Then I don't know what the bar's play button will do, and I go back
to Spotify just to see which track it is."

### What she gets

Mockup: [mockups/player-sync.html](mockups/player-sync.html) (six states of the player bar).

1. **Back in Flowkey, the bar shows what Spotify plays.** When the window gets focus back, Flowkey asks Spotify once
   what it plays, and the bar shows that track at Spotify's position and counts on by itself, as when she started it
   in Flowkey. Between focus and the answer (usually well under a second) the bar stays grey with "Checking Spotify…".
   No polling: one question per focus.
2. **Paused in Spotify: paused in the bar**, at Spotify's position, "Paused" on the right; play goes on from there.
3. **The playlist it plays from.** When Spotify plays from one of her playlists that Flowkey knows, the bar shows
   "from <playlist name>" under the title. Clicking it opens that playlist as the source playlist with the track
   selected. Nothing moves on its own: the source playlist she is working in stays open until she clicks. Liked songs,
   an album, or a playlist Flowkey does not know: no "from" line.
4. **A track not in her library**: title and artist as Spotify gives them, "Not in your library" instead of key and
   BPM. Play, pause, ±10 and the progress bar work; it is no candidate and has no labels.
5. **Spotify plays nothing, is closed or does not answer**: as today, the bar keeps its last track, stopped; an ended
   bar stays ended.
6. **The end of a track**: when a track runs out on the bar's clock, Flowkey asks Spotify once what it plays now. If
   it plays on (the next track of the playlist), the bar shows that track as in 1. If it stopped, or does not answer:
   today's ended bar ("Played to its end", the restart button).
7. **Unchanged**: while the window has no focus the bar is grey and frozen, as today; every command the bar sends to
   Spotify is as today; the progress still counts on the bar's own clock between questions.
8. **The device it plays on**, in the bar: its kind (computer, phone, speaker) and name, from the same question as the
   track. Clicking it asks Spotify once for her devices and lists them, the one it plays on checked; a device that
   takes no commands (some TVs and speakers) is greyed, "takes no commands". Choosing one moves the music there,
   playing or paused as it was; with nothing playing it becomes the device the next play goes to. No device at all:
   "No Spotify app is open. Open Spotify on a device, then try again." Mockup:
   [mockups/player-devices.html](mockups/player-devices.html).
9. **Volume**: a slider at Spotify's volume for that device. Flowkey sends the new volume when she lets go, not while
   she drags. A device that sets its own volume (many phones): the slider is greyed and disabled, titled "This device
   sets its own volume".
10. **Changed in Spotify meanwhile** (another device, another volume): the bar shows it after the next question, on
    focus or at the end of a track; no polling. While the window has no focus, the device button and the slider are
    frozen with the rest of the bar.

### Success metric

The times per set-building session she switches to Spotify only to see what plays. Baseline: her estimate now (Chris
asks her). After: her estimate after the first Friday set she builds with this. Target: 0. Checked against the logs: one
`player.synced` line per focus or track end, with what Spotify played (or nothing), so the number of questions per
session and how often the bar's track was out of date are counted.

### Announcement

> **Flowkey now knows what Spotify plays.** Switch to Spotify to skip a track or let your set play on; when you come
> back, the player bar shows the track that is playing, where it is, and which of your playlists it plays from. One
> click on that playlist opens it with the track selected. When a track ends, the bar moves on with Spotify. And you
> pick the device it plays on and set the volume right from the bar.

### Design (`docs/design.md`, added when this gate is approved)

The player bar gains: the "from <playlist>" link (`--accent`, `.sub`, under the artist line, underlined on hover and
focus); "Not in your library" in the artist line in place of key · BPM; the states "Paused" and "Checking Spotify…" on
the right, the latter with the frozen look (grey, controls disabled). The device button, its list and the volume
slider: option B of [mockups/player-devices.html](mockups/player-devices.html) (Chris, 2026-12-26): two icon buttons
on the right of the bar, each a `.btn.icon`. The device button shows the kind of device it plays on, labelled and
titled "Play on: <name>", and opens the device list (as A2 in the mockup: "Play on", kind and name per device, the
active one checked in `--accent`, a device that takes no commands greyed). The speaker button, labelled "Volume <n>%",
opens a vertical slider with the number under it; greyed and disabled on a device that sets its own volume. Not
chosen: A, the device name and slider always in the bar (more room than a narrow window has).
