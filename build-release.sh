#!/bin/sh
# Builds an install-ready zip of the current branch:
#   dist/email_two_factor-v<version>-<branch>.zip  ->  contains email_two_factor/...
# Usage: ./build-release.sh            (uses HEAD)
#        ./build-release.sh <tag>      (uses a tag, e.g. v1.2.1-concrete8)
set -e
cd "$(dirname "$0")"
REF="${1:-HEAD}"
VERSION=$(git show "$REF:controller.php" | sed -n "s/.*pkgVersion = '\([^']*\)'.*/\1/p" | head -1)
BRANCH=$(git rev-parse --abbrev-ref HEAD)
case "$REF" in v*-*) TARGET="${REF#*-}" ;; *) TARGET="$BRANCH" ;; esac
mkdir -p dist
OUT="dist/email_two_factor-v${VERSION}-${TARGET}.zip"
git archive --format=zip --prefix=email_two_factor/ -o "$OUT" "$REF"
echo "$OUT"
