<?php

declare(strict_types=1);

namespace Tests\Unit\Features;

use App\Features\CreateGuard;
use App\Features\MigrationScanner;
use PHPUnit\Framework\TestCase;

/**
 * A buyer installs UTD Games on a base with no game table. The installer scans every pending migration of `games` and `games_utd`; the ones the
 * manifest lists in `slots.data.legacy_migrations` are skipped (only for our signed release). Every other migration must pass the same scan
 * (a Schema::hasTable guard before a create, no change/drop/MODIFY, no write outside the feature), or the install is refused on a clean base.
 * The scan below is the installer's own (FeatureInstaller::destructive) minus the signed-release skip and minus the data checks of a clean install.
 */
final class FreshInstallMigrationScanIsCleanTest extends TestCase
{
    /** @return list<string> what the installer would refuse, per migration */
    public static function refusals(string $moduleDir): array
    {
        $manifest = json_decode((string) file_get_contents($moduleDir . '/feature.json'), true);
        $slug = (string) $manifest['slug'];
        $legacy = array_map(static fn ($n) => preg_replace('/\.php$/', '', (string) $n), (array) ($manifest['slots']['data']['legacy_migrations'] ?? []));
        $allowed = (array) ($manifest['slots']['data']['tables'] ?? []);
        foreach ((array) ($manifest['slots']['data']['alters'] ?? []) as $a) {
            if (is_array($a) && ($a['kind'] ?? null) === 'dml' && is_string($a['table'] ?? null)) {
                $allowed[] = $a['table'];
            }
        }
        $out = [];
        foreach (glob($moduleDir . '/Database/Migrations/*.php') ?: [] as $file) {
            $name = basename($file, '.php');
            if (in_array($name, $legacy, true)) {
                continue;
            }
            $src = (string) file_get_contents($file);
            $up = MigrationScanner::upSource($src);
            if (($hit = MigrationScanner::destructive($up)) !== null) {
                $out[] = "{$slug} {$name}: '{$hit}'";
            }
            foreach (CreateGuard::unguarded($src) as $t) {
                $out[] = "{$slug} {$name}: creates {$t} without a hasTable guard";
            }
            foreach (MigrationScanner::dml($up, $slug, array_map('strval', $allowed)) as $w) {
                $out[] = "{$slug} {$name}: write outside the feature - {$w}";
            }
        }

        return $out;
    }

    public function test_the_migrations_of_games_and_games_utd_that_are_not_legacy_pass_the_scan_of_a_clean_install(): void
    {
        $bad = [];
        foreach (['Games', 'GamesUtd'] as $dir) {
            $bad = array_merge($bad, self::refusals(dirname(__DIR__, 3) . '/Modules/' . $dir));
        }

        $this->assertSame([], $bad);
    }

    public function test_the_scan_does_refuse_an_unguarded_create_and_a_change_that_is_not_listed_as_legacy(): void
    {
        $root = sys_get_temp_dir() . '/fresh-scan-' . bin2hex(random_bytes(5));
        mkdir($root . '/Database/Migrations', 0777, true);
        file_put_contents($root . '/feature.json', json_encode(['slug' => 'jtfresh', 'slots' => ['data' => ['tables' => ['jt_x']]]]));
        file_put_contents($root . '/Database/Migrations/2026_01_01_000001_create_jt_x.php', "<?php\nuse Illuminate\\Database\\Migrations\\Migration;\nuse Illuminate\\Support\\Facades\\Schema;\nreturn new class extends Migration {\n    public function up(): void\n    {\n        Schema::create('jt_x', function (\$t) { \$t->id(); });\n    }\n};\n");
        file_put_contents($root . '/Database/Migrations/2026_01_01_000002_change_jt_x.php', "<?php\nuse Illuminate\\Database\\Migrations\\Migration;\nuse Illuminate\\Support\\Facades\\Schema;\nreturn new class extends Migration {\n    public function up(): void\n    {\n        Schema::table('jt_x', function (\$t) { \$t->string('a', 50)->change(); });\n    }\n};\n");

        $found = implode("\n", self::refusals($root));

        $this->assertStringContainsString('create_jt_x: creates jt_x without a hasTable guard', $found);
        $this->assertStringContainsString("change_jt_x: '->change('", $found);

        foreach (glob($root . '/Database/Migrations/*') ?: [] as $f) {
            unlink($f);
        }
        rmdir($root . '/Database/Migrations');
        rmdir($root . '/Database');
        unlink($root . '/feature.json');
        rmdir($root);
    }
}
