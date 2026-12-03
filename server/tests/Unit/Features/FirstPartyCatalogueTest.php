<?php

declare(strict_types=1);

namespace Tests\Unit\Features;

use App\Features\FeatureValidator;
use App\Features\FirstPartyCatalogue;
use PHPUnit\Framework\TestCase;

/**
 * F2b: a catalogue name only comes from the module that was signed for it. Each test builds the shape an outside
 * feature (or a tampered first-party one) would have and pins the refusal.
 */
final class FirstPartyCatalogueTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/first-party-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/ExampleFeature/Http', 0777, true);
        file_put_contents($this->root . '/ExampleFeature/feature.json', "{\n\"slug\": \"example_feature\"\n}\n");
        file_put_contents($this->root . '/ExampleFeature/Http/A.php', "<?php\n// a\n");
    }

    protected function tearDown(): void
    {
        $this->rm($this->root);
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

    private function signed(): FirstPartyCatalogue
    {
        return (new FirstPartyCatalogue(['example_feature' => ['module' => null, 'sha256' => null]]))
            ->with('example_feature', 'ExampleFeature', FirstPartyCatalogue::contentHash($this->root . '/ExampleFeature'));
    }

    public function test_the_signed_module_passes_and_any_changed_byte_does_not(): void
    {
        $c = $this->signed();
        $this->assertNull($c->problem('example_feature', $this->root . '/ExampleFeature'));

        file_put_contents($this->root . '/ExampleFeature/Http/A.php', "<?php\n// b\n");
        $this->assertStringContainsString('does not match the signed hash', (string) $c->problem('example_feature', $this->root . '/ExampleFeature'));
    }

}
