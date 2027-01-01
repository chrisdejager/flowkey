# Roadmap

Four phases, each its own software-factory run (`docs/plans/<phase>/`), built in autopilot and reviewed at the end
of the phase. The whole v1 scope is in [`spec.md`](spec.md).

| Phase | Goal | Done when |
| --- | --- | --- |
| 1. Interaction (offline) | The DJ can work with the real screens against fake sources and fixtures: source playlist, Suggestions mode, Playlists mode, candidate + insert slots, remove, player bar, refresh. Runs on the VPS behind basic auth. Plus a spike against the real Spotify API for the risky assumptions. | The DJ has built a set end to end on fixture data on the VPS and the spike's findings are written up. |
| 2. Spotify | Real Spotify adapter: login, playlist index sync, insert/remove, playback remote control, refresh on focus. | The DJ builds a real Friday set with Flowkey, without key/BPM suggestions yet. |
| 3. Key/BPM | Key/BPM provider chain with local cache (free sources), Suggestions mode on real data, nightly sync. | Suggestions run on the DJ's real library from the VPS. |
| 4. Operations | Production hardening of the VPS deploy (backups, error reporting, uptime alerts), privacy policy, end user terms, and disconnect with deletion within 5 days. Moved out of phase 3 (2026-12-27). | Set at its own Gate 1. |

Beside phase 3 the UI refresh ([`plans/ui-refresh/`](plans/ui-refresh/04-slices.md), 2026-12-30): the sidebar, the Dusk
look with a colour per key, searching the DJ's library, creating a playlist, moving a track, and Flowkey on a phone and a tablet.

## Phase 1 details

- **Fixtures from the DJ's real data.** A one-off export of a handful of their playlists (their Liked songs sample,
  their rhythm playlists, one per rhythm per year, a few Perjantaitanssit sets) with key/BPM filled in and the original
  added-at dates, so the interaction is tested on music the DJ knows.
- **Spike** (throwaway code, findings in `docs/plans/phase-1-interaction/spike.md`):
  1. insert a track at a position in the DJ's own playlist via the API;
  2. insert and remove in a *mixed* playlist and check which transitions survive;
  3. latency of the player commands (play at position, seek).
- The Spotify, key/BPM and player adapters are fakes behind the interfaces phase 2 and 3 implement for real.

## Later (after v1)

- **Other streaming services** (2026-12-20: it will happen). The model is ready for it: a *recording* is the
  track itself with a *source reference* per service, key, BPM and labels belong to the recording, and everything that
  talks to a service sits behind one adapter per source (`MusicSource`, `Player`, `IdentityProvider`). What it will
  take then: an adapter per service; choosing the source per account instead of per installation (`FLOWKEY_SOURCE`
  today), if one installation should offer several; texts that name the source ("Log in with Spotify", "Daily
  Spotify budget"); pacing and call budgets per service. Open: one source per installation, or several side by side.
- **Local files** (2027-01-01: an idea, not decided). The DJ's own audio files next to their Spotify tracks, when matching
  and building a set. A large feature, probably with a desktop version of the app, because a web app on a server
  cannot reach the files on the DJ's computer by itself. Open:
  - Desktop app, or a browser that is given access to a folder (not every browser can)?
  - Storage: do the files stay on the DJ's computer with only their data (title, key, BPM, labels) on the server, or are
    they uploaded? And what does the DJ see on another device?
  - Key and BPM: from the file's tags, or by analysing the audio?
  - Mixed sets: a playlist only holds tracks of its own source, and Spotify's Web API cannot add a local file to a
    playlist. Does a set with both live in Flowkey, and what plays it?

Also: dragging a suggestion into the playlist, moving several tracks at once, undo, more users, manual key/BPM entry,
half/double tempo matches, a live assistant ("this plays now, I want to go to label X"), suggesting new label playlists during sync, label groups.
