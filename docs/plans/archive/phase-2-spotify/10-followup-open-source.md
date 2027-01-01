# Follow-up O1–O4 — open source

An addition to phase 2, *Resume here* item 4: Flowkey as a public repository under **AGPL-3.0** (2026-12-21,
*Decisions*: others who offer it as a service must open their changes; the maintainer, the only author, keeps every right
themselves; no outside contributions for now). Short plan, then autopilot; built on the session branch.

## What is in the way today

- **The DJ's real export is in the history.** `fixtures/library-sample/` (added in phase 1 slice 12, `e5e8f8f`, and
  removed in F7) holds a subset of their Exportify export: real titles, artists and albums, and their own playlist names
  (user ids anonymised). The current tree no longer has it. `fixtures/exportify-sample` is made up (its README), and
  so is everything from F6 onwards.
- **No licence.** There is no `LICENSE` file, `api/composer.json` says `"license": "proprietary"`, and the README
  says nothing about it.
- **AGPL section 13**: a server that runs Flowkey must offer its users the source of the version it runs. The app has
  no link to it.
- **Images**: the prod images are tagged only by commit (`flowkey-prod-php:<sha>`), and the GHCR packages are
  private. A self-hoster can't pull them by version.
- **The README** is written for us: there's nothing in it for someone who wants to run Flowkey with their own Spotify.
- **CI**: the quality gates run locally because the free Actions minutes ran out (AGENTS.md). A public repo gets free
  minutes, and AGENTS.md already says CI comes back on pull requests then.

## Product

1. **A visitor of any Flowkey** (the demo, `main`, a self-hosted one) sees a small "Source code" link in the footer. It
   opens the source of exactly the version that runs: the repository at that commit. This is the AGPL offer. A
   self-hoster who changes Flowkey points the link at their own repository.
2. **Someone on GitHub** reads in the README what Flowkey is, can try the demo, and can see how to run it:
   - locally on fakes (as today);
   - on a server with their own Spotify app. Each self-hoster brings their own app: Development Mode allows 5 users
     and a daily quota per app.

   The README also names the licence and says contributions are not accepted for now (issues are welcome).
3. **A release** (`v0.2.0` onwards) also tags the images with its version, so `flowkey-prod-php:v0.2.0` is that
   release.

## Architecture

- **Licence**:
  - `LICENSE`: the AGPL-3.0 text, verbatim from gnu.org.
  - The SPDX id (`AGPL-3.0-only` or `-or-later`, *Open for the maintainer* 2) in `api/composer.json` and `web/package.json`.
  - A *Licence* section in the README: copyright the maintainer, AGPL, and commercial licences on request (dual
    licensing).
  - `CONTRIBUTING.md`: no pull requests from others for now, because the copyright must stay theirs; issues welcome. A
    CLA comes first if that changes.
  - No licence header in every file: the SPDX id and `LICENSE` are enough.
- **Source link**:
  - The commit reaches the app as `FLOWKEY_COMMIT`. `compose.deploy.yml` passes `${DEPLOY_SHA}` to php; locally it is
    `local`.
  - The repository URL is `FLOWKEY_SOURCE_URL`, defaulting to `https://github.com/chrisdejager/flowkey`, so a
    self-hoster's fork sets its own.
  - `GET /api/me` stays about the user. A new `GET /api/about` answers `{sourceUrl, commit}`, needs no login, and the
    login screen shows the link too.
  - The link goes to `<sourceUrl>/tree/<commit>`, or to `<sourceUrl>` when the commit is `local`.
  - A footer in the app shell, on every screen, including the login screen.
- **Version tags on the images**: `release.yml`'s image job also runs
  `docker buildx imagetools create -t …:<tag> …:<sha>` for php and nginx (`packages: write`). It copies the manifest
  only; nothing is built or pulled.
- **Self-hosting**: the README links a new section in `docs/deploy.md`, *Running your own*:
  - `compose.deploy.yml` with plain `docker compose` (`DEPLOY_SHA=v0.2.0`, an `.env` with the settings, a reverse
    proxy for HTTPS);
  - their own Spotify app and its redirect URI;
  - the token key;
  - the read budget.

  compose-deploy is one way to run it, not the only one. This is docs only: no new code for self-hosting.
- **Checks before going public**, each done once, with its result in the slice log and the command in
  `docs/dependencies.md`:
  - **Secrets scan** of the whole history with gitleaks (in docker, nothing installed).
  - **Licences of the dependencies**: every Composer and npm package (production and dev) must have a licence
    compatible with AGPL-3.0. `composer licenses` covers Composer; npm gets `npx license-checker-rseidelsohn --summary`,
    or a short script over `package-lock.json` if that would be a new dependency.
  - **The DJ's data elsewhere**: the titles and their playlist names from the old `library-sample` are matched against
    the current tree and every other path in the history (docs, mockups, screenshots, commit messages). The result says
    exactly where the DJ's data is.
- **The DJ's data in the history** (*Open for the maintainer* 1). Two ways:
  - **(a) The DJ's consent:** the history stays as it is. The DJ's playlist names and the music in their library become
    public.
  - **(b) A clean history in a new repository**, recommended without the DJ's consent. Rewriting this repository is not
    enough: GitHub keeps every closed pull request's commits (`refs/pull/*/head`) and serves them by sha, so the DJ's
    export stays reachable. Instead:
    1. `git filter-repo --invert-paths --path fixtures/library-sample` (plus whatever the scan above finds) on a fresh
       clone.
    2. The maintainer renames this repository to `flowkey-archive` (it stays private, with its pull requests).
    3. The maintainer creates a new private `flowkey` and pushes the rewritten history to it. The name stays `flowkey`, so
       compose-deploy's instances (`flowkey--main`, the demo, the volumes with the DJ's labels) and the image names stay
       the same.
    4. The maintainer sets the repository variables and secret again (`PREVIEW_SSH_*`) and grants the new repository access to the
       GHCR packages.
    5. Only then does the maintainer make it public.

    Commit shas change, so old links to commits and pull requests point to the archive.
- **CI back on pull requests** once the repository is public (AGENTS.md): `quality.yml` gets `pull_request` again,
  and AGENTS.md and `docs/dev-image.md` drop "local only".
- **The GHCR packages public** (in GitHub's package settings): `flowkey-php`, `flowkey-prod-php`,
  `flowkey-prod-nginx`. Then a clone pulls the dev image without a login, and a self-hoster pulls the release images.

## Tests

- **API test**: `GET /api/about` without a login answers the source URL and the commit from the environment.
- **Component test**: the footer link on the login screen and on a screen after login; `/tree/<commit>`, or the bare
  URL for `local`. Stryker covers the URL rule.
- **`make e2e`**: unchanged (the link adds no flow).
- **`release.yml`**: actionlint. Its version tags are proven by the next release, `v0.2.0`.
- **The checks** (secrets, licences, the DJ's data) are one-off runs with their output in the log. They are not gates.
- **By hand**: the README's local steps from a fresh clone.

## Slices

- **O1. Licence and source link** (depends on: F9). `LICENSE`, the SPDX ids, the README's licence section,
  `CONTRIBUTING.md`, `GET /api/about`, the footer link, `FLOWKEY_COMMIT` and `FLOWKEY_SOURCE_URL` in compose.
- **O2. Releases for others** (depends on: O1). Version tags on the images in `release.yml`; the README for others;
  *Running your own* in `deploy.md`.
- **O3. Checks before going public** (depends on: none). The secrets scan, the dependency licences and the search for
  the DJ's data, with their findings. If (b) is chosen: a script `tools/clean-history.sh` that does the rewrite on a
  fresh clone and checks that no path of the DJ's export is left. The maintainer runs it; it never touches this
  repository's remote.
- **O4. CI on pull requests** (depends on: the repository is public). `quality.yml` on `pull_request`; AGENTS.md and
  `docs/dev-image.md`.
- **Then the maintainer, once**:
  1. (a) the DJ's consent, or (b) the rename, the new repository, the push of the rewritten history, the variables,
     secret and package access.
  2. The GHCR packages public.
  3. The repository public.
  4. Tag `v0.2.0`.

## Least confident

1. GitHub's pull-request refs: that a rewritten history in the same repository still exposes the old commits. I'm sure
   GitHub keeps `refs/pull/*/head` of closed pull requests. GitHub Support can remove cached views and refs on
   request, which would be the alternative to a new repository; I have not used that.
2. The search for the DJ's data relies on matching titles and playlist names from the old sample. Something the DJ made
   by hand, like a screenshot of their real library, would not match. Only a few files in the history are images, so
   they can be checked by eye.
3. The footer is new UI. It isn't in `docs/design.md` yet, so O1 adds a small footer to it: muted text, one link.

## Open for the maintainer

1. **The DJ's data in the history**: (a) their consent, or (b) a clean history in a new repository (recommended without
   their consent).
2. **`AGPL-3.0-only` or `AGPL-3.0-or-later`.** Recommended: `-only`. Then you decide whether a future AGPL version
   applies, not the FSF. For dual licensing both work, since you are the only author.
3. **CI on pull requests** again once the repository is public (O4): yes or no.

## Not in these slices

- A CLA, until contributions are accepted.
- The version string in the UI: the footer shows the commit, and the release page links a tag to its commit.
- A Docker Hub mirror, a Helm chart, or one-click deploys.
