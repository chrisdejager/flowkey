# Spike: moving a track and creating a playlist (2026-12-30 and 31)

Against the real Spotify Web API with Chris's account, the open questions of `02-architecture.md` (*External*). The script
was `spike/reorder.py`, removed after; it is in git history (`git log --all -- spike/reorder.py`).

| Question | Result |
| --- | --- |
| Move a track up: `PUT /playlists/{id}/items` `{range_start: 3, insert_before: 0, range_length: 1}` | 1 2 3 4 5 6 → 4 1 2 3 5 6 |
| Move it back down: `{range_start: 0, insert_before: 4, range_length: 1}` | back to 1 2 3 4 5 6: `insert_before` counts before the track is taken out |
| Added dates | every `added_at` kept, both ways |
| Custom transitions 1→2, 3→4, 5→6, after moving 4 to the front | 1→2 and 5→6 still there (Chris, in the app) |
| Is a new playlist readable at once | yes, empty, and the create answer holds its snapshot id |
| A private playlist: `POST /me/playlists` `{public: false}` | **ignored**: the playlist is public, in the API and in the app. `PUT /playlists/{id}` `{public: false}` answers 200 and changes nothing either |
| Scopes | with only `playlist-modify-private` a move in "Flowkey spike: mix" was refused (403 `Insufficient client scope`), although the API calls that playlist not public. Flowkey asks for both modify scopes already |

- **Moving stays in this round.** That a pair's transition comes back once the two are neighbours again was seen in the
  phase 1 spike (section 3); it was not looked at again after moving back here.
- **New playlists are public** and Flowkey cannot change that. The dialog says so (Chris, 2026-12-31).
- The create itself ran only with `playlist-modify-private`. The December playlist, made as private with both scopes, is
  public too, so both scopes make no difference.
