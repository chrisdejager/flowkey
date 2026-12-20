# Deploy: main and the pull-request previews

Flowkey runs on the VPS through [compose-deploy](https://github.com/chrisdejager/compose-deploy). `main` is an
**environment**: it is what she uses, at `https://flowkey.chrisdejager.nl`, dumped before every deploy and never
removed by cleanup. Every pull request gets a **preview** at `https://flowkey--<branch>-preview.chrisdejager.nl`,
updated on each push to it and removed when it is closed. A branch without a pull request builds nothing, to save
Actions minutes. Nothing is built on the server. How compose-deploy works (sockets, environments, dumps) is in its
README; this page holds only what is flowkey's own.

```mermaid
flowchart LR
    push([push to main,<br/>or a pull request]) --> ci[prod-images.yml<br/>build job]
    ci -- "flowkey-prod-php:&lt;sha&gt;<br/>flowkey-prod-nginx:&lt;sha&gt;" --> ghcr[(GHCR)]
    ci --> job[preview job<br/>compose-deploy workflow]
    job -- "ssh: compose-deploy deploy flowkey &lt;branch&gt; &lt;sha&gt;<br/>+ compose.deploy.yml" --> server
    subgraph server[VPS]
        host["host nginx: one server block<br/>flowkey.chrisdejager.nl<br/>flowkey--branch-preview.chrisdejager.nl"] -- "unix socket<br/>(flowkey: a symlink to flowkey--main)" --> nginx
        nginx[nginx<br/>built app + /api] --> php[php<br/>PHP-FPM, prod]
        php --> db[(db)]
        php --> vol[(fake-source volume)]
        worker[worker<br/>messenger:consume library_reads] --> db
        worker --> vol
        db -. "pg_dump before each deploy of main" .-> dumps[(/var/apps/deploy-backups/<br/>flowkey--main/)]
    end
    ghcr -. pull .-> server
    php -- "main only" --> spotify[(Spotify Web API<br/>and accounts service)]
    worker -- "main only" --> spotify
    dj([DJ]) -- HTTPS --> host
    job -. "commit status 'deploy'<br/>with the URL" .-> pr([pull request])
```

## What runs

- **Images** (`.github/workflows/prod-images.yml`, on a push to `main` and on a pull request):
  `docker/php/Dockerfile` target `prod` (the app with `composer install --no-dev`, the fixtures, an entrypoint) and
  `docker/nginx/Dockerfile` (the Angular build plus `docker/nginx/prod.conf`). Both get the repo as the extra build
  context `app`, so the php image has one Dockerfile for dev and prod. Tag: the commit sha; for a pull request its head
  commit.
- **`compose.deploy.yml`**: nginx, php, the `worker` (the same php image running `messenger:consume library_reads`:
  it reads a library after a login or "Refresh"; it restarts every hour, and at a stop finishes the step of a read it is
  on, waiting up to 120 s for it), db and two volumes (database, fake source state). It is the only file the server gets.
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
- **Settings**, two kinds (compose-deploy's `docs/reference.md`, *Configuration per app*):
  - `/var/apps/deploy-config/flowkey/.env`: the repo's one `.env`, shared by `main` and every preview, passed with
    `--env-file`, so `compose.deploy.yml` can use its values (`${DB_PASSWORD}`, `${SPOTIFY_CALL_INTERVAL_MS}`,
    `${SPOTIFY_READ_CEILING}`). Only what
    is the same everywhere.
  - `/var/apps/deploy-config/flowkey/<instance>.env` (`${DEPLOY_CONFIG}/${DEPLOY_NAME}.env`, e.g. `flowkey--main.env`):
    optional, loaded into php and the worker (`env_file`, `required: false`). Only `main` has one, so every preview
    runs on fakes. It holds `FLOWKEY_SOURCE` (`fake` when unset: the fake source and the fake login "Test DJ"),
    `FLOWKEY_COOKIE_SECURE=true` (the session and remember-me cookies only travel over HTTPS; the host nginx does
    HTTPS and sets `X-Forwarded-Proto`, which Symfony is not told to trust, so this setting decides) and `APP_SECRET`
    (signs the remember-me cookie: `openssl rand -hex 16`; on fakes the entrypoint makes a random one when it is empty,
    so every restart logs everyone out; any other source refuses to start without it), and the Spotify settings:
    `SPOTIFY_CLIENT_ID` and `SPOTIFY_REDIRECT_URI` (the app in Spotify's dashboard), `TOKEN_ENCRYPTION_KEYS` and
    `TOKEN_ENCRYPTION_CURRENT_KEY_ID` (the keys that seal her Spotify tokens in the database); *Spotify, before `main`
    leaves the fakes* below. Off fakes the entrypoint refuses to start without any of these. Locally neither file
    exists: the defaults of `api/.env` in the image (fakes, plain HTTP, a fixed token key for the fake source's fake
    tokens).
- **Start of php** (`docker/php/prod-entrypoint.sh`): migrations; then, on fakes, the first time only (no
  `var/fake-source/state.json` in its volume yet), the fake source seeded with the made-up library
  (`flowkey:fake-source:seed`, made in PHP from a fixed seed: the same library on every preview) and read for Test DJ
  in the foreground (`flowkey:fake-source:read-for-test-dj`, a few seconds, before php-fpm starts), so the demo login
  lands in a library that is ready (a failed read logs one line and php starts anyway: the demo login then reads it); on any other source `flowkey:fake-data:purge`, every start: it removes whatever
  the fake source left (users who only logged in on fakes with all their rows, the fake references, recordings no
  source knows any more), so the fixtures never mix with her library; a no-op once it is gone. Every later read is
  the worker's ("Refresh"). So her inserts and removes survive a redeploy; removing the preview resets them.
- **Before a deploy of `main`**, compose-deploy dumps the database with the `dump` service in `compose.deploy.yml`
  (`pg_dump -Fc`) to
  `/var/apps/deploy-backups/flowkey--main/`; a failed dump stops the deploy. Her labels are real work, so this is the
  safety net for a migration that goes wrong. Restore and a daily dump come later.
- **The URL on the pull request**: the commit status `deploy`, which is why the preview job in `prod-images.yml` has
  `statuses: write`.
- **Closing a pull request** removes its preview, volumes included. `main` is kept: an environment is only removed by
  `compose-deploy remove flowkey main` on the server.

## Once: server and repository

The server setup is compose-deploy's README (*Server setup*, *SSH key for GitHub*, *Environments*); the VPS's settings
are in `/etc/compose-deploy.env` on the server, the per-repo files under `/var/apps/deploy-config/`. Taskmaster runs
on the same server with the same key. For this repository:

```bash
gh variable set PREVIEW_SSH_HOST        -R chrisdejager/flowkey --body 'deploy@<server>'
gh variable set PREVIEW_SSH_KNOWN_HOSTS -R chrisdejager/flowkey --body "$(ssh-keyscan -t ed25519 <server> 2>/dev/null)"
gh secret   set PREVIEW_SSH_KEY         -R chrisdejager/flowkey < preview_key
```

Until `PREVIEW_SSH_HOST` is set, `prod-images.yml` builds and pushes the images and skips the deploy.

On the server, `main` as the environment `flowkey`. How to dump is not set here: it is the `dump` service in
`compose.deploy.yml`.

```bash
printf 'main flowkey\n' > /var/apps/deploy-config/flowkey/environments
```

The shared `.env` may stay empty. `DB_PASSWORD` may be set there (the database is only reachable inside the preview's
network anyway), with two catches: PostgreSQL reads it only when it creates an
empty database, so a preview that already exists keeps its old password and must be removed (`compose-deploy remove`) to
pick it up; and it goes unescaped into `DATABASE_URL`, so use letters and digits only.

### Basic auth

Chris's choice (2026-12-16): on every preview, which runs on fakes where anyone gets in as "Test DJ"; off on `main`,
where the Spotify login and Spotify's tester list are the way in. compose-deploy cannot do that yet: it has one
`htpasswd` per repo (its `docs/reference.md`, *Configuration per app*). When
`/var/apps/deploy-config/flowkey/htpasswd` exists, every preview **and** `main` ask for it; without it, all of them
are public. The previews need it, so it stays, and covers `main` too until compose-deploy can leave an environment
out (step 4 below). A person sets it (a hash, never the password itself); it takes effect at the next deploy of each
branch:

```bash
printf 'dj:%s\n' "$(openssl passwd -apr1)" > /var/apps/deploy-config/flowkey/htpasswd
```

### Spotify, before `main` leaves the fakes

`main` runs on Spotify from phase 2 on. Before the first deploy of `main` with `FLOWKEY_SOURCE=spotify`, Chris:

1. **The Spotify app** (developer.spotify.com, *Dashboard*; the spike's app will do): its *Redirect URIs* hold exactly
   `https://flowkey.chrisdejager.nl/api/auth/callback`, and it uses the *Web API*. Spotify sends a browser back only to
   a registered URI, which is why the previews stay on fakes. Copy its *Client ID*; the login uses PKCE, so there is no
   client secret anywhere.
2. **Who may log in** (*User Management*; Development Mode allows at most 5, the owner on Premium): his own account and
   hers, each with the name and e-mail of the Spotify account. Anyone else is refused at the login with a message that
   names Chris.
3. **`main`'s settings file** (a person writes it, secrets included, so they never pass through git or CI):

   ```bash
   cat > /var/apps/deploy-config/flowkey/flowkey--main.env <<EOF
   FLOWKEY_SOURCE=spotify
   FLOWKEY_COOKIE_SECURE=true
   APP_SECRET=$(openssl rand -hex 16)
   SPOTIFY_CLIENT_ID=<the Client ID>
   SPOTIFY_REDIRECT_URI=https://flowkey.chrisdejager.nl/api/auth/callback
   TOKEN_ENCRYPTION_KEYS='{"$(date +%Y-%m)":"$(openssl rand -base64 32)"}'
   TOKEN_ENCRYPTION_CURRENT_KEY_ID=$(date +%Y-%m)
   EOF
   chmod 600 /var/apps/deploy-config/flowkey/flowkey--main.env
   ```

   `TOKEN_ENCRYPTION_KEYS` is JSON, key id → 32 random bytes in base64, in single quotes so compose takes it as it is.
   The key is outside the database and the repo, so a database dump holds no usable token. Keep a copy elsewhere (a
   password manager): without it the stored tokens cannot be opened and everyone logs in again; nothing else is lost.
4. **Basic auth off on `main`** (*Basic auth* above): needs auth per environment in compose-deploy, which it does not
   have yet (its `CLAUDE.md` lists per-environment config as "maybe later"). Until then `main` keeps the repo's basic
   auth in front of the Spotify login.
5. **Deploy `main`.** The first start purges the fake test data (above); the login leads to Spotify, and his first
   login queues the read of his library for the worker (`compose-deploy logs flowkey main | grep library_read`).

   Since slices 4 and 5 of phase 2, insert and remove change her Spotify playlists and the player bar controls her
   Spotify app (Spotify's player commands need Premium).

**Rotating the token key** (it leaked, or once a year): add a new id with a new key to `TOKEN_ENCRYPTION_KEYS`, keep the
old one, make the new id `TOKEN_ENCRYPTION_CURRENT_KEY_ID`, redeploy. Every login and every token refresh (hourly,
while someone uses Flowkey) seals with the new key; the old one still opens what it sealed. Drop the old id once no account
needs it (each sealed value starts with its key id: `SELECT convert_from(substring(refresh_token FROM 2 FOR
get_byte(refresh_token, 0)), 'UTF8') FROM source_account`). Tokens only a dropped key opened are not an error page:
that user's next call answers `401 not_logged_in`, she logs in again and keeps her account and labels (the login only
looks up who she is and seals new tokens; it never opens the old ones).

## On the server

`compose-deploy list`, `compose-deploy logs flowkey main` (grep for the request id from an error message),
`compose-deploy dump flowkey main`, `compose-deploy remove flowkey <branch>`: compose-deploy's README, *Usage on the
server*. The dumps are in `/var/apps/deploy-backups/flowkey--main/`. `compose-deploy remove flowkey main` also removes
the environment and her data; the dumps stay.

## Locally

The same images, tagged `local`, as their own compose project next to the dev stack:

- `make preview`: build and start on `http://localhost:8090` (`FLOWKEY_PREVIEW_PORT`); keeps its data.
- `make e2e`: the preview build from empty (its volumes removed: no user, no index), the fake source reset to the
  fixtures, then Playwright (`web/e2e/`), whose flows log in first.
- Stop it: `docker compose -p flowkey-preview down` (add `--volumes` to drop its data).
