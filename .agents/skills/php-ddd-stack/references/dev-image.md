# Dev image from CI

How to build the php dev image once in CI and pull it everywhere: laptops, CI jobs and sandboxed environments
such as cloud agent sessions. First built in Taskmaster (2026-11); its `docs/plans/dev-image-ci/` holds the
reasoning.

## Why

- Sandboxed environments often cannot reach `deb.debian.org` or `pecl.php.net`, so `apt-get` and `pecl` in the
  Dockerfile fail there, while common package registries (Packagist, npm, GHCR) still work.
- Docker Hub sometimes answers 429 to anonymous pulls.
- Building once is faster than building on every machine. GitHub Actions has normal internet access, so the
  image is built there.

## The rule that keeps it safe

**The tag is a hash of the contents of `docker/php/`**, taken from the files on disk. It is not `latest`, and it
is not the git commit. It changes exactly when the image's inputs change, uncommitted edits included, so a pulled
image always matches the Dockerfile. `make` falls back to a local build when the tag cannot be pulled, so a laptop
never depends on CI, and needs no GHCR login. A changed Dockerfile builds locally until CI has pushed its tag.

## Files

`docker/php-image-tag.sh`, used by the Makefile and by CI so that both compute the same tag:

```sh
#!/bin/sh
# Prints the tag of the php dev image: a short sha256 over the path and contents of every file in
# docker/php/. It changes exactly when the image's inputs change, so a pulled image always matches
# the Dockerfile on disk (uncommitted edits included).
set -eu
fail() { echo "php-image-tag.sh: $1" >&2; exit 1; }
# Linux and CI have sha256sum; macOS has shasum. Both print "<hash>  <path>", so the tag is the same.
if command -v sha256sum > /dev/null; then sha="sha256sum"
elif command -v shasum > /dev/null; then sha="shasum -a 256"
else fail "needs sha256sum (Linux) or shasum (macOS)"; fi
cd "$(dirname "$0")/php"
tag=$(find . -type f -print0 | LC_ALL=C sort -z | xargs -0 $sha | $sha | cut -c1-12)
[ ${#tag} -eq 12 ] || fail "could not compute the tag (needs find, sort -z, xargs -0)"
echo "$tag"
```

`Makefile`. The image name is defined here only, and `up` and `setup` depend on `php-image` instead of using
`--build`:

```make
export PHP_IMAGE := ghcr.io/<owner>/<repo>-php
export PHP_IMAGE_TAG := $(shell sh docker/php-image-tag.sh)
ifeq ($(PHP_IMAGE_TAG),)
$(error docker/php-image-tag.sh printed no tag, see its message above)
endif

up: php-image ## Start all containers, wait until the database is ready
	docker compose up -d --wait

# Uses the image if it is local, else pulls exactly this tag from GHCR, else builds it here.
php-image: ## Get the php dev image for the current docker/php/: local, else pull from GHCR, else build
	@docker image inspect $(PHP_IMAGE):$(PHP_IMAGE_TAG) > /dev/null 2>&1 \
		|| docker pull $(PHP_IMAGE):$(PHP_IMAGE_TAG) \
		|| { echo "Could not pull $(PHP_IMAGE):$(PHP_IMAGE_TAG) (not built by CI yet, or no GHCR login): building it here."; docker compose build php; }
```

`compose.yaml`, on the `php` service, next to its `build:`. Without make the tag is `local`, which may be an image
from an older Dockerfile, so the README says to start the stack with make:

```yaml
    image: ${PHP_IMAGE:-ghcr.io/<owner>/<repo>-php}:${PHP_IMAGE_TAG:-local}
```

`.github/workflows/dev-image.yml`. It uses plain `docker` commands and no `docker/*-action`s, and pushes with
the workflow's own `GITHUB_TOKEN`, so there is no secret to manage. The image name follows from the repo name:

```yaml
name: dev image

on:
  push:
    paths: [docker/php/**, docker/php-image-tag.sh, .github/workflows/dev-image.yml]
  workflow_dispatch:
    inputs:
      force:
        description: Rebuild and overwrite the tag even if it exists (picks up base image updates)
        type: boolean
        default: false

# One build per branch at a time, so two runs never push the same tag at once.
concurrency: dev-image-${{ github.ref }}

permissions:
  contents: read
  packages: write

jobs:
  build:
    runs-on: ubuntu-24.04
    steps:
      - uses: actions/checkout@v5
      - name: Compute the image name
        id: image
        run: echo "name=ghcr.io/${GITHUB_REPOSITORY,,}-php:$(sh docker/php-image-tag.sh)" >> "$GITHUB_OUTPUT"
      - name: Log in to GHCR
        env:
          GH_TOKEN: ${{ secrets.GITHUB_TOKEN }}
        run: echo "$GH_TOKEN" | docker login ghcr.io -u "$GITHUB_ACTOR" --password-stdin
      - name: Build and push unless the tag exists
        env:
          IMAGE: ${{ steps.image.outputs.name }}
          FORCE: ${{ inputs.force || false }}
        run: |
          if [ "$FORCE" != "true" ] && docker manifest inspect "$IMAGE" > /dev/null 2>&1; then
            echo "$IMAGE already exists, nothing to build."
            exit 0
          fi
          docker buildx build docker/php --target dev --platform linux/amd64 \
            --label "org.opencontainers.image.source=https://github.com/${GITHUB_REPOSITORY}" \
            --tag "$IMAGE" --push
```

Notes:
- **linux/amd64 only.** On an arm64 machine the pull finds no matching image, and `make` builds locally.
- **Base image updates** (a new `php:8.5-fpm` patch) are not picked up by themselves. Run the workflow by hand
  with *force* on, then pull the tag again.

## Pulling

- **The package is private by default** when the repo is. A laptop may `docker login ghcr.io` with a classic GitHub
  token that has only `read:packages` (fine-grained tokens do not support packages). Without a login, `make`
  builds locally.
- **Sandboxed environments** need their own way to authenticate and to reach GHCR's layer host; see the
  environment's own guide.

## Document per project

Record the package and who can pull it in `docs/external/` (software-factory: what lives outside the repo), and
mention in the README that the php image comes from GHCR and that the stack is started with make.
