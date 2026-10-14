#!/usr/bin/env bash
# Builds an installable plugin zip in build/ excluding development files listed in .distignore.
set -euo pipefail
cd "$(dirname "$0")/.."
SLUG=transient-heartbeat-guard
VERSION=$(grep -m1 "Version:" "$SLUG.php" | awk '{print $NF}')
rm -rf build && mkdir -p "build/$SLUG"
rsync -a --exclude-from=.distignore --exclude=build ./ "build/$SLUG/"
(cd build && zip -qr "$SLUG-$VERSION.zip" "$SLUG")
echo "build/$SLUG-$VERSION.zip"
