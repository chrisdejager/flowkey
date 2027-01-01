# Follow-up slice O3 — Checks before going public

Log of slice O3, the plan [10-followup-open-source.md](../10-followup-open-source.md) (approved by the maintainer on
2026-12-21, built in autopilot). Why: before the repository goes public, no secret, no dependency whose licence
clashes with AGPL-3.0-only, and none of the DJ's real data in what gets published. The maintainer chose a clean history in a new
repository (*Decisions*, 2026-12-21, way (b)). Built in the git worktree `../flowkey-o3` on `slice/o3-checks`, from
`eefa5a4`. No app code changes.

## What changed

- **`tools/clean-history.sh <source> <new-directory>`**: a fresh clone of its own (it refuses a directory that exists
  or lies inside a git checkout, and a source without commit `8dbcd1b`), the DJ's data read from the old versions of
  `fixtures/library-sample` into a temporary directory outside the clone, `git filter-repo --invert-paths --path
  fixtures/library-sample` (git-filter-repo 2.47.0 from PyPI in a throwaway venv), then the checks: no remote left, no
  object under the path, and none of their Spotify ids, album-art hashes or playlist names in any object of any ref
  (file contents, file names, commit messages, tags). It never pushes and prints the next steps.
- **`docs/deploy.md`**, *A clean history for the public repository*: the maintainer's steps, from merging to the public
  repository.
- **`docs/dependencies.md`**, *Licences and secrets: before going public*: the licence checks for Composer and npm and
  the gitleaks command, with the known findings.

## 1. Secrets

gitleaks 8.30.1 (`zricethezav/gitleaks:latest`, in docker) over a scratch clone with every local branch plus every ref
on GitHub fetched into it read-only (4 branches, the tag `v0.1.0`, 34 `refs/pull/*/head`): 301 commits, nothing on
GitHub that the local repository lacks. gitleaks reads `git log -p`, which skips merge diffs (262 commits scanned);
a second run with `--log-opts="--all -m"` (300 commits) finds the same three places again, in merges `68ccae1` and
`90f84af`, nothing new.

**4 findings, all test or dev values, none a real secret:**

| Rule | Where | First commit | What it is |
| --- | --- | --- | --- |
| generic-api-key | `api/tests/Integration/Account/AccessTokensTest.php` | `d311f61` | the test's token key |
| generic-api-key | `api/tests/Unit/Account/Infrastructure/TokenCipherTest.php` (2) | `f27703b` | the old and new key of the key-rotation test |
| generic-api-key | `api/.env.dev` | `a03702d` | `APP_SECRET` of the dev environment, from Symfony's recipe (slice 1) |

`APP_SECRET` of a deployed instance comes from its own settings file; the prod entrypoint refuses to start off the
fakes without one and makes a random one on fakes. The fixed token key of the fake source in `api/.env` (key id
`fake`) is a test value, documented there; gitleaks does not flag it.

Also searched every blob of every ref by hand, with nothing found: private keys (`BEGIN … PRIVATE`), ssh public keys,
GitHub tokens (`ghp_`, `github_pat_`), AWS and Slack keys, htpasswd hashes (`$apr1$`, `$2y$`), a Spotify client secret
or id with a value, public IPv4 addresses. The rewritten history gives the same 4 findings.

## 2. Dependency licences

**None incompatible with AGPL-3.0-only.** Production and dev, from the lock files:

- **Composer** (`composer licenses --locked`, 68 packages + 54 dev): MIT 88, BSD-3-Clause 31, Apache-2.0 3
  (`sanmai/pipeline`, `sanmai/later`, `sanmai/duoclock`, Infection's).
- **npm, `web/package-lock.json`** (686 packages, 10 production: Angular, rxjs, tslib, zod, `@standard-schema/spec`,
  all MIT): MIT 571, Apache-2.0 44, ISC 22, BSD-2-Clause 16, MPL-2.0 12, BSD-3-Clause 8, 0BSD 5, BlueOak-1.0.0 3,
  MIT-0 2, `(Apache-2.0 AND BSD-3-Clause)` 1, CC-BY-4.0 1, CC0-1.0 1.
- **npm, `tools/docs-check/package-lock.json`** (152, all of a dev tool): MIT 93, ISC 34, BSD-3-Clause 8,
  Apache-2.0 7, BSD-2-Clause 2, MIT-0 2, and one each of the ones below plus BlueOak-1.0.0, CC0-1.0, Unlicense.

Not plainly permissive, each judged:

| Package | Licence | Where | Why it is fine |
| --- | --- | --- | --- |
| `lightningcss` and its 11 platform builds | MPL-2.0 | web, dev | MPL-2.0 allows the GPL family as secondary licence; a build tool, not shipped |
| `caniuse-lite` | CC-BY-4.0 | web, dev | browser data the Angular build reads; never in the app |
| `dompurify` | MPL-2.0 OR Apache-2.0 | docs-check | Apache-2.0 chosen |
| `elkjs` | EPL-2.0 OR GPL-3.0-or-later | docs-check | GPL-3.0 chosen; GPLv3 section 13 allows combining with AGPLv3 |
| `khroma` | none in the lock | docs-check | its own `license` file is MIT |

The npm list comes from a short script over the lock files' `license` fields (in `docs/dependencies.md`), not from a
checker package: nothing added, nothing fetched but the `node:24-alpine` image.

## 3. The DJ's data elsewhere

The DJ's real export was in `fixtures/library-sample` in 4 commits only: `e5e8f8f` (slice 12, added), `799a177`,
`e4043ea` and `2f8a0d0`. F6 (`8dbcd1b`, then `35335c1`, `857259b`) replaced it with the made-up library under the same
path, and F7 (`20d3a7a`) removed the path. So the DJ's data was read from those 4 versions, not from `20d3a7a^`, which
is the made-up one: 7,247 Spotify ids (tracks, albums, artists) and album-art hashes, 318 playlist names (file names and
the names in `playlists.csv`), 1,873 track titles, 3,504 artist and album names. Searched, outside that path: all 2,343
blobs of all 301 commits of every ref (current tree, docs, mockups, specs, tests, tools, the spike), commit messages,
branch and tag names.

**The DJ's data is nowhere else.** No Spotify id of their library in any other file or commit message; no title, artist
or album of theirs except as below; no playlist name of theirs except as below. Way (b) removes it by that one path.

What matched, and why it stays:

- **Names the made-up library keeps on purpose** (plan 07, approved): the seven set dates (`10.1.2025` … `23.1.2026`),
  the rhythm playlists (`Flowing 2025`, `Staccato 2026`, …), `Liked Songs`. In the generator, tests, docs, the demo's
  screenshots and a few commit messages.
- **`Perjantaitanssit 26.9.2025`**: the made-up greyed-rows set of `extra-playlists.json` (slice 8), with its made-up
  local file and episode ("Arriving in the body…").
- **"Warming up (1)"**: one of the DJ's playlist names, as the example in a code comment of how a file name becomes a
  playlist name (`api/src/Library/Infrastructure/Fake/Sample/PlaylistNames.php`, before that
  `tools/library-sample/names.mjs`). Plain words; the clean-history check leaves it out.
- **Single words and short names** that are also plain words or code: `flow`, `sleep`, `Free`, `Latin`, `Staccato`,
  `devotion`; titles like `Integration`, `Afterglow`, `Open`, `Release`; `20 11` (a time in a test).
- **Real artist names**: `tools/library-sample/sample.test.mjs` in `35335c1` held `REAL_ACTS`, about 70 well-known acts
  of the scene for a denylist test (F6 review), and that version of `f6-sample-library.md` named 12 of them; `857259b`
  removed the list (real names by accident don't matter). About 30 of them are also in the DJ's library, as any
  list of the genre's best-known acts would be: public names, not their export. They stay.
- **`api/tests/Fixtures/spotify/*.json`**: made-up API responses ("The DJ", "A Friend", "Friday Flow 2026-12"); the
  playlist id `3cEYpjA9oz9GiPac4AsH4n` is the example id of Spotify's own Web API docs. No id of the DJ's library.
- **The 5 PNGs** (`docs/plans/archive/phase-2-spotify/slices/f8-demo-reset/`), checked by eye: the demo on the made-up
  library, signed in as Test DJ, and the login screen.
- **Other paths that held CSVs or exports**: `fixtures/exportify-sample` (made up, its README), `tools/library-sample`
  (F6's generator, made-up output), `spike/` (Python scripts and their bytecode: no ids, no tokens, no playlist names;
  only the checkout path `/home/user/flowkey` in the `.pyc` files).

Commit messages need no scrubbing, so the script has no `--replace-message`.

## 4. The clean history, tried here

`tools/clean-history.sh` on this machine, from the local checkout and from GitHub (read-only clone; nothing pushed):

| Source | Before | After | Check |
| --- | --- | --- | --- |
| `/home/user/flowkey` (8 local branches) | 303 commits, 3.51 MiB | 303 commits, 2.48 MiB | no path left, none of the DJ's ids or names |
| `https://github.com/chrisdejager/flowkey` (4 branches, `v0.1.0`) | 301 commits, 3.87 MiB | 301 commits, 2.84 MiB | no path left, none of the DJ's ids or names |

No commit becomes empty (every commit that touched the path changed other files too), so the count stays. `main`'s
tree after the rewrite is the same tree object as before (`c166ede`): only shas change, not a file. The refusals
were tried too: an existing directory, a directory inside `/home/user/flowkey`, a missing argument, a repository
without `8dbcd1b`. The check itself finds all 7,247 ids in the history before the rewrite.

Steps 1–4 took about 5 s (the venv's pip install most of it).

## Decisions

- **The DJ's data from the 4 real versions, not `20d3a7a^`.** F6 replaced their export with the made-up library under
  the same path, so the last version before F7 is the made-up one; matching against it would have found the made-up
  library everywhere and their data nowhere.
- **The script clones itself, from GitHub or a path.** the maintainer runs it with the GitHub URL, so every branch and tag on
  GitHub comes along (a local checkout lacks branches it never checked out). The safety is that it works only in a
  new directory outside any checkout and that filter-repo removes `origin`; the script checks that no remote is left.
  It never takes the old repository as its own origin to push to.
- **Push `main` only, without `v0.1.0`.** The other branches are merged and old; the tag's rewritten commit has no
  prod images, so `release.yml` would fail on it. `v0.2.0` is the first release of the public repository.
- **Variables, secret and package access before the push**: the first push to `main` runs `prod-images.yml`, which
  pushes images and deploys `main`.
- **git-filter-repo in a throwaway venv**, not in docker: a container would need the proxy's CA here, and filter-repo
  needs only git and python3, which a laptop has.
- **The check matches whole words, case-insensitive**, the DJ's ids and their playlist names with a date or more than
  one word, at least 8 characters, less the names the made-up library keeps and "Warming up (1)". Single words would
  match plain English and code.

## Proof

- Fast checks: shellcheck on `tools/clean-history.sh` clean; the script end to end from the local checkout and from
  GitHub (section 4), its refusals, and its check against the history before the rewrite (all 7,247 ids found);
  the documented licence commands run as written; `make docs-check`: 21 diagrams parse.
- Full run on `e447a89` (the merge of the session branch with O1, base `claude/modest-davinci-uerrrt`): `make quality`
  green: PHPStan max no errors, PHPUnit 1050 tests (11,932 assertions), CRAP all 801 methods below 10, Infection
  nothing to mutate (no PHP changed), Behat 15 scenarios (67 steps), `make fe-quality` (strict build, lint, Vitest
  470, Stryker nothing to mutate), Mermaid 21 diagrams in 63 files parse. `make e2e` not run: no flow changed (and O2
  owns it). Reported, not failing: none.

## Not verified

- Whether the GHCR packages "inherit access" from the old repository: if they do, *Manage Actions access* still needs
  the new repository added. Whether a package stays linked to the renamed repository (it keeps the repository's id;
  GitHub's docs do not say).
- Whether Actions minutes are left on the account when the new private repository gets its first push.
- The merge-button settings of the old repository (to copy to the new one).
- Whether GitHub's secret scanning or push protection, on by default for public repositories, flags the test keys.
- The GitHub steps themselves (rename, variables, package access, visibility) are from GitHub's docs, read on
  2026-12-21; not done.
