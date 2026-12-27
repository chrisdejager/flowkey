# Key/BPM sources — what they offer for free (research, 2026-12-27)

Desk research before the spike; the spike checks these numbers and the coverage on 100 of her tracks. Most figures come
from the sources' own pages where they have one, else from developer projects that use them: marked *(unofficial)*.
Spotify's own audio features are closed to new apps; Spotify's daily budget (600 calls a day) is for reading her
library and is not touched by these lookups.

| Source | Gives | Finds a track by | Free limit | Tracks per request | Terms and catch |
| --- | --- | --- | --- | --- | --- |
| ReccoBeats | key, tempo (and other features) | Spotify track id | not published; answers 429 with `Retry-After` *(unofficial)* | up to 40; 41 or more is refused *(unofficial)* | no API key; free for personal and commercial use, no abuse *(unofficial)*; coverage has gaps |
| GetSongBPM | key, tempo | artist and title (search) | 3,000 requests per hour; above it the key is blocked for an hour | 1 | free, API key; a public link back to getsongbpm.com is mandatory, or the account can be suspended |
| Deezer | tempo only (0 when unknown); a 30-second preview | ISRC | about 50 requests per 5 seconds *(unofficial)*; an overrun can come as an error object with HTTP 200 | 1 | no API key; no key (musical) at all |
| Own analysis of the Deezer preview | key, tempo | ISRC → preview | Deezer's limit, and the server's CPU | 1 | no third-party database; a 30-second clip; needs an analysis library (e.g. Essentia): a new dependency |
| FreqBlog | key, tempo, more | artist and title, bulk | 1,000 requests a month | bulk | too small for her library (10,000 tracks), possible as a last resort |
| Sonovault | key, tempo | artist and title | 1,000 requests a month | 1 | as FreqBlog |
| AcousticBrainz | key, tempo | MusicBrainz id (via ISRC) | open dumps | — | frozen since 2022: nothing for newer tracks |

Open for the spike: whether ReccoBeats and GetSongBPM know her (often niche) tracks, how often they agree, whether their
terms allow keeping the values for good, and how close a 30-second analysis comes.

## Proposal: one lookup flow, a setting per source

Every source is asked the same way; what differs is its setting:

- what it gives (key, BPM or both) and how it finds a track (Spotify id, ISRC, or artist and title);
- how many tracks one request may hold;
- its limits: requests per window (3,000 an hour, 50 per 5 seconds) and, where it has one, a quota per day or month;
- whether it is on (an instance turns sources on through its environment, as the demo's schedule is).

The flow takes the next batch of tracks without a key and BPM in her order (newest first, `01-product.md`), asks the
first source that is on and has room in its limits, keeps what it found, and hands the rest to the next source. A
source that is out of room is skipped until it has room again; when none has room, the lookups wait, and the header
says until when. A track is "not found" only when every source has said no; a source that gives only part (Deezer: BPM
only) keeps that part, and the next source is asked for what is missing.

First order to try, cheapest per track first: ReccoBeats (40 tracks per request, by Spotify id), then GetSongBPM (one
per request, 3,000 an hour), then Deezer for a missing BPM. At those limits her 10,000 tracks take hours, not weeks, if
the coverage is there; the spike says whether it is. Own analysis and the monthly-quota sources come in only if the
spike shows gaps that matter.

## Sources
- [GetSongBPM — API for webmasters](https://getsongbpm.com/api)
- [ReccoBeats in developer projects: batch of 40, 429 with Retry-After](https://github.com/hadrienbbt/moodmusic/pull/5),
  [coverage gaps](https://github.com/Cd1s/EngineX-OS/issues/121)
- [Deezer API: ISRC lookup, BPM, limits](https://musicapi.com/blog/deezer-api-developers-endpoints-auth-integration-patterns)
- [Spotify audio features replacements in 2026](https://dev.to/birrings/spotifys-audiofeatures-api-died-in-2024-heres-what-i-built-to-replace-it-3dn3)
- [FreqBlog](https://freqblog.com/), [Sonovault](https://sonovault.now/bpm-key-api)
