# Outside the repo

What Flowkey uses that lives outside this repository.

| What | Where | Who can use it |
| --- | --- | --- |
| php dev image | GHCR package `ghcr.io/chrisdejager/flowkey-php`, tagged by a hash of `docker/php/` (`docker/php-image-tag.sh`); pushed by `.github/workflows/dev-image.yml` with the workflow's own `GITHUB_TOKEN` | Private, like the repo. A laptop may `docker login ghcr.io` with a classic token with only `read:packages`; without a login `make php-image` builds the image locally |
| preview images | GHCR packages `ghcr.io/chrisdejager/flowkey-prod-php` and `-prod-nginx`, tagged with the commit; pushed by `.github/workflows/prod-images.yml` with the workflow's own `GITHUB_TOKEN` | Private. The VPS's deploy user pulls them after a `docker login ghcr.io` with a classic token with only `read:packages` (`docs/deploy.md`) |
| compose-deploy deploy | Repository variables `PREVIEW_SSH_HOST`, `PREVIEW_SSH_KNOWN_HOSTS`, secret `PREVIEW_SSH_KEY`: a key whose public half may only run `compose-deploy ssh` on the VPS | `prod-images.yml`'s preview job (compose-deploy's workflow); without `PREVIEW_SSH_HOST` it is skipped |
| Claude cloud environment | Network secret *GHCR read:packages token* for `ghcr.io` (a classic token with only `read:packages`, base64-encoded, type Bearer), so a cloud session pulls the php dev image without a login (`docs/debugging.md`, *Claude cloud sessions*) | Chris's cloud sessions |
| basic auth | `/var/apps/preview-config/flowkey/htpasswd` on the VPS: a hash, never in the repo | The host nginx of compose-deploy, for every flowkey preview |

Phase 1 has no other runtime secrets. The Spotify spike (slice 11) adds its own here: see
`docs/plans/phase-1-interaction/02-architecture.md`, *External*.
