# Follow-up slice F9 — Release and deploy of the demo

Log of slice F9, the plan [09-followup-demo.md](../09-followup-demo.md) (approved by the maintainer on 2026-12-21, built in
autopilot after [F8](f8-demo-reset.md)). Why: the demo at `demo-flowkey.example.com` runs the latest release, a
tag `vX.Y.Z`, not whatever `main` is. Built in the git worktree `../flowkey-slice` on `slice/f9-release`, from
`d75d449`. No app code changes.

## What changed

- **`.github/workflows/release.yml`**, on a push of a tag `v*.*.*`, three jobs:
  1. `images`: checks out only `compose.deploy.yml` at the tag, takes the commit with `git rev-parse HEAD`, logs in to
     GHCR with `GITHUB_TOKEN` (`packages: read`) and runs `docker buildx imagetools inspect` on
     `ghcr.io/chrisdejager/flowkey-prod-{php,nginx}:<sha>`. A missing image fails the run with "no prod images for
     <tag> (<sha>): <refs>. Tag a commit whose prod images are built (prod-images.yml on main or its pull request), or
     re-run this workflow once that build is done." Nothing is built or pulled.
  2. `release` (needs `images`, `contents: write`): `gh release create <tag> --verify-tag --generate-notes`, unless
     `gh release view <tag>` finds one already.
  3. `deploy` (needs `images`, `contents: read`, `statuses: write`; skipped while `PREVIEW_SSH_HOST` is unset): the
     tagged commit's `compose.deploy.yml` piped over ssh to `compose-deploy deploy flowkey demo <sha>` with
     `PREVIEW_SSH_HOST`, `PREVIEW_SSH_KNOWN_HOSTS` and `PREVIEW_SSH_KEY`, as in compose-deploy's
     `examples/ci-inline.yml` and its reusable workflow's steps. The URL (compose-deploy's last line) goes in the step
     summary and on the commit as the status `deploy demo`. Job-level concurrency `release-deploy-demo`, not cancelling.
- **Docs**:
  - `deploy.md`: the intro (the demo runs the latest release), the diagram (tag → `release.yml` → image check,
    releases page, deploy of `demo`), "until `PREVIEW_SSH_HOST` is set" covers `release.yml`, *The demo* says how it
    is deployed and lists the maintainer's once steps for the demo (htpasswd, `environments` line, `flowkey--demo.env`, DNS and
    certificate, `v0.1.0`), and a new section *The release* (how to tag, the three steps, a failed image check and its
    re-run, the tag must be on a commit that has `release.yml`).
  - `architecture.md`: the demo "deployed by a release" in *Fit*, and the release in the deploy bullet.
  - `glossary.md`: *Release* (and that it is not a track's release date).
  - `external/README.md`: the ssh variables are used by `release.yml` too; `release.yml` checks the prod images; a row
    for the releases page.
  - `compose.deploy.yml`'s header comment: the demo is deployed by a release tag.
  - README: "Try it" with the demo link; it runs the latest release.

## Decisions

- **The commit comes from git, not `github.sha`.** The job checks out the tag and takes `git rev-parse HEAD`. For a
  lightweight tag the two agree; for an annotated tag `git` is sure to give the commit, which is what the images are
  tagged with. It costs nothing: the deploy needs `compose.deploy.yml` from that commit anyway, and the check fails
  early with a clear message when the file is missing.
- **Release and deploy are two jobs, each after the image check, not after each other.** The release page is
  information and the deploy is the demo: one failing does not hold back the other, and "Re-run failed jobs" redoes only
  the one that failed. The plan's order (check, then release, then deploy) holds for the check; the other two do not
  depend on each other.
- **The status context is `deploy demo`, not `deploy`.** The tagged commit is usually `main`'s, which already has
  `prod-images.yml`'s `deploy` status linking `flowkey.example.com`. The same context would replace that link.
- **Concurrency on the deploy job only** (`release-deploy-demo`, `cancel-in-progress: false`): two tags never deploy at
  once; a deploy waiting behind another is replaced by a newer one, so the last tag pushed wins. On the whole workflow
  it would also cancel the waiting tag's release page.
- **`gh` rather than an action for the release**: it is on the runner, needs no new action, and `gh release view`
  makes "unless the tag already has a release" one `if`.
- **No pre-release handling**: a tag like `v1.0.0-rc.1` matches `v*.*.*` and becomes a normal release. The plan has
  only `vX.Y.Z`; not worth a rule yet.
- **The repo name from the event** (`github.event.repository.name`), as compose-deploy's workflow does, and the image
  names from `${GITHUB_REPOSITORY,,}`, as `prod-images.yml` does.

## Proof

- No automated test is possible for the workflow (plan, *Tests*). It is proven by the first tag, `v0.1.0`: the release
  page and the demo URL.
- **actionlint** 1.7.12 (`docker run --rm -v "$PWD:/repo" -w /repo rhysd/actionlint:latest -color`) on all four
  workflows: `release.yml` has no findings. It reports one older, info-level shellcheck finding in `prod-images.yml`
  (SC2086 at line 62, the unquoted `$target` in the build loop, which is meant to split into `--target prod` or
  nothing). Left as it is: not this slice's.
- `make docs-check`: 21 diagrams in 59 files parse.
- **Full run** on `2ef622e`, `make quality INFECTION_BASE=claude/modest-davinci-uerrrt`, green (exit 0):
  - PHPStan: no errors.
  - PHPUnit: OK, 1048 tests, 11923 assertions; CRAP: all 799 methods below 10.
  - Behat: 15 scenarios, 67 steps passed.
  - Infection: no changed PHP files, nothing to mutate.
  - `fe-quality`: strict build and lint pass; Vitest 463 tests in 34 files pass; Stryker had no changed TypeScript
    files, nothing to mutate.
  - docs-check: 21 diagrams in 60 files parse.
  - Reported without failing: nothing.

## Deviations from the plan

- Release and deploy run side by side after the image check (*Decisions*).
- The status context is `deploy demo` (*Decisions*); the plan left the status optional.
- `external/README.md` and `compose.deploy.yml`'s comment were updated too, as they named the deploy's users.

## Known gaps

- **The workflow has not run.** Its first run is the maintainer's tag `v0.1.0` after the merge.
- **A tag on an older commit after a newer one deploys the older one**: the demo runs the last tag pushed, not the
  highest version. Releases come from `main` in order, so this does not come up.
- **A tag must be on a commit that has `release.yml`**, as GitHub runs the tagged commit's workflows: tags on commits
  before F9 do nothing.
