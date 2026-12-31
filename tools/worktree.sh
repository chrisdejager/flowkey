#!/usr/bin/env bash
# A second working copy of Flowkey next to this one, with its own docker stack, to build two branches at the same time
# (make worktree; docs/debugging.md, *A slice in a git worktree*). Runs on the host.
#
#   tools/worktree.sh <branch> [base]    a new branch starts from base (default: origin/main); an existing one is used as is
#
# It becomes ../flowkey-<branch, every run of other characters one ->. Compose names the project after that folder, so
# containers and databases are its own; the ports go in its .env. The prod build (make e2e) is shared by all copies: run it
# in one at a time.
set -euo pipefail
cd "$(git rev-parse --show-toplevel)"

branch=${1:?usage: make worktree BRANCH=<branch> [BASE=<base>]}
base=${2:-origin/main}
dir=$(dirname "$PWD")/flowkey-$(tr '[:upper:]' '[:lower:]' <<<"$branch" | sed -E 's/[^a-z0-9]+/-/g; s/^-|-$//g')
[ ! -e "$dir" ] || { echo "$dir already exists." >&2; exit 2; }

# The first number no other copy uses, stopped ones included: 4301/8081/8091, 4302/8082/8092, ...
n=1
while git worktree list --porcelain | sed -n 's/^worktree //p' | while read -r copy; do cat "$copy/.env" 2>/dev/null || true; done \
	| grep -qx "FLOWKEY_WEB_PORT=$((4300 + n))"; do n=$((n + 1)); done

if git show-ref --verify --quiet "refs/heads/$branch"; then git worktree add "$dir" "$branch"
else git worktree add --no-track -b "$branch" "$dir" "$base"; fi

printf 'FLOWKEY_HTTP_PORT=%s\nFLOWKEY_WEB_PORT=%s\nFLOWKEY_PROD_PORT=%s\n' $((8080 + n)) $((4300 + n)) $((8090 + n)) > "$dir/.env"
for settings in local.mk compose.override.yaml; do # one machine's own settings, not in git
	[ ! -f "$settings" ] || cp -p "$settings" "$dir/"
done
# Root's containers run as another user (local.mk, a Claude cloud session), who writes in these; make passes that user.
if [ "$(id -u)" = 0 ]; then chown -R "${CONTAINER_USER:?run this with make worktree}" "$dir/api" "$dir/web" "$dir/tools"; fi

make -C "$dir" setup
echo "Ready: $dir, http://localhost:$((4300 + n)). Remove it: docker compose down --volumes in it, then git worktree remove $dir"
