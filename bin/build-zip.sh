#!/usr/bin/env bash
#
# Builds an installable plugin zip in dist/.
#   bin/build-zip.sh             release zip (runtime files only)
#   bin/build-zip.sh playground  also includes dev/sample-data.php for the demo blueprint
set -euo pipefail

MODE="${1:-release}"
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
STAGE="$ROOT/dist/stage/feriae"

cd "$ROOT"
# Always a fresh build: build/ is gitignored, and files from an old build
# would otherwise ship in the zip.
npm run build

rm -rf "$ROOT/dist/stage" && mkdir -p "$STAGE"
cp -R build inc templates feriae.php uninstall.php readme.txt "$STAGE/"
[ -d languages ] && cp -R languages "$STAGE/"
if [ "$MODE" = "playground" ]; then
	mkdir -p "$STAGE/dev" && cp dev/sample-data.php "$STAGE/dev/"
fi

# macOS folder files: the plugin directory refuses hidden files.
find "$ROOT/dist/stage" -name .DS_Store -delete

rm -f "$ROOT/dist/feriae.zip"
(cd "$ROOT/dist/stage" && zip -qr ../feriae.zip feriae)
rm -rf "$ROOT/dist/stage"
echo "dist/feriae.zip ($MODE)"
