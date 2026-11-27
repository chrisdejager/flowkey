---
name: claude-cloud-docker
description: How to run a docker compose project in Claude Code cloud sessions — one cloud-only SessionStart hook that starts dockerd, makes containers trust the session proxy's CA and runs the project's setup, pulling private images from GHCR through the proxy, and what does not work. Use when setting up or debugging a repo or cloud environment so that docker, make setup or the tests run in a Claude cloud session. Not needed on a laptop or in CI.
---

# Docker compose in Claude cloud sessions

The repo stays tool-agnostic: `compose.yaml`, the Dockerfiles and the Makefile know nothing about Claude or its
proxy. Everything cloud-specific lives in one cloud-only hook in the repo, plus a few settings in the cloud
environment. On a laptop and in CI, none of this runs.

## What is different in a cloud session

- **Network:** all traffic goes through a TLS-intercepting proxy with its own CA (`/root/.ccr/ca-bundle.crt`).
- **Containers** on the normal bridge network reach the common package registries (npm, Packagist, PyPI, GHCR)
  once they trust that CA, and nothing else: `deb.debian.org` and `pecl.php.net` do not even resolve. So an
  image that runs `apt-get` or `pecl` cannot be built there. Build it in CI and pull it; for php-ddd-stack
  projects see that skill's `references/dev-image.md`.
- **Docker** is installed but not running, and nothing starts it by itself.
- **A resumed session restarts the machine:** files stay, processes do not. So dockerd is down after every resume,
  and the pid files from before the restart (`/var/run/docker.pid`, `/var/run/docker/containerd/containerd.pid`)
  are still there. The machine can also restart in the middle of a session, between two turns; then no hook runs
  and docker stays down until the next resume (or until you run the hook by hand). The environment's setup script runs only
  on a freshly built machine, so it cannot start docker on a resume; the SessionStart hook runs in both cases,
  which makes it the one place for this. The environment needs no setup script.
- **Docker Hub** answers 429 to anonymous pulls once the shared cloud addresses have used up its limit. The
  hook starts dockerd with `--registry-mirror=https://mirror.gcr.io` (Google's public Docker Hub mirror, reachable
  through the proxy); image names stay as they are, and dockerd falls back to Docker Hub for an image the mirror lacks.

## 1. The repo's SessionStart hook

`.claude/settings.json`. The timeout is there because a project's setup can take minutes on a fresh machine:

```json
{
  "hooks": {
    "SessionStart": [
      {
        "matcher": "startup|resume",
        "hooks": [
          { "type": "command", "command": "bash \"$CLAUDE_PROJECT_DIR\"/.claude/hooks/cloud-up.sh", "timeout": 900 }
        ]
      }
    ]
  }
}
```

`.claude/hooks/cloud-up.sh` runs only when `CLAUDE_CODE_REMOTE=true`, so it does nothing on a laptop. It starts
dockerd when it is not running, which is the case on a fresh machine and after every resume.

The CA goes into a git-ignored `compose.override.yaml`, which compose reads by itself; add `/compose.override.yaml`
to `.gitignore`. Add one entry per service that downloads packages, with the variable its tool reads:

| Tool | Variable |
|---|---|
| PHP / Composer | `SSL_CERT_FILE` |
| Node / npm | `NODE_EXTRA_CA_CERTS` |
| Python / pip | `PIP_CERT` or `REQUESTS_CA_BUNDLE` |
| curl, wget, OpenSSL in general | `SSL_CERT_FILE` |

Then run the project's own setup. That has to happen on every fresh machine, because the machine starts without
dependencies or databases. This is the example from a PHP + Angular project:

```bash
#!/bin/bash
# SessionStart hook, Claude cloud sessions only: start docker, then set up the project (databases,
# dependencies).
[ "$CLAUDE_CODE_REMOTE" = "true" ] || exit 0
cd "$CLAUDE_PROJECT_DIR" || exit 0
# Docker is installed but not running, both on a fresh machine and after a resume (a resumed session
# restarts the machine: files stay, processes do not). setsid detaches dockerd so it keeps running
# after this hook ends. Docker Hub answers 429 to anonymous pulls from the shared cloud addresses
# (postgres, nginx, node; seen 2026-11-25), so Docker Hub images come through Google's public
# mirror; dockerd falls back to Docker Hub for an image the mirror lacks.
# Pid files from before the restart are removed first. A pid number is reused after a restart, so
# "a process with this pid runs" is not enough: it must be the program itself. Otherwise dockerd
# refuses to start (docker.pid), or takes another process for its containerd and gives up after
# 15 s with "timeout waiting for containerd to start" (containerd.pid).
runs() { [ "$(cat "/proc/$(cat "$1" 2>/dev/null)/comm" 2>/dev/null)" = "$2" ]; }
if ! docker info >/dev/null 2>&1; then
  if ! runs /var/run/docker.pid dockerd; then
    runs /var/run/docker/containerd/containerd.pid containerd \
      || rm -f /var/run/docker/containerd/containerd.pid
    rm -f /var/run/docker.pid
    setsid nohup dockerd --registry-mirror=https://mirror.gcr.io >>/var/log/dockerd.log 2>&1 < /dev/null &
  fi
  for i in $(seq 1 60); do docker info >/dev/null 2>&1 && break; sleep 1; done
fi
if ! docker info >/dev/null 2>&1; then
  echo "docker did not start within a minute, see /var/log/dockerd.log"
  exit 0
fi

CA=/root/.ccr/ca-bundle.crt
if [ -f "$CA" ]; then
  cat > compose.override.yaml <<YAML
# Written by .claude/hooks/cloud-up.sh (Claude cloud session only). Not in git.
services:
  php:
    volumes: ["$CA:/etc/ssl/cloud-proxy-ca.crt:ro"]
    environment: { SSL_CERT_FILE: /etc/ssl/cloud-proxy-ca.crt }
  node:
    volumes: ["$CA:/etc/ssl/cloud-proxy-ca.crt:ro"]
    environment: { NODE_EXTRA_CA_CERTS: /etc/ssl/cloud-proxy-ca.crt }
YAML
fi

# setup, not up: a fresh machine has no dependencies or databases yet.
make setup || echo "make setup failed, see the output above and docker compose logs"
exit 0
```

## 2. Pulling a private image from GHCR

These are one-time settings in the cloud environment, outside the repo:

1. **The token.** Create a **classic** GitHub token with only `read:packages`; fine-grained tokens do not support
   packages. Save it as a network secret for `ghcr.io` of type **Bearer**, with the token **base64-encoded** as
   the value (`printf %s "$TOKEN" | base64`). The proxy adds it as a fixed `Authorization` header to every
   request and so replaces Docker's own registry token, and GHCR only accepts a fixed header in that form: the raw
   token or basic auth gives `invalid token`. dockerd sends its pulls through the proxy, so no `docker login` is
   needed.
2. **The allowed host** `pkg-containers.githubusercontent.com`. GHCR serves the image layers from there; without
   it the pull fails with `Forbidden` after the manifest.

## What does not help

- **Adding `deb.debian.org`, or another host, to the environment's allowed hosts so that a container can use it.**
  The allowed hosts govern the proxy on the host; containers still cannot resolve them.
- **`network_mode: host`.** On the bridge network the package registries already work once the CA is trusted.
- **Starting dockerd from the environment's setup script.** It does not run on a resume, so the hook has to do it
  anyway; doing it in both places only adds a second copy.
- **A dockerd started without `setsid`.** It can stop with the script that started it.
- **Trusting a pid file because its pid is alive.** After a restart pid numbers are reused, so the pid in
  `/var/run/docker.pid` or `/var/run/docker/containerd/containerd.pid` can belong to another process. dockerd then
  refuses to start, or waits for a containerd that is not there (`timeout waiting for containerd to start`).
  Check `/proc/<pid>/comm` and remove the file unless it names `dockerd` / `containerd`.
- **Starting docker from the Makefile or another project command when it is down.** It is a cloud-only problem;
  keep the fix in the cloud-only hook, and rerun the hook by hand after a mid-session restart.

## Document per project

Record the environment's network secrets (names only) and its allowed hosts in `docs/external/`, because they live
outside the repo.
