#!/usr/bin/env bash
# Stryker on the frontend in two levels (code-quality), called by make fe-mutation and make fe-mutation-all.
# Runs on the host: it needs git, which the web container lacks.
#
#   tools/fe-mutation.sh changed <base> [stryker args]   files added or modified since the merge base with <base>
#   tools/fe-mutation.sh all [stryker args]              every file in web/src
#
# Logic (a .ts without template: / templateUrl:) is mutated whole, every mutant killed (stryker.config.mjs).
# Screen components are reported only (stryker.screens.config.mjs); with "changed" only their changed lines are
# mutated (file:start-end ranges from git diff -U0), a new file whole. Why: whole-file runs took most of a gate
# run's time (slice 14: 751 mutants; Chris, 2026-12-14, after taskmaster). Both configs run incrementally; pass
# --force to rerun every mutant.
set -euo pipefail
cd "$(git rev-parse --show-toplevel)"

mode=${1:?usage: tools/fe-mutation.sh changed <base> | all [stryker args]}; shift
stryker=(docker compose exec web npx stryker run)
is_source() { grep '\.ts$' | grep -vE '\.(spec|testing)\.ts$' | grep -vx 'web/src/main\.ts' || true; }
is_screen() { grep -qE 'template(Url)?:' "$1"; }

# The changed lines of $1 as Stryker ranges, relative to web/: one path:start-end per hunk; a hunk that
# only deletes lines adds none. A file that is not in $merge_base is new: mutated whole.
ranges() {
	local rel=${1#web/}
	if ! git cat-file -e "$merge_base:$1" 2>/dev/null; then echo "$rel"; return; fi
	git diff -U0 --no-color --no-ext-diff "$merge_base" -- "$1" \
		| sed -nE 's/^@@ -[0-9,]+ \+([0-9]+)(,([0-9]+))? @@.*/\1 \3/p' \
		| while read -r start count; do
			count=${count:-1}
			[ "$count" -gt 0 ] && echo "$rel:$start-$((start + count - 1))"
		done || true
}

case $mode in
changed)
	base=${1:?usage: tools/fe-mutation.sh changed <base>}; shift
	merge_base=$(git merge-base "$base" HEAD)
	files=$( { git diff --name-only --diff-filter=AM "$merge_base" -- web/src;
		git ls-files --others --exclude-standard -- web/src; } | is_source | sort -u)
	if [ -z "$files" ]; then echo "No changed TypeScript files in web/src since $base: nothing to mutate."; exit 0; fi ;;
all)
	files=$(git ls-files -- web/src | is_source) ;;
*)
	echo "unknown mode: $mode" >&2; exit 2 ;;
esac

logic=() screens=()
for f in $files; do
	if ! is_screen "$f"; then logic+=("${f#web/}")
	elif [ "$mode" = all ]; then screens+=("${f#web/}")
	else mapfile -t -O "${#screens[@]}" screens < <(ranges "$f"); fi
done

run() { # $1 config, $2 heading, rest: the --mutate entries
	local config=$1 heading=$2; shift 2
	[ $# -gt 0 ] || return 0
	echo "$heading"; printf '  %s\n' "$@"
	"${stryker[@]}" "tools/stryker/$config" --mutate "$(IFS=,; echo "$*")" "${extra[@]}"
}
extra=("$@")
run stryker.config.mjs "Logic, every mutant killed:" "${logic[@]}"
run stryker.screens.config.mjs "Screen components, reported only:" "${screens[@]}"
