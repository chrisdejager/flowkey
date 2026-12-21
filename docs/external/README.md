# Outside the repo

What Flowkey uses that lives outside this repository.

| What | Where | Who can use it |
| --- | --- | --- |
| php dev image | GHCR package `ghcr.io/chrisdejager/flowkey-php`, tagged by a hash of `docker/php/` (`docker/php-image-tag.sh`); pushed by `.github/workflows/dev-image.yml` with the workflow's own `GITHUB_TOKEN` | Private, like the repo. A laptop may `docker login ghcr.io` with a classic token with only `read:packages`; without a login `make php-image` builds the image locally |
| preview images | GHCR packages `ghcr.io/chrisdejager/flowkey-prod-php` and `-prod-nginx`, tagged with the commit; pushed by `.github/workflows/prod-images.yml` with the workflow's own `GITHUB_TOKEN` | Private. The VPS's deploy user pulls them after a `docker login ghcr.io` with a classic token with only `read:packages` (`docs/deploy.md`) |
| compose-deploy deploy | Repository variables `PREVIEW_SSH_HOST`, `PREVIEW_SSH_KNOWN_HOSTS`, secret `PREVIEW_SSH_KEY`: a key whose public half may only run `compose-deploy ssh` on the VPS | `prod-images.yml`'s preview job (compose-deploy's workflow); without `PREVIEW_SSH_HOST` it is skipped |
| Claude cloud environment | Network secret *GHCR read:packages token* for `ghcr.io` (a classic token with only `read:packages`, base64-encoded, type Bearer), so a cloud session pulls the php dev image without a login (`docs/debugging.md`, *Claude cloud sessions*) | Chris's cloud sessions |
| `main`'s settings | `/var/apps/deploy-config/flowkey/flowkey--main.env` on the VPS: `FLOWKEY_SOURCE=spotify`, `FLOWKEY_COOKIE_SECURE=true`, `APP_SECRET` (signs the remember-me cookie), `SPOTIFY_CLIENT_ID`, `SPOTIFY_REDIRECT_URI`, `TOKEN_ENCRYPTION_KEYS` with `TOKEN_ENCRYPTION_CURRENT_KEY_ID` (seal her Spotify tokens in the database). Written by a person on the server, `chmod 600`, never in git or CI; a copy of the token keys in a password manager (`docs/deploy.md`, *Spotify, before `main` leaves the fakes*) | php and the worker of `main` only (`env_file`); off fakes the entrypoint refuses to start without them. Previews have no such file and run on fakes |
| the demo's settings | `/var/apps/deploy-config/flowkey/flowkey--demo.env` on the VPS: `FLOWKEY_DEMO=true`, `FLOWKEY_COOKIE_SECURE=true`, a fixed `APP_SECRET`. Written by a person on the server, `chmod 600`, never in git or CI (`docs/deploy.md`, *The demo*) | php and the worker of the demo (the environment `demo`, `demo-flowkey.chrisdejager.nl`) only |
| Spotify app | developer.spotify.com, *Dashboard*, Chris's app in Development Mode: its *Client ID* (no client secret: the login uses PKCE), *Redirect URIs* exactly `https://flowkey.chrisdejager.nl/api/auth/callback`, the *Web API*; *User Management*: the tester list, at most 5 accounts, each with its name and e-mail | Chris, the owner (Premium). Only the accounts on the tester list can log in on `main` |

Tests, local stacks and previews need none of `main`'s settings: they run on fakes, with the fixed token key of
`api/.env`.
