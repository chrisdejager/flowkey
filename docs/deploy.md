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
        db -. "pg_dump before each deploy of main" .-> dumps[(/var/apps/deploy-backups/<br/>flowkey--main/)]
    end
    ghcr -. pull .-> server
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
  it reads a library after a login or "Refresh"; it restarts every hour and waits up to 90 s for a read on its way at
  a stop), db and two volumes (database, fake source state). It is the only file the server gets.
- **Settings**, two kinds (compose-deploy's `docs/reference.md`, *Configuration per app*):
  - `/var/apps/deploy-config/flowkey/.env`: the repo's one `.env`, shared by `main` and every preview, passed with
    `--env-file`, so `compose.deploy.yml` can use its values (`${DB_PASSWORD}`). Only what is the same everywhere.
  - `/var/apps/deploy-config/flowkey/<instance>.env` (`${DEPLOY_CONFIG}/${DEPLOY_NAME}.env`, e.g. `flowkey--main.env`):
    optional, loaded into php and the worker (`env_file`, `required: false`). Only `main` has one, so every preview
    runs on fakes. It holds `FLOWKEY_SOURCE` (`fake` when unset: the fake source and the fake login "Test DJ"),
    `FLOWKEY_COOKIE_SECURE=true` (the session and remember-me cookies only travel over HTTPS; the host nginx does
    HTTPS and sets `X-Forwarded-Proto`, which Symfony is not told to trust, so this setting decides) and `APP_SECRET`
    (signs the remember-me cookie: `openssl rand -hex 16`; on fakes the entrypoint makes a random one when it is empty,
    so every restart logs everyone out; any other source refuses to start without it). From slice 2 on also the
    Spotify settings. Locally neither file exists: the defaults of `api/.env` in the image (fakes, plain HTTP).
- **Start of php** (`docker/php/prod-entrypoint.sh`): migrations; then, on fakes, the fake source seeded from
  `fixtures/library-sample` the first time only, and on any other source `flowkey:fake-data:purge`, every start: it
  removes whatever the fake source left (users who only logged in on fakes with all their rows, the fake references,
  recordings no source knows any more), so the fixtures never mix with her library; a no-op once it is gone. It reads
  no library: the first login queues that read for the worker. So her inserts and removes survive a redeploy;
  removing the preview resets them.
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

On the server, `main` as the environment `flowkey`, and basic auth for the environment and every preview (a hash,
never the password itself; only a person sets it; it takes effect at the next deploy of each branch). How to dump is
not set here: it is the `dump` service in `compose.deploy.yml`.

```bash
printf 'main flowkey\n' > /var/apps/deploy-config/flowkey/environments
printf 'dj:%s\n' "$(openssl passwd -apr1)" > /var/apps/deploy-config/flowkey/htpasswd
```

The shared `.env` may stay empty. `DB_PASSWORD` may be set there (the database is only reachable inside the preview's
network anyway), with two catches: PostgreSQL reads it only when it creates an
empty database, so a preview that already exists keeps its old password and must be removed (`compose-deploy remove`) to
pick it up; and it goes unescaped into `DATABASE_URL`, so use letters and digits only.

`main`'s own settings, once it should leave the fakes (from slice 2 of phase 2; a person writes the file, secrets
included, so they never pass through git or CI):

```bash
cat > /var/apps/deploy-config/flowkey/flowkey--main.env <<EOF
FLOWKEY_SOURCE=spotify
FLOWKEY_COOKIE_SECURE=true
APP_SECRET=$(openssl rand -hex 16)
EOF
```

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
