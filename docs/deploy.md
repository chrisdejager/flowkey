# Deploy: main, the demo and the pull-request previews

Flowkey runs on the VPS through [compose-deploy](https://github.com/chrisdejager/compose-deploy). `main` is an
**environment**: it is what she uses, at `https://flowkey.example.com`, dumped before every deploy and never
removed by cleanup. The **demo** is a second environment, with no git branch behind it: a public demo on fakes at
`https://demo-flowkey.example.com`, with the made-up library, reset every night and deployed from the latest
**release**, a tag `vX.Y.Z` (*The demo* and *The release* below). A pull
request with the label `preview` gets a **preview** at `https://flowkey--<branch>-preview.example.com` (*A preview
on request* below). None of them asks for a password (*No basic auth* below). A branch or pull request without the
label builds nothing. Nothing is built on the server. How compose-deploy works (sockets, environments, dumps) is in its
README; this page holds only what is flowkey's own. Running Flowkey on a server of your
own, with plain `docker compose`: *Running your own* below.

```mermaid
flowchart LR
    push([push to main,<br/>or a pull request<br/>with the label preview]) --> ci[prod-images.yml<br/>build job]
    ci -- "flowkey-prod-php:&lt;sha&gt;<br/>flowkey-prod-nginx:&lt;sha&gt;<br/>flowkey-prod-analyser:&lt;sha&gt;" --> ghcr[(GHCR)]
    ci --> job[deploy job<br/>compose-deploy workflow]
    job -- "ssh: compose-deploy deploy flowkey &lt;branch&gt; &lt;sha&gt;<br/>+ compose.deploy.yml" --> server
    tag([tag vX.Y.Z]) --> rel[release.yml]
    rel -. "the commit's images built?" .-> ghcr
    rel -- "flowkey-prod-php:vX.Y.Z<br/>flowkey-prod-nginx:vX.Y.Z<br/>flowkey-prod-analyser:vX.Y.Z<br/>(the same images, a second tag)" --> ghcr
    rel -- "GitHub release,<br/>generated notes" --> releases([releases page])
    rel -- "ssh: compose-deploy deploy flowkey demo &lt;sha&gt;<br/>+ compose.deploy.yml" --> server
    subgraph server[VPS]
        host["host nginx: one server block<br/>flowkey.example.com<br/>demo-flowkey.example.com<br/>flowkey--branch-preview.example.com"] -- "unix socket<br/>(flowkey: a symlink to flowkey--main,<br/>demo-flowkey: to flowkey--demo)" --> nginx
        nginx[nginx<br/>built app + /api] --> php[php<br/>PHP-FPM, prod]
        php --> db[(db)]
        php --> vol[(fake-source volume)]
        worker["worker<br/>messenger:consume library_reads audio_lookups scheduler_demo<br/>(on the demo: its reset at 04:00 Finnish time)"] --> db
        worker --> vol
        worker -- "preview bytes" --> analyser[analyser<br/>main only: profile analysis]
        db -. "pg_dump before each deploy of main or the demo" .-> dumps[(/var/apps/deploy-backups/<br/>flowkey--main/, flowkey--demo/)]
    end
    ghcr -. pull .-> server
    php -- "main only" --> spotify[(Spotify Web API<br/>and accounts service)]
    worker -- "main only" --> spotify
    worker -- "main only: deezer_preview" --> deezer[(Deezer public API)]
    dj([DJ]) -- HTTPS --> host
    job -. "commit status 'deploy'<br/>with the URL" .-> pr([pull request])
```

## What runs

- **Images** (`.github/workflows/prod-images.yml`, on a push to `main` and on a pull request with the label
  `preview`): `docker/php/Dockerfile` target `prod` (the app with `composer install --no-dev`, the fixtures, an
  entrypoint) and
  `docker/nginx/Dockerfile` (the Angular build plus `docker/nginx/prod.conf`). Both get the repo as the extra build
  context `app`, so the php image has one Dockerfile for dev and prod. The third, `docker/analyser/Dockerfile` (Python
  with Essentia: the key and BPM of a preview's bytes), is built for every commit too, as `compose.deploy.yml` names it
  by the commit, though only `main` runs it. Tag: the commit sha; for a pull request its head commit.
- **`compose.deploy.yml`**: nginx, php, the `worker` (the same php image running `messenger:consume library_reads
  audio_lookups scheduler_demo`: it reads a library after a login or "Refresh", then looks up the key and BPM of the
  new tracks in steps of its own, and runs the scheduled tasks of symfony/scheduler, so far the schedule `demo`, empty
  unless `FLOWKEY_DEMO=true`; it restarts every hour, and at a stop finishes the step of a read or lookup it is on,
  waiting up to 120 s for it), db and two volumes (database, fake source state), and the `analyser` (profile
  `analysis`: it starts only where compose sees `COMPOSE_PROFILES=analysis`, meant for `main`, *Key and BPM on `main`*
  below; no port, no volume, at most 384 MB). It is the only file the server gets.
  The worker alone sets `SPOTIFY_CALL_INTERVAL_MS` (the least time between two calls to Spotify, `CallPacer`):
  `${SPOTIFY_CALL_INTERVAL_MS:-1000}`, so it can be tuned in the repo's one `.env` below without a commit (a redeploy
  picks it up); in an instance file it has no effect, as `environment:` overrides `env_file`. php keeps 0 from
  `api/.env`. On fakes the worker also takes `FAKE_SOURCE_CALL_INTERVAL_MS` (the fake source's pace for a read, default
  0; `make e2e` sets 1000), the same way. php and the worker both take `SPOTIFY_READ_CEILING` (`CallBudget`: a library
  read calls Spotify only while all calls of the last 24 hours stay under it, so the rest of the daily quota stays free
  for her actions): `${SPOTIFY_READ_CEILING:-600}`, and `SPOTIFY_READ_RESUME_MARGIN` (a read waiting for that budget
  goes on once there is room for this many calls, 1 up to the ceiling): `${SPOTIFY_READ_RESUME_MARGIN:-50}`, both
  tunable in the repo's one `.env` the same way. The worker's reads
  use it, and php's `flowkey:library:read`; set it in the shared `.env`, so both get the same value (previews too: on
  fakes it only matters with `flowkey:read-budget:fill`). How to read the real quota from the log:
  `docs/debugging.md`, *The daily budget*.
- **The source link** (AGPL-3.0, section 13: whoever uses Flowkey over the network is offered its source): every
  screen links "Source code" (in the sidebar, and under the login screen) to `<FLOWKEY_SOURCE_URL>/tree/<FLOWKEY_COMMIT>` (`GET /api/about`, no login).
  `compose.deploy.yml` gives php and the worker `FLOWKEY_COMMIT: ${DEPLOY_SHA:-local}`, so every deploy links exactly
  the commit it runs (a release tag works the same); `local` (the local prod build, the dev stack) links the repository
  itself. `FLOWKEY_SOURCE_URL` defaults to `https://github.com/chrisdejager/flowkey`; a fork that runs its own changes
  sets its own repository in the repo's one `.env` (`${FLOWKEY_SOURCE_URL}`; in an instance file it has no effect, as
  `environment:` overrides `env_file`).
- **Settings**, two kinds (compose-deploy's `docs/reference.md`, *Configuration per app*):
  - `/var/apps/deploy-config/flowkey/.env`: the repo's one `.env`, shared by `main`, the demo and every preview, passed with
    `--env-file`, so `compose.deploy.yml` can use its values (`${DB_PASSWORD}`, `${SPOTIFY_CALL_INTERVAL_MS}`,
    `${SPOTIFY_READ_CEILING}`). Only what
    is the same everywhere.
  - `/var/apps/deploy-config/flowkey/<instance>.env` (`${DEPLOY_CONFIG}/${DEPLOY_NAME}.env`, e.g. `flowkey--main.env`):
    optional, loaded into php and the worker (`env_file`, `required: false`). Only `main` and the demo have one, so
    every preview runs on fakes as it is. The key/BPM sources (`FLOWKEY_AUDIO_SOURCES`) are `fake` from `api/.env`
    everywhere; the fake one counts only with `FLOWKEY_SOURCE=fake`, so `main` on Spotify looks up nothing until its
    file names a real source (*Key and BPM on `main`* below). `main`'s holds `FLOWKEY_SOURCE` (`fake` when unset: the fake source and the fake login "Test DJ"),
    `FLOWKEY_COOKIE_SECURE=true` (the session and remember-me cookies only travel over HTTPS; the host nginx does
    HTTPS and sets `X-Forwarded-Proto`, which Symfony is not told to trust, so this setting decides) and `APP_SECRET`
    (signs the remember-me cookie: `openssl rand -hex 16`; on fakes the entrypoint makes a random one when it is empty,
    so every restart logs everyone out; any other source refuses to start without it), and the Spotify settings:
    `SPOTIFY_CLIENT_ID` and `SPOTIFY_REDIRECT_URI` (the app in Spotify's dashboard), `TOKEN_ENCRYPTION_KEYS` and
    `TOKEN_ENCRYPTION_CURRENT_KEY_ID` (the keys that seal her Spotify tokens in the database); *Spotify, before `main`
    leaves the fakes* below. Off fakes the entrypoint refuses to start without any of these. The demo's holds
    `FLOWKEY_DEMO=true` (the demo banner and the nightly reset), `FLOWKEY_COOKIE_SECURE=true` and a fixed `APP_SECRET`
    (*The demo* below). Locally neither file
    exists: the defaults of `api/.env` in the image (fakes, plain HTTP, a fixed token key for the fake source's fake
    tokens).
- **Start of php** (`docker/php/prod-entrypoint.sh`): migrations; then, on fakes, the first time only (no
  `var/fake-source/state.json` in its volume yet), the fake source seeded with the made-up library
  (`flowkey:fake-source:seed`, made in PHP from a fixed seed: the same library on every preview) and read for Test DJ
  in the foreground (`flowkey:fake-source:read-for-test-dj`, a few seconds, before php-fpm starts), so the demo login
  lands in a library that is ready (a failed read logs one line and php starts anyway: the demo login then reads it); on any other source `flowkey:fake-data:purge`, every start: it removes whatever
  the fake source left (users who only logged in on fakes with all their rows, the fake references, recordings no
  source knows any more), so the fixtures never mix with her library; a no-op once it is gone. Every later read is
  the worker's ("Refresh"). So her inserts, removes and moves survive a redeploy; removing the preview resets them.
- **Before a deploy of `main`**, compose-deploy dumps the database with the `dump` service in `compose.deploy.yml`
  (`pg_dump -Fc`) to
  `/var/apps/deploy-backups/flowkey--main/`; a failed dump stops the deploy. Her labels are real work, so this is the
  safety net for a migration that goes wrong. Restore and a daily dump come later. The demo is an environment too, so
  it is dumped the same way (`flowkey--demo/`), though nothing in it needs keeping.
- **The URL on the pull request**: the commit status `deploy`, which is why the deploy job in `prod-images.yml` has
  `statuses: write`.
- **Closing a pull request**, or taking its label off, removes its preview, volumes included. `main` and the demo are
  kept: an environment is only removed by `compose-deploy remove flowkey <main|demo>` on the server.

## A preview on request

Put the label `preview` on the pull request: in GitHub under *Labels*, or

```bash
gh pr edit <number> --add-label preview       # build and deploy; the link is the commit status `deploy`
gh pr edit <number> --remove-label preview    # remove the preview, its volumes included
```

While the label is on, each push to the pull request updates the preview. Of stacked pull requests the last one holds
the work of all of them, so one preview is usually enough.

Why on request (2026-12-27): every pull request used to get one, each with its own nginx, php, worker and
database. Flowkey shares the VPS (2 GB) with another project, whose ten stacked pull requests ran it out of memory, `main`
with it.

## Once: server and repository

The server setup is compose-deploy's README (*Server setup*, *SSH key for GitHub*, *Environments*); the VPS's settings
are in `/etc/compose-deploy.env` on the server, the per-repo files under `/var/apps/deploy-config/`. Other projects run
on the same server with the same key. For this repository:

```bash
gh variable set DEPLOY_SSH_HOST        -R chrisdejager/flowkey --body 'deploy@<server>'
gh variable set DEPLOY_SSH_KNOWN_HOSTS -R chrisdejager/flowkey --body "$(ssh-keyscan -t ed25519 <server> 2>/dev/null)"
gh secret   set DEPLOY_SSH_KEY         -R chrisdejager/flowkey < deploy_key
```

And once, the label:

```bash
gh label create preview -R chrisdejager/flowkey --description 'Deploy a preview of this pull request'
```

Until `DEPLOY_SSH_HOST` is set, `prod-images.yml` builds and pushes the images and skips the deploy, and
`release.yml` makes the release and skips the demo's deploy.

On the server, `main` as the environment `flowkey`, and the demo as the environment `demo-flowkey` (*The demo*
below). How to dump is not set here: it is the `dump` service in `compose.deploy.yml`.

```bash
printf 'main flowkey\ndemo demo-flowkey\n' > /var/apps/deploy-config/flowkey/environments
```

The shared `.env` may stay empty. `DB_PASSWORD` may be set there (the database is only reachable inside the preview's
network anyway), with two catches: PostgreSQL reads it only when it creates an
empty database, so a preview that already exists keeps its old password and must be removed (`compose-deploy remove`) to
pick it up; and it goes unescaped into `DATABASE_URL`, so use letters and digits only.

### No basic auth

The maintainer's choice (2026-12-21, plan F8–F9): `main`, the demo and every preview are public. The previews and the demo run
on fakes, where anyone gets in as "Test DJ" on a made-up library; `main` has the Spotify login and Spotify's tester
list as the way in. compose-deploy has one `htpasswd` per repo (its `docs/reference.md`, *Configuration per app*), so a
password for the previews would have been asked on the demo too. When `/var/apps/deploy-config/flowkey/htpasswd`
exists, every instance asks for it; the maintainer removes it once, and that takes effect at the next deploy of each instance:

```bash
rm /var/apps/deploy-config/flowkey/htpasswd
```

### The demo

A public demo at `https://demo-flowkey.example.com` (plan F8–F9): the made-up library on fakes, the demo login
("Log in with Spotify" makes you "Test DJ"), one demo shared by every visitor. It is the compose-deploy environment
`demo`, served under the label `demo-flowkey` with the same certificate and host nginx block as `main`; compose-deploy
does not check that a git branch `demo` exists. **Rule: no git branch is named `demo`**, because a pull request from it
would deploy its preview over the demo. It runs the latest release: a pushed tag `vX.Y.Z` deploys it at the tagged
commit with `compose-deploy deploy flowkey demo <sha>` (*The release* below); a push to `main` does not change it.

Once, for the demo (on the server, then in git):

1. `htpasswd` removed (*No basic auth* above).
2. The `environments` line `demo demo-flowkey` (*Once: server and repository* above; on a server that already has the
   file: `printf 'demo demo-flowkey\n' >> /var/apps/deploy-config/flowkey/environments`).
3. Its settings file `flowkey--demo.env` (below).
4. DNS and the certificate cover `demo-flowkey.example.com` (compose-deploy's README, *Server setup*).
5. The first release, `v0.1.0` on `main` (*The release* below). Until then nothing runs at the demo's address.

Its settings file, once (a person writes it, so the secret never passes through git or CI). `FLOWKEY_SOURCE` stays
unset: the demo runs on fakes. The fixed `APP_SECRET` keeps visitors logged in across a redeploy.

```bash
cat > /var/apps/deploy-config/flowkey/flowkey--demo.env <<EOF
FLOWKEY_DEMO=true
FLOWKEY_COOKIE_SECURE=true
APP_SECRET=$(openssl rand -hex 16)
EOF
chmod 600 /var/apps/deploy-config/flowkey/flowkey--demo.env
```

`FLOWKEY_DEMO=true` does two things. The banner at the top says "**Demo** — a made-up library. Everything you
change goes back every night." (`GET /api/me` answers `demo: true`; the previews keep their test-data banner). And the
schedule `demo` in the worker sends `ResetDemo` every night at 04:00 Finnish time (Europe/Helsinki, through summer
time), which runs the **reset** (`flowkey:demo:reset`, also by hand: `docs/debugging.md`, *The demo's reset*): every
user of the fake source goes with all their rows, labels included, so a visitor who has the demo open is logged out and
logs in again; the fake source is seeded with the made-up library again; and Test DJ's library is read again, finished,
so the next demo login lands in it. A read queued just before is dropped (`library_read.gone`). The reset refuses to
run on any source other than `fake`. The schedule keeps its last run in the worker's cache, so a reset missed while the
worker restarted runs when it starts again; a deploy replaces the worker and its cache, so a deploy at 04:00 can skip
that night's reset (the next night resets as usual).

The nightly reset reads the made-up library in the worker, so the worker's pace for the fake source applies to it:
keep `FAKE_SOURCE_CALL_INTERVAL_MS` at 0 (unset) in the shared `.env` on the server. An instance file cannot turn it
off, as `environment:` overrides `env_file`. At 1000 ms the read of about 165 calls passes the reset's time limit of
300 s: the worker logs `DemoResetFailed` and then finishes the read anyway.

### Spotify, before `main` leaves the fakes

`main` runs on Spotify from phase 2 on. Before the first deploy of `main` with `FLOWKEY_SOURCE=spotify`, the maintainer:

1. **The Spotify app** (developer.spotify.com, *Dashboard*; the spike's app will do): its *Redirect URIs* hold exactly
   `https://flowkey.example.com/api/auth/callback`, and it uses the *Web API*. Spotify sends a browser back only to
   a registered URI, which is why the previews stay on fakes. Copy its *Client ID*; the login uses PKCE, so there is no
   client secret anywhere.
2. **Who may log in** (*User Management*; Development Mode allows at most 5, the owner on Premium): their own account and
   hers, each with the name and e-mail of the Spotify account. Anyone else is refused at the login with a message that
   names the maintainer.
3. **`main`'s settings file** (a person writes it, secrets included, so they never pass through git or CI):

   ```bash
   cat > /var/apps/deploy-config/flowkey/flowkey--main.env <<EOF
   FLOWKEY_SOURCE=spotify
   FLOWKEY_COOKIE_SECURE=true
   APP_SECRET=$(openssl rand -hex 16)
   SPOTIFY_CLIENT_ID=<the Client ID>
   SPOTIFY_REDIRECT_URI=https://flowkey.example.com/api/auth/callback
   TOKEN_ENCRYPTION_KEYS='{"$(date +%Y-%m)":"$(openssl rand -base64 32)"}'
   TOKEN_ENCRYPTION_CURRENT_KEY_ID=$(date +%Y-%m)
   EOF
   chmod 600 /var/apps/deploy-config/flowkey/flowkey--main.env
   ```

   `TOKEN_ENCRYPTION_KEYS` is JSON, key id → 32 random bytes in base64, in single quotes so compose takes it as it is.
   The key is outside the database and the repo, so a database dump holds no usable token. Keep a copy elsewhere (a
   password manager): without it the stored tokens cannot be opened and everyone logs in again; nothing else is lost.
4. **Deploy `main`.** The first start purges the fake test data (above); the login leads to Spotify, and their first
   login queues the read of their library for the worker (`compose-deploy logs flowkey main | grep library_read`).

   Insert, remove and move change her Spotify playlists, and the player bar controls her
   Spotify app (Spotify's player commands need Premium).

**Rotating the token key** (it leaked, or once a year): add a new id with a new key to `TOKEN_ENCRYPTION_KEYS`, keep the
old one, make the new id `TOKEN_ENCRYPTION_CURRENT_KEY_ID`, redeploy. Every login and every token refresh (hourly,
while someone uses Flowkey) seals with the new key; the old one still opens what it sealed. Drop the old id once no account
needs it (each sealed value starts with its key id: `SELECT convert_from(substring(refresh_token FROM 2 FOR
get_byte(refresh_token, 0)), 'UTF8') FROM source_account`). Tokens only a dropped key opened are not an error page:
that user's next call answers `401 not_logged_in`, she logs in again and keeps her account and labels (the login only
looks up who she is and seals new tokens; it never opens the old ones).

### Key and BPM on `main`

Her tracks get a key and BPM from the analysis of their 30-second Deezer preview (`deezer_preview`; 2026-12-29,
at the maintainer's own risk under Deezer's terms, `docs/plans/phase-3-key-bpm/spike.md`). Until both settings below are there,
`main` looks up nothing and marks nothing not found. The maintainer, at the deploy:

1. **The analyser for `main` only**: `COMPOSE_PROFILES=analysis` where compose-deploy takes compose variables for
   `main` alone. Not in the repo's one `.env`: that would start an analyser on the demo and every preview too. The
   instance file `flowkey--main.env` does not do it either: it only reaches the containers (`env_file`), not compose.
2. **The source**: `FLOWKEY_AUDIO_SOURCES=deezer_preview` in `flowkey--main.env`.
3. **Deploy `main`.** The next read (a login, "Refresh") queues the lookup; `compose-deploy logs flowkey main | grep
   -E "audio_lookup|deezer"` shows it go, about 0.7 s per track (her 10,000 tracks in about 2 hours).

When Deezer refuses or times out, or the analyser is down, the lookup waits and goes on by itself, and nothing is marked
not found for it (`docs/debugging.md`, *A lookup that waits*): with the source on but without the analyser running it asks
again every 15 minutes, which the log shows as `audio_lookup.waiting` with reason `source_down`.

Tracks that were looked up before the search by artist and title was there (phase 3's slice 5) are marked not found when
Deezer did not have them by ISRC (origin `deezer_preview/essentia-1`) or when they have none (origin `none`: no enabled
source could take them). So they can be cleared by origin to be looked up again, in psql on `main`'s database:

```sql
DELETE FROM audio_features WHERE status = 'not_found' AND key_origin IN ('deezer_preview/essentia-1', 'none');
```

The next read queues the lookup, which then asks those recordings again.

The analyser takes about 150 MB once warm (`mem_limit: 384m`; it refuses a body over 5 MB). Deezer is asked at most once per 200 ms
(`DEEZER_CALL_INTERVAL_MS` in `api/.env`, half of Deezer's limit; the instance file can change it). Turning the source
off is taking `deezer_preview` out of `FLOWKEY_AUDIO_SOURCES` again; what it found stays, with its origin
(`deezer_preview/essentia-1`), so it can be removed by origin if its terms require it.

## The release

A release is a tag `vX.Y.Z` (semver; the first is `v0.1.0`). The maintainer tags a commit on `main` and pushes the tag:

```bash
git fetch origin && git tag v0.1.0 <sha> && git push origin v0.1.0
```

`.github/workflows/release.yml` then, in about a minute and without building anything (2 to 4 side by side, once 1
has passed):

1. **Checks that the commit's prod images are in GHCR** (`docker buildx imagetools inspect
   ghcr.io/chrisdejager/flowkey-prod-{php,nginx,analyser}:<sha>`, built by `prod-images.yml` on the push to `main` or on a
   pull request with the label `preview`). If they are not, the run fails with "no prod images for v0.1.0 (<sha>) …
   Tag a commit whose prod images are built", and nothing else happens. This happens when the tag is pushed right after
   a merge, while `prod-images.yml` still builds that commit: wait for that build, then **Re-run all jobs** on the
   failed release run (Actions → release). A re-run runs for the same tag and commit.
2. **Tags the commit's prod images with the version** (`docker buildx imagetools create -t
   ghcr.io/chrisdejager/flowkey-prod-{php,nginx,analyser}:vX.Y.Z …:<sha>`, the job `version-tags`, the only one with
   `packages: write`): it copies the manifest in GHCR, so `flowkey-prod-php:v0.2.0` is the same image as
   `flowkey-prod-php:<sha>`, and a self-hoster runs a release by its version (*Running your own* below). From `v0.2.0`
   on: a tag runs its own commit's `release.yml`, so `v0.1.0`'s images have no version tag. A tag that is
   not `vX.Y.Z` or `vX.Y.Z-<pre-release>` (a docker tag allows no `+`) fails this job only. A re-run sets the tag again;
   a tag moved to another commit moves the image tag with it.
3. **Makes a GitHub release** for the tag, with GitHub's generated notes: the pull requests merged since the previous
   release. A tag that already has a release (made in GitHub's UI first, or by an earlier run) keeps it as it is.
4. **Deploys the demo** at the tagged commit: `compose-deploy deploy flowkey demo <sha>` over ssh with that commit's
   `compose.deploy.yml`, the same `DEPLOY_SSH_*` variables and key as `prod-images.yml`, inline (compose-deploy's
   reusable workflow takes the branch from the event, which for a tag is the tag name). The URL goes in the run's
   summary and on the commit as the status `deploy demo` (its own context, so the commit's `deploy` link to `main`
   stays). Skipped until `DEPLOY_SSH_HOST` is set. One deploy of the demo at a time: a tag pushed while another
   deploys waits, so the last tag pushed is what the demo runs.

The tag must be on a commit that has `release.yml` (GitHub runs the tagged commit's workflows), so on a commit after
plan F8–F9. A tag on a pull request's head commit works too, if its images exist (the label `preview`), but
a release is meant to come from `main`. The app shows no version of its own: "Source code" links the commit
it runs (or the release tag, when `DEPLOY_SHA` is one).

## A clean history for the public repository

Once, before Flowkey goes public (plan O1–O4, `docs/plans/phase-2-spotify/10-followup-open-source.md`, way (b)): the
old history holds her real Spotify export (`fixtures/library-sample`, from phase 1 slice 12 until F6), and GitHub
keeps every closed pull request's commits reachable by sha, so rewriting this repository is not enough. The public
repository gets a rewritten history instead, under the same name; this one becomes the private archive. The checks
behind it (secrets, licences, where her data is) are in `docs/plans/phase-2-spotify/slices/o3-checks.md`.

1. **Merge first.** Everything that should be public is on `main` on GitHub; only `main` goes to the new repository.
2. **Rewrite**, on your own machine, into a new directory outside any checkout (needs git 2.36 or newer and python3;
   it installs git-filter-repo in a throwaway venv, never pushes, and leaves the clone without a remote):

   ```bash
   tools/clean-history.sh git@github.com:chrisdejager/flowkey.git ~/flowkey-clean
   ```

   It drops `fixtures/library-sample` from every commit, then checks that no path of it is left and that none of her
   Spotify ids and playlist names is in any file, file name or commit message, and prints the commit count and size
   before and after. It stops with an error if anything is left.
3. **Rename** this repository: Settings → *Repository name* `flowkey-archive` → **Rename**. It stays private, with
   its pull requests. GitHub redirects the old name until step 4 creates a repository with it; from then on the old
   URL is the new repository, so every existing clone's `origin` points there: clone again (or `git remote set-url
   origin git@github.com:chrisdejager/flowkey-archive.git` in a clone that should keep the old history).
4. **Create** a new private repository `chrisdejager/flowkey`, empty: no README, licence or `.gitignore`. Set the merge
   button as in the archive (merge commits; git-workflow never squashes).
5. **Variables and secret**, before the first push, which runs `prod-images.yml` and deploys `main` (*Once: server
   and repository* above, the same values): `gh variable set DEPLOY_SSH_HOST`, `gh variable set
   DEPLOY_SSH_KNOWN_HOSTS` and `gh secret set DEPLOY_SSH_KEY`, each with `-R chrisdejager/flowkey`. Or in the web:
   Settings → *Secrets and variables* → *Actions*, tabs *Variables* and *Secrets*.
6. **Package access**: the packages stay linked to the archive, so for each of `flowkey-php`, `flowkey-prod-php` and
   `flowkey-prod-nginx`: your profile → *Packages* → the package → *Package settings* → *Manage Actions access* →
   **Add repository** `flowkey`, role **Write** (the workflows push images).
7. **Push** `main` only:

   ```bash
   cd ~/flowkey-clean
   git remote add origin git@github.com:chrisdejager/flowkey.git
   git push origin main
   ```

   The tag `v0.1.0` stays in the archive: its rewritten commit has no prod images, so `release.yml` would fail on it.
   The first release of the public repository is `v0.2.0`. If the account has no Actions minutes left, the push's
   `prod-images.yml` waits until the repository is public: then run it by hand (Actions → prod-images → Run
   workflow, on `main`).
8. **Packages public**, each of the three: *Package settings* → *Danger Zone* → **Change visibility** → *Public*. This
   cannot be undone.
9. **Repository public**: Settings → *Danger Zone* → **Change visibility** → *Public*.

Commit shas change, so old links to commits and pull requests are in the archive.

## On the server

`compose-deploy list`, `compose-deploy logs flowkey main` (grep for the request id from an error message),
`compose-deploy dump flowkey main`, `compose-deploy remove flowkey <branch>`: compose-deploy's README, *Usage on the
server*. The same with `demo` for the demo (`compose-deploy logs flowkey demo | grep demo.reset`: the last reset).
The dumps are in `/var/apps/deploy-backups/flowkey--main/`. `compose-deploy remove flowkey main` also removes
the environment and her data; the dumps stay.

## Locally

The same images, tagged `local`, as their own compose project next to the dev stack:

- `make prod-local`: build and start on `http://localhost:8090` (`FLOWKEY_PROD_PORT`); keeps its data. As the demo:
  `DEPLOY_CONFIG=<a directory> make prod-local` with `FLOWKEY_DEMO=true` in `<a directory>/local.env`, the local
  preview's instance file (`docs/debugging.md`, *The demo's reset*).
- `make e2e`: the prod build from empty (its volumes removed: no user, no index), the fake source reset to the
  fixtures, then Playwright (`web/e2e/`), whose flows log in first.
- Stop it: `docker compose -p flowkey-prod-local down` (add `--volumes` to drop its data).

## Running your own

Anyone may run Flowkey on a server of their own (AGPL-3.0, the README's *Licence*). compose-deploy is how this project runs
it, not a requirement: plain `docker compose` with a release's `compose.deploy.yml` and its images is enough. Each
instance brings its **own Spotify app**: in Development Mode an app lets at most 5 Spotify accounts log in (its
*User Management*) and has a daily quota of its own, so instances never share either. Needed: a Linux server with
Docker (Compose v2), a hostname for it and a reverse proxy that does HTTPS.

1. **The images.** A release `vX.Y.Z` tags the prod images with its version (*The release*, step 2):
   `ghcr.io/chrisdejager/flowkey-prod-php:v0.2.0`, `ghcr.io/chrisdejager/flowkey-prod-nginx:v0.2.0` and, for key and
   BPM, `ghcr.io/chrisdejager/flowkey-prod-analyser:v0.2.0`. Pulling them
   without a login needs the GHCR packages to be public; until they are, or when you run changes of your own, build
   them on the server from a checkout of the version (`make prod-images` builds them with the tag `local`, as
   `prod-images.yml` does in CI) and give them the version as their tag. In `v0.2.0` two names are still the old
   ones: `make preview-images` for the target, and `FLOWKEY_PREVIEW_PORT` for the port in step 2.

   ```bash
   git clone --depth 1 --branch v0.2.0 https://github.com/chrisdejager/flowkey && cd flowkey
   make prod-images
   for image in php nginx analyser; do
     docker tag ghcr.io/chrisdejager/flowkey-prod-$image:local ghcr.io/chrisdejager/flowkey-prod-$image:v0.2.0
   done
   ```

2. **A directory** with that version's `compose.deploy.yml`, the only file of the repository the server needs:

   ```bash
   mkdir -p /srv/flowkey && cd /srv/flowkey
   curl -fsSLO https://raw.githubusercontent.com/chrisdejager/flowkey/v0.2.0/compose.deploy.yml
   ```

   and three files next to it. **`.env`**: `docker compose` reads it for the `${…}` in the compose files (the repo's
   one `.env` of *Settings* above); it does not reach the containers. `DB_PASSWORD` is read only when the database is
   created, and goes unescaped into a URL, so letters and digits only, set before the first start:

   ```bash
   cat > .env <<ENV
   COMPOSE_FILE=compose.deploy.yml:compose.override.yml
   COMPOSE_PROJECT_NAME=flowkey
   DEPLOY_SHA=v0.2.0
   DEPLOY_CONFIG=.
   DEPLOY_NAME=flowkey
   FLOWKEY_PROD_PORT=8090
   DB_PASSWORD=$(openssl rand -hex 16)
   ENV
   chmod 600 .env
   ```

   `DEPLOY_SHA` picks the images and is the commit "Source code" links (`FLOWKEY_COMMIT`); `DEPLOY_CONFIG`
   and `DEPLOY_NAME` point the instance file below at `./flowkey.env`; nginx listens on `127.0.0.1:8090`
   (`FLOWKEY_PROD_PORT`), on the server only. **`compose.override.yml`**: in `compose.deploy.yml` only the worker
   has a restart policy; with this, nginx, php and the database come back after a reboot or a crash too:

   ```yaml
   services:
     nginx: { restart: unless-stopped }
     php: { restart: unless-stopped }
     db: { restart: unless-stopped }
   ```

   **`flowkey.env`**, the instance file, loaded into php and the worker: step 5. Without it Flowkey runs on fakes.

3. **Start it**: `docker compose up -d --wait`. On fakes the login makes you "Test DJ" in the made-up library
   (*Start of php* above): a check that everything runs before Spotify comes in. `docker compose logs php worker`
   shows what it does; the request id of an error message is in every line (`docs/debugging.md`).
4. **HTTPS**: a reverse proxy on the same server for your hostname, to `http://127.0.0.1:8090` (any will do; the
   socket set-up of compose-deploy does not apply here). With Caddy, which gets the certificate itself, the whole
   `Caddyfile` is:

   ```text
   flowkey.example.org {
       reverse_proxy 127.0.0.1:8090
   }
   ```

   Flowkey does not trust the proxy's `X-Forwarded-*` headers: `FLOWKEY_COOKIE_SECURE=true` (step 5) is what keeps
   the cookies on HTTPS.
5. **Spotify**: as *Spotify, before `main` leaves the fakes* above, with your own values:
   - your own app in Spotify's dashboard (step 1 there), its *Redirect URI* exactly
     `https://<your hostname>/api/auth/callback`, and up to 5 accounts in its *User Management* (step 2 there);
   - `flowkey.env` as in step 3 there, written to `./flowkey.env` with your Client ID and redirect URI, `chmod 600`.
     It holds `FLOWKEY_SOURCE=spotify`, `FLOWKEY_COOKIE_SECURE=true`, `APP_SECRET`, `SPOTIFY_CLIENT_ID`,
     `SPOTIFY_REDIRECT_URI`, and the **token key**, `TOKEN_ENCRYPTION_KEYS` with `TOKEN_ENCRYPTION_CURRENT_KEY_ID`,
     which seals the Spotify tokens in the database: keep a copy elsewhere, and rotate it as *Rotating the token key*
     says;
   - `docker compose up -d --wait` again. The first start off fakes removes the fake data.
6. **The read budget**: a library read uses at most `SPOTIFY_READ_CEILING` (600) of the app's calls in any 24 hours,
   so the rest of its daily quota stays free for inserts, removes and playback; a large library's first read can take
   more than a day. Tune it in `.env` (*What runs* above; `docs/debugging.md`, *The daily budget*).
7. **Key and BPM**: `COMPOSE_PROFILES=analysis` in `.env` starts the analyser, and
   `FLOWKEY_AUDIO_SOURCES=deezer_preview` in `flowkey.env` has the worker look up her tracks' key and BPM from their
   Deezer preview (*Key and BPM on `main`* above, also on Deezer's terms).
8. **A new version**: back up first (`docker compose run --rm -T dump > flowkey-$(date +%F).dump`, the `dump`
   service, `pg_dump -Fc`), then fetch the new version's `compose.deploy.yml` (step 2), set `DEPLOY_SHA` to it and run
   `docker compose pull && docker compose up -d --wait` (images you built yourself: step 1, without the pull). php
   runs the migrations when it starts.

**Changes of your own** (AGPL-3.0, section 13): whoever uses your Flowkey over the network must be offered the source
of what runs. Push your changes to a repository of yours, build the images from it (step 1, with a tag or commit of
yours as `DEPLOY_SHA`), and add `FLOWKEY_SOURCE_URL=https://github.com/<you>/<your fork>` to `.env`: "Source code" then opens `<your repository>/tree/<DEPLOY_SHA>`.
