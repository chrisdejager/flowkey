# Outside the repo

What Flowkey uses that lives outside this repository.

| What | Where | Who can use it |
| --- | --- | --- |
| php dev image | GHCR package `ghcr.io/chrisdejager/flowkey-php`, tagged by a hash of `docker/php/` (`docker/php-image-tag.sh`); pushed by `.github/workflows/php-image.yml` with the workflow's own `GITHUB_TOKEN` | Private, like the repo. A laptop may `docker login ghcr.io` with a classic token with only `read:packages`; without a login `make php-image` builds the image locally |

Phase 1 has no runtime secrets. The VPS (slice 10) and the Spotify spike (slice 11) add theirs here: see
`docs/plans/phase-1-interaction/02-architecture.md`, *External*.
