# Glossary

Domain terms as used in code and conversation. Keep in sync with the code.

| Term | Meaning |
| --- | --- |
| Recording | The track itself, independent of any music source. Holds title, artists, duration, ISRC, key and BPM. |
| Source | A music service or library that holds playlists and can play tracks. v1: Spotify. |
| Source reference | The id of a recording in one source (a Spotify track id). |
| Playlist | An ordered list of source references in one source. |
| Source playlist | The playlist the DJ has open and builds in. |
| Selected track | The track in the source playlist the active mode is about. |
| Candidate | The one track in Suggestions or an opened playlist the DJ is considering. |
| Insert slot | A dashed row above or below the selected track that inserts the candidate there. |
| Liked songs | The DJ's standard Spotify Liked list; the only source of suggestions. |
| Label | A name the DJ defines to classify tracks, e.g. a rhythm (Flowing, Staccato, Chaos, Lyrisch, Stilte). A recording can have several. |
| Label playlist | A playlist the DJ links to a label; its tracks have that label. A label can have several (e.g. one per year). |
| Found on | The earliest date the DJ added a recording to any of her playlists or Liked songs (Spotify's `added_at`). |
| Rhythm | Our first user's labels for how a track moves. Not a code term: in code it is a label. |
| Set | A playlist the DJ played at an event, e.g. "Perjantaitanssit 12.9.2025" (Friday dances). |
| Camelot key | Harmonic key as 1–12 plus A (minor) or B (major), e.g. 8A. |
| Camelot neighbours | Same code, ±1 number, or the same number with the other letter. |
| Match | A Liked song within the key and BPM limits of the selected track. |
| Mode | Suggestions or Playlists: the two views next to the source playlist. |
| Snapshot id | Spotify's version stamp of a playlist; changes whenever the playlist changes. |
| Mix transition | A transition the DJ set between two adjacent tracks in Spotify's Mix feature. |
| Index | The local copy of playlists, their items, and key/BPM per recording. |
