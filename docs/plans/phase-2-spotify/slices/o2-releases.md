# Follow-up slice O2 — Releases for others

Log of slice O2, the plan [10-followup-open-source.md](../10-followup-open-source.md) (approved by the maintainer on
2026-12-21, built in autopilot). Why: once Flowkey is public, someone on GitHub should be able to run a release of it
with their own Spotify app, by its version, without compose-deploy. Built in the git worktree `../flowkey-slice` on
`slice/o2-releases`, from `76b03c5` (O1 done).

## What changed

- **`release.yml`**: a new job `version-tags` (needs `images`, `packages: write`, the only job with it) runs
  `docker buildx imagetools create -t ghcr.io/<repo>-prod-<image>:<tag> ghcr.io/<repo>-prod-<image>:<sha>` for php and
  nginx, and writes both lines in the run's summary. It first checks that the tag is `vX.Y.Z` or
  `vX.Y.Z-<pre-release>`: the workflow's trigger `v*.*.*` also matches `v1.0.0+build`, and a docker tag allows no `+`.
  The file's header comment names the version tags.
- **README**: *Run it* is now *Run it locally* (unchanged), and a new short *Run your own*: plain `docker compose`
  with a release's `compose.deploy.yml` and its version-tagged images (or built from the tag), an HTTPS proxy of your
  own, your own Spotify app (Development Mode: up to 5 accounts, a daily quota per app), and a link to
  `docs/deploy.md`, *Running your own*. The opening and the *Licence* section are as O1 left them.
- **`docs/deploy.md`**:
  - *Running your own*, a new section at the end, in seven steps: the images (pulled by version once the GHCR
    packages are public, or built with `make preview-images` from a checkout of the tag and tagged with the version);
    a directory with that version's `compose.deploy.yml` and three files (`.env` for compose's `${…}`, a
    `compose.override.yml` with restart policies, the instance file `flowkey.env`); the start on fakes; HTTPS by a
    reverse proxy to `127.0.0.1:8090` (a Caddy example); Spotify (linking *Spotify, before `main` leaves the fakes*
    for the app, the tester list, the settings file and the token key, rather than repeating them); the read budget;
    a new version (dump first, then `DEPLOY_SHA`). Then *Changes of your own*: the AGPL's section 13 and
    `FLOWKEY_SOURCE_URL`.
  - *The release*: a new step 2, the version tags (from `v0.2.0` on: `v0.1.0` ran its own commit's `release.yml`,
    which had no such job); the old line that said version tags "come with open source" is replaced by one about the
    app showing no version of its own (the footer's link names the commit or the tag). The diagram has the new arrow
    `release.yml → GHCR`. The intro points at *Running your own*.
- **`compose.deploy.yml`**: comment only, in its header: the same file runs with plain `docker compose` on a server of
  your own (*Running your own*).
- **Docs consistency**: `architecture.md` (*Deploy*: the version tags and self-hosting, one sentence each),
  `glossary.md` (*Release*: the version tags), `docs/external/README.md` (the preview images' row: `release.yml` also
  tags them, `packages: write`).

## Decisions

- **A job of its own for the tags, not steps in `images`.** The check stays read-only (`packages: read`), and the only
  job with `packages: write` is the one that writes. `release` and `deploy` still need only `images`: a GitHub
  release and the demo do not depend on the image tags, so a failed tag (a GHCR hiccup, a tag with `+`) does not hold
  up the demo, and "Re-run failed jobs" runs only the tag job again. The cost is one more runner start, a few
  seconds. The plan said "the image job also runs"; the brief allowed a step after the check, and this is that, in a
  job after it.
- **No `latest` tag.** The plan asks for the version only. A self-hoster names a version in `DEPLOY_SHA`, which is
  also what the footer's source link points at; `latest` would make "what runs" depend on when it was pulled.
- **No override for ports.** `compose.deploy.yml` already publishes nginx on `127.0.0.1:${FLOWKEY_PREVIEW_PORT:-8090}`
  (for `make preview`; compose-deploy removes published ports on its server). With plain `docker compose` that is the
  port a reverse proxy on the same server reaches, and loopback only, so nothing is exposed without the proxy. The
  name says "preview", but renaming the variable would change the Makefile, `compose.deploy.yml` and the docs that
  name it: not worth it for a docs slice.
- **An override for restart policies.** In `compose.deploy.yml` only the worker has `restart: unless-stopped`; with
  plain `docker compose` nginx, php and db would stay down after a reboot. A four-line `compose.override.yml` in the
  self-hoster's directory fixes that without changing what compose-deploy runs.
- **`.env` sets `COMPOSE_FILE`, `COMPOSE_PROJECT_NAME`, `DEPLOY_CONFIG=.` and `DEPLOY_NAME=flowkey`.** Then plain
  `docker compose …` works in that directory with no flags, the project is not called `flowkey-preview` (the file's
  `name:`), and the instance file is `./flowkey.env`, so the existing two kinds of settings (compose's `.env` vs. the
  instance file in `env_file`) are the same for a self-hoster as on the maintainer's server. A self-hoster cannot put the
  instance settings in `.env`: compose reads that file only for interpolation, and `FLOWKEY_SOURCE`, `APP_SECRET` and
  the Spotify settings are not in `compose.deploy.yml`'s `environment:`.
- **The Spotify step links the existing text.** *Spotify, before `main` leaves the fakes* already has the app, the
  tester list, the settings file with how to make each secret, and the token key with its rotation; *Running your own*
  says what differs (your redirect URI, `./flowkey.env`) and lists the settings by name, so a reader sees what goes in
  without a second copy of the heredoc that could drift.
- **Images built by hand get the version as their tag** (`docker tag …:local …:v0.2.0`), not `DEPLOY_SHA=local`:
  then `FLOWKEY_COMMIT` is the version and the footer links that version's source, as the AGPL offer should. With
  `local` it would link only the repository.
- **The GHCR packages and the new repository: one sentence** ("Pulling them without a login needs the GHCR packages to
  be public"), as the brief asked; O3 owns that text.

## The by-hand self-host start

On the local images (`make preview-images` in this worktree: both `:local`, built from cache), in an empty directory
outside the repository, following *Running your own* step by step. Different from the docs, only because this machine
runs other Flowkey stacks: `COMPOSE_PROJECT_NAME=flowkey-selfhost-test` (not `flowkey`, the main dev stack's project),
`FLOWKEY_PREVIEW_PORT=8096` (8090 is the local preview), `compose.deploy.yml` copied from the worktree (the repository
is private and has no `v0.2.0` yet), and the images tagged `v0.2.0` from `:local` (step 1's `docker tag`) instead of
pulled. Afterwards: `docker compose down --volumes` and the test tags removed.

```bash
for image in php nginx; do
  docker tag ghcr.io/chrisdejager/flowkey-prod-$image:local ghcr.io/chrisdejager/flowkey-prod-$image:v0.2.0
done
cp ~/flowkey-slice/compose.deploy.yml .
# .env and compose.override.yml exactly as in step 2 (with the project name and port above)
docker compose up -d --wait
```

Result, each checked:

- **On fakes** (no `flowkey.env`): all four containers up, php, db and nginx healthy, `127.0.0.1:8096->80/tcp`;
  php, db and nginx have restart policy `unless-stopped` (the override applied). `GET /api/about` →
  `{"sourceUrl":"https://github.com/chrisdejager/flowkey","commit":"v0.2.0"}`. The fake login followed with a cookie
  jar ends on `/` with 200, and `GET /api/me` → `{"name":"Test DJ","testData":true,"demo":false}`.
- **HTTPS proxy**: the documented `Caddyfile` passes `caddy adapt` (`caddy:2-alpine`); the same block over plain HTTP
  (`http://localhost:8097`, no certificate here) proxies `/` (200) and `/api/about` to the instance.
- **Step 5, Spotify settings** (a `flowkey.env` as documented, a made-up Client ID, redirect URI
  `https://flowkey.example.org/api/auth/callback`), and `FLOWKEY_SOURCE_URL=https://github.com/example/flowkey-fork`
  added to `.env`; `docker compose up -d --wait` again: php logs `Fake data purged: 1 users, 1843 source references,
  1841 recordings.`; `GET /api/auth/login` → 302 to `https://accounts.spotify.com/authorize?client_id=selfhost-test-
  client-id&…&redirect_uri=https%3A%2F%2Fflowkey.example.org%2Fapi%2Fauth%2Fcallback&…`, with
  `Set-Cookie: PHPSESSID=…; path=/; secure; httponly; samesite=lax` (the instance file reached php; Spotify itself was
  not called); `TOKEN_ENCRYPTION_KEYS` reaches php as JSON without the quotes; `GET /api/about` → the fork's URL.
- **Step 7**: `docker compose run --rm -T dump > flowkey-<date>.dump` → exit 0, a `PGDMP` file of 39 KB. Then
  `DEPLOY_SHA=v0.2.1` (the same images under a second tag) and `docker compose up -d --wait`: `GET /api/about` →
  commit `v0.2.1`; php's migrations "Already at the latest version".
- Not run here: `docker compose pull` and `curl` of `compose.deploy.yml` from GitHub (the packages are private and
  `v0.2.0` does not exist yet), and step 1's `git clone` (the build itself is `make preview-images`, run above).

## Tests

- **`release.yml`**: actionlint 1.7.12 (`docker run --rm -v "$PWD:/repo" -w /repo rhysd/actionlint:latest -no-color`)
  on all workflows: nothing in `release.yml`. One finding, older than this slice and left as it is:
  `prod-images.yml:62`, shellcheck SC2086 (info) on `$target` unquoted in `docker buildx build "docker/$image" $target
  …`, where the word splitting is on purpose (`--target prod`, or nothing). The tag check's regex was tried in bash:
  `v0.2.0` and `v1.10.3-rc.1` pass, `v1.0.0+build`, `v1.2` and `v0.2.0x` do not. The version tags themselves are
  proven by the next release, `v0.2.0` (the plan's *Tests*).
- **Docs**: `make docs-check`: 21 diagrams parse (the changed one in `deploy.md` included).
- No app code changed, so no PHPUnit, Vitest, Stryker or `make e2e` change.

## Deviations from Gate 3

- The version tags are a job of their own after the check, not steps in the `images` job (*Decisions*).
- Added beyond the plan's list: the `compose.override.yml` with restart policies in the self-hosting steps, the tag
  format check, and the `compose.deploy.yml` header line; `docs/external/README.md`'s row updated.

## Noticed, not changed

- `FLOWKEY_PREVIEW_PORT` is the port a self-hoster's proxy uses too; the name is about `make preview`. Renaming it
  would touch the Makefile, `compose.deploy.yml` and the docs.

## Proof

- Fast checks: actionlint and the tag regex (*Tests*), `make docs-check` (21 diagrams parse), the by-hand self-host
  start (above).
- Full run on `e1f6098` (base `claude/modest-davinci-uerrrt`): `make quality` green: PHPStan max no errors, PHPUnit
  1050 tests (11,932 assertions), CRAP all 801 methods below 10, Infection nothing to mutate (no PHP changed), Behat
  15 scenarios (67 steps), `make fe-quality` (strict build, lint, Vitest 470, Stryker nothing to mutate), Mermaid 21
  diagrams parse. No `make e2e`: no app code changed. Reported, not failing: none.
