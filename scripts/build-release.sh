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

php "$root/scripts/trim-vendor.php" vendor

# The program goes into system/. Only what is listed here gets into the release
# (tests/Unit/ReleaseTest.php watches it).
runtime=(
    LICENSE VERSION artisan composer.json
    app bootstrap config database/migrations
    resources/builder resources/forms resources/lang resources/payments resources/shop resources/views
    routes vendor
)
mkdir -p "$target/system" "$target/site"
tar -cf - "${runtime[@]}" | tar -xf - -C "$target/system"

# Beside it site/: the empty folders the program works in. The settings, the
# uploads and the definitions of a site are never part of a release.
git -C "$root" archive HEAD storage | tar -x -C "$target/site"
cp "$root/scripts/installer/closed.htaccess" "$target/system/.htaccess"
cp "$root/scripts/installer/closed.htaccess" "$target/site/.htaccess"

# And the web root: these three, nothing else.
cp -R public/index.php public/.htaccess public/assets "$target/"

# The installer is part of the package (index.php starts it after
# unpacking), with the key that checks the releases.
key=$(sed -n "s/.*'release_public_key' => '\([^']*\)'.*/\1/p" "$root/config/cms.php")

if [ -z "$key" ]; then
    echo "No release_public_key in config/cms.php." >&2
    exit 1
fi

sed "s#__PUBLIC_KEY__#$key#" "$root/scripts/installer/installer.php" > "$target/installer.php"
php -l "$target/installer.php" > /dev/null

# A copy of it has to start: every command and every template of the program
# is loaded, so a file left out by mistake stops the release here.
cp -R "$target" "$work/trial"
for command in list route:list view:cache; do
    if ! APP_KEY=base64:$(head -c 32 /dev/zero | base64) php "$work/trial/system/artisan" "$command" > "$work/trial.log" 2>&1; then
        tail -20 "$work/trial.log" >&2
        echo "The package does not start: $command" >&2
        exit 1
    fi
done

php "$root/scripts/build-manifest.php" "$target"
php "$root/scripts/release-key.php" sign "$target/system"

mkdir -p "$root/release"
zip_file=$root/release/straqe-$version.zip
rm -f "$zip_file"
(cd "$target" && zip -qr -X "$zip_file" .)

echo "release/straqe-$version.zip ($(du -h "$zip_file" | cut -f1 | tr -d ' '))"
