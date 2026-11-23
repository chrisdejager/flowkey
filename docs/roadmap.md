# Roadmap

Three phases, each its own software-factory run (`docs/plans/<phase>/`), built in autopilot and reviewed at the end
of the phase. The whole v1 scope is in [`spec.md`](spec.md).

| Phase | Goal | Done when |
| --- | --- | --- |
| 1. Interaction (offline) | The DJ can work with the real screens against fake sources and fixtures: source playlist, Suggestions mode, Playlists mode, candidate + insert slots, remove, player bar, refresh. Runs on the VPS behind basic auth. Plus a spike against the real Spotify API for the risky assumptions. | She has built a set end to end on fixture data on the VPS and the spike's findings are written up. |
| 2. Spotify | Real Spotify adapter: login, playlist index sync, insert/remove, playback remote control, refresh on focus. | She builds a real Friday set with Flowkey, without key/BPM suggestions yet. |
| 3. Key/BPM and operations | Key/BPM provider chain with local cache, Suggestions mode on real data, nightly sync, production hardening of the VPS deploy. | Suggestions run on her real library from the VPS. |

## Phase 1 details

- **Fixtures from her real data.** A one-off export of a handful of her playlists (her Liked songs sample, her
  rhythm playlists, one per rhythm per year, a few Perjantaitanssit sets) with key/BPM filled in and the original
  added-at dates, so the interaction is tested on music she knows.
- **Spike** (throwaway code, findings in `docs/plans/phase-1-interaction/spike.md`):
  1. insert a track at a position in her own playlist via the API;
  2. insert and remove in a *mixed* playlist and check which transitions survive;
  3. latency of the player commands (play at position, seek).
- The Spotify, key/BPM and player adapters are fakes behind the interfaces phase 2 and 3 implement for real.

## Later (after v1)

Drag and drop and reordering, other sources (streaming services, local files), more users, manual key/BPM entry,
half/double tempo matches, a live assistant ("this plays now, I want to go to label X"), suggesting new label playlists during sync, label groups.
