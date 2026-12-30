#!/usr/bin/env bash
# Stryker on the frontend's logic, called by make fe-mutation and make fe-mutation-all.
# Runs on the host: it needs git, which the web container lacks.
#
#   tools/fe-mutation.sh changed <base> [stryker args]   files added or modified since the merge base with <base>
#   tools/fe-mutation.sh all [stryker args]              every logic file in web/src
#
# Logic is a .ts without template: / templateUrl:. Only the unit specs run (web/tools/stryker/vitest.config.mts), and
# every mutant they reach must be killed (web/tools/stryker/check.mjs); a mutant they do not reach is not asked for, nor
# are screen components mutated (Chris, 2026-12-30). Runs incrementally; pass --force to rerun every mutant.
set -euo pipefail
cd "$(git rev-parse --show-toplevel)"

mode=${1:?usage: tools/fe-mutation.sh changed <base> | all [stryker args]}; shift
is_source() { grep '\.ts$' | grep -vE '\.(spec|testing)\.ts$' || true; }

case $mode in
changed)
	base=${1:?usage: tools/fe-mutation.sh changed <base>}; shift
	# On its own line, so a base that git does not know stops here instead of reading as "nothing changed".
	since=$(git merge-base "$base" HEAD) || { echo "INFECTION_BASE '$base' is not a commit git knows here: fetch it, or name another." >&2; exit 2; }
	# --no-renames: a renamed file counts as added.
	files=$( { git diff --name-only --no-renames --diff-filter=AM "$since" -- web/src;
		git ls-files --others --exclude-standard -- web/src; } | is_source | sort -u) ;;
all)
	base=
	files=$(git ls-files -- web/src | is_source) ;;
*)
	echo "unknown mode: $mode" >&2; exit 2 ;;
esac

logic=()
for f in $files; do
	grep -qE 'template(Url)?:' "$f" || logic+=("${f#web/}")
done
if [ ${#logic[@]} -eq 0 ]; then echo "No changed logic files in web/src since $base: nothing to mutate."; exit 0; fi

echo "Logic, every mutant a unit spec reaches killed:"; printf '  %s\n' "${logic[@]}"
docker compose exec web rm -f reports/mutation/mutation.json # check.mjs must not read an earlier run's
docker compose exec web npx stryker run tools/stryker/stryker.config.mjs --mutate "$(IFS=,; echo "${logic[*]}")" "$@"
docker compose exec web node tools/stryker/check.mjs "${logic[@]}"
