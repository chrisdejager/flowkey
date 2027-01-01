# Closing review fixes — phase 2

Log of the fixes after the review of the whole phase (`git diff a11194a..39756fb`, approve with minor findings), with
the maintainer's answers of 2026-12-16 (`../00-status.md`, *Decisions*, last entry). Built in the git worktree
`../flowkey-slice` on `slice/closing-review` (`docs/debugging.md`, *A slice in a git worktree*).

## What changed

- **`ReadLibraryHandler`** (test first, `ReadLibraryHandlerTest::a_step_of_a_read_that_is_gone_ends_quietly`): a step
  whose read is gone (the purge of a fake user's data deleted the DJ's `sync_run` while its `ReadLibrary` was still
  queued) threw `UnknownLibraryRead`, which Messenger logged as an error. It now ends quietly with one info line,
  `library_read.gone` (`read`), and queues nothing. `docs/debugging.md` and `docs/architecture.md` name the line.
- **Test-data banner** (`web/src/app/app.ts`, `app.spec.ts` first): "Test data — this is a sample library.
  flowkey.example.com runs on your Spotify." instead of "Real Spotify connection coming soon."; `docs/design.md`,
  *Layout*, follows.
- **`spike/` removed**, with its two lines in `.gitignore` (`spike/.state/`, and `__pycache__/`, which only the spike's
  Python made). The findings stay in `../../phase-1-interaction/spike.md`, which now says where the scripts went
  (git history up to `39756fb`). Phase 1's approved gate docs keep naming `spike/`: they are the record of that phase.
  Code comments that cite "spike 1", "spike 2" cite the findings, not the folder, and stay.
- **`docs/architecture.md`** is the current architecture after phase 2: the intro; *Fit* (compose-deploy, `main` as
  an environment, previews per pull request, basic auth as below); the `AccessTokens` edge in the domain map, as Gate
  2's diagram has it; the `play` row (`playlistId`: one of the DJ's playlists, else `404 unknown_playlist`; the code
  does not check that the playlist holds the track, slice 5's known gap); the index `sync_run_user_queued`; *Debugging*
  (`compose-deploy logs flowkey <branch>`); *External* (the ssh key may only run `compose-deploy ssh`, the Spotify
  app); phase 2's one-way doors (7–10) and decisions (1–11); phase 1 decision 9 (the spike, removed) and 11 (deploy
  and basic auth since).
- **Basic auth**, `docs/deploy.md` (new *Basic auth* section, and step 4 of *Spotify, before `main` leaves the
  fakes*), the header comment of `compose.deploy.yml`, `docker/nginx/prod.conf`, `docs/external/README.md`: see below.
- **`docs/deploy.md` diagram**: the `worker` with its edges to `db` and the fake-source volume (as in
  `compose.deploy.yml`), and php and the worker to Spotify on `main` only.
- **`docs/external/README.md`**: `main`'s settings file `flowkey--main.env` (`FLOWKEY_SOURCE`, `FLOWKEY_COOKIE_SECURE`,
  `APP_SECRET`, `SPOTIFY_CLIENT_ID`, `SPOTIFY_REDIRECT_URI`, `TOKEN_ENCRYPTION_KEYS`, `TOKEN_ENCRYPTION_CURRENT_KEY_ID`:
  every variable the code reads that `main` sets; `DEFAULT_URI`, `MESSENGER_TRANSPORT_DSN` and `FAKE_PLAYER_ACTIVE_DEVICE`
  keep `api/.env`'s values) and the Spotify app in the dashboard; "Phase 1 has no other runtime secrets" is gone.
- `README.md` status, `docs/glossary.md` (*Fake source*, *Audio feature provider*), `fixtures/library-sample/README.md`
  ("Seven tracks": `extra-playlists.json` holds seven `track` items and three other entries).
- Not changed: the source playlist's "N tracks" counts every entry.

## Basic auth per environment

The maintainer wants it off on `main` and on for every preview. compose-deploy cannot do that today (checked in its source,
`fdee419`): `deploy` copies `$DEPLOY_CONFIG/htpasswd`, the repo's one file, into every instance it deploys, `main`
included, and the host nginx asks for a password whenever the instance's directory holds one (`bin/compose-deploy`;
its `docs/reference.md`, *Configuration per app*: "every preview and environment of the repo asks for a password").
The host name `flowkey` is a symlink to `flowkey--main`, so it gets the same file. Per-environment config is on
compose-deploy's own list as "maybe later" (its `CLAUDE.md`). `docs/plans/archive/environments/plan.md` item 10 said the same.

So the docs say what holds now (the htpasswd covers `main` too) and list the gap as step 4 before `main` leaves the
fakes; no server config was made up.

## Deviations from Gate 3

None: Gate 3 has nothing on a read that is gone.

## Proof

Full run on `2f8a0d0` (this log is the only commit after it), against `39756fb`: `make quality INFECTION_BASE=39756fb` green (PHPStan no errors,
PHPUnit 842 tests, CRAP all 640 methods below 10, Infection MSI 100% on `ReadLibraryHandler.php`, Behat 15 scenarios,
`fe-quality`: build, lint, 423 Vitest tests, Stryker with no mutants on the changed template line, Mermaid 21 diagrams
parse); `make e2e` 2 passed.
