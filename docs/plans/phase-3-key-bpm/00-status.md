# Status: phase 3 — Key and BPM

- Gate 1 — Product: APPROVED 2026-12-27
- Gate 2 — Architecture: APPROVED 2026-12-29
- Gate 3 — Program Design: APPROVED 2026-12-29
- Gate 4 — Slice plan: APPROVED 2026-12-29

Mode: autopilot (2026-12-29, all slices). One branch and draft pull request per slice
(`phase-3-key-bpm/01-lookup-step` … `07-nightly-read`), stacked where a slice depends on another; first a pull request
of the plan docs to `main` as their base. Never merged by an agent.

## Resume here
Slices 1 to 5 done (3 stacked on 2, 5 on 3, 4 on 5). Next, in autopilot (`04-slices.md`): slices 6 and 7, independent
of each other, stacked on slice 4. No stop for `main`'s settings: the maintainer sets them at the deploy after
every slice is merged (2026-12-29); slices 2 and 7 are proven locally and in CI.

## Slices
Plan per slice in `04-slices.md`; the log per slice in `slices/`.

- [x] 1. Lookups as their own step, on fakes — `slices/01-lookup-step.md`
- [x] 2. Key and BPM from Deezer previews — `slices/02-deezer-previews.md`
- [x] 3. From now back into the past — `slices/03-newest-first.md`
- [x] 4. A busy or failing source waits — `slices/04-source-waits.md`
- [x] 5. Found by artist and title — `slices/05-search.md`
- [ ] 6. The DJ sees the lookup — `slices/06-lookup-status.md`
- [ ] 7. The nightly read — `slices/07-nightly-read.md`

## Decisions
- 2026-12-27 (Gate 1 inputs): the success metric is the share of the DJ's library with key and BPM; production
  hardening (backups, Sentry, uptime alerts, privacy and deletion) moves to after this phase, out of phase 3; free
  key/BPM sources if at all possible, with a limiter that keeps each source's free share (some take many tracks per
  request); a spike on 100 of their tracks before Gate 2.
- 2026-12-27 (Gate 1 review): every key/BPM source has its own free limits, apart from Spotify's budget: one
  simple lookup flow for every source, with a setting per source (research and proposal: [sources.md](sources.md),
  designed at Gate 2). Lookups go from now back into the past, over playlists and Liked songs together (the DJ's last
  add of a track counts), each track once, in batches. Each source says which fields it finds a track by: artist and
  title, ISRC, or the track's reference in one music service (ReccoBeats: Spotify), so the flow stays generic; a source
  only gets tracks with the fields it needs. The spike tests ReccoBeats, GetSongBPM and Deezer; FreqBlog is out, its free
  plan (1,000 tracks a month) is too little (plan in
  [sources.md](sources.md)).
- 2026-12-30 (quality gates): every line of `web/src` is run by a Vitest test, a gate in `make fe-quality` like
  the one on `api/src`; only `web/src/main.ts` is left out. New dev dependency `@vitest/coverage-v8`: the coverage
  provider of the Vitest we already use, which `ng test --coverage` needs to measure lines at all.

- 2026-12-29 (after the spike): own analysis of the Deezer preview (Essentia) is the main key/BPM source, at their
  own risk: Deezer's terms do not clear it (non-commercial only, no local copy, no data mining on content); spike.md,
  *Open for Gate 2*. Their reading: Flowkey asks for a known list of tracks, not general data mining; for the DJ's own
  non-commercial use; it uses their content only indirectly, through its own analysis, with the preview only in memory
  and dropped at once, keeping no audio, only the key and BPM it derives. Not Deezer's permission: they can stop access,
  so the setting per source stays, for another source. Deezer's servers are not hammered: half of their limit (25 requests per 5 s),
  and a refusal is logged whole to see what they send.

- 2026-12-30 (after slice 5's review): a Deezer search hit must also have the same base title (Gate 2,
  decision 4 amended).

## Assumptions and open questions
- Open for the maintainer after the slice-1 review (`slices/01-lookup-step.md`, *Review*): a stall rule so a lookup stuck
  queued/running for ~10 minutes counts as idle; checking `FLOWKEY_AUDIO_SOURCES` when the instance starts instead of
  when the service is built (a typo now gives 500s on insert and remove); AGENTS.md's *Stack* section still names
  `ReadLibrary` as the one async message.
- The analyser runs for `main` alone (2026-12-31): `COMPOSE_PROFILES=analysis-flowkey--main` in the `.env` that all
  instances share, as the analyser's second profile holds the instance's name (`compose.deploy.yml`).
- From the spec, to be answered by the spike: may key/BPM from each source be kept for good; the real free limits; how
  well the sources know the DJ's (often niche) catalogue.

## Notes for a fresh session
- Phase 1 already built Suggestions, the matching rules, BPM corrections and a fake key/BPM source behind its own
  interface; phase 2 reads the DJ's real library. Phase 3 brings real key/BPM, the nightly reading and Suggestions on
  the DJ's library.
