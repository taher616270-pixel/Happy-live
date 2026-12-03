<?php

declare(strict_types=1);

namespace Tests\Unit\Features;

use App\Features\FeatureContract;
use App\Features\FeatureValidator;
use App\Features\FirstPartyCatalogue;
use PHPUnit\Framework\TestCase;

/**
 * feature.json "requires_services": the validator refuses what is not a list of known service keys, and the contract reports (optional item
 * `services`) code that leans on the realtime channel without naming pusher.
 */
final class RequiresServicesManifestTest extends TestCase
{
    private string $modules;

    protected function setUp(): void
    {
        $this->modules = sys_get_temp_dir() . '/RequiresServices' . bin2hex(random_bytes(5));
        mkdir($this->modules, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->rm($this->modules);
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

    /** a module `Demo` that owes the contract nothing else */
    private function module(array $manifest = [], array $files = []): string
    {
        $dir = $this->modules . '/Demo';
        $m = array_replace([
            'contract' => '2.1', 'slug' => 'demo', 'kind' => 'feature', 'version' => '1.0.0',
            'name' => ['key' => 'demo::feature.name'], 'description' => ['key' => 'demo::feature.description'],
            'app_switch' => 'demo', 'slots' => [],
        ], $manifest);
        $files += [
            'feature.json' => json_encode($m, JSON_PRETTY_PRINT),
            'module.json' => json_encode(['name' => 'Demo', 'alias' => 'demo']),
            'FEATURE.md' => '# demo', 'CHANGELOG.md' => '# changelog',
            'Resources/lang/en/feature.php' => "<?php\nreturn ['name' => 'Demo', 'description' => 'd'];\n",
            'Resources/lang/ar/feature.php' => "<?php\nreturn ['name' => 'Demo', 'description' => 'd'];\n",
            'Tests/Feature/DemoTest.php' => "<?php\nclass DemoTest { public function test_it_works() {} }\n",
        ];
        foreach ($files as $rel => $body) {
            @mkdir(dirname($dir . '/' . $rel), 0777, true);
            file_put_contents($dir . '/' . $rel, $body);
        }

        return $dir;
    }

    /** @return list<string> the violation codes of the validator for the module as written */
    private function codes(string $dir): array
    {
        $manifest = json_decode((string) file_get_contents($dir . '/feature.json'), true);

        return array_column((new FeatureValidator($dir, FirstPartyCatalogue::none()))->validate($manifest), 'code');
    }

    private function services(): array
    {
        return (new FeatureContract($this->modules, $this->modules))->inspect('Demo')['items']['services'];
    }

    public function test_a_known_service_is_accepted(): void
    {
        $this->assertNotContains('bad_requires_services', $this->codes($this->module(['requires_services' => ['pusher']])));
        $this->assertNotContains('unknown_key', $this->codes($this->module(['requires_services' => []])));
    }

    public function test_an_unknown_service_a_duplicate_and_a_wrong_shape_are_refused(): void
    {
        foreach ([['nope'], ['pusher', 'pusher'], 'pusher', [1], ['a' => 'pusher'], [['pusher']]] as $bad) {
            $this->assertContains('bad_requires_services', $this->codes($this->module(['requires_services' => $bad])), json_encode($bad) . ' must be refused');
        }
    }

    public function test_code_that_uses_the_realtime_channel_without_naming_pusher_is_reported_with_its_line(): void
    {
        $this->module([], ['Services/Live.php' => "<?php\nuse App\\Services\\RealtimeGate;\nRealtimeGate::trigger('a', 'b', []);\n"]);

        $item = $this->services();

        $this->assertSame('missing', $item['status']);
        $this->assertFalse($item['required'], 'a report, it never fails the gate');
        $this->assertSame('Modules/Demo/Services/Live.php:2', $item['findings'][0]['file'] . ':' . $item['findings'][0]['line']);
        $this->assertSame([], (new FeatureContract($this->modules, $this->modules))->violations('Demo'));
    }

    public function test_naming_pusher_makes_it_ok_and_no_realtime_code_is_not_applicable(): void
    {
        $this->module(['requires_services' => ['pusher']], ['Services/Live.php' => "<?php\nRealtimeGate::trigger('a', 'b', []);\n"]);
        $this->assertSame('ok', $this->services()['status']);

        $this->rm($this->modules . '/Demo');
        $this->module([], ['Services/Plain.php' => "<?php\nreturn 1;\n"]);
        $this->assertSame('na', $this->services()['status']);
    }
}
