# Slice 10 — VPS, as branch previews

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`.

Changed before the build (Chris, 2026-11-28): the preview deploy of his branch-previews repo replaces
`compose.vps.yaml`, `deploy/nginx-host.conf.example` and `make deploy`. Its rules: CI builds and pushes the images,
the server only pulls; `compose.preview.yml` is the one file the server gets; a service `nginx` on port 80; no bind
mounts of code. How it fits: `docs/deploy.md`.

- [x] 10a. php image, target `prod` (`docker/php/Dockerfile`): the `base` stage plus `composer install --no-dev`, the
  app's own directories, the fixtures at `/fixtures`, the cache warmed, `USER www-data`. The app files come from the
  extra build context `app` (the repo), so the dev image keeps its small context and there is one Dockerfile for
  PHP. `docker/php/prod-entrypoint.sh`: migrations, seed only when the fake source has no state yet, index sync, then
  PHP-FPM. The dev image's tag is a hash of all of `docker/php/`, so this change, and every later edit of the prod stage or
  the entrypoint, gives a new dev tag that `dev-image.yml` builds and everyone pulls once. Accepted: one Dockerfile
  for PHP is worth an occasional rebuild.
- [x] 10b. nginx image (`docker/nginx/Dockerfile`): `ng build` on node:24-alpine, then nginx:1.30-alpine with
  `prod.conf` (the built app with an `index.html` fallback for deep links, `/api/` to `/app/public/index.php` in the
  php container, `index.html` not cached). The request id map and log format moved to `request-id.conf`, used by
  both configs; it is `00-request-id.conf` in `conf.d`, because conf.d is read in alphabetical order (found when the
  first build would not start: `unknown log format "with_request_id"`).
- [x] 10c. `compose.preview.yml`: nginx, php (healthy once PHP-FPM listens, so after the entrypoint), db, volumes for
  the database and the fake source. Images by `${PREVIEW_SHA:-local}`. Locally published on
  `127.0.0.1:${FLOWKEY_PREVIEW_PORT:-8090}`; branch-previews removes published ports on the server.
- [x] 10d. `.github/workflows/prod-images.yml`: on every push both images, tagged with the commit;
  then branch-previews' reusable workflow (`@v1`), only when `PREVIEW_SSH_HOST` is set, also on branch delete.
  Branch pushes only (no tags); one run per branch name, so a delete cancels that branch's build and never `main`'s.
  Layer cache: a `buildcache` tag per image in GHCR.
- [x] 10e. Playwright: `@playwright/test` 1.65.1 (the e2e runner; the same version as taskmaster), `web/e2e/set.spec.ts`
  with the two flows of the test plan, `compose.e2e.yml` (the official image on the preview's network), `make e2e`
  (builds and starts the preview, resets the fake source to the fixtures, runs Playwright). Type-checked by
  `make fe-build`, linted by `make fe-lint`. No retries: a retry of the insert would find a changed fake source.
  `quality.yml` runs `make e2e` after `make quality`, with the traces as an artifact on failure.
- [x] 10f. Docs: `docs/deploy.md` (new), Gate 2 (Fit, deploy, External, decision 11), Gate 3 (files, test plan),
  `docs/debugging.md`, `docs/external/README.md`, the slice plan.

- [x] 10g. Clearer workflow names (Chris, 2026-11-30): `php-image.yml` became `dev-image.yml` (the one dev image,
  no code inside) and the new `images.yml` became `prod-images.yml` (the two images with the code, then the deploy);
  the reference in the php-ddd-stack skill too. Taskmaster gets the same rename in a `harness/` PR of its own.

Proof: `make preview` serves the app on :8090 (`/`, a deep link and `/api/playlists` answer 200, `X-Request-Id` on
every response, `Cache-Control: no-cache` on `index.html`); `make e2e`: 2 passed, also on a second run (the reset). `make test` and `make quality` green (PHPUnit 344, Behat 12,
PHPStan, CRAP, lint, Vitest 265, Mermaid; nothing changed to mutate). Independent review: two majors (the
concurrency group on delete, e2e outside the lint) and minors, all fixed.

Not proven here: the deploy itself (no server variables yet) and the basic auth, which is branch-previews' host nginx.
