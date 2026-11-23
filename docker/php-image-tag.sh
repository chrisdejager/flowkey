#!/bin/sh
# Prints the tag of the php dev image: a short sha256 over the path and contents of every file in
# docker/php/. It changes exactly when the image's inputs change, so a pulled image always matches
# the Dockerfile on disk (uncommitted edits included). Used by the Makefile and by CI
# (.github/workflows/php-image.yml), so both compute the same tag.
set -eu
fail() { echo "php-image-tag.sh: $1" >&2; exit 1; }
# Linux and CI have sha256sum; macOS has shasum. Both print "<hash>  <path>", so the tag is the same.
if command -v sha256sum > /dev/null; then sha="sha256sum"
elif command -v shasum > /dev/null; then sha="shasum -a 256"
else fail "needs sha256sum (Linux) or shasum (macOS)"; fi
cd "$(dirname "$0")/php"
tag=$(find . -type f -print0 | LC_ALL=C sort -z | xargs -0 $sha | $sha | cut -c1-12)
[ ${#tag} -eq 12 ] || fail "could not compute the tag (needs find, sort -z, xargs -0)"
echo "$tag"
