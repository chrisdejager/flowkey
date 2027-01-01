# Product: UI refresh

## Problem
"Flowkey works, but it is grey. With a long playlist I scroll down and lose the matches next to it, and to open another
playlist I go back to a separate screen and lose my place. And when I start a new set, I first have to make the playlist
in Spotify."

## Success metric
What it takes to open another playlist from track 40 of a 60-track playlist: **1 click and no page scroll**. Today:
scroll back to the top, "All playlists", then pick one. Measured on the test library, in the end-to-end test of this
flow, for a playlist under "Recent" in the sidebar.

## Announcement — the blog post before the feature
Flowkey has a new look: warm, dark and full of colour. Every key has its own colour, and keys that mix well have
colours next to each other, so you see what fits before you read it. Your playlists now stay beside your set: one click
opens another one, and a long playlist scrolls by itself while its matches stay in view. Starting a new set? Create the
playlist in Flowkey, pick a first track from your library, and build on from there. And when the order is not right yet,
drag a track to its new place; it moves in Spotify too.

## Scope
**In:**
- The Dusk look on every screen: warm plum surfaces, coral accent, colours per key and per label.
- The playlist and the matches each scroll on their own; the page itself never scrolls on the set screen.
- A sidebar on every screen after login: new playlist, search, recent and all playlists, Labels, how many tracks have a
  key and BPM, Refresh and Log out. It collapses; on a narrow screen it slides in.
- Creating a playlist, and picking its first track from the DJ's library.
- Moving a track within the source playlist.
- Searching the DJ's whole library by title or artist, also for a playlist that has tracks already.

**Out (later):**
- Being independent of Spotify (2026-12-30).
- Starting a playlist from a copy of an earlier set; renaming or deleting a playlist.
- Dragging a suggestion into the playlist, moving several tracks at once, undo.
- A light theme.
- Other ways to sort, or fewer: the maintainer asks the DJ which ones help the DJ.
- Choosing how far a match may be: the distance in key and the distance in BPM.

## Behaviour rules
- A new playlist starts empty, with only a name, and exists in Spotify at once. It opens right away.
  It is public on Spotify, and the dialog says so and that the DJ can make it private there (2026-12-31).
- An empty playlist shows "Pick a first track" in place of the matches: a search over the DJ's library, newest found
  first. The track the DJ picks becomes the selected track, and its matches show.
- Key colours follow the Camelot wheel: neighbours have neighbouring colours, A is the deeper and B the lighter shade of
  one colour. The key is always written out too; colour is never the only sign. A track without a key has no colour.
- Suggestions are filtered hard, then sorted: the same or a neighbouring key (for 8A: 8A, 7A, 9A, 8B), within 10 BPM,
  and at least one of the chosen labels when the DJ chose any. What is left shows newest found first (the first
  time the DJ added the track anywhere). The distances are fixed, and the screen says what they are. The sort menu keeps
  its choices and moves to the line with the number of matches, right above the list; the tabs have a line of their own.
- "Search" sits beside "Suggestions" and "Playlists". It searches title and artist in the DJ's whole library, whatever the key
  and BPM, newest found first. A hit becomes the candidate like a suggestion does; one that is already in the playlist
  says so.
- A track moves by dragging its handle, or with the arrow keys on that handle. The selected track stays selected.
- Moving follows the rules of insert and remove: only in playlists the DJ may change, not in one that holds a local
  file, an episode or a removed track, and only when the playlist is still as the DJ sees it.
- Custom transitions belong to a pair of tracks: a move breaks those on the track's old and new place, and every other
  one stays. Put back beside its old neighbour, the pair gets its transition back.
- On a narrow screen the DJ switches between "Playlist" and "Matches".
- The player bar, labels, BPM corrections, the label filter and both modes keep working as they do today.

## Screens
- `mockups/app.html` — the whole app, clickable: sidebar, set screen, new playlist, empty playlist, labels in the new
  look. BPM corrections, linking playlists to a label and the login screen are not drawn; they only get the new look.
