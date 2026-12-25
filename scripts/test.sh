#!/bin/bash
# Every PHP test, in four groups side by side: each with a database and
# folders of its own, so they cannot meet. The same tests as "composer test",
# in a fraction of the time. The database user needs the right to create
# the extra databases (MariaDB gives everyone "test_%" by default).
set -u
cd "$(dirname "$0")/.."
LOGS="$(mktemp -d)"

group() {
    local name="$1" database="$2"; shift 2
    local folder="storage/framework/testing/$name"
    mkdir -p "$folder"
    TEST_TOKEN="$name" DB_DATABASE="$database" CMS_PAGE_CACHE="$folder/page-cache" CMS_ROBOTS_FILE="$folder/robots.txt" \
        CMS_MODULES_FILE="$folder/modules.json" CMS_BACKUP_PATH="$folder/backups" CMS_ERASURE_LEDGER="$folder/erasures.json" \
        php vendor/bin/pest "$@" > "$LOGS/$name.log" 2>&1
    echo $? > "$LOGS/$name.exit"
    rm -rf "$folder"
}

php -r '
    foreach (file(".env") as $line) { if (preg_match("/^(DB_[A-Z]+)=\"?([^\"\n]*)\"?/", $line, $m)) { $env[$m[1]] = $m[2]; } }
    $pdo = new PDO("mysql:host={$env["DB_HOST"]};port={$env["DB_PORT"]}", $env["DB_USERNAME"], $env["DB_PASSWORD"]);
    foreach (["test_cms_2", "test_cms_3", "test_cms_4"] as $name) { $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"); }
' || exit 1

group one cms_testing tests/Feature/Core tests/Feature/Comments tests/Feature/Events tests/Feature/Booking tests/Feature/PublicHomeTest.php &
group two test_cms_2 $(ls -d tests/Unit/* | grep -v ArchitectureTest) tests/Feature/Builder tests/Feature/Rendering tests/Feature/Forms tests/Feature/Media &
# Reads the whole program into memory (400 MB), so it has a process of its own; no database.
group four test_cms_4 tests/Unit/ArchitectureTest.php &
# One after the other: they share one built database (cleanDatabase() in tests/Pest.php).
group three test_cms_3 tests/Feature/Update tests/Feature/Shop &
wait

failed=0
for name in one two three four; do
    sed 's/\x1b\[[0-9;]*m//g' "$LOGS/$name.log" | grep -E "⨯|FAILED|Tests:|Duration:|No tests|Fatal" 
    [ "$(cat "$LOGS/$name.exit")" = "0" ] || { failed=1; echo "--- $LOGS/$name.log"; }
done
exit $failed
