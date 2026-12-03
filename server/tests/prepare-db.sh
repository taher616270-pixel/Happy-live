#!/bin/sh
# Prepares ONE agent's test database. Idempotent: run it as often as you like.
#
#   sh tests/prepare-db.sh                       (database appgo_test)
#   TEST_DB_SUFFIX=<x> sh tests/prepare-db.sh    (database appgo_test_<x>, when runs share one MySQL server)
#
# What it does, in order:
#   1. refuses any name that tests/bootstrap.php would refuse
#   2. refuses when .env and .env.testing would name the same database
#      (the bootstrap aborts the whole run in that case)
#   3. points .env.testing at <db> and creates the database if it is missing
#   4. migrates it (APP_ENV=testing, so the same database the tests will use)
#   5. seeds the rows the suite assumes exist (AdminMenuRebuildSeeder, which
#      is guarded and a no-op on a seeded database)
#   6. prints which tables the suite reads that are still missing
#
# It never drops anything and never runs migrate:fresh.
set -eu
cd "$(dirname "$0")/.."

SUFFIX="${TEST_DB_SUFFIX:-}"
case "$SUFFIX" in
    *[!a-z0-9]*) echo "TEST_DB_SUFFIX must be lower case letters and digits only" >&2; exit 2 ;;
esac
DB=appgo_test
[ -z "$SUFFIX" ] || DB="appgo_test_$SUFFIX"

[ -f .env.testing ] || { [ -f .env.testing.example ] && cp .env.testing.example .env.testing; }
[ -f .env.testing ] || { echo ".env.testing is missing and there is no .env.testing.example" >&2; exit 2; }
[ -f .env ] || { cp .env.testing .env; sed -i "s/^DB_DATABASE=.*/DB_DATABASE=appgo_qa_test/" .env; }

APPDB=$(sed -n 's/^[[:space:]]*DB_DATABASE[[:space:]]*=[[:space:]]*"\{0,1\}\([^"[:space:]#]*\).*/\1/p' .env | head -1)
if [ "$APPDB" = "$DB" ]; then
    echo ".env and .env.testing would both name $DB; the bootstrap refuses that." >&2
    echo "Point .env at a different database (for example appgo_qa_test) and rerun." >&2
    exit 2
fi

CURRENT=$(sed -n 's/^[[:space:]]*DB_DATABASE[[:space:]]*=[[:space:]]*"\{0,1\}\([^"[:space:]#]*\).*/\1/p' .env.testing | head -1)
if printf "%s" "$CURRENT" | grep -q "^appgo_test" && [ "$CURRENT" != "$DB" ] && [ "${FORCE:-}" != "1" ]; then
    echo ".env.testing already names $CURRENT, not $DB. Another agent's database is not changed" >&2
    echo "unless you rerun with FORCE=1." >&2
    exit 2
fi
sed -i "s/^DB_DATABASE=.*/DB_DATABASE=$DB/" .env.testing
if [ -n "$SUFFIX" ]; then
    grep -q "^TEST_DB_SUFFIX=" .env.testing && sed -i "s/^TEST_DB_SUFFIX=.*/TEST_DB_SUFFIX=$SUFFIX/" .env.testing || printf "
TEST_DB_SUFFIX=%s
" "$SUFFIX" >> .env.testing
fi

# CREATE DATABASE through PDO: the mysql CLI can hang on this machine.
DB_NAME="$DB" php -r '
$env = [];
foreach (file(".env.testing", FILE_IGNORE_NEW_LINES) as $l) {
    if (preg_match("/^\s*(DB_[A-Z]+)\s*=\s*\"?([^\"#]*?)\"?\s*(#.*)?$/", $l, $m)) { $env[$m[1]] = $m[2]; }
}
$pdo = new PDO("mysql:host=".($env["DB_HOST"] ?? "127.0.0.1").";port=".($env["DB_PORT"] ?? "3306"), $env["DB_USERNAME"] ?? "root", $env["DB_PASSWORD"] ?? "");
$pdo->exec("CREATE DATABASE IF NOT EXISTS `".preg_replace("/[^a-z0-9_]/", "", getenv("DB_NAME"))."` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
echo "database ready\n";
'

# A test database that an older tree seeded holds the coin price 10 (the wallet seeder wrote '10' until 2026-11-11; since then it writes 10,000, the owner's
# default). The wallet's history migration refuses a price that is no price (below 100) and stops the whole migrate, so this test database's legacy seed is
# written as the default before it runs. Only the exact value '10' and only while the history table is not there yet; a price anyone set stays.
DB_NAME="$DB" php -r '
$env = [];
foreach (file(".env.testing", FILE_IGNORE_NEW_LINES) as $l) {
    if (preg_match("/^\s*(DB_[A-Z]+)\s*=\s*\"?([^\"#]*?)\"?\s*(#.*)?$/", $l, $m)) { $env[$m[1]] = $m[2]; }
}
$db = preg_replace("/[^a-z0-9_]/", "", getenv("DB_NAME"));
$pdo = new PDO("mysql:host=".($env["DB_HOST"] ?? "127.0.0.1").";port=".($env["DB_PORT"] ?? "3306").";dbname=".$db, $env["DB_USERNAME"] ?? "root", $env["DB_PASSWORD"] ?? "");
$has = static fn (string $t): bool => (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ".$pdo->quote($t))->fetchColumn() > 0;
if ($has("configs") && ! $has("f_wallet__coin_rate_history")) {
    $n = $pdo->exec("UPDATE configs SET value = '10000' WHERE name = \"one_usd_value_in_coins\" AND value = \"10\"");
    if ($n) { echo "coin price: the old seed 10 is now 10000 in $db\n"; }
}
'
export APP_ENV=testing
php artisan migrate --force --no-interaction
php artisan db:seed --class=AdminMenuRebuildSeeder --force --no-interaction

php artisan tinker --execute='
$need = ["users","admin_menu","settings"];
$miss = array_values(array_filter($need, fn($t) => ! Schema::hasTable($t)));
echo $miss ? "MISSING TABLES: ".implode(", ", $miss)."\n" : "required tables present\n";
'
echo "done: $DB. Run phpunit with an explicit path, one run per database at a time."
