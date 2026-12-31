# Spike: key and BPM sources (2026-12-28)

Throwaway code, outside the repo; the DJ's tracks stay out of it too (the repository is public), so this page holds
numbers and conclusions only. Plan: [sources.md](sources.md), *The spike*.

## Sample
150 of the DJ's tracks from `main` (2026-12-28): the 100 the DJ added last, to any playlist or to Liked songs (nearly
all on 25–26 December), and 50 picked at random from the rest (added 2017–2026). Mostly melodic house and techno, plus
world, ambient and ecstatic-dance tracks among the older ones.

## Results

| Source | Found | Newest 100 | Random 50 | Requests, time | Notes |
| --- | --- | --- | --- | --- | --- |
| ReccoBeats (by Spotify id) | 90 (60%) | 57 | 33 | 4 requests of up to 40, about 10 s | always key and BPM together; no limit hit, no rate headers; needs a `User-Agent`, the default one of a script is refused |
| Deezer (by ISRC) | 148 (99%) | 99 | 49 | 150 requests, no limit hit | BPM only on 8 (5%): useless for BPM; a 30-second preview for nearly all |
| Own analysis of the Deezer preview (Essentia) | 142 (95%) | — | — | about 1.5 s per track, download included | key and BPM; 8 tracks without a preview or failing |
| ReccoBeats, then own analysis for the rest | 143 (95%) | | | | own analysis covers 53 of the 60 that ReccoBeats lacks |
| GetSongBPM (by artist and title) | not tested | | | | the key the maintainer got (2026-12-28) is refused as "Invalid API Key, or inactive", and no activation mail came; its API documentation does return a key ("Key of a song", also in Open Key notation) |

**BPM: own analysis against ReccoBeats**, on the 89 tracks both have: 82 within 2 BPM (92%), 2 half or double, 5
further apart.
Essentia's faster BPM method (`degara`, 0.16 s per track instead of 0.48 s for `multifeature`) does as well: 81
within 2 BPM, 2 half or double, 6 further apart. With it, own analysis takes about 0.7 s per track, Deezer lookup and
download included: the DJ's 10,000 tracks in about 2 hours, one at a time.

**Key: own analysis against ReccoBeats**, on the same 89, in Camelot:

| Relation | Tracks |
| --- | --- |
| the same | 35 (39%) |
| ±1, the same letter (a neighbour, which matching allows) | 20 |
| the same number, the other letter (relative) | 4 |
| ±1 and the other letter (diagonal) | 17 |
| two or more steps apart | 13 (15%) |

So 85% lie within one step of each other, but only 39% agree exactly. The analysis profile hardly matters: six of
Essentia's key profiles (`edma`, `edmm`, `bgate`, `shaath`, `temperley`, `krumhansl`) give 20–36 exact matches; `edma`
and `shaath` do best. Where three profiles agree among themselves, the match with ReccoBeats is no better. ReccoBeats is
not the truth either (it looks like Spotify's old analysis of the whole track): which one is right needs an ear, or a
third source.

## Check against Spotify
the maintainer checks 15 tracks where own analysis and ReccoBeats are neither the same, neighbours nor relative (diagonal or
further apart) against the key the Spotify app shows, which they trust. So far (2026-12-28): of the first 3, own analysis matches Spotify on all 3,
ReccoBeats on none. So ReccoBeats is not Spotify's current analysis.

The maintainer then sent screenshots of another playlist in Spotify's mix mode (22 tracks, mostly Dutch pop, hip-hop and live
versions, not from the sample). Found on Deezer by artist and title and analysed the same way: 9 usable (12 not on
Deezer with a preview, 1 wrong match). Key against Spotify: 6 the same, 2 neighbours, 1 diagonal. BPM: 4 within 2,
2 half or double, 3 further apart; several were live versions on Spotify against a studio version on Deezer.
Together with the first 3: **own analysis gives Spotify's key on 9 of 12 tracks, and is within one step on the other
3**; its BPM is right in the house and techno of the DJ's sample (92% agree with ReccoBeats) and off more often in other
genres, where half or double is what their BPM correction (×2, ½) is for.

## What this means
- **BPM is solved for 95% of the sample**: ReccoBeats where it knows the track, own analysis of the preview for the
  rest; they agree on 92% of the tracks both know.
- **Key is the weak spot.** Both give a key for 95%, but they agree exactly on fewer than half. Before choosing, the maintainer
  checks about 15 tracks where they disagree (by ear or with a DJ tool they trust); GetSongBPM is the third opinion once
  its key is there.
- **Deezer is a preview source, not a BPM source.**

## Conclusion (2026-12-29)
Deezer's terms (below, *Open for Gate 2*) may not allow analysing its previews; **The maintainer chose own analysis anyway, at their own risk (2026-12-29).** Their reading: a known list of tracks, not general data mining; non-commercial; their content used only indirectly through own analysis, in memory, no audio kept. The maintainer finds the evidence enough. **Own analysis of the Deezer preview is the main source**: free, 95% of the DJ's sample, found by
ISRC (and by artist and title when the ISRC is not found), so it does not depend on Spotify, about 0.7 s per track
(their library in about 2 hours), and its key is closest to the one the DJ sees in Spotify. ReccoBeats adds almost
nothing next to it (1 track of 150) and its key is further from Spotify's; GetSongBPM, FreqBlog, Songstats and TIDAL are
not needed now. The lookup flow keeps a setting per source, so another source can be added later.

## Open for Gate 2
- Own analysis means a new dependency: Essentia (C++ with Python bindings, AGPL-3.0, so compatible with Flowkey's
  licence) in its own container or the worker, and about 4 hours of CPU for the DJ's 10,000 tracks.
- **Deezer's terms** (Terms of Use, last updated 27 October 2026; developer guidelines), read 2026-12-29: no clause
  names audio analysis, but several come close. Use is for "private, personal and non-commercial purpose(s)" only
  (III.1), and any change of use needs Deezer's prior approval (IV.6). The Developer may not "make any local copy of
  any Content" (III.4), and users reach sound recordings "only ... through the Deezer Widget" (III.3). Nor may Content
  be used with AI systems or "to carry out text or data mining on any Content" (III.8). The guidelines add: "Local
  Storage/Offline Storage of audio data is strictly forbidden." Analysing a preview in memory and keeping only key and
  BPM is not named, so it is a judgment call; a strict reading of III.8 and III.4 forbids it. Flowkey's licence offers
  commercial use (dual licensing), which does not fit "non-commercial" either. **Own analysis of Deezer previews is
  therefore not cleared**: the maintainer decides (ask Deezer in writing through developers.deezer.com/support, or choose
  another source). Sources: [terms](https://developers.deezer.com/termsofuse),
  [guidelines](https://developers.deezer.com/guidelines).
- ReccoBeats publishes no limits and no terms page was found; a 429 has not been seen.
