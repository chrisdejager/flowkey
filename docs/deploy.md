# Deploy: main and the pull-request previews

Flowkey runs on the VPS through [branch-previews](https://github.com/chrisdejager/branch-previews). `main` is an
**environment**: it is what she uses, at `https://flowkey.chrisdejager.nl`, dumped before every deploy and never
removed by cleanup. Every pull request gets a **preview** at `https://flowkey--<branch>-preview.chrisdejager.nl`,
updated on each push to it and removed when it is closed. A branch without a pull request builds nothing, to save
Actions minutes. Nothing is built on the server. How branch-previews works (sockets, environments, dumps) is in its
README; this page holds only what is flowkey's own.

```mermaid
flowchart LR
    push([push to main,<br/>or a pull request]) --> ci[prod-images.yml<br/>build job]
    ci -- "flowkey-prod-php:&lt;sha&gt;<br/>flowkey-prod-nginx:&lt;sha&gt;" --> ghcr[(GHCR)]
    ci --> job[preview job<br/>branch-previews workflow]
    job -- "ssh: preview deploy flowkey &lt;branch&gt; &lt;sha&gt;<br/>+ compose.preview.yml" --> server
    subgraph server[VPS]
        host["host nginx: one server block<br/>flowkey.chrisdejager.nl<br/>flowkey--branch-preview.chrisdejager.nl"] -- "unix socket<br/>(flowkey: a symlink to flowkey--main)" --> nginx
        nginx[nginx<br/>built app + /api] --> php[php<br/>PHP-FPM, prod]
        php --> db[(db)]
        php --> vol[(fake-source volume)]
        db -. "pg_dump before each deploy of main" .-> dumps[(/var/apps/preview-backups/<br/>flowkey--main/)]
    end
    ghcr -. pull .-> server
    dj([DJ]) -- HTTPS --> host
    job -. "commit status 'preview'<br/>with the URL" .-> pr([pull request])
```

## What runs

- **Images** (`.github/workflows/prod-images.yml`, on a push to `main` and on a pull request):
  `docker/php/Dockerfile` target `prod` (the app with `composer install --no-dev`, the fixtures, an entrypoint) and
  `docker/nginx/Dockerfile` (the Angular build plus `docker/nginx/prod.conf`). Both get the repo as the extra build
  context `app`, so the php image has one Dockerfile for dev and prod. Tag: the commit sha; for a pull request its head
  commit.
- **`compose.preview.yml`**: nginx, php, db and two volumes (database, fake source state). It is the only file the
  server gets.
- **Start of php** (`docker/php/prod-entrypoint.sh`): migrations, the fake source seeded from `fixtures/library-sample` the first
  time only, then the index sync. So her inserts and removes survive a redeploy; removing the preview resets them.
- **Before a deploy of `main`**, branch-previews dumps the database (`pg_dump -Fc`) to
  `/var/apps/preview-backups/flowkey--main/`; a failed dump stops the deploy. Her labels are real work, so this is the
  safety net for a migration that goes wrong. Restore and a daily dump come later.
- **The URL on the pull request**: the commit status `preview`, which is why the preview job in `prod-images.yml` has
  `statuses: write`.
- **Closing a pull request** removes its preview, volumes included. `main` is kept: an environment is only removed by
  `preview remove flowkey main` on the server.

## Once: server and repository

The server setup is branch-previews' README (*Server setup*, *SSH key for GitHub*, *Environments*); the VPS's settings
are in `/etc/preview.env` on the server, the per-repo files under `/var/apps/preview-config/`. Taskmaster runs on the
same server with the same key. For this repository:

```bash
gh variable set PREVIEW_SSH_HOST        -R chrisdejager/flowkey --body 'deploy@<server>'
gh variable set PREVIEW_SSH_KNOWN_HOSTS -R chrisdejager/flowkey --body "$(ssh-keyscan -t ed25519 <server> 2>/dev/null)"
gh secret   set PREVIEW_SSH_KEY         -R chrisdejager/flowkey < preview_key
```

Until `PREVIEW_SSH_HOST` is set, `prod-images.yml` builds and pushes the images and skips the deploy.

On the server, `main` as the environment `flowkey`, its dump command (the postgres image trusts local connections, so
no password), and basic auth for the environment and every preview (a hash, never the password itself; only a person
sets it; it takes effect at the next deploy of each branch):

```bash
printf 'main flowkey\n' > /var/apps/preview-config/flowkey/environments
printf 'exec -T db pg_dump -U flowkey -Fc flowkey\n' > /var/apps/preview-config/flowkey/dump
printf 'dj:%s\n' "$(openssl passwd -apr1)" > /var/apps/preview-config/flowkey/htpasswd
```

Phase 1 needs no `.env` there. `DB_PASSWORD` may be set in `/var/apps/preview-config/flowkey/.env` (the database is
only reachable inside the preview's network anyway), with two catches: PostgreSQL reads it only when it creates an
empty database, so a preview that already exists keeps its old password and must be removed (`preview remove`) to
pick it up; and it goes unescaped into `DATABASE_URL`, so use letters and digits only.

## On the server

`preview list`, `preview logs flowkey main` (grep for the request id from an error message), `preview dump flowkey
main`, `preview remove flowkey <branch>`: branch-previews' README, *Usage on the server*. The dumps are in
`/var/apps/preview-backups/flowkey--main/`. `preview remove flowkey main` also removes the environment and her data;
the dumps stay.

## Locally

The same images, tagged `local`, as their own compose project next to the dev stack:

- `make preview`: build and start on `http://localhost:8090` (`FLOWKEY_PREVIEW_PORT`); keeps its data.
- `make e2e`: `make preview`, the fake source reset to the fixtures, then Playwright (`web/e2e/`).
- Stop it: `docker compose -p flowkey-preview down` (add `--volumes` to drop its data).
