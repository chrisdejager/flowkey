# Deploy: the preview build

Every branch runs as a preview on the VPS, made by [branch-previews](https://github.com/chrisdejager/branch-previews):
`https://flowkey--<branch>.<preview host>`. The preview of `main` is the one she tries. Nothing is built on the server.

```mermaid
flowchart LR
    push([git push]) --> ci[prod-images.yml<br/>build job]
    ci -- "flowkey-prod-php:&lt;sha&gt;<br/>flowkey-prod-nginx:&lt;sha&gt;" --> ghcr[(GHCR)]
    ci --> job[preview job<br/>branch-previews workflow]
    job -- "ssh: preview deploy flowkey &lt;branch&gt; &lt;sha&gt;<br/>+ compose.preview.yml" --> server
    subgraph server[VPS]
        host[host nginx<br/>HTTPS + basic auth] -- unix socket --> nginx[nginx<br/>built app + /api]
        nginx --> php[php<br/>PHP-FPM, prod]
        php --> db[(db)]
        php --> vol[(fake-source volume)]
    end
    ghcr -. pull .-> server
    dj([DJ]) -- HTTPS --> host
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
- **Deleting a branch** removes its preview, volumes included.

## Once: server and repository

The server setup is branch-previews' README (*Server setup*, *SSH key for GitHub*): the `preview` script, wildcard
DNS and certificate, the nginx block and a deploy user who can pull from GHCR (the flowkey packages are private).
Then, for this repository:

```bash
gh variable set PREVIEW_SSH_HOST        -R chrisdejager/flowkey --body 'deploy@<server>'
gh variable set PREVIEW_SSH_KNOWN_HOSTS -R chrisdejager/flowkey --body "$(ssh-keyscan -t ed25519 <server> 2>/dev/null)"
gh secret   set PREVIEW_SSH_KEY         -R chrisdejager/flowkey < preview_key
```

Until `PREVIEW_SSH_HOST` is set, `prod-images.yml` builds and pushes the images and skips the deploy.

Basic auth for all flowkey previews, on the server (a hash, never the password itself; only a person sets it):

```bash
printf 'dj:%s\n' "$(openssl passwd -apr1)" > /srv/preview-config/flowkey/htpasswd
```

It takes effect at the next deploy of each branch. Phase 1 needs no `.env` there. `DB_PASSWORD` may be set in
`/srv/preview-config/flowkey/.env` (the database is only reachable inside the preview's network anyway), with two
catches: PostgreSQL reads it only when it creates an empty database, so a preview that already exists keeps its old
password and must be removed (`preview remove`) to pick it up; and it goes unescaped into `DATABASE_URL`, so use
letters and digits only.

## On the server

```bash
preview list                        # all previews; * = password protected
preview logs flowkey main           # recent logs; grep for the request id from an error message
preview remove flowkey main         # removes the preview and its data; the next push to main starts it fresh
```

## Locally

The same images, tagged `local`, as their own compose project next to the dev stack:

- `make preview`: build and start on `http://localhost:8090` (`FLOWKEY_PREVIEW_PORT`); keeps its data.
- `make e2e`: `make preview`, the fake source reset to the fixtures, then Playwright (`web/e2e/`).
- Stop it: `docker compose -p flowkey-preview down` (add `--volumes` to drop its data).
