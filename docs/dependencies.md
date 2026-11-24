# Dependencies

Few packages, each justified in the plan that brought it in (AGENTS.md, *Minimal dependencies*). Every version is
pinned exactly in its manifest, so an update is always a visible, reviewed change; the lock files pin the rest.

| Where | Manifest | Lock file | Runs in |
| --- | --- | --- | --- |
| Backend | `api/composer.json` | `api/composer.lock` | `php` container |
| Frontend | `web/package.json` | `web/package-lock.json` | `web` container |
| Mermaid check | `tools/docs-check/package.json` | `tools/docs-check/package-lock.json` | `web` container, `-w /tools/docs-check` |
| PHP image | `docker/php/Dockerfile` | the image tag (a hash of `docker/php/`) | built in CI, see `make php-image` |

## Update a package

1. Change its exact version in the manifest (no `^` or `~`), then let the tool update the lock file:
   - backend: `docker compose exec php composer update <vendor/package> --with-dependencies`;
   - frontend: `docker compose exec web npm install <package>@<version> --save-exact`;
   - Mermaid check: the same with `-w /tools/docs-check`.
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
either finds an advisory. It needs the internet and can turn red without a change of ours, so it is not part of
`make quality`: run it before a release and after every update.

When it is red: update the affected package as above. When the fix is in a dependency of a dependency that has no
release yet, pin the patched version with npm `overrides` (as `web/package.json` does for `minimatch` and `qs` under
Stryker) or a Composer constraint, with a comment in the plan, and remove the pin once the parent package catches up.
