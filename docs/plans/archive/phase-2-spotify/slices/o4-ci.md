# Follow-up slice O4 — CI on pull requests

Log of slice O4, the plan [10-followup-open-source.md](../10-followup-open-source.md) (approved by the maintainer on
2026-12-21, built in autopilot once the repository was public). Why: the quality gates ran locally only since
2026-12-01, when the private repository's free Actions minutes ran out; a public repository's minutes are free, and
AGENTS.md said CI comes back on pull requests then. Built on the session branch `claude/quirky-knuth-8i0h9x`, from
`28820d9` (`main`, the commit of `v0.2.0`).

## Before this slice (2026-12-22 and 23)

- The clean history is the new `chrisdejager/flowkey` (created 2026-12-22); the old repository, with `v0.1.0`, is
  `flowkey-archive`. The maintainer made the repository public on 2026-12-23 and pushed `v0.2.0` on `28820d9`: `release.yml`
  passed (`images`, `version-tags`, `release`, `deploy`), the release page is there and the demo answers
  `/api/about` with commit `28820d9`.
- The php dev image `flowkey-php:bf47ab5c1edf` was missing from GHCR (the packages were deleted before the move, and
  `dev-image.yml` runs only on a push that touches `docker/php/`). Run by hand on `main` (Actions → dev image → Run
  workflow), then pulled by `make php-image` in a cloud session.
- The cloud environment's GHCR token (*Outside the repo*) had expired: GHCR answered `UNAUTHORIZED` ("User cannot be
  authenticated with the token provided") for existing packages and `NAME_UNKNOWN` for missing ones, so a missing
  package and a dead token look alike from `docker pull`. The maintainer saved a new classic `read:packages` token, base64,
  type Bearer.

## What changed

- **`quality.yml`** runs on `pull_request` again, next to the manual run. `pull_request`, not `pull_request_target`:
  a pull request from a fork gets a read-only token and no secrets (the workflow needs none; the GHCR login uses the
  workflow's own token, `packages: read`). The mutation base of a pull request is `origin/<base branch>`
  (`github.base_ref`): the checkout is its merge with the base branch, so the diff is exactly its own change, also for
  a stacked pull request whose base is not `main`. A manual run keeps its old bases (`origin/main` on a branch,
  `HEAD` on `main`, where `full=true` is the useful run). `inputs.full` is empty on a pull request, so the full
  mutation run is manual only. The concurrency group (`github.ref`, `refs/pull/<n>/merge` for a pull request) lets a
  new push replace a run still going.
- **AGENTS.md**: the gates run locally before a push and in CI on every pull request; the history of why they were
  local only stays in one sentence.
- Not changed: `prod-images.yml` still builds only for pull requests and `main`.

## Deviations from Gate 3

- The plan names `docs/dev-image.md` for O4; it is unchanged, as it never said the gates run locally only (checked by
  grep; it only describes how CI builds and pushes the dev image).

## Proof

- `quality.yml` parses (`yaml.safe_load`: triggers `pull_request` and `workflow_dispatch`); `make docs-check` passes.
- The trigger itself runs on the first pull request after the merge: the run should appear under Actions → quality
  for the pull request, with the mutation base `origin/main`.

## Not verified

- The first run on a pull request has not been seen yet (no pull request was open when this was built).
- Whether the three GHCR packages are public could not be checked from the cloud session (it always sends the maintainer's
  token). On a laptop: `docker logout ghcr.io && docker pull ghcr.io/chrisdejager/flowkey-prod-nginx:v0.2.0`.
