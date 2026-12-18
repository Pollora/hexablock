#!/bin/sh
# Builds a copy of the plugin with test blocks, as a site would install it: the plugin's files, the blocks of
# tests/Fixtures/blocks/ in resources/views/blocks/, and its build (npm run build). The test blocks never enter the
# repository's own resources/ or build/.
#
#   tests/bin/fixture-plugin.sh <destination> [--with-vendor] [--no-blocks | block...]
#
# A block is a folder name of tests/Fixtures/blocks/, or a path from the repository root (tests/Fixtures/invalid-blocks/...).
# --with-vendor links the repository's vendor/ into the copy (a plugin installed alone); without it, the copy has no
# vendor/ (a plugin installed by Composer, whose dependencies the site's autoloader loads). Without block names, every
# test block is copied; with --no-blocks, none (the collection as it ships today).
set -eu

root=$(cd "$(dirname "$0")/../.." && pwd)
destination=${1:?usage: fixture-plugin.sh <destination> [--with-vendor] [block...]}
shift
with_vendor=0

if [ "${1:-}" = "--with-vendor" ]; then
    with_vendor=1
    shift
fi

rm -rf "$destination"
mkdir -p "$destination"
cp -R "$root/hexablock.php" "$root/src" "$root/resources" "$root/scripts" "$root/composer.json" "$root/package.json" "$root/vite.config.js" "$root/LICENSE" "$destination/"

if [ "${1:-}" = "--no-blocks" ]; then
    :
elif [ "$#" -eq 0 ]; then
    cp -R "$root/tests/Fixtures/blocks/." "$destination/resources/views/blocks/"
else
    for block in "$@"; do
        case "$block" in
            */*) cp -R "$root/$block" "$destination/resources/views/blocks/" ;;
            *) cp -R "$root/tests/Fixtures/blocks/$block" "$destination/resources/views/blocks/" ;;
        esac
    done
fi

ln -s "$root/node_modules" "$destination/node_modules"
# The build tools stay out of the installed plugin, as in a release, even when the build fails.
trap 'rm -f "$destination/node_modules"' EXIT

if [ "$with_vendor" -eq 1 ]; then
    ln -s "$root/vendor" "$destination/vendor"
fi

(cd "$destination" && npm run --silent build)
