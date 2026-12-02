# Plan: environments next to previews

Status: APPROVED 2026-12-02 (Chris). Step 1 and 2 built 2026-12-02; server steps by Chris.

## Why

Today every branch is a preview, `main` included. The preview of `main` is what she uses, and her labels live in its
database, yet it has the lifetime of a throwaway branch: `preview prune` removes it after 14 days without a push,
volumes included. We want a standard deployment with its own address (`flowkey.chrisdejager.nl`) that is never
pruned and is dumped before every deploy. Previews stay the exception: they start empty and get cleaned up.

Scope: step 1 (branch-previews) and step 2 (flowkey docs) of the plan from 2026-12-02. Not in scope: the daily dump
via cron and `restore` (step 3), prod secrets and acceptance (step 4, phase 3).

## Decisions

1. **An environment is a branch with a fixed hostname, set on the server.** Per repo, an optional file
   `/srv/preview-config/<repo>/environments` with lines `<branch> <label>`, for example `main flowkey`. The hostname is
   `PREVIEW_ENV_HOST` with `{name}` replaced by the label: `{name}.chrisdejager.nl` → `flowkey.chrisdejager.nl`. Only
   a person on the server makes an environment; the CI key cannot.
2. **No reload per environment, no data migration.** The instance keeps its name and volumes (`flowkey--main`). An
   environment is a symlink `$PREVIEW_ROOT/.hosts/<label>` → `../<repo>--<branch>`, made or updated by `deploy`.
   The host nginx gets one extra server block (regex on `PREVIEW_ENV_HOST`) that proxies to
   `$PREVIEW_ROOT/.hosts/$label/sock/nginx.sock`. Her current data in `flowkey--main` stays where it is.
   This keeps branch-previews' hard rule: nginx is reloaded once, when this version is installed, never per app.
3. **Labels never contain `--`**, preview names always do. The environment regex excludes `--`, so a preview
   hostname can never match the environment block, whatever `PREVIEW_HOST` is.
4. **Certificate:** the environment block uses `PREVIEW_ENV_SSL_CERT` / `_KEY`, defaulting to `PREVIEW_SSL_CERT` /
   `_KEY`. With the wildcard `*.chrisdejager.nl` nothing extra is needed: no certbot, no DNS record.
5. **Environments are only removed on purpose.** `prune`, `remove <repo>`, `remove --all` and a branch deletion from
   CI skip them (with a note). `preview remove <repo> <branch>` by a person on the server removes the instance and its
   symlink. A branch taken out of `environments` loses its symlink at its next deploy and becomes a preview again.
6. **Dump before every deploy of an environment.** Optional per repo: `/srv/preview-config/<repo>/dump`, one line of
   compose arguments whose stdout is the dump, e.g. `exec -T db pg_dump -U flowkey -Fc flowkey`. branch-previews
   stays database-agnostic. The dump runs after the new images are pulled and before `down`, while the old version
   still runs (nothing running: deploy without dump, with a note). It goes to `$PREVIEW_BACKUP_ROOT/<instance>/<UTC time>-<old sha>.dump` (default
   `/srv/preview-backups`, written as `.part`, renamed when non-empty); the newest `PREVIEW_KEEP_DUMPS` (default 14)
   are kept, counting manual ones. **A failed or empty dump stops the deploy**, the old version keeps running. No `dump` file: deploy without dump.
7. **`preview dump <repo> <branch>`** runs the same dump by hand; step 3 puts it in cron. Not allowed for the CI key.
8. `PREVIEW_URL` of an environment is its own hostname. `list` shows it next to the preview hostname.
9. Basic auth stays per repo (`htpasswd`) and also covers the environment. Per-environment auth or secrets: step 4.

```mermaid
flowchart LR
    dj([DJ]) -- "flowkey.chrisdejager.nl" --> envblock
    dev([Chris]) -- "flowkey--branch.&lt;preview host&gt;" --> prevblock
    subgraph host[host nginx, one config]
        envblock["environment block<br/>regex on PREVIEW_ENV_HOST, no --"]
        prevblock["preview block<br/>regex on PREVIEW_HOST"]
    end
    envblock --> link[".hosts/flowkey<br/>symlink"]
    link --> main["flowkey--main<br/>sock/nginx.sock"]
    prevblock --> branch["flowkey--branch<br/>sock/nginx.sock"]
    main --> dumps[("/srv/preview-backups/<br/>flowkey--main/")]
```

## Step 1: branch-previews

Branch `environments`, one PR, then move tag `v1` (backwards compatible: without `PREVIEW_ENV_HOST` and the two
config files nothing changes).

- `bin/preview`
  - Settings: `PREVIEW_ENV_HOST`, `PREVIEW_ENV_SSL_CERT/KEY`, `PREVIEW_BACKUP_ROOT`, `PREVIEW_KEEP_DUMPS`.
  - `env_label <repo> <branch>`: the label from `environments`, validated (slug, no `--`, fits a DNS label), or empty.
  - `deploy`: the dump (decision 6) between pull and `down`; afterwards create, update or drop the symlink. A label
    already pointing at another repo's instance is an error, before anything stops.
  - `env_link_of <name>`: the label whose symlink in `.hosts` points at it. `prune`, `remove` and the CI remove
    check it under the instance lock and skip an environment with a note (CI gets success).
  - A deploy or CI remove for a branch whose name cleans up to another branch's instance (`Main` vs `main`) is
    refused, so it cannot take over or delete an environment.
  - `dump` command; `list` with the environment URL; usage text.
  - `nginx-config`: the preview blocks as now, plus the environment blocks (80 → 443, then 443) when
    `PREVIEW_ENV_HOST` is set. Shared parts in one function so the two blocks cannot drift.
- `examples/preview.env`: the new settings, commented.
- `README.md`: section *Environments* (the file, the hostname, the dump, removing one) and the upgrade step:
  regenerate `nginx-config`, `nginx -t`, one reload.
- `CLAUDE.md`: the decisions above under *Design decisions and why*. (It is untracked in that repo now; commit it.)

Verification, as in branch-previews' `CLAUDE.md` (no server needed):

- `bash -n bin/preview`, and ShellCheck if installed.
- nginx end to end with the three-nginx setup: environment hostname → 200 through the symlink, 401/200 with an
  `htpasswd`, 502 for an unknown label, a preview hostname still reaches the preview block, a `--` name never reaches
  the environment block, 301 on port 80.
- Functions with a fake `PREVIEW_ROOT` and a stub `docker` on `PATH`: `prune` and `remove <repo>` skip an
  environment; the CI remove skips one, and an empty branch slug removes nothing; the dump file is written, rotated to N, and a failing dump stops
  `deploy` before `down`.

## Step 2: flowkey

Branch `environments`, one PR, after step 1 is tagged. No code changes.

- `docs/deploy.md`: `main` runs on `https://flowkey.chrisdejager.nl`, other branches as previews; the diagram with
  both host blocks and the dump; the server steps for flowkey: `environments` with `main flowkey`, `dump` with
  `exec -T db pg_dump -U flowkey -Fc flowkey` (the postgres image trusts local connections, so no password); where
  the dumps are and how to list them. Restore follows in step 3.
- `compose.preview.yml`: the header comment mentions the environment.
- `docs/plans/phase-1-interaction/00-status.md`: the decision of 2026-12-02 and *Resume here* brought up to date.
- `make docs-check` green.

## Server, by Chris (after step 1)

1. Update the script (`curl` line in the README).
2. `/etc/preview.env`: `PREVIEW_ENV_HOST={name}.chrisdejager.nl`, plus the cert paths if they differ.
3. `preview nginx-config | sudo tee …`, `sudo nginx -t`, one reload.
4. `/srv/preview-config/flowkey/environments` and `dump`, then a push to `main` (or `preview deploy` again).

## Later

- **Naming.** With environments, "preview" in the tool, script, settings and paths (`preview`, `PREVIEW_*`,
  `/srv/previews`, `compose.preview.yml`) no longer fits prod and acceptance. Kept for now to keep this step small
  (Chris, 2026-12-02); a rename is a separate step for all names at once, with a migration of the server paths.

## Open questions

1. ~~What is `PREVIEW_HOST` on the server?~~ `{name}-preview.chrisdejager.nl` (Chris, 2026-12-02), so
   `PREVIEW_ENV_HOST={name}.chrisdejager.nl`. Both are one label under `*.chrisdejager.nl`: one certificate.
   `flowkey--main-preview` contains `--`, so it never matches the environment block (decision 3).
2. ~~Is there a `server_name *.…` in the host nginx?~~ No (grep empty, 2026-12-02). The wildcard is DNS and the
   certificate only, which is what both blocks need.
3. ~~Is the prune cron on?~~ No (Chris, 2026-12-02): `flowkey--main` is not at risk now.

## Public repo

branch-previews is public and meant for anyone: no personal names, domains or hosts in its code, docs, examples or
commit messages. Examples use `example.com` and `OWNER`, as they do now. The copyright line in `LICENSE` is the one
exception. The real values (`{name}.chrisdejager.nl`) live only on the server and in this private repo.
