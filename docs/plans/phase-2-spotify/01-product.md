# Product: phase 2 — Spotify

## Problem
"Flowkey works on the sample library, but my sets are in Spotify. I want to open my real Friday set, see which earlier
sets a track was in, play it, and drop a track in — and find it there in Spotify, with my transitions intact."

## Success metric
Hours to build one two-hour Friday set: the DJ's own estimate right after the first real set the DJ builds with Flowkey,
against the baseline of about 8 hours (phase 1 decision, 2026-11-23). Target about 4. Phase 2 has no key/BPM
suggestions yet, so the gain comes from mode Playlists, the player and inserting in place; phase 3 adds the rest.

## Announcement — the blog post before the feature
Flowkey now runs on your own Spotify library. Log in with Spotify, and Flowkey reads all your playlists and Liked
songs once — you see how far it is. Then open the set you are working on: click a track and see every earlier set it
was in, with what you played around it; play any track in your Spotify app with one click, and drop it in right above
or below. It is in your Spotify playlist at once, your mix transitions untouched. Change something in Spotify and
Flowkey picks it up when you come back. Key and BPM suggestions follow in the next update.

## Scope
**In:** logging in with Spotify (two people, each with their own account and their own playlists and labels); logging
out; the first reading of the DJ's library with a waiting screen and its progress; the screens of phase 1 on their real
library: opening a playlist, mode Playlists, labels, the player bar controlling their Spotify app, insert and remove in
their Spotify playlists, refresh on return and the refresh buttons; mode Suggestions stays, with a notice that key and
BPM come later; the test-data banner goes.

**Out (later):** key and BPM, so suggestions and BPM corrections (phase 3); reading the library by itself every night
(phase 3); privacy policy, end user terms, and disconnect with deletion within 5 days (a later phase); more than the
two of them (Spotify allows at most five); copying playlists to Liked songs.

## Behaviour rules
- Without logging in the DJ sees only the login screen. The DJ stays logged in on their laptop until the DJ logs out.
- Each of them sees only their own playlists, Liked songs, labels and BPM corrections.
- The first time the DJ logs in, Flowkey reads their whole library before the DJ can work; the waiting screen shows how
  many playlists are done. Closing the page does not stop it; coming back shows where it is.
- A change goes straight to Spotify. If the playlist changed in Spotify since the DJ last saw it, Flowkey does not make
  the change: it reloads the playlist and tells the DJ to try again.
- Removing a track removes that one spot, also when the track is in the playlist twice.
- "Refresh" in the header reads the DJ's library again, skipping playlists that did not change; the DJ can keep working
  meanwhile.
- If Spotify no longer accepts the DJ's login (the DJ removed access, or it expired), the DJ lands on the login screen;
  their labels and corrections are kept.
- Suggestions shows a notice instead of matches while tracks have no key and BPM; the tracks show "–" for key and BPM.

## Screens
- `mockups/login.html` — the login screen: what Flowkey is in one line, "Log in with Spotify", and the message when
  the DJ's Spotify account is not on the list of allowed testers.
- `mockups/first-sync.html` — the waiting screen of the first reading: playlists done of all, a progress bar, and that
  closing the page does not stop it.
- `mockups/set-without-key.html` — the set screen on the DJ's real library: no test-data banner, their name and "Log
  out" in the header, key and BPM "–", mode Suggestions with the notice.
- Unchanged from phase 1: `../phase-1-interaction/mockups/playlists.html` and `labels.html`, now on real data.
