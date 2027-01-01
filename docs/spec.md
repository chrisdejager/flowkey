# Flowkey — functional spec (v1)

Flowkey helps a DJ find fitting tracks quickly from a Spotify playlist and insert them into that playlist straight
away. It works in two ways: suggestions by key and BPM from the DJ's whole library (Liked songs and all their playlists), or other playlists (such as earlier
sets) that already contain the selected track. Our first user is an Ecstatic Dance DJ; nothing in the model is
specific to Ecstatic Dance — their rhythms are labels the DJ defines.

The phasing of this scope is in [`roadmap.md`](roadmap.md). Terms are defined in [`glossary.md`](glossary.md).

## Scope

**In v1:**

- Spotify login, open a playlist, select a track
- Labels the DJ defines (e.g. the DJ's rhythms), each fed by one or more playlists
- Mode **Suggestions**: matching tracks from the DJ's whole library (the pool: Liked songs plus every track in their playlists) by key (Camelot) and BPM, with labels and the release
  date shown, optional label and key filters, and a sort choice: newest added (default), newest release or
  closest BPM
- Mode **Playlists**: every playlist that contains the selected track, alphabetically, with the 2 tracks before and
  after it
- A player bar that remote-controls the DJ's Spotify app; every track is playable, including in the source playlist
- Insert a candidate above or below the selected track, and remove tracks from the source playlist; every change goes
  to Spotify immediately
- Create an empty playlist in Spotify, search the DJ's whole library by title or artist, and move a track within the
  source playlist (UI refresh, 2026-12-30; US11–US13)
- The source playlist refreshes automatically when the DJ returns to the app, plus a refresh button
- Correct a BPM that is half or double the real one: ×2 or ½ per track, saved per user; the corrected BPM is shown and
  matched everywhere (US10)
- A local index of playlists, key and BPM, with a nightly and a manual sync

**Not in v1:**

- Multiple users (the data model is prepared for it)
- Entering missing key/BPM by hand, or any BPM of the DJ's own: US10 only corrects the provider's BPM by ×2 or ½, and a
  track without a BPM stays without one
- Labels set by hand per track (a label always comes from its label playlists)
- Suggesting new label playlists during sync (e.g. "Flowing 2027" for the label Flowing)
- Label groups (e.g. rhythm and energy, filtered with "or" inside a group and "and" across groups)
- Building whole sets automatically
- Copying tracks to Liked songs, but for the one that plays (*Player bar*)
- Dragging a suggestion into the source playlist, moving several tracks at once

## Terms

| Term | Meaning |
| --- | --- |
| Source playlist | The playlist the DJ opens and builds in. Tracks are inserted here. |
| Selected track | The track in the source playlist the active mode is about. |
| Candidate | The one track in the Suggestions list, an opened playlist or Search the DJ is considering. |
| Liked songs | The DJ's standard Liked list; part of the pool. |
| Pool | Where suggestions come from: Liked songs plus every track in any of the DJ's playlists, their own and the ones the DJ follows, editable or not. Each recording once. |
| Label | A name the DJ defines, e.g. the DJ's rhythms Flowing, Staccato, Chaos, Lyrisch and Stilte. A track can have several. |
| Label playlist | A playlist linked to a label; its tracks have that label. A label can have several, e.g. "Flowing 2025" and "Flowing 2026". |
| Found on | The date the DJ first added a recording to any of their playlists or Liked songs. |
| Mode | Suggestions, Playlists or Search: the views next to the source playlist. |
| Camelot code | Notation for key: 1–12 plus A (minor) or B (major), e.g. 8A. |
| Match | A track in the pool within the key and BPM limits of the selected track. |
| BPM correction | The DJ's ×2 or ½ on a recording whose provider BPM is half or double the real one; per user. Every list and the matching use the corrected BPM. |
| Index | Local copy of all the DJ's playlists (about 1,500), the tracks in them, and key/BPM per track. |
| Recording | The track itself, independent of any music source. |
| Source reference | The id of a recording in one music source (v1: a Spotify track id). |

## Screen and modes

A sidebar stands beside every screen after login: a new playlist, the DJ's playlists with a search (the ones the DJ opened last on
top), Labels, how many tracks have a key and BPM and Refresh; Log out and the source links are at the end of the list. One click opens another playlist. It collapses to its
icons (open it again, a new playlist, Labels), and this browser remembers that.

Two columns: the source playlist on the left, the active mode on the right. Each scrolls on its own, so the matches of a
track far down a long playlist stay in view. Clicking a track on the left makes it the
selected track; the right column follows that selection. Every track in the source playlist has a play button and, when the DJ may
change the playlist, a handle to move it and a remove button; the playlist shows its number of tracks and total length,
and has its own refresh button.

**On a narrow screen** (under 1000px: a phone, a tablet upright) the sidebar is closed; a menu button on top of every screen
opens it over the page, and it closes again when the DJ opens a playlist or Labels, with Escape or a tap beside it. The
set screen shows one column at a time, with a switch "Playlist" / "Matches" that says how many matches the selected
track has ("Playlist" / "First track" while the playlist is empty). Selecting a track stays with the playlist. Clicking
a track in the matches makes it the candidate and brings the DJ to the playlist with the insert slots in view; playing
one does not, nor does a click in a playlist the DJ may not change. After the insert the DJ stays there. When the
matches could not load, the switch shows a mark. Turning the screen or resizing the window keeps the selected track, the
candidate, the mode and what the DJ searched for.

A player bar spans the bottom: title and artist, play/pause, −10 and +10 seconds, a progress bar the DJ can click or
drag, and the time in minutes and seconds. The bar is a remote control: the sound comes from the DJ's Spotify app; the
app sends commands and counts the progress itself. When the app loses focus the player turns grey and freezes; when
focus returns it asks Spotify once what plays ("Checking Spotify…" meanwhile) and shows that track playing or paused
at Spotify's position, counting on by itself; when Spotify plays nothing or does not answer it keeps its last track,
stopped (an ended bar stays ended). When Spotify plays it from one of the DJ's playlists that Flowkey read, the bar says
"from <playlist>" under the artist line; clicking it opens that playlist as the source playlist with the track selected
(its first position). Nothing moves on its own: the source playlist the DJ works in stays until the DJ clicks. A track
that is not in the DJ's library (also an episode or a local file) shows title and artist as Spotify gives them and "Not
in your library" instead of key and BPM; play, pause, ±10 and the progress work, but it is no candidate and has no
labels. An episode or a local file cannot be started again from the bar once it stopped or ended. It never asks on a
timer (follow-up player sync, 2026-12-24). When the track runs out on the bar's clock the bar turns grey, still shows
the track, and its play button plays it again from the start (2026-12-16); it asks Spotify once what plays now, keeping
that look meanwhile. When Spotify went on with another track (the next one of the playlist, also one not in the DJ's
library), the bar shows that track playing or paused at Spotify's position; when it stopped or does not answer, the bar
stays as it is, and asks no more until their next focus. Spotify may still be a few seconds behind the bar: when it
names nothing, or the track that ran out (paused, or with at most 5 seconds left), the bar asks once more 3 seconds after
that track's end in Spotify, and never more than that once per end; with more left (the DJ plays it on repeat) the bar plays it on.

On the right of the bar a device button shows the kind of device Spotify plays on (computer, phone, speaker, TV),
named in its label "Play on: <name>", as Spotify said with its last answer. Clicking it asks Spotify once for the DJ's
devices and lists them ("Play on"), the one it plays on checked; a device that takes no commands (some TVs and
speakers) is greyed, "takes no commands". Choosing another one moves the music there, playing or paused as it was, and
the bar shows it; with nothing playing it becomes the device the next play goes to (on the set screen also before
anything was played). With no device at all: "No Spotify app is open. Open Spotify on a device, then try again." A
device changed in Spotify meanwhile shows after the next question (focus back, the end of a track); while the app has
no focus the button is frozen with the rest of the bar.

Next to it a speaker button, labelled "Volume <n>%", opens a slider at Spotify's volume for that device. The app sends
the new volume when the DJ lets go, not while the DJ drags; refused, the slider goes back. On a device that sets its own
volume (many phones) the button is greyed, titled "This device sets its own volume"; as a phone shows no title, a tap
opens a note in its place: "This device sets its own volume. Change it on the device." A volume changed in Spotify
meanwhile shows after the next question, not while the DJ drags; while the app has no focus the button is frozen
with the rest of the bar.

A playlist can hold entries that are no Spotify track: a local file, an episode, or a track Spotify removed. Such a
playlist is read-only in the app (the DJ can copy it in Spotify to work on it), and every list of it shows those entries
at their own positions as greyed rows: a local file or an episode with its name, an empty entry as "Unavailable track".
They have no play, insert or remove button, no handle and no labels. Every row number and position the DJ sees is Spotify's, these
entries counted (2026-12-16).

**Mode Suggestions** shows matches from the pool (see Matching rules). On top: a multi-select label filter, a multi-select
key filter (the keys that match the selected track; none chosen shows them all, and another
selected track starts without one) and the sort order: newest added (default), newest release or closest BPM. Each match shows title, artist, key, BPM and labels,
and where there is room (not on a phone) when it was released, in a column under the heading
"Released": month and year ("Nov 2026") when it came out in the last twelve months, so new music stands out, otherwise
the year ("–" when unknown); the tooltip gives the date as precisely as the source does. A track without a key and BPM gets
no suggestions; a notice says whether it has not been looked up yet or was not found, and what Playlists still shows.
While key and BPM are being looked up, a line under the count says from how many of the DJ's tracks the matches come, and
the sidebar says so after its count ("· looking up", or "· goes on at 14:30" while the source asks to wait). Every night
Flowkey can read the library by itself and look up the new tracks.

**Mode Playlists:**

1. An alphabetical list of every playlist that contains the selected track, each with its name, the track's position
   and the track count.
2. Clicking a playlist shows the 2 tracks before and the 2 after the selected track, the selected track highlighted.
   "Show all" shows the whole playlist.
3. Every track shown has title, artist, key, BPM, labels and the year it was found ("–" when unknown), and a marker
   when it is already in the source playlist.
4. Every track has a play button and can become the candidate.
5. After an insert, the inserted track becomes the selected track and the same playlist stays open around it, so the DJ
   can take over a sequence from an earlier set track by track.

**Mode Search** finds any track of the DJ's library by the words of its title and artists, whatever its key and BPM: the
50 found last, with how many there are in all; without a query their newest finds. A track that is in the source
playlist already says "in set" (US12). An empty source playlist shows the same search in place of the matches, "Pick a
first track": the track the DJ clicks is inserted at once (US11).

**Moving a track.** The DJ drags it by its handle, or moves it with the arrow keys on the handle and Enter; Escape puts it back. The
new order shows at once and goes to Spotify (US13).

**BPM correction.** The BPM of a track (source playlist, suggestions, Search, an opened playlist, the selected track) is a
button. It opens a menu with "BPM ×2" and "BPM ½", or "Reset BPM (56)" (the provider's BPM) once corrected; an unknown BPM is
a dash, not a button. A corrected BPM carries a small marker wherever it shows (US10).

**Candidate and insert slots.** In the suggestions, an opened playlist and Search there is always at most one candidate.
The DJ makes a track the candidate by clicking it or playing it. While there is a candidate, the source playlist shows
two dashed rows, "+ Insert here: <title>", directly above and directly below the selected track. Clicking one inserts
the candidate at that spot. The lists on the right have no insert buttons.

Mockups: [`plans/archive/phase-1-interaction/mockups/`](plans/archive/phase-1-interaction/mockups/), and for the look, the sidebar, a new
playlist and a narrow screen [`plans/archive/ui-refresh/mockups/app.html`](plans/archive/ui-refresh/mockups/app.html).

## User stories

### US1 — Log in with Spotify

As a DJ I want to log in with my Spotify account, so the app can read and change my playlists. With about 1,500
playlists, I find one by typing part of its name (Enter opens the first hit); without typing I see the ones I opened
last.

```gherkin
Scenario: First login
  Given I am not logged in
  When I log in with Spotify and grant access
  Then I see my playlists
  And the initial indexing starts in the background
```

When Spotify no longer accepts the DJ's login (the DJ removed Flowkey's access in their Spotify account, or the login
has expired), the next screen that asks Spotify sends the DJ to the login screen, and so does opening the app while a
library read waits for their login. The DJ's labels and BPM corrections are kept; a library read that stopped for it
starts again when the DJ logs in.

### US2 — Define labels

As a DJ I want to define my own labels and link playlists to them, so the app shows how I classify each track — for
example my rhythms, which I keep in one playlist per rhythm per year. I find playlists by searching on name, tick
several (or select all hits) and link them to the label in one go.

```gherkin
Scenario: Define a label with a playlist
  Given I have a playlist "Flowing 2026"
  When I create the label "Flowing" and link "Flowing 2026" to it
  Then "Flowing" is available in the label filter
  And tracks in "Flowing 2026" show the label "Flowing"

Scenario: Several playlists feed one label
  Given the label "Flowing" is linked to "Flowing 2025" and "Flowing 2026"
  And "Track K" is only in "Flowing 2025"
  Then "Track K" shows the label "Flowing"

Scenario: Unlink a playlist
  Given "Track K" is only in "Flowing 2025"
  When I unlink "Flowing 2025" from "Flowing"
  Then "Track K" no longer shows the label "Flowing"
```

### US3 — Select a track

As a DJ I want to pick a track in the source playlist, so the active mode is about that track.

```gherkin
Scenario: Select a track
  Given I have opened the source playlist "Perjantaitanssit 42"
  When I select the track "Track A" (8A, 110 BPM)
  Then I see the key, BPM and labels of "Track A"
  And the active mode shows results for "Track A"

Scenario: Switch mode keeps the selection
  Given "Track A" is selected in mode "Suggestions"
  When I switch to mode "Playlists"
  Then I see the playlists that contain "Track A"
```

### US4 — Mode Suggestions

As a DJ I want to see tracks from my whole library (Liked songs and all my playlists) that fit harmonically and in tempo, with key, BPM and labels,
my most recent finds first.

```gherkin
Scenario: Only matches within the limits
  Given the selected track is 8A at 110 BPM
  Then the suggestions only contain tracks in 8A, 7A, 9A or 8B
  And only tracks between 100 and 120 BPM

Scenario: Only the keys I choose
  Given the selected track is 8A
  When I choose 9A in the key filter
  Then the suggestions only contain tracks in 9A
  And the key filter is empty again when I select another track

Scenario: Newest finds first
  Given "Track L" was found on 3 March 2026 and "Track M" on 12 October 2026
  And both match the selected track
  Then "Track M" is above "Track L"

Scenario: Sort by closest BPM
  Given the selected track is at 110 BPM
  And "Track L" is at 112 BPM and "Track M" at 117 BPM
  When I sort by closest BPM
  Then "Track L" is above "Track M"

Scenario: Sort by newest release
  Given "Track L" was released in 2019 and "Track M" in 2024
  When I sort by newest release
  Then "Track M" is above "Track L"

Scenario: A classic keeps the year it was found
  Given "Track N" was added to "Flowing 2023" in 2023 and to "Flowing 2026" in 2026
  Then "Track N" counts as found in 2023

Scenario: Suggestions come from my whole library
  Given "Track H" matches but is in none of my playlists and not in my Liked songs
  And "Track J" matches and is only in a playlist I follow
  Then "Track H" is not in the suggestions
  And "Track J" is in the suggestions

Scenario: Tracks already in the source playlist are hidden
  Given "Track B" is already in the source playlist
  Then "Track B" is not in the suggestions

Scenario: Tracks without key or BPM are excluded
  Given the BPM of "Track C" is unknown
  Then "Track C" is not in the suggestions
```

### US5 — Show and filter labels

As a DJ I want to see the labels of each suggestion, and limit suggestions to one or more labels.

```gherkin
Scenario: Label known
  Given "Track D" is in a label playlist of "Staccato"
  Then the suggestion "Track D" shows the label "Staccato"

Scenario: Track with two labels
  Given "Track G" is in a label playlist of "Flowing" and one of "Lyrisch"
  Then the suggestion "Track G" shows both labels

Scenario: No label without filter
  Given "Track F" is in no label playlist
  And no label filter is active
  Then "Track F" is in the suggestions without a label

Scenario: Filter on multiple labels
  When I select the labels "Flowing" and "Lyrisch" in the filter
  Then the suggestions only contain tracks with "Flowing" or "Lyrisch"
  And tracks without a label are hidden
```

### US6 — Mode Playlists

As a DJ I want to see which playlists — mostly earlier sets — contain the selected track and what surrounded it, so I
can reuse tracks that work well together.

```gherkin
Scenario: Playlists of a track, alphabetically
  Given "Track A" is in "Perjantaitanssit 12.9.2025", "Flowing" and "Favourites"
  When I select "Track A" in mode "Playlists"
  Then I see 3 playlists in this order: "Favourites", "Flowing", "Perjantaitanssit 12.9.2025"
  And each shows the position of "Track A" and its track count

Scenario: Open a playlist around the selected track
  Given "Track A" is at position 10 in "Perjantaitanssit 12.9.2025"
  When I open "Perjantaitanssit 12.9.2025"
  Then I see positions 8 to 12 with "Track A" highlighted
  And each track shows key, BPM, labels and the year it was found
  And tracks already in the source playlist are marked

Scenario: Show the whole playlist
  Given "Perjantaitanssit 12.9.2025" is open
  When I click "Show all"
  Then I see all tracks of "Perjantaitanssit 12.9.2025"

Scenario: Take over a sequence from an earlier set
  Given "Perjantaitanssit 12.9.2025" is open around "Track A"
  And "Track E" and "Track F" follow "Track A" there
  When I insert "Track E" below "Track A"
  Then "Track E" is the selected track
  And "Perjantaitanssit 12.9.2025" stays open around "Track E"
  When I insert "Track F" below "Track E"
  Then the source playlist contains "Track A", "Track E", "Track F" in that order

Scenario: Track only in the source playlist
  Given "Track J" is in no other playlist
  When I select "Track J" in mode "Playlists"
  Then I see the message that "Track J" is in no other playlist
```

### US7 — Control Spotify from the app

As a DJ I want to play any track in my Spotify app from Flowkey and skip through it, so I quickly hear whether it
fits, with the sound going through my usual setup.

```gherkin
Scenario: Play a track from the source playlist
  Given Spotify is active on my laptop
  And "Track A" is in my source playlist
  When I click play on "Track A" in the source playlist
  Then "Track A" plays in Spotify on my laptop
  And it plays as part of the source playlist, so my transitions follow
  And the player bar shows title, artist, elapsed time and duration

Scenario: Play a track of an opened playlist
  Given "Perjantaitanssit 12.9.2025" is open around "Track A"
  When I click play on "Track E" there
  Then "Track E" plays as part of "Perjantaitanssit 12.9.2025", so its transitions follow

Scenario: Play a suggestion
  When I click play on "Track D" in the suggestions
  Then "Track D" plays in Spotify on its own

Scenario: Progress is counted locally
  Given I started "Track D" in the app 30 seconds ago
  Then the player bar shows 0:30
  And the app has sent no request to Spotify since starting

Scenario: Seek with the progress bar
  Given "Track D" is playing
  When I click at 75% of the progress bar
  Then Spotify continues at 75% of "Track D"

Scenario: Skip forward
  Given "Track D" is playing at 1:20
  When I click "+10 s"
  Then Spotify continues at 1:30

Scenario: End of track
  Given "Track D" is playing
  When "Track D" reaches its end in the player bar
  Then the player bar turns grey and still shows "Track D"
  And it says neither that Spotify plays nor that it stopped
  And its play button shows "Play again from the start"
  And the app has sent no request to Spotify

Scenario: End of a track played in a playlist
  Given "Track A" is playing as part of the source playlist
  When "Track A" reaches its end in the player bar
  Then Spotify goes on with the next track of the source playlist
  And the player bar turns grey and still shows "Track A", as at the end of any track

Scenario: Play again after the end
  Given the player bar turned grey at the end of "Track A", played in the source playlist
  When I click "Play again from the start"
  Then "Track A" plays in Spotify from 0:00, as part of the source playlist

Scenario: Focus lost
  Given "Track D" is playing
  When the app loses focus
  Then the player bar turns grey and freezes

Scenario: Focus back
  Given the player bar is frozen
  When the app gets focus again
  Then the player bar says "Checking Spotify…" and asks Spotify once what plays
  And it shows that track playing or paused at Spotify's position
  But when Spotify plays nothing the player bar keeps its last track, stopped

Scenario: The playlist it plays from
  Given Spotify plays "Track A" from my playlist "Perjantaitanssit 12.12.2025"
  When the app gets focus again
  Then the player bar says "from Perjantaitanssit 12.12.2025" under the artist line
  And the source playlist I work in stays open
  When I click "from Perjantaitanssit 12.12.2025"
  Then "Perjantaitanssit 12.12.2025" opens as the source playlist with "Track A" selected

Scenario: A track not in the DJ's library
  Given Spotify plays "Sunday Bells" by "Ama Lindqvist", which is not in my library
  When the app gets focus again
  Then the player bar shows "Sunday Bells" and "Ama Lindqvist · Not in your library" instead of key and BPM
  And play, pause, −10, +10 and the progress bar work

Scenario: Add the playing track to my Liked songs
  Given Spotify plays "Sunday Bells", which is not in my library
  When I click the heart in the player bar
  Then "Sunday Bells" is in my Liked songs in Spotify and in my library
  And its key and BPM are looked up, so it can turn up in my matches
  But when my login is from before Flowkey asked for this, I am asked to log in once more

Scenario: Play on another device
  Given "Track A" is playing in Spotify on my laptop
  When I click the device button in the player bar
  Then I see my devices with my laptop checked, and my TV greyed as "takes no commands"
  When I choose my phone
  Then "Track A" plays on in Spotify on my phone, where it was
  And the device button says "Play on: <my phone's name>"

Scenario: Spotify open but idle
  Given Spotify is open on my laptop but has played nothing since it started
  When I click play on "Track A" in the source playlist
  Then "Track A" plays in Spotify on my laptop

Scenario: No active Spotify device
  Given Spotify is not open on any of my devices
  When I click play on "Track D"
  Then I see a message to open Spotify
  And a link that opens "Track D" in Spotify
```

### US8 — Insert and remove

As a DJ I want to insert tracks into the source playlist and remove them, with every change in Spotify right away, so
I can listen to the transition there immediately.

```gherkin
Scenario: Insert slots appear for a candidate
  Given "Track A" is at position 5 and is selected
  When I click play on "Track D" in the suggestions
  Then "Track D" is the candidate
  And the source playlist shows an insert slot directly above and below "Track A"

Scenario: Select a candidate without playing
  When I click on "Track E" in the suggestions
  Then "Track E" is the candidate
  And nothing starts playing

Scenario: Insert below the selected track
  Given "Track A" is at position 5 and is selected
  And "Track D" is the candidate
  When I click the insert slot below "Track A"
  Then "Track D" is at position 6 in the Spotify playlist without a manual sync
  And "Track D" is the selected track
  And there is no candidate and no insert slot
  And I see suggestions for "Track D"

Scenario: Insert above the selected track
  Given "Track A" is at position 5 and is selected
  And "Track D" is the candidate
  When I click the insert slot above "Track A"
  Then "Track D" is at position 5 and "Track A" at position 6

Scenario: Remove a track
  Given "Track D" is in the source playlist
  When I remove "Track D"
  Then "Track D" is no longer in the Spotify playlist
  And "Track D" can appear in the suggestions again

Scenario: Remove the selected track
  Given "Track D" is at position 6 and is selected
  When I remove "Track D"
  Then the track at position 5 is the selected track

Scenario: Spotify refuses a change
  Given Spotify refuses the change
  When I click an insert slot
  Then I see an error message
  And the source playlist in the app equals the Spotify playlist

Scenario: A playlist with a local file is read-only and shows it greyed
  Given "Perjantaitanssit 12.9.2025" holds a local file "Drum Circle" at position 3 in Spotify
  When I open "Perjantaitanssit 12.9.2025" as source playlist
  Then it says it is read-only because it holds a local file, an episode or a track Spotify removed
  And "Drum Circle" shows greyed as row 3, without play or remove buttons
  And the track after it is row 4, as in Spotify
```

### US9 — Sync

As a DJ I want changes I make in Spotify to come through by themselves, and to be able to refresh myself.

```gherkin
Scenario: Refresh the source playlist on return
  Given I removed "Track D" from the source playlist in Spotify
  When I switch back to the app
  Then the app compares the playlist's snapshot id and tracks with Spotify
  And "Track D" is no longer in the source playlist

Scenario: No change, no reload
  Given the source playlist did not change in Spotify
  When I switch back to the app
  Then the source playlist is not reloaded

Scenario: Refresh button on the source playlist
  When I click "Refresh" on the source playlist
  Then the source playlist equals the Spotify playlist

Scenario: Manual index refresh
  Given I added a track to "Flowing 2026" in Spotify, a label playlist of "Flowing"
  When I click "Refresh" in the sidebar
  Then the app shows the label "Flowing" for that track

Scenario: Nightly sync
  Given there are new tracks in my Liked songs
  When the nightly sync runs
  Then key and BPM are only fetched for tracks not yet in the index
```

### US10 — Correct a BPM

As a DJ I want to correct a BPM that is half or double the real one, so the app shows and matches the track at the
tempo I dance to. The correction is a factor on the recording (×2 or ½), not a new BPM, so it still holds when the
provider's BPM is fetched again; it is mine, other users keep the provider's BPM. It is not entering a BPM by hand
(not in v1): a track without a BPM has nothing to correct.

```gherkin
Scenario: A corrected track becomes a match
  Given "Track A" is selected at 8A and 120 BPM
  And "Track P" is in 8A at 61 BPM, half its real tempo
  Then "Track P" is no match
  When I double the BPM of "Track P"
  Then "Track P" is a match at 122 BPM, marked as corrected

Scenario: The selected track's corrected BPM sets the limits
  Given the selected track is at 224 BPM, double its real tempo
  When I halve its BPM
  Then its suggestions are between 102 and 122 BPM

Scenario: Back to the provider's BPM
  Given I doubled the BPM of "Track P" to 122
  When I take the correction away
  Then "Track P" shows 61 BPM without a marker

Scenario: The correction is on the BPM itself
  Given the source playlist shows "Track P" at 61 BPM
  When I click the BPM of "Track P"
  Then I see "BPM ×2" and "BPM ½"
```

### US11 — Create a playlist

As a DJ I want to start a new set in Flowkey, so I don't have to make the playlist in Spotify first.

```gherkin
Scenario: Create an empty playlist
  When I create the playlist "Friday 9.1.2027"
  Then "Friday 9.1.2027" is an empty playlist in Spotify
  And it is open as the source playlist
  And I can pick a first track from my library

Scenario: Pick the first track
  Given the source playlist is empty
  When I pick "Track A"
  Then "Track A" is at position 1 in the Spotify playlist
  And "Track A" is the selected track
```

### US12 — Search my library

As a DJ I want to find a track by its title or artist, also when it does not match by key or BPM.

```gherkin
Scenario: Search ignores key and BPM
  Given the selected track is 8A at 110 BPM
  And "Track P" by "Nomad Choir" is in my library, in 3B at 90 BPM
  When I search my library for "nomad track"
  Then I see "Track P"
  And I can make it the candidate

Scenario: A track that is in the source playlist already
  Given "Track B" is in the source playlist
  When I search my library for "Track B"
  Then "Track B" says it is in the source playlist
```

### US13 — Move a track

As a DJ I want to change the order of my set in Flowkey, with my other transitions intact.

```gherkin
Scenario: Move a track
  Given the source playlist holds "Track A", "Track B" and "Track C" in that order
  When I move "Track C" to position 1
  Then the Spotify playlist holds "Track C", "Track A" and "Track B" in that order
  And the selected track is still selected

Scenario: The playlist changed in Spotify meanwhile
  Given "Track B" was removed in Spotify after I opened the source playlist
  When I move "Track C" to position 1
  Then I see that the playlist changed and that I can try again
  And the source playlist in the app equals the Spotify playlist
```

## Matching rules

A track in the pool is a match when it passes every filter below. Labels are shown per match when the track is in one or
more label playlists.

**Sort order.** The DJ picks one; ties are broken by ascending absolute BPM difference, then artist, then title.
Recordings without the sorted date go last.

| Sort | Rule |
| --- | --- |
| Newest added (default) | Latest found on first. |
| Newest release | Latest release date first (as precise as the source gives it: year, month or day). |
| Closest BPM | Ascending absolute BPM difference, then latest found on first. |

| # | Filter | Rule |
| --- | --- | --- |
| 1 | Key | Camelot neighbours: same code, ±1 on the wheel (12 borders 1), or the same number with the other letter. For 8A: 8A, 7A, 9A, 8B. |
| 2 | BPM | Candidate BPM between selected −10 and +10 (absolute BPM, limits inclusive). Both as the DJ corrected them (US10). |
| 3 | Source | Candidate is in the pool: Liked songs or any of the DJ's playlists (followed and read-only ones too). |
| 4 | Not double | Candidate is not yet in the source playlist. |
| 5 | Label (optional) | When one or more labels are chosen: candidate has at least one of them. |

Tracks without key or BPM are never a match, and get no suggestions themselves.

**One reference per recording.** A recording that sits in the pool under several references (the same track as two
Spotify ids) is suggested once, with the reference the DJ liked last; if the DJ never liked it, the one most recently
added to a playlist; then the lowest id. "Found on" is not affected: it is the earliest add over everything.

## Data and sync

All matching runs on the local index; Spotify is only contacted for sync, playback and playlist changes. Key and BPM
are fetched once per recording and stored permanently.

**Three syncs**

| Sync | What | When | Direction |
| --- | --- | --- | --- |
| 1. Playlist index | All playlists, their tracks, key/BPM for new recordings | Nightly in the background, and via "Refresh" in the sidebar | Spotify → app |
| 2. Source playlist | The open source playlist, when its snapshot id or its tracks in order changed | When focus returns, and via the refresh button on the list | Spotify → app |
| 3. Playback | Play, pause, resume, seek | Only on an action in the app | App → Spotify |

A new playlist, an insert, a removal and a move go to Spotify directly, apart from these. Spotify's rate limit applies per app across all requests
(30-second window); sync 1 paces its requests and waits out `Retry-After` on a 429.

**What the index holds**

| Data | From | Scope |
| --- | --- | --- |
| Recording: own id, title, artist(s), duration, ISRC, release date (with precision) | Derived from the sources | Global |
| Source reference per recording: source (e.g. `spotify`) and the id in that source | Spotify | Global |
| Key (Camelot), BPM, origin per value, status (found / not found) | Key/BPM provider | Global, on the recording |
| Playlist: source, id in that source, name, snapshot id, owner | Spotify | Per user |
| Playlist items: source reference, position, added at | Spotify | Per user |
| Liked songs: source reference, added at | Spotify | Per user |
| Labels: name, order | User | Per user |
| Label playlists: which playlists feed which label | User | Per user |
| Found on per recording: the earliest added at over the DJ's playlists and Liked songs | Derived | Per user |
| BPM correction per recording: a factor of ×2 or ½ on the provider's BPM | User | Per user |

**Source-independent.** Spotify is the only source in v1, but the model does not depend on it. Key, BPM and matching
belong to the recording; playlists, playback and changes belong to a source. A playlist only holds tracks with a
reference in its own source, so suggestions for a Spotify playlist always have a Spotify id. ISRC is the key for
recognising the same recording across sources later.

**Steps of sync 1**

1. Fetch the user's playlists.
2. Skip playlists whose snapshot id did not change.
3. For changed playlists, fetch all items (with added at) and update the links and found on.
4. Collect recordings without key/BPM status, from now back into the past: the track added last, to any playlist or to
   Liked songs, goes first.
5. Ask the provider chain for key and BPM, in batches, within each provider's limits.
6. Store the result, "not found" included, so a recording is not asked for again.

**Provider chain.** Providers sit behind one interface (e.g. `AudioFeatureProvider`) and are tried in order:
candidates are AcousticBrainz (open dumps, via ISRC → MusicBrainz id), own analysis of a preview clip, FreqBlog,
ReccoBeats, GetSongBPM. Each provider tracks its own quota; when it runs out, the sync continues with the next one or
resumes the next night. The first indexing of about 10,000 tracks can take days to weeks on free tiers, so the app is
usable in the meantime with the tracks that already have key and BPM, and shows the progress.

## Constraints

| Topic | Requirement or limit |
| --- | --- |
| Spotify API | Audio features are closed to new apps; key/BPM always come from other providers. |
| Playlist contents | Since February 2026 the API only returns the items of playlists the DJ owns or collaborates on; followed playlists give metadata only. |
| Spotify development mode | The app is registered with a Premium account; at most 5 test users. |
| Playback | Remote control through the Web API player endpoints; the sound comes from the DJ's Spotify app, on the device the DJ chooses in the bar, at the volume the DJ sets there. Needs Premium and an open Spotify app on one of the DJ's devices: when none is active (an app that is open but has played nothing since it started), the app asks Spotify once for their devices and plays on the first that takes commands. A track played from a playlist (the source playlist or an opened one) plays as part of that playlist, so the next track and the DJ's transition follow; a suggestion plays on its own. Play after a pause goes on where Spotify paused, in its own context and queue (also an album or a playlist the app does not know). The app reads Spotify's player only at the DJ's moments (once when the window gets focus back, once when a track runs out on the bar's clock, at most once more for that end when Spotify is a few seconds behind, and their devices when the DJ opens the device menu), never on a timer. If the DJ pauses Spotify on another device while the app has focus, the player bar is wrong until their next action in the app or the next focus; accepted. |
| Changes made in Spotify | Spotify has no webhooks; the app compares the playlist's snapshot id, its tracks in order and its other entries (local files, episodes, removed tracks: their positions, kinds and names) when focus returns, on the refresh button, and right before every insert, removal or move: Spotify caches the snapshot id for up to a minute after a change and ignores it on a write. A playlist changed in Spotify meanwhile is reloaded and the change refused ("try again"). |
| Insert, remove and move | Only in playlists the DJ owns or collaborates on; every change goes to Spotify immediately. A playlist that holds a local file, an episode or a track Spotify removed is read and shown, those entries as greyed rows at their positions, but not changed from the app, for now (2026-12-16). Targeted changes only (insert one track at a position, remove one track, move one track), checked against Spotify's current tracks first; never replace the whole list, so the mix transitions of the other tracks stay. Removing by URI removes every occurrence: a duplicate track needs handling. |
| Multiple users | v1 has one user; the data model separates global recording data from user data. |
| Sources | Import, playback and changes behind one adapter per source, so other sources (streaming services, local files) can follow. |
| Device | Designed for a laptop first; everything works on a tablet and a phone too, with a finger (*On a narrow screen*). |
| Hosting | Own VPS with Docker; HTTPS required for the Spotify login. |

## Open questions

- [ ] Terms of FreqBlog and other providers: may key/BPM be stored permanently?
- [ ] Actual free limits per provider, and whether paying for the first download is acceptable.
- [ ] How well do providers match the DJ's (often niche) catalogue? Test with a sample of 100 tracks.
- [ ] Mix transitions: a test playlist with a few transitions, insert and remove a track via the API, check which
      transitions survive (phase 1 spike).

## Later

- Dragging a candidate to any spot in the source playlist; several consecutive tracks from an earlier set at once
- Entering key/BPM by hand for recordings without a match
- Live assistant: "this plays now, I want to go to label X, BPM up/down"
- Sync suggests linking a new playlist whose name starts with an existing label (e.g. "Flowing 2027"); the DJ confirms
- Label groups, for DJs who classify along several dimensions (rhythm, energy, genre)
- A found-on year per label playlist as a fallback, if added at turns out wrong for re-created playlists
- Half/double tempo as a match (a track at 60 matching one at 120 as it is, unlike US10, which corrects a wrong BPM),
  and a configurable BPM margin
- Bolder key changes as an extra choice beside the four keys that match now, e.g. two steps up the wheel for more energy
  (8A → 10A) or diagonal (8A → 9B)
- Other sources than Spotify (streaming services, local files); multiple users with their own Spotify client id, plus
  global and personal label ratings
