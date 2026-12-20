#!/bin/bash
# SessionStart hook, Claude cloud sessions only (docs/debugging.md, "Claude cloud sessions"): start docker, write the
# git-ignored local settings that make the stack work behind the session's proxy and as a non-root user, then set up
# the project. On a laptop and in CI it does nothing. Rerun it by hand after the machine restarted mid-session.
[ "$CLAUDE_CODE_REMOTE" = "true" ] || exit 0
cd "$CLAUDE_PROJECT_DIR" || exit 0

# Docker is installed but not running, both on a fresh machine and after a resume (a resumed session restarts the
# machine: files stay, processes do not). setsid detaches dockerd so it keeps running after this hook ends. Docker Hub
# answers 429 to anonymous pulls from the shared cloud addresses (postgres, nginx, node; seen 2026-11-25), so Docker
# Hub images come through Google's public mirror; dockerd falls back to Docker Hub for an image the mirror lacks.
# Pid files from before the restart are removed first. A pid number is reused after a restart, so "a process with this
# pid runs" is not enough: it must be the program itself. Otherwise dockerd refuses to start (docker.pid), or takes
# another process for its containerd and gives up after 15 s with "timeout waiting for containerd to start"
# (containerd.pid; seen 2026-11-19).
runs() { [ "$(cat "/proc/$(cat "$1" 2>/dev/null)/comm" 2>/dev/null)" = "$2" ]; }
if ! docker info >/dev/null 2>&1; then
  if ! runs /var/run/docker.pid dockerd; then
    runs /var/run/docker/containerd/containerd.pid containerd || rm -f /var/run/docker/containerd/containerd.pid
    rm -f /var/run/docker.pid
    setsid nohup dockerd --registry-mirror=https://mirror.gcr.io >>/var/log/dockerd.log 2>&1 </dev/null &
  fi
  for _ in $(seq 1 60); do docker info >/dev/null 2>&1 && break; sleep 1; done
fi
if ! docker info >/dev/null 2>&1; then
  echo "docker did not start within a minute, see /var/log/dockerd.log"
  exit 0
fi

# The session runs as root, and so would the containers (the Makefile runs them as the host user). Root ignores file
# permissions, and two StoresTest cases need a directory it cannot write to; so the containers run as uid 1000 here
# (local.mk below), and the directories they write in (vendor/, var/, node_modules/, caches, reports, the generated
# fixtures/library-sample) belong to that uid. The top-level directory stays root's: git refuses a repository owned by
# another user.
UID_IN_CLOUD=1000
chown -R "$UID_IN_CLOUD:$UID_IN_CLOUD" api web tools fixtures

# Containers reach the package registries (Packagist, npm) through the session's TLS-intercepting proxy, so they must
# trust its CA. The bundle (the usual roots plus the proxy's) goes into the dev containers through
# compose.override.yaml, which compose reads by itself (php: Composer reads SSL_CERT_FILE; web: npm reads
# NODE_EXTRA_CA_CERTS), and into the preview image builds of make e2e through BUILD_CA_CERTS in local.mk (an optional
# build secret, see the Makefile). Both files are git-ignored and only written here, so laptops and CI never see them.
# GHCR needs no login here: the proxy adds the read:packages token saved on the cloud environment.
CA=/root/.ccr/ca-bundle.crt
cat > local.mk <<MK
# Written by .claude/hooks/cloud-up.sh (Claude cloud session only). Not in git.
UID := $UID_IN_CLOUD
GID := $UID_IN_CLOUD
MK
if [ -f "$CA" ]; then
  echo "BUILD_CA_CERTS := $CA" >> local.mk
  cat > compose.override.yaml <<YAML
# Written by .claude/hooks/cloud-up.sh (Claude cloud session only). Not in git.
services:
  php:
    volumes: ["$CA:/etc/ssl/cloud-proxy-ca.crt:ro"]
    environment: { SSL_CERT_FILE: /etc/ssl/cloud-proxy-ca.crt }
  web:
    volumes: ["$CA:/etc/ssl/cloud-proxy-ca.crt:ro"]
    environment: { NODE_EXTRA_CA_CERTS: /etc/ssl/cloud-proxy-ca.crt }
YAML
fi

# setup, not up: a fresh machine has no vendor/, node_modules/ or databases yet.
make setup || echo "make setup failed, see the output above and docker compose logs"
exit 0
