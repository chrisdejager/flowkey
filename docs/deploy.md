# Install Flowkey on a server

What you need:

- A Linux server with Docker (Compose v2), `curl` and `openssl`.
- A hostname for it and a reverse proxy that does HTTPS.
- For real playlists, a **Spotify app** of your own (step 3). In Development Mode an app lets at most 5 Spotify
  accounts log in, the owner needs Premium, and it has a daily quota of its own. Without one Flowkey runs on a made-up
  library.

```mermaid
flowchart LR
    dj([DJ]) -- HTTPS --> proxy[your reverse proxy] -- "127.0.0.1:8090" --> nginx
    subgraph compose[compose.deploy.yml]
        nginx[nginx<br/>the app + /api] --> php[php]
        php --> db[(db)]
        worker["worker<br/>library reads, key and BPM lookups"] --> db
        worker --> analyser["analyser<br/>optional: key and BPM"]
    end
    php --> spotify[(Spotify)]
    worker --> spotify
    worker --> deezer[(Deezer<br/>optional)]
```

## 1. Set up the directory

Pick the latest version on the [releases page](https://github.com/chrisdejager/flowkey/releases). The server needs one
file of the repository, `compose.deploy.yml`, and three files next to it.

```bash
VERSION=vX.Y.Z
mkdir -p /srv/flowkey && cd /srv/flowkey
curl -fsSLO https://raw.githubusercontent.com/chrisdejager/flowkey/$VERSION/compose.deploy.yml
```

**`.env`** holds what `docker compose` itself reads:

```bash
cat > .env <<ENV
COMPOSE_FILE=compose.deploy.yml:compose.override.yml
COMPOSE_PROJECT_NAME=flowkey
DEPLOY_SHA=$VERSION
DEPLOY_CONFIG=.
DEPLOY_NAME=flowkey
FLOWKEY_PROD_PORT=8090
DB_PASSWORD=$(openssl rand -hex 16)
ENV
chmod 600 .env
```

`DB_PASSWORD` is used when the database is created, so do not change it afterwards.

**`compose.override.yml`** brings everything back after a reboot:

```bash
cat > compose.override.yml <<'YAML'
services:
  nginx: { restart: unless-stopped }
  php: { restart: unless-stopped }
  db: { restart: unless-stopped }
YAML
```

**`flowkey.env`** holds the settings of the app. Start with these; step 3 adds Spotify:

```bash
cat > flowkey.env <<ENV
FLOWKEY_COOKIE_SECURE=true
APP_SECRET=$(openssl rand -hex 16)
ENV
chmod 600 flowkey.env
```

## 2. Start it

```bash
docker compose up -d --wait
```

If pulling the images is refused, build them on the server instead and start again:

```bash
git clone --depth 1 --branch $VERSION https://github.com/chrisdejager/flowkey /tmp/flowkey
make -C /tmp/flowkey prod-images
for image in php nginx analyser; do
  docker tag ghcr.io/chrisdejager/flowkey-prod-$image:local ghcr.io/chrisdejager/flowkey-prod-$image:$VERSION
done
```

Point your reverse proxy at `http://127.0.0.1:8090`. With Caddy, which gets the certificate itself, the whole
`Caddyfile` is:

```text
flowkey.example.com {
    reverse_proxy 127.0.0.1:8090
}
```

Open your hostname and log in: you are "Test DJ" on a made-up library. **Anyone can log in this way**, until Spotify is
connected.

## 3. Connect Spotify

1. Create an app on [developer.spotify.com](https://developer.spotify.com/dashboard) that uses the *Web API*, with
   exactly `https://<your hostname>/api/auth/callback` as its *Redirect URI*.
2. Under *User Management*, add the name and e-mail address of every Spotify account that may log in.
3. Add the settings, with the app's *Client ID* (there is no client secret) and your hostname:

   ```bash
   cat >> flowkey.env <<ENV
   FLOWKEY_SOURCE=spotify
   SPOTIFY_CLIENT_ID=<the Client ID>
   SPOTIFY_REDIRECT_URI=https://<your hostname>/api/auth/callback
   TOKEN_ENCRYPTION_KEYS='{"key-1":"$(openssl rand -base64 32)"}'
   TOKEN_ENCRYPTION_CURRENT_KEY_ID=key-1
   ENV
   ```

   `TOKEN_ENCRYPTION_KEYS` seals the Spotify tokens in the database. Keep a copy in a password manager; without it
   everyone has to log in again, and nothing else is lost.
4. Start again with `docker compose up -d --wait`. The made-up library is removed, and the first login starts reading
   the real one in the background.

## 4. Turn on key and BPM (optional)

Flowkey can work out the key and BPM of each track from its 30-second preview on Deezer. That is subject to Deezer's
terms, and it is your own call whether they allow your use. The analyser takes up to 384 MB of memory.

```bash
echo 'COMPOSE_PROFILES=analysis' >> .env
echo 'FLOWKEY_AUDIO_SOURCES=deezer_preview' >> flowkey.env
docker compose up -d --wait
```

To have Flowkey read every DJ's library by itself each night at 03:00 Finnish time, and look up the new tracks:

```bash
echo 'FLOWKEY_NIGHTLY_READ=true' >> flowkey.env
docker compose up -d --wait
```

The lookup starts after the next read of the library (a login, or "Refresh") and takes about 0.7 seconds per track.

## Settings you may want to change

| Setting | File | What it does |
| --- | --- | --- |
| `SPOTIFY_READ_CEILING` | `.env` | A library read stops for the day once the app made this many Spotify calls in 24 hours (600), so there is quota left to insert and play. A large library's first read can take more than a day. |
| `SPOTIFY_READ_RESUME_MARGIN` | `.env` | A stopped read goes on once there is room for this many calls (50) |
| `SPOTIFY_CALL_INTERVAL_MS` | `.env` | The least time between two Spotify calls of a library read (1000) |
| `DEEZER_CALL_INTERVAL_MS` | `flowkey.env` | The least time between two Deezer calls (200) |
| `FLOWKEY_SOURCE_URL` | `.env` | The repository that "Source code" links to; see *Your own changes* |
| `FLOWKEY_NIGHTLY_READ`, `FLOWKEY_NIGHTLY_READ_AT` | `flowkey.env` | `true` reads every library by itself each night, at this time (`03:00`, Finnish time) |
| `FLOWKEY_DEMO` | `flowkey.env` | `true` makes an instance on the made-up library a public demo that is reset every night at 04:00 Finnish time |

Run `docker compose up -d --wait` after a change.

## Keep it running

**Logs**: `docker compose logs php worker`. An error message in the app shows a request id, which is on every log line of
that request ([`debugging.md`](debugging.md)).

**Back up** the database, which holds the labels and BPM corrections:

```bash
docker compose run --rm -T dump > flowkey-$(date +%F).dump
```

**Restore** a backup:

```bash
docker compose stop php worker
docker compose exec -T db pg_restore -U flowkey -d flowkey --clean --if-exists < flowkey-<date>.dump
docker compose up -d --wait
```

**Update** to a new version, after a backup. The database is migrated when php starts:

```bash
VERSION=vX.Y.Z
curl -fsSLO https://raw.githubusercontent.com/chrisdejager/flowkey/$VERSION/compose.deploy.yml
sed -i "s/^DEPLOY_SHA=.*/DEPLOY_SHA=$VERSION/" .env
docker compose pull
docker compose up -d --wait
```

If you build the images yourself, do that (step 2) in place of the pull.

**Replace the token key**, for example when it leaked: add a second key to `TOKEN_ENCRYPTION_KEYS`, make its id
`TOKEN_ENCRYPTION_CURRENT_KEY_ID` and start again. Remove the old key later; whoever did not use Flowkey in between logs
in once more.

## Your own changes

Flowkey is licensed under the AGPL-3.0: whoever uses your version over a network must be offered its source. Push your
changes to a repository of your own, build the images from it (step 2) with a tag or commit of yours as `DEPLOY_SHA`,
and set `FLOWKEY_SOURCE_URL=https://github.com/<you>/<your fork>` in `.env`. "Source code" in the app then opens
exactly what runs.
