<?php

declare(strict_types=1);

namespace Tests\Unit\Features;

use App\Features\CreateGuard;
use App\Features\MigrationScanner;
use App\Features\ShippedMigrationAllowlist;
use PHPUnit\Framework\TestCase;

/**
 * Migrations that shipped before the destructive scan existed are let through by NAME AND sha256 of their content, and nothing else.
 * The fixture is the migration as it stands in addon-room-target, byte for byte.
 */
final class ShippedMigrationAllowlistTest extends TestCase
{
    private const NAME = '2026_11_16_130000_widen_room_target_coins_to_bigint';

    private function fixture(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/Fixtures/shipped-migrations/' . self::NAME . '.php.txt');
    }

    public function test_the_room_target_widening_is_listed_with_the_hash_of_the_shipped_file(): void
    {
        $this->assertTrue(ShippedMigrationAllowlist::allows('room_target', self::NAME, $this->fixture()));
        $this->assertSame(ShippedMigrationAllowlist::ENTRIES[self::NAME]['sha256'], ShippedMigrationAllowlist::hash($this->fixture()));
    }

    public function test_the_scan_refuses_that_file_without_the_list_so_the_list_is_what_lets_it_through(): void
    {
        $src = $this->fixture();

        $this->assertSame('->change(', MigrationScanner::destructive(MigrationScanner::upSource($src)));
        $this->assertCount(2, CreateGuard::unguarded($src));
    }

    public function test_the_same_name_with_a_changed_content_is_not_listed(): void
    {
        $edited = str_replace('$t->bigInteger(\'usd\')->default(0)->change();', '$t->integer(\'usd\')->default(0)->change();', $this->fixture());

        $this->assertNotSame($this->fixture(), $edited);
        $this->assertFalse(ShippedMigrationAllowlist::allows('room_target', self::NAME, $edited));
        $this->assertFalse(ShippedMigrationAllowlist::allows('room_target', self::NAME, $this->fixture() . "\n// x"));
    }

    public function test_the_same_content_under_another_name_or_another_feature_is_not_listed(): void
    {
        $this->assertFalse(ShippedMigrationAllowlist::allows('room_target', '2026_12_01_000000_widen_again', $this->fixture()));
        $this->assertFalse(ShippedMigrationAllowlist::allows('targets', self::NAME, $this->fixture()));
    }

    public function test_a_new_migration_with_a_change_is_not_listed(): void
    {
        $new = "<?php\nuse Illuminate\\Database\\Migrations\\Migration;\nreturn new class extends Migration {\n    public function up(): void\n    {\n        Schema::table('room_targets', function (\$t) { \$t->bigInteger('coins')->change(); });\n    }\n};\n";

        $this->assertFalse(ShippedMigrationAllowlist::allows('room_target', '2026_12_11_000000_widen_more', $new));
        $this->assertSame('->change(', MigrationScanner::destructive(MigrationScanner::upSource($new)));
    }

    public function test_the_line_endings_of_a_checkout_do_not_change_the_hash(): void
    {
        $this->assertTrue(ShippedMigrationAllowlist::allows('room_target', self::NAME, str_replace("\n", "\r\n", $this->fixture())));
    }
}
