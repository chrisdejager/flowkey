# Product: phase 3 — Key and BPM

## Problem
"Flowkey shows me every earlier set a track was in, but for the next track I still go through hundreds of tracks by
ear to find one that is in key and in tempo. On the sample library Suggestions showed me exactly those; I want that on
my own library, and I don't want to type in a key or BPM for thousands of tracks."

## Success metric
The share of the tracks in the DJ's library (Liked songs and every track in their playlists) that has a key and BPM,
four weeks after phase 3 runs on `flowkey.example.com`. Target: 80%. Measured from the index status in the header
("Index: 8,061 of 10,083 tracks with key/BPM"), read on the DJ's account on that day. Before Gate 2 a spike checks 100
of the DJ's tracks against the free sources: if it shows that 80% cannot be reached for free, this target changes before
Gate 2 is approved (reopening Gate 1).

The hours per Friday set (baseline about 8, phase 2's target about 4) stay the goal behind it; they are not this
phase's number, since they depend on more than key and BPM.

## Announcement — the blog post before the feature
Suggestions now work on your own library. Flowkey looks up the key and BPM of your tracks by itself, the tracks you
added most recently first, and you see in the header how many have them. Select a track in your set and Suggestions shows the tracks from
your whole library that fit: in key on the Camelot wheel and within 10 BPM, your most recent finds first, with their
labels. A BPM that is half or double? Correct it with ×2 or ½. Every night Flowkey reads your library again and looks
up the new tracks, so a track you liked yesterday is a suggestion today.

## Scope
**In:**
- Key and BPM for every track in the DJ's library, looked up by Flowkey in the background from free sources, and kept.
- The index status in the header counts them and says when lookups go on later.
- Suggestions on the DJ's real library: matches from the tracks that have a key and BPM so far; the phase 2 notice goes
  once any of their tracks has them. A selected track without a key and BPM says why: not looked up yet, or not found.
- BPM corrections (×2, ½) on the DJ's real tracks (built in phase 1, now on real values).
- Reading the DJ's library every night by itself, with lookups for the new tracks.

**Out (later):**
- Production hardening of the server (backups, error reporting such as Sentry, uptime alerts), privacy policy, end user
  terms and disconnect with deletion: after this phase (2026-12-27).
- Paid sources (2026-12-27: free if at all possible).
- Entering or changing a key or BPM by hand; a key that a source got wrong stays wrong for now.
- Asking again for a track that no source knew.
- Half/double tempo as a match, a BPM margin the DJ sets.

## Behaviour rules
- Free sources only. Every source has its own free limits (requests per hour or per month, tracks per request), apart
  from Spotify's daily budget, which lookups do not touch. Flowkey keeps each source's limits, asks for many tracks at
  once where a source allows it, and when one source's share is used up asks the next one, or goes on later by itself.
  The sources and their limits: [sources.md](sources.md).
- Lookups start by themselves after every reading of the DJ's library (the first one, "Refresh" and the nightly one),
  for tracks that have no key and BPM yet, from now back into the past: the track the DJ added last, to any playlist or
  to their Liked songs, goes first. So this year's sets and likes come before last year's, and a track the DJ put in a
  set last week comes early even if the DJ liked it years ago. Each track once, in batches.
- A key and BPM, once found, belong to the track and are kept; they are not looked up again. A track no source knows is
  marked as not found and not asked again.
- The two of them share what is looked up: a track in both libraries is looked up once. BPM corrections stay per person.
- The header shows "Index: 2,140 of 10,083 tracks with key/BPM", followed by "· looking up" while lookups run and
  "· goes on at 14:30" while every source's free share is used up (with the date when it is not today, as for reading);
  nothing after it once every track has been looked up.
- Suggestions come from the tracks with a key and BPM so far; while lookups are not done, a line under the match count
  says so ("From the 2,140 of 10,083 tracks with a key and BPM so far; more follow as they are looked up.").
- A selected track without a key and BPM gets no suggestions; in their place a notice says either that it has not been
  looked up yet, or that no source knows it. Playlists works for it as before.
- Every night (around 03:00 Finnish time) Flowkey reads the DJ's library by itself, skipping playlists that did not
  change, and looks up the new tracks. It counts towards the daily Spotify budget like any reading; the DJ does not see
  it unless the DJ is there while it runs.
- The DJ can keep working while lookups run; nothing waits for them.

## Screens
- `mockups/suggestions.html` — the set screen on the DJ's real library while lookups run: the index status in the
  header, key and BPM on the tracks that have them ("–" on the others), Suggestions with matches and the line under the
  count. Below it, mockup only: the header when today's lookups are used up and when all are done, a selected track not
  looked up yet, one that no source knows, and the notice before any track has a key and BPM.
- Unchanged: the login, the playlist picker, mode Playlists, labels, the player bar.
