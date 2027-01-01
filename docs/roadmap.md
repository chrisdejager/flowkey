# Roadmap

Four phases, each its own software-factory run (`docs/plans/<phase>/`, moved to `docs/plans/archive/` once done), built in
autopilot and reviewed at the end of the phase. The whole v1 scope is in [`spec.md`](spec.md).

| Phase | Goal | Done when |
| --- | --- | --- |
| 1. Interaction (offline) | The DJ can work with the real screens against fake sources and fixtures: source playlist, Suggestions mode, Playlists mode, candidate + insert slots, remove, player bar, refresh. Runs on the VPS behind basic auth. Plus a spike against the real Spotify API for the risky assumptions. | The DJ has built a set end to end on fixture data on the VPS and the spike's findings are written up. |
| 2. Spotify | Real Spotify adapter: login, playlist index sync, insert/remove, playback remote control, refresh on focus. | The DJ builds a real Friday set with Flowkey, without key/BPM suggestions yet. |
| 3. Key/BPM | Key/BPM provider chain with local cache (free sources), Suggestions mode on real data, nightly sync. | Suggestions run on the DJ's real library from the VPS. |
| 4. Operations | Production hardening of the VPS deploy (backups, error reporting, uptime alerts), privacy policy, end user terms, and disconnect with deletion within 5 days. Moved out of phase 3 (2026-12-27). | Set at its own Gate 1. |

Beside phase 3 the UI refresh ([`plans/archive/ui-refresh/`](plans/archive/ui-refresh/04-slices.md), 2026-12-30): the sidebar, the Dusk
look with a colour per key, searching the DJ's library, creating a playlist, moving a track, and Flowkey on a phone and a tablet.

## Where it stands (2027-01-01)

- **Done**: phase 1, phase 2 and the UI refresh. Their plans are in [`plans/archive/`](plans/archive/), frozen; what they
  built is described in [`architecture.md`](architecture.md).
- **Now**: phase 3. Key and BPM are looked up for the DJ's real library on `main`. Left
  ([`04-slices.md`](plans/phase-3-key-bpm/04-slices.md)): slice 6, the DJ sees how the lookup goes, and slice 7, the
  library read by itself every night.
- **Next**: phase 4, which starts at its own Gate 1.

Still open from the finished phases:

- Which sorts of the suggestions help the DJ, and whether they miss filters on key and BPM range.
- To check against the real Spotify: whether the bar goes on to the next track at the end of one; resuming while Spotify
  already plays; playing on to a device that went away; a volume a phone refuses; moving two tracks quickly one after
  the other.

## Later (after v1)

- **Add the playing track to Liked songs** (2027-01-01). While something plays that is not in the DJ's library, the player
  bar offers to add it to their Liked songs, so it is in the pool from then on and its key and BPM are looked up. It
  needs one more permission from Spotify (`user-library-modify`), so the DJ logs in once more. The first candidate after
  phase 3: small, and it brings new music into the suggestions.
- **Export a playlist** (2027-01-01, longer term) to a common file format, with the key, BPM and labels Flowkey knows.
  Open: which format (CSV for a spreadsheet, M3U8 or Rekordbox XML for DJ software, which look for files on a disk), and
  what Spotify's developer terms allow.
- **Other streaming services** (2026-12-20: it will happen). The model is ready for it: a *recording* is the
  track itself with a *source reference* per service, key, BPM and labels belong to the recording, and everything that
  talks to a service sits behind one adapter per source (`MusicSource`, `Player`, `IdentityProvider`). What it will
  take then: an adapter per service; choosing the source per account instead of per installation (`FLOWKEY_SOURCE`
  today), if one installation should offer several; texts that name the source ("Log in with Spotify", "Daily
  Spotify budget"); pacing and call budgets per service. Open: one source per installation, or several side by side.

Also: dragging a suggestion into the playlist, moving several tracks at once, undo, local files as a source, more users, manual key/BPM entry,
half/double tempo matches, a live assistant ("this plays now, I want to go to label X"), suggesting new label playlists during sync, label groups.
