# Deploy: main and the branch previews

Every branch runs as a preview on the VPS, made by [branch-previews](https://github.com/chrisdejager/branch-previews):
`https://flowkey--<branch>-preview.chrisdejager.nl`. `main` is also an **environment**: it is what she uses, at
`https://flowkey.chrisdejager.nl`. It is the same instance as the preview of `main` (same containers, same data), but
it is dumped before every deploy and never removed by cleanup. Nothing is built on the server.

```mermaid
flowchart LR
    push([git push]) --> ci[prod-images.yml<br/>build job]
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

- **Images** (`.github/workflows/prod-images.yml`, on every push): `docker/php/Dockerfile` target `prod` (the app with
  `composer install --no-dev`, the fixtures, an entrypoint) and `docker/nginx/Dockerfile` (the Angular build plus
  `docker/nginx/prod.conf`). Both get the repo as the extra build context `app`, so the php image has one Dockerfile
  for dev and prod. Tag: the commit sha.
- **`compose.preview.yml`**: nginx, php, db and two volumes (database, fake source state). It is the only file the
  server gets.
- **Start of php** (`docker/php/prod-entrypoint.sh`): migrations, the fake source seeded from `fixtures/library-sample` the first
  time only, then the index sync. So her inserts and removes survive a redeploy; removing the preview resets them.
- **Before a deploy of `main`**: after the new images are pulled and while the old version still runs, branch-previews
  dumps the database (`pg_dump -Fc`) to `/var/apps/preview-backups/flowkey--main/<UTC time>-<old sha>.dump` and keeps the
  newest 14. If the dump fails, the deploy stops and the old version keeps running. Her labels are real work, so
  this is the safety net for a migration that goes wrong. Restore and a daily dump come later.
- **The URL on the pull request**: after a deploy, the workflow posts a commit status `preview`; its *Details* link
  next to the checks opens the preview (or, for `main`, `flowkey.chrisdejager.nl`). That is why the preview job in
  `prod-images.yml` has `statuses: write`.
- **Deleting a branch** removes its preview, volumes included. `main` is kept: an environment is only removed by
  `preview remove flowkey main` on the server.

## Once: server and repository

The server setup is branch-previews' README (*Server setup*, *SSH key for GitHub*, *Environments*): the `preview`
script, wildcard DNS and certificate for `*.chrisdejager.nl`, the nginx config and a deploy user who can pull from
GHCR (the flowkey packages are private). Then, for this repository:

```bash
gh variable set PREVIEW_SSH_HOST        -R chrisdejager/flowkey --body 'deploy@<server>'
gh variable set PREVIEW_SSH_KNOWN_HOSTS -R chrisdejager/flowkey --body "$(ssh-keyscan -t ed25519 <server> 2>/dev/null)"
gh secret   set PREVIEW_SSH_KEY         -R chrisdejager/flowkey < preview_key
```

Until `PREVIEW_SSH_HOST` is set, `prod-images.yml` builds and pushes the images and skips the deploy.

Update the script (also after every new `v1` of branch-previews):

```bash
sudo curl -fsSL -o /usr/local/bin/preview https://raw.githubusercontent.com/chrisdejager/branch-previews/v1/bin/preview && sudo chmod 755 /usr/local/bin/preview
```

Server settings in `/etc/preview.env`:

```bash
PREVIEW_HOST={name}-preview.chrisdejager.nl
PREVIEW_ENV_HOST={name}.chrisdejager.nl
PREVIEW_ROOT=/var/apps/previews
PREVIEW_CONFIG_DIR=/var/apps/preview-config
PREVIEW_BACKUP_ROOT=/var/apps/preview-backups
```

`main` as an environment, and its dump command (the postgres image trusts local connections, so no password):

```bash
printf 'main flowkey\n' > /var/apps/preview-config/flowkey/environments
printf 'exec -T db pg_dump -U flowkey -Fc flowkey\n' > /var/apps/preview-config/flowkey/dump
```

After a change to `/etc/preview.env`, regenerate the nginx config, test it and reload. The config lives in
`sites-available`, with a symlink of the same name in `sites-enabled`:

```bash
preview nginx-config | sudo tee /etc/nginx/sites-available/preview > /dev/null
sudo nginx -t && sudo systemctl reload nginx
```

The environment hostname appears at the next deploy of `main`.

The directory for the dumps, and the nightly cleanup of previews not deployed for 14 days (`main` is kept):

```bash
sudo install -d -o deploy -g deploy -m 700 /var/apps/preview-backups
echo '0 4 * * * deploy /usr/local/bin/preview prune 14' | sudo tee /etc/cron.d/preview-prune
```

Basic auth for all flowkey previews and the environment, on the server (a hash, never the password itself; only a
person sets it):

```bash
printf 'dj:%s\n' "$(openssl passwd -apr1)" > /var/apps/preview-config/flowkey/htpasswd
```

It takes effect at the next deploy of each branch. Phase 1 needs no `.env` there. `DB_PASSWORD` may be set in
`/var/apps/preview-config/flowkey/.env` (the database is only reachable inside the preview's network anyway), with two
catches: PostgreSQL reads it only when it creates an empty database, so a preview that already exists keeps its old
password and must be removed (`preview remove`) to pick it up; and it goes unescaped into `DATABASE_URL`, so use
letters and digits only.

## On the server

```bash
preview list                        # all previews and environments; * = password protected
preview logs flowkey main           # recent logs; grep for the request id from an error message
preview dump flowkey main           # a dump now, next to the ones made before each deploy
ls -l /var/apps/preview-backups/flowkey--main/
preview remove flowkey <branch>     # removes a preview and its data; the next push starts it fresh
```

`preview remove flowkey main` also removes the environment and her data; the dumps stay.

## Locally

The same images, tagged `local`, as their own compose project next to the dev stack:

- `make preview`: build and start on `http://localhost:8090` (`FLOWKEY_PREVIEW_PORT`); keeps its data.
- `make e2e`: `make preview`, the fake source reset to the fixtures, then Playwright (`web/e2e/`).
- Stop it: `docker compose -p flowkey-preview down` (add `--volumes` to drop its data).
