# Status: phase 3 — Key and BPM

- Gate 1 — Product: APPROVED 2026-12-27
- Gate 2 — Architecture: pending (after the spike)
- Gate 3 — Program Design: pending
- Gate 4 — Slice plan: pending

Mode: not chosen yet (Gate 4).

## Resume here
The spike is half done ([spike.md](spike.md)): ReccoBeats 60%, own analysis of the Deezer preview 95%, BPM agrees on 92%,
key exactly on 39%. Open: Chris's ear check of about 15 tracks where the keys disagree, and GetSongBPM once its API key
is there (Chris signs up). Then the conclusion in `spike.md`, and Gate 2.

## Slices
Plan per slice in `04-slices.md` (Gate 4); the log per slice in `slices/`.

## Decisions
- 2026-12-27 (Chris, Gate 1 inputs): the success metric is the share of her library with key and BPM; production
  hardening (backups, Sentry, uptime alerts, privacy and deletion) moves to after this phase, out of phase 3; free
  key/BPM sources if at all possible, with a limiter that keeps each source's free share (some take many tracks per
  request); a spike on 100 of her tracks before Gate 2.
- 2026-12-27 (Chris, Gate 1 review): every key/BPM source has its own free limits, apart from Spotify's budget: one
  simple lookup flow for every source, with a setting per source (research and proposal: [sources.md](sources.md),
  designed at Gate 2). Lookups go from now back into the past, over playlists and Liked songs together (her last add
  of a track counts), each track once, in batches. Each source says which fields it finds a track by: artist and
  title, ISRC, or the track's reference in one music service (ReccoBeats: Spotify), so the flow stays generic; a source
  only gets tracks with the fields it needs. The spike tests ReccoBeats, GetSongBPM and Deezer; FreqBlog is out, its free
  plan (1,000 tracks a month) is too little (plan in
  [sources.md](sources.md)).
- 2026-12-30 (Chris, quality gates): every line of `web/src` is run by a Vitest test, a gate in `make fe-quality` like
  the one on `api/src`; only `web/src/main.ts` is left out. New dev dependency `@vitest/coverage-v8`: the coverage
  provider of the Vitest we already use, which `ng test --coverage` needs to measure lines at all.

## Assumptions and open questions
- From the spec, to be answered by the spike: may key/BPM from each source be kept for good; the real free limits; how
  well the sources know her (often niche) catalogue.

## Notes for a fresh session
- Phase 1 already built Suggestions, the matching rules, BPM corrections and a fake key/BPM source behind its own
  interface; phase 2 reads her real library. Phase 3 brings real key/BPM, the nightly reading and Suggestions on her
  library.
