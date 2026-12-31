#!/usr/bin/env bash
# Makes the clean history for the public repository: her real Spotify export (fixtures/library-sample) out of every
# commit (docs/deploy.md, "A clean history for the public repository"). Run once, by the maintainer, on their own machine:
#
#   tools/clean-history.sh <source> <new-directory>
#
# <source> is the repository to copy (its URL or a path); <new-directory> must not exist and must lie outside any git
# checkout. The script works on a fresh clone of its own there: it never changes <source> and never pushes. The clone
# has no remote when it is done, so nothing can go back to the old repository by accident.
# Needs git 2.36 or newer and python3; git-filter-repo is installed in a throwaway venv, not on the machine.
set -euo pipefail

SAMPLE=fixtures/library-sample
F6=8dbcd1b # F6 replaced her export with a made-up library: every version of $SAMPLE before it is hers
FILTER_REPO=git-filter-repo==2.47.0

die() { echo "clean-history: $*" >&2; exit 1; }
count() { wc -l | tr -d ' '; }
stats() { echo "$(git rev-list --all | count) commits, $(git count-objects -vH | sed -n 's/^size-pack: //p')"; }

[ $# -eq 2 ] || die "usage: $0 <source> <new-directory>"
source=$1 target=$2
[ ! -e "$target" ] || die "$target exists: give a new directory"
parent=$(cd "$(dirname "$target")" && pwd) || die "the parent of $target does not exist"
! git -C "$parent" rev-parse --is-inside-work-tree >/dev/null 2>&1 \
  || die "$parent is inside a git checkout: put the new directory outside it"
target=$parent/$(basename "$target")
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT

echo "1. A fresh clone of $source"
git clone --quiet --no-local "$source" "$target"
cd "$target"
git cat-file -e "$F6^{commit}" 2>/dev/null || die "$source has no commit $F6: not Flowkey's old history"
echo "   before: $(stats)"

echo "2. Her data, from every version of $SAMPLE before $F6 (kept outside the clone, in $work)"
real=$(git rev-list --full-history "$F6^" -- "$SAMPLE")
made_up=$(git rev-list --full-history --all "^$F6^" -- "$SAMPLE")
for rev in $real; do
  git grep -h -o -E '(spotify:[a-z]+:|"track": ")[0-9A-Za-z]{22}|i\.scdn\.co/image/[0-9a-f]{40}' "$rev" -- "$SAMPLE" \
    | grep -o -E '[0-9A-Za-z]{22}$|[0-9a-f]{40}$'
done | sort -u > "$work/ids"
basenames() {
  for rev in "$@"; do git ls-tree -r --name-only "$rev" -- "$SAMPLE"; done | sed -n 's#.*/\(.*\)\.csv$#\1#p' | sort -u
}
# Her playlist names, as their file names and as the app shows them ("10_1_2025" is "10.1.2025"). Left out: the names
# the made-up library kept on purpose (the seven sets, the rhythm playlists), single words (plain words such as
# "devotion"), short ones, and "Warming up (1)", the example in a code comment of how a file name becomes a name.
# shellcheck disable=SC2086 # one revision per word
comm -23 <(basenames $real) <(basenames $made_up) | grep -E '[0-9_]' | awk 'length >= 8' \
  | grep -v -x -F 'warming_up_ (1)' > "$work/files"
sed -E ':a; s/([0-9])_([0-9])/\1.\2/; ta; s/_/ /g' "$work/files" | cat - "$work/files" | sort -u > "$work/names"
cat "$work/ids" "$work/names" > "$work/patterns"
echo "   $(count < "$work/ids") Spotify ids and image hashes, $(count < "$work/names") playlist names"

echo "3. git filter-repo: $SAMPLE out of every commit"
python3 -m venv "$work/venv"
"$work/venv/bin/pip" install --quiet --disable-pip-version-check "$FILTER_REPO"
"$work/venv/bin/git-filter-repo" --quiet --invert-paths --path "$SAMPLE"

echo "4. Checks"
[ -z "$(git remote)" ] || die "the clone still has a remote: $(git remote | tr '\n' ' ')"
left=$(git rev-list --all --objects | grep -c " $SAMPLE/" || true)
[ "$left" -eq 0 ] || die "$left objects still under $SAMPLE"
echo "   no path under $SAMPLE in any commit"
# Every object of every ref: file contents, file names (trees), commit messages and tags.
found=$(git rev-list --all --objects | cut -d' ' -f1 | git cat-file --batch \
  | grep -a -o -w -i -F -f "$work/patterns" | sort -u || true)
[ -z "$found" ] || die "her data is still in the history: $(echo "$found" | count) of her ids or names"
echo "   none of her Spotify ids or playlist names in any file, file name or commit message"
echo "   after: $(stats)"

cat <<EOF

Done: the clean history is in $target, with no remote. Nothing was pushed.
Next, by hand: docs/deploy.md, "A clean history for the public repository", from step 3. In short:
  3. On GitHub, rename chrisdejager/flowkey to flowkey-archive (it stays private, with its pull requests).
  4. Create a new private repository chrisdejager/flowkey, empty (no README, licence or .gitignore).
  5. Set its variables DEPLOY_SSH_HOST and DEPLOY_SSH_KNOWN_HOSTS and its secret DEPLOY_SSH_KEY again.
  6. Give it access to the packages flowkey-php, flowkey-prod-php and flowkey-prod-nginx (role Write).
  7. Push main only:
     cd $target && git remote add origin git@github.com:chrisdejager/flowkey.git && git push origin main
  8. and 9. Only then make the packages and the repository public.
EOF
