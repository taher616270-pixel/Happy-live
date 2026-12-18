<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\FeatureInstaller;
use App\Features\FirstPartyCatalogue;
use App\Features\OctaneReloader;
use App\Features\ShippedMigrationAllowlist;
use Illuminate\Support\Facades\DB;
use Tests\Support\FeatureFixture;
use Tests\TestCase;

/**
 * A migration that shipped before the scan existed (a ->change() that widens a column, a backup table created behind `! hasTable && exists()`)
 * passes the plan of the installer by NAME AND content hash. The same name with another content, another feature's slug, and any new migration
 * with a change are refused exactly as before, and a write outside the feature is refused even for a listed file.
 */
final class FeatureShippedMigrationAllowlistTest extends TestCase
{
    private string $root;

    private const NAME = '2026_11_16_130000_jtsm_widen_the_count';

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/jtsm-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/features/Sm/Database/Migrations', 0777, true);
        file_put_contents($this->root . '/modules_statuses.json', '{}');
        config(['modules.activators.file.statuses-file' => $this->root . '/modules_statuses.json']);
        $this->app->instance(OctaneReloader::class, new class() extends OctaneReloader {
            protected function running(): bool
            {
                return false;
            }
        });
        DB::table('migrations')->where('migration', self::NAME)->delete();
    }

    protected function tearDown(): void
    {
        DB::table('migrations')->where('migration', self::NAME)->delete();
        DB::table('app_features')->where('slug', 'jtsm')->delete();
        $this->rm($this->root);
        parent::tearDown();
    }

    private function rm(string $p): void
    {
        if (is_dir($p)) {
            foreach (scandir($p) as $f) {
                if ($f !== '.' && $f !== '..') {
                    $this->rm($p . '/' . $f);
                }
            }
            @rmdir($p);
        } elseif (is_file($p)) {
            @unlink($p);
        }
    }

    private function widen(string $width = 'bigInteger'): string
    {
        return "<?php\n\nuse Illuminate\\Database\\Migrations\\Migration;\nuse Illuminate\\Database\\Schema\\Blueprint;\nuse Illuminate\\Support\\Facades\\DB;\nuse Illuminate\\Support\\Facades\\Schema;\n\nreturn new class extends Migration {\n    public function up(): void\n    {\n"
            . "        if (! Schema::hasTable('f_jtsm__backup') && DB::table('f_jtsm__box')->exists()) {\n            Schema::create('f_jtsm__backup', function (Blueprint \$t) {\n                \$t->unsignedBigInteger('id')->primary();\n            });\n        }\n"
            . "        Schema::table('f_jtsm__box', function (Blueprint \$t) {\n            \$t->{$width}('n')->default(0)->change();\n        });\n    }\n\n    public function down(): void\n    {\n    }\n};\n";
    }

    private function write(string $name, string $body): void
    {
        file_put_contents($this->root . '/features/Sm/Database/Migrations/' . $name . '.php', $body);
    }

    private function installer(array $entries): FeatureInstaller
    {
        file_put_contents($this->root . '/features/Sm/feature.json', json_encode([
            'contract' => '2.1', 'slug' => 'jtsm', 'kind' => 'feature', 'version' => '1.0.0',
            'name' => ['key' => 'jtsm::feature.name'], 'description' => ['key' => 'jtsm::feature.description'],
            'slots' => ['data' => ['tables' => ['f_jtsm__box', 'f_jtsm__backup']]],
        ]));
        FeatureFixture::complete($this->root . '/features/Sm');
        $catalogue = (new FirstPartyCatalogue(['jtsm' => ['module' => null, 'sha256' => null]]))
            ->with('jtsm', 'Sm', FirstPartyCatalogue::contentHash($this->root . '/features/Sm'));

        return (new FeatureInstaller($this->root . '/features', $this->root . '/modules_statuses.json', null, $catalogue))->allowShippedMigrationsWith($entries);
    }

    private function entry(string $source, string $slug = 'jtsm'): array
    {
        return [self::NAME => ['slug' => $slug, 'sha256' => ShippedMigrationAllowlist::hash($source)]];
    }

    private function errors(array $entries): string
    {
        return implode("\n", $this->installer($entries)->plan('jtsm')['errors']);
    }

    public function test_a_migration_that_is_not_listed_is_refused_for_its_change_and_its_conjunction_guard(): void
    {
        $this->write(self::NAME, $this->widen());

        $errors = $this->errors([]);

        $this->assertStringContainsString("destructive migration - " . self::NAME . ": '->change('", $errors);
        $this->assertStringContainsString('creates f_jtsm__backup without a Schema::hasTable guard', $errors);
    }

    public function test_the_listed_name_with_the_listed_hash_passes(): void
    {
        $this->write(self::NAME, $this->widen());

        $this->assertSame('', $this->errors($this->entry($this->widen())));
    }

    public function test_the_listed_name_with_an_edited_content_is_refused(): void
    {
        $this->write(self::NAME, $this->widen('integer'));

        $errors = $this->errors($this->entry($this->widen()));

        $this->assertStringContainsString("'->change('", $errors);
        $this->assertStringContainsString('creates f_jtsm__backup without a Schema::hasTable guard', $errors);
    }

    public function test_the_listed_content_under_another_feature_slug_is_refused(): void
    {
        $this->write(self::NAME, $this->widen());

        $this->assertStringContainsString("'->change('", $this->errors($this->entry($this->widen(), 'other_feature')));
    }

    public function test_a_new_migration_with_a_change_is_refused_although_another_one_is_listed(): void
    {
        $this->write(self::NAME, $this->widen());
        $new = '2026_12_11_000000_jtsm_widen_again';
        $this->write($new, $this->widen());

        $errors = $this->errors($this->entry($this->widen()));

        $this->assertStringContainsString("destructive migration - {$new}: '->change('", $errors);
        $this->assertStringNotContainsString(self::NAME . ':', $errors);
    }

    public function test_a_write_outside_the_feature_is_still_refused_for_a_listed_file(): void
    {
        $body = str_replace("        Schema::table('f_jtsm__box'", "        DB::table('users')->update(['name' => 'x']);\n        Schema::table('f_jtsm__box'", $this->widen());
        $this->write(self::NAME, $body);

        $errors = $this->errors($this->entry($body));

        $this->assertStringContainsString('write outside the feature', $errors);
        $this->assertStringNotContainsString("'->change('", $errors);
    }
}
