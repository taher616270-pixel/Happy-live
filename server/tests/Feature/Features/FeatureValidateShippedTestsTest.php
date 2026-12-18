<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\FirstPartyCatalogue;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * The deploy does not ship a module's Tests folder (FirstPartyCatalogue::NOT_SHIPPED, .dockerignore), so on a client server feature:validate --all
 * failed EVERY module with contract_tests and nothing else. The tests are checked when the module is signed; the
 * command skips that one item for our signed build of exactly this content, as the installer does, and still asks it of any other module.
 */
final class FeatureValidateShippedTestsTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = storage_path('framework/testing/validate-shipped-' . bin2hex(random_bytes(4)));
        File::ensureDirectoryExists($this->root . '/Modules/JtShip');
        file_put_contents($this->root . '/Modules/JtShip/feature.json', json_encode([
            'contract' => '2.1', 'slug' => 'jtship', 'kind' => 'feature', 'version' => '1.0.0',
            'name' => ['key' => 'jtship::feature.name'], 'description' => ['key' => 'jtship::feature.description'],
        ]));
        file_put_contents($this->root . '/Modules/JtShip/FEATURE.md', "# jtship\n");
        file_put_contents($this->root . '/Modules/JtShip/CHANGELOG.md', "## 1.0.0\n");
        config(['features.modules_path' => $this->root . '/Modules']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    /** @return list<string> the violation codes feature:validate gives JtShip */
    private function codes(): array
    {
        Artisan::call('feature:validate', ['feature' => 'jtship', '--json' => true]);
        $json = json_decode(Artisan::output(), true);
        $this->assertIsArray($json, 'feature:validate --json gave no JSON: ' . Artisan::output());
        $this->assertArrayHasKey('JtShip', $json['violations'], 'the module of features.modules_path is the one validated');

        return array_column($json['violations']['JtShip'], 'code');
    }

    private function signedAs(string $sha256): void
    {
        $this->app->instance(FirstPartyCatalogue::class, new FirstPartyCatalogue(['jtship' => ['module' => 'JtShip', 'sha256' => $sha256]]));
    }

    public function test_our_signed_build_shipped_without_its_tests_is_not_failed_for_them(): void
    {
        $this->signedAs(FirstPartyCatalogue::contentHash($this->root . '/Modules/JtShip'));

        $this->assertNotContains('contract_tests', $this->codes());
    }

    public function test_an_unsigned_module_without_tests_still_fails_for_them(): void
    {
        $this->app->instance(FirstPartyCatalogue::class, new FirstPartyCatalogue([]));

        $this->assertContains('contract_tests', $this->codes());
    }

    public function test_a_signed_module_edited_after_signing_still_fails_for_its_tests(): void
    {
        $this->signedAs(FirstPartyCatalogue::contentHash($this->root . '/Modules/JtShip'));
        file_put_contents($this->root . '/Modules/JtShip/FEATURE.md', "# jtship\n", FILE_APPEND);
        file_put_contents($this->root . '/Modules/JtShip/extra.php', "<?php\n");

        $this->assertContains('contract_tests', $this->codes());
    }

    public function test_the_tests_folder_does_not_change_what_was_signed(): void
    {
        $before = FirstPartyCatalogue::contentHash($this->root . '/Modules/JtShip');
        File::ensureDirectoryExists($this->root . '/Modules/JtShip/Tests');
        file_put_contents($this->root . '/Modules/JtShip/Tests/JtShipTest.php', "<?php\n");

        $this->assertSame($before, FirstPartyCatalogue::contentHash($this->root . '/Modules/JtShip'), 'the hash of a signed build is the same with or without its Tests');
    }
}
