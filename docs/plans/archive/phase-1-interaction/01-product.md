# Product: phase 1 — interaction (offline)

## Problem
"When I build a set I keep searching: which track fits after this one in key and tempo, and which tracks did I play
around it before? I jump between my rhythm playlists, old sets and the Spotify search, and lose the flow of building."

## Success metric
Time to build a two-hour Friday set, measured by the DJ's own stopwatch for one set before Flowkey and one with it
(phase 1: on fixture data). The DJ's estimate today: about 8 hours. Target: half, about 4 hours. Not measured before
phase 1 — the DJ is sure it saves the DJ a lot of time, and that is enough to start.

## Announcement — the blog post before the feature
Flowkey is here. Open the set you are working on, click a track, and Flowkey shows which of your Liked songs and playlist tracks fit next
by key and tempo — your newest finds first, with the labels you gave them, like your rhythms. Or switch to Playlists
and see every earlier set the track was in, with what you played around it. Play any track with one click, and drop it in right above or below; it is in your
Spotify playlist at once, ready for you to shape the transition.

## Scope
**In:** the two-column screen; source playlist with play, remove and refresh; defining labels and linking playlists
to them; selecting a track; mode Suggestions with labels, found year and release year shown, the multi-select label
filter and the sort choice (newest found, newest release or closest BPM); mode Playlists with the alphabetical list,
2 tracks before and after, and "Show all"; candidate and insert slots; the player bar (play/pause, ±10 s, seek, local time, grey and frozen
without focus); messages for "no active device", "in no other playlist" and a refused change. All of it on fake
sources and fixtures, offline.

**Out (later):** real Spotify login and changes (phase 2), real key/BPM (phase 3), drag and drop, more users.

## Behaviour rules
- A new track goes exactly where the DJ clicks: the slot above or the slot below the selected track.
- After inserting, the inserted track is the selected track, and an opened playlist stays open around it.
- Removing the selected track selects the track before it.
- Suggestions never show tracks that are already in the set.
- A track without a label still shows in the suggestions — unless the DJ filters on labels.
- A track keeps the year the DJ first found it, also when the DJ puts it in this year's playlist as a classic.
- Losing focus freezes the player; coming back resets it. The app never asks Spotify what is playing.

## Screens
- `mockups/suggestions.html` — source playlist with insert slots, selected track, mode Suggestions with the label
  filter, the sort choice and the found and release years, player bar.
- `mockups/playlists.html` — the same screen in mode Playlists, one playlist opened around the selected track.
- `mockups/labels.html` — the DJ's labels, each with its linked playlists; linking, unlinking and creating a label.
