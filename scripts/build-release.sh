#!/usr/bin/env bash
# Builds release/straqe-<version>.zip from the last commit (spec 11.1).
# The zip holds everything the server needs: no Composer, Node.js or SSH there.
set -euo pipefail

cd "$(dirname "$0")/.."
root=$PWD
version=$(tr -d '[:space:]' < VERSION)

if ! php -r 'exit(version_compare(PHP_VERSION, "8.4.0", ">=") ? 0 : 1);'; then
    echo "PHP 8.4 or newer is required, found $(php -r 'echo PHP_VERSION;')." >&2
    exit 1
fi

if [[ -n $(git status --porcelain) ]]; then
    echo "Uncommitted changes found. A release is always built from a commit." >&2
    exit 1
fi

work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
source=$work/source
target=$work/release
mkdir -p "$source" "$target"

git archive HEAD | tar -x -C "$source"

cd "$source"
composer install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet
npm ci --no-audit --no-fund --loglevel=error
npm run build

# Only what is listed here gets into the release (tests/Unit/ReleaseTest.php
# watches it). site/ is never part of it.
runtime=(
    .htaccess LICENSE VERSION artisan composer.json
    app bootstrap config database/migrations public
    resources/builder resources/forms resources/lang resources/payments resources/shop resources/views
    routes storage vendor
)
tar -cf - "${runtime[@]}" | tar -xf - -C "$target"
rm -f "$target/public/hot"

# An update replaces the folders of public/ that the release has: a media
# folder in it would wipe out the uploads of every site.
if [ -e "$target/public/media" ]; then
    echo "public/media must not be part of a release." >&2
    exit 1
fi

# The installer is part of the package (public/index.php starts it after
# unpacking), with the key that checks the releases.
key=$(sed -n "s/.*'release_public_key' => '\([^']*\)'.*/\1/p" "$root/config/cms.php")

if [ -z "$key" ]; then
    echo "No release_public_key in config/cms.php." >&2
    exit 1
fi

sed "s#__PUBLIC_KEY__#$key#" "$root/scripts/installer/installer.php" > "$target/installer.php"
php -l "$target/installer.php" > /dev/null

php "$root/scripts/build-manifest.php" "$target"
php "$root/scripts/release-key.php" sign "$target"

mkdir -p "$root/release"
zip_file=$root/release/straqe-$version.zip
rm -f "$zip_file"
(cd "$target" && zip -qr -X "$zip_file" .)

echo "release/straqe-$version.zip ($(du -h "$zip_file" | cut -f1 | tr -d ' '))"
