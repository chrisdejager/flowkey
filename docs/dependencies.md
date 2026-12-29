# Dependencies

Few packages, each justified in the plan that brought it in (AGENTS.md, *Minimal dependencies*). Every version is
pinned exactly in its manifest, so an update is always a visible, reviewed change; the lock files pin the rest.

| Where | Manifest | Lock file | Runs in |
| --- | --- | --- | --- |
| Backend | `api/composer.json` | `api/composer.lock` | `php` container |
| Frontend | `web/package.json` | `web/package-lock.json` | `web` container |
| Mermaid check | `tools/docs-check/package.json` | `tools/docs-check/package-lock.json` | `web` container, `-w /tools/docs-check` |
| PHP image | `docker/php/Dockerfile` | the image tag (a hash of `docker/php/`) | built in CI, see `make php-image` |
| Analyser image | `docker/analyser/requirements.txt` (Essentia, NumPy, soundfile and theirs, all pinned; base `python:3.13-slim`) | the same file: installed with `--no-deps` | `analyser` container, built by `make analyser-image` |

## Update a package

1. Change its exact version in the manifest (no `^` or `~`), then let the tool update the lock file:
   - backend: `docker compose exec php composer update <vendor/package> --with-dependencies`;
   - frontend: `docker compose exec web npm install <package>@<version> --save-exact`;
   - Mermaid check: the same with `-w /tools/docs-check`.
   - analyser: change the version in `docker/analyser/requirements.txt` and every package it now pulls in (`docker run
     --rm flowkey-analyser:local pip freeze` after a build without `--no-deps` shows them), then `make analyser-image`
     and the analyser's test (`--filter AnalyserTest`). A new Essentia can give other keys and BPMs: check it on the
     spike's previews and give the origin a new version (`DeezerPreviewSource`, `deezer_preview/essentia-2`).
2. Read what came along. Symfony Flex may add recipe files (config, folders): keep only what the app uses and
   leave the package's entry in `api/symfony.lock`, or Flex adds the files again (slice 2 removed the
   `symfony/translation` recipe that Behat brought in). No generated agent-instruction files (AGENTS.md).
3. Run `make setup` (installs from the lock files as a fresh clone would), then `make quality` and `make test`.
4. One commit per update or group of related updates: why, what changed, how proven.

A new package needs a one-line justification in the current plan first; a major upgrade of the stack (Symfony,
Angular, PHP, PostgreSQL) is a plan of its own.

## Known vulnerabilities: `make audit`

`make audit` runs `composer audit --locked` (backend) and `npm audit` (frontend) against the lock files, in
throw-away containers, so it needs no running stack. Both always run, so one report shows everything; it fails when
either finds an advisory. It does not cover the analyser's Python packages, which make no network calls and get only the
bytes Flowkey sends; their versions move only with a reviewed change of `requirements.txt`. It needs the internet and can turn red without a change of ours, so it is not part of
`make quality`: run it before a release and after every update.

When it is red: update the affected package as above. When the fix is in a dependency of a dependency that has no
release yet, pin the patched version with npm `overrides` (as `web/package.json` does for `minimatch` and `qs` under
Stryker) or a Composer constraint, with a comment in the plan, and remove the pin once the parent package catches up.

## Licences and secrets: before going public

Two checks, done once before the repository went public (results: `docs/plans/phase-2-spotify/slices/o3-checks.md`)
and worth repeating before a release that brings in new packages. Neither needs the stack, and nothing gets installed.

**Licences.** Flowkey is AGPL-3.0-only, so every package, production and dev, must have a licence compatible with it:
permissive ones (MIT, BSD, ISC, Apache-2.0, 0BSD, BlueOak-1.0.0, Unlicense, CC0-1.0), MPL-2.0 (allows the GPL as a
secondary licence), or a choice that includes the GPL-3.0. Data under CC-BY-4.0 is fine for a build tool whose data
never ships in the app (`caniuse-lite`, which the Angular build reads). Composer, from the lock file:

```bash
docker run --rm -v "$PWD/api:/app:ro" -w /app -e COMPOSER_HOME=/tmp \
  ghcr.io/chrisdejager/flowkey-php:$(sh docker/php-image-tag.sh) composer licenses --locked --format=summary
```

npm, both lock files, from their `license` fields: it counts the licences and lists every package outside the plainly
permissive ones, to judge by hand (a package without the field in the lock: read its own `LICENSE`).

```bash
docker run --rm -v "$PWD:/repo:ro" -w /repo node:24-alpine node -e '
const plain = ["MIT", "ISC", "BSD-2-Clause", "BSD-3-Clause", "Apache-2.0", "0BSD", "MIT-0"];
for (const lock of process.argv.slice(1)) {
  const counts = {};
  for (const [path, p] of Object.entries(require(`/repo/${lock}`).packages)) {
    if (path === "") continue;
    const licence = p.license ?? "(not in the lock)";
    counts[licence] = (counts[licence] ?? 0) + 1;
    if (!plain.includes(licence)) console.log(`  ${path.replace(/.*node_modules\//, "")} ${p.version}: ${licence}${p.dev ? " (dev)" : ""}`);
  }
  console.log(lock, JSON.stringify(counts));
}' web/package-lock.json tools/docs-check/package-lock.json
```

**Secrets** in the whole history, every branch and tag, with [gitleaks](https://github.com/gitleaks/gitleaks); values
redacted in the output. Run it in a fresh clone (`git clone --no-local . <directory>`), so it sees what a push would
publish and not local leftovers:

```bash
docker run --rm -v "$PWD:/repo" zricethezav/gitleaks:latest git /repo --log-opts="--all" --redact -v
```

Known findings, all test or dev values: the token keys in `api/tests/Integration/Account/AccessTokensTest.php` and
`api/tests/Unit/Account/Infrastructure/TokenCipherTest.php`, and `APP_SECRET` in `api/.env.dev` (dev only; a
deployed instance sets its own, `docs/deploy.md`). The fixed token key of the fake source in `api/.env` is a test value
too. Anything else is a real secret: rotate it first, then decide about the history.
