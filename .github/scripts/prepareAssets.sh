#!/usr/bin/env bash
# Prepares the site files for upload (runs during deployment, not on the source files you edit):
#  1. compacts every stylesheet and script in assets/css and assets/js
#  2. adds a version tag to their addresses, so browsers fetch the new copy after each deployment
# Usage: .github/scripts/prepareAssets.sh <version>
set -euo pipefail

VERSION="${1:?usage: prepareAssets.sh <version>}"
ESBUILD="${ESBUILD:-npx --yes esbuild@0.24.2}"

for f in assets/css/*.css assets/js/*.js; do
  $ESBUILD "$f" --minify --log-level=warning --allow-overwrite --outfile="$f"
done

find . -path ./.git -prune -o \( -name '*.html' -o -name '*.php' \) -type f -print0 |
  xargs -0 perl -pi -e "s#((?:src|href)=\"/?assets/(?:css|js)/[A-Za-z0-9_-]+\.(?:css|js))\"#\$1?v=${VERSION}\"#g"

echo "Assets prepared (version ${VERSION})"
