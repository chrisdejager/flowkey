# Key/BPM sources — research and plan (2026-12-27)

Desk research before the spike; the spike checks these numbers and the coverage on 100 of the DJ's tracks. Figures come
from the sources' own pages where they have one, else from developer projects that use them: marked *(unofficial)*.
Spotify's own audio features are closed to new apps; Spotify's daily budget (600 calls a day) is for reading the DJ's
library and is not touched by these lookups.

## What they offer for free

| Source | Gives | Finds a track by | Free limit | Tracks per request | Terms and catch |
| --- | --- | --- | --- | --- | --- |
| FreqBlog | key, BPM, more | artist and title, ISRC, Spotify id; bulk | **1,000 requests a month**; a bulk call is billed **per track** that returns data (a track it does not know is free), so about 1,000 tracks a month; 50 requests a minute; 2 bulk batches at once | 50 per bulk call (at most 10 newly queued for analysis per call on Free) | free plan: personal and hobby use only, no commercial use; paid from £9.99 a month for 15,000 (with a commercial licence) |
| GetSongBPM | key, BPM | artist and title (search) | **3,000 requests an hour**; above it the key is blocked for an hour | 1 | free, API key; a public link back to getsongbpm.com is mandatory, or the account can be suspended |
| Deezer | BPM only (0 when unknown) | ISRC | about 50 requests per 5 seconds *(unofficial)*; an overrun can come as an error object with HTTP 200 | 1 | no API key; no musical key at all |
| Songstats API | key, tempo (`/tracks/info`) | Songstats id, Spotify id, ISRC | enterprise only: access, limits and price by agreement (api@songstats.com); no free tier | — | not a free option |
| Which Key & BPM (Songstats' free site) | key, BPM, Camelot | artist and title, ISRC, a streaming link | 60 searches an hour per IP address | 1 | a web page, not an API: its terms would have to allow automated use |
| ReccoBeats | key, BPM | Spotify track id only | not published; 429 with `Retry-After` *(unofficial)* | 40; 41 or more is refused *(unofficial)* | no API key; free for personal and commercial use, no abuse *(unofficial)*; coverage has gaps; only for tracks with a Spotify reference |
| AcousticBrainz | key, BPM | MusicBrainz id | open dumps | — | left out: needs a MusicBrainz id, and frozen since 2022 |

So FreqBlog's bulk saves requests, not quota: 50 tracks in one call still count as 50 (1,000 tracks a month, not
50,000). The DJ's library (about 10,000 tracks) would take ten months on FreqBlog's free plan alone; GetSongBPM's 3,000
an hour would do it in an afternoon, if it knows their tracks.

## Plan

**Which sources.** Each source says which fields it finds a track by: artist and title, ISRC, or the track's reference
in one music service (ReccoBeats: a Spotify reference). Artist, title and ISRC belong to the recording; a service
reference is one of the recording's source references, and a source that needs one only gets the tracks that have a
reference in that service (asking ReccoBeats with another service's id makes no sense). So the flow stays generic when
other music sources follow. AcousticBrainz stays out (it needs a MusicBrainz id, and its data stops in 2022). The spike
tests ReccoBeats, GetSongBPM and Deezer; FreqBlog is out (2026-12-27: 1,000 tracks a month on the free plan
is too little to matter), kept below only as a fallback.

**One flow, a setting per source.** Every source is asked the same way; its setting says:
- what it gives (key, BPM or both) and the fields it finds a track by (artist and title, ISRC, or a reference in one
  music service);
- how many tracks one request may hold;
- its limits: requests per window (3,000 an hour, 50 a minute, 50 per 5 seconds) and a quota per month where it has one,
  counted per request or per track found;
- its place in the order, and whether it is on.

**Order of the tracks: from now back into the past.** Every track that has no key and BPM yet gets the date of the DJ's
last add of it, to any playlist or to Liked songs; the flow takes the next batch with the latest dates. This year's
sets and likes go before last year's, Liked songs and playlists mixed, each track once; a batch only holds tracks that
were not asked before, so nothing is asked twice.

**Order of the sources: the most per request first, the scarce one for the gaps.** Default, until the spike says
otherwise:
1. ReccoBeats for every track with a Spotify reference (free, 40 per request, key and BPM);
2. GetSongBPM for what is still missing (free, 3,000 an hour, key and BPM);
3. Deezer for a BPM still missing.

A track is "not found" only when every source has said no. A source that gives only part (Deezer: BPM) keeps that part,
and only what is missing goes on. A source out of room is skipped until it has room again; when none has room, lookups
wait and the header says until when.

The spike sets the final order: a source that is clearly more often right moves up, one that adds little goes. Only if
the free sources leave large gaps: FreqBlog as a fallback (one month of its cheapest paid plan, 15,000 tracks, fills the
DJ's whole library at once, after which its free plan covers their new tracks), and only with the maintainer's go-ahead.

## The spike
100 of the DJ's tracks, the latest the DJ added (Liked songs and playlists mixed), against ReccoBeats, GetSongBPM and
Deezer:
- found: per source and together, by each field a source takes;
- right: where sources disagree on key or BPM, and on about 20 tracks the maintainer or the DJ checks by ear;
- the real limits and the answers on an overrun;
- the terms: may the values be kept for good, and what the backlink and the non-commercial free plan mean for Flowkey.

## Sources
- [FreqBlog](https://freqblog.com/), [its changelog](https://freqblog.com/changelog.html),
  [FreqBlog vs GetSongBPM](https://freqblog.com/compare/freqblog-vs-getsongbpm/)
- [GetSongBPM — API for webmasters](https://getsongbpm.com/api)
- [Deezer API: ISRC lookup, BPM, limits](https://musicapi.com/blog/deezer-api-developers-endpoints-auth-integration-patterns)
- [ReccoBeats in developer projects](https://github.com/hadrienbbt/moodmusic/pull/5)
- [Songstats developer APIs](https://developers.stats.company/llms/developer-apis.txt),
  [Which Key & BPM](https://whichkeybpm.com/llms/whichkeybpm.txt)
- [Spotify audio features replacements in 2026](https://dev.to/birrings/spotifys-audiofeatures-api-died-in-2024-heres-what-i-built-to-replace-it-3dn3)
