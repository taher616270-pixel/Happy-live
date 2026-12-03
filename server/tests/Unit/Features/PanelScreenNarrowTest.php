<?php

declare(strict_types=1);

namespace Tests\Unit\Features;

use App\Features\FeatureContract;
use App\Features\FeatureRegistry;
use App\Features\FeatureValidator;
use App\Features\FirstPartyCatalogue;
use App\Features\PanelScreenNarrow;
use App\Features\PanelScreensRegistrar;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** U1: a panel screen declares `narrow` ("none" or {model, column}); the base accepts it, refuses a bad one, and only warns about a missing one. */
final class PanelScreenNarrowTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/PanelScreenNarrow' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Modules/Demo/Resources/lang/en', 0777, true);
        mkdir($this->root . '/Modules/Demo/Resources/lang/ar', 0777, true);
        mkdir($this->root . '/Modules/Demo/Tests', 0777, true);
        file_put_contents($this->root . '/Modules/Demo/Tests/DemoTest.php', "<?php\nclass DemoTest { public function test_it_works() {} }\n");
        file_put_contents($this->root . '/Modules/Demo/FEATURE.md', '# demo');
        file_put_contents($this->root . '/Modules/Demo/CHANGELOG.md', '# changelog');
        file_put_contents($this->root . '/Modules/Demo/module.json', json_encode(['name' => 'Demo', 'alias' => 'demo']));
        foreach (['en', 'ar'] as $l) {
            file_put_contents($this->root . "/Modules/Demo/Resources/lang/{$l}/feature.php", "<?php\nreturn ['name' => 'Demo', 'description' => 'd'];\n");
        }
        file_put_contents($this->root . '/modules_statuses.json', json_encode(['Demo' => true]));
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

    private function screen(string $id, array $extra = []): array
    {
        return array_merge(['id' => $id, 'path' => $id, 'scope' => 'global', 'controller' => 'Modules\\Demo\\Http\\ThingController'], $extra);
    }

    private function manifest(array $screens): array
    {
        $m = [
            'contract' => '2.1', 'slug' => 'demo', 'kind' => 'feature', 'version' => '1.0.0',
            'name' => ['key' => 'demo::feature.name'], 'description' => ['key' => 'demo::feature.description'],
            'app_switch' => 'demo', 'slots' => ['panel_screens' => $screens],
        ];
        file_put_contents($this->root . '/Modules/Demo/feature.json', json_encode($m, JSON_PRETTY_PRINT));

        return $m;
    }

    private function registrar(): PanelScreensRegistrar
    {
        return new PanelScreensRegistrar(new FeatureRegistry($this->root . '/Modules', $this->root . '/modules_statuses.json'));
    }

    private function validatorCodes(array $m): array
    {
        return array_column((new FeatureValidator($this->root . '/Modules/Demo', FirstPartyCatalogue::none(), false))->validate($m), 'code');
    }

    public static function valid(): array
    {
        return [
            'none' => ['none'],
            'model and column' => [['model' => 'Modules\\Demo\\Models\\Thing', 'column' => 'country_id']],
            'leading backslash' => [['model' => '\\App\\Models\\User', 'column' => 'country_id']],
        ];
    }

    #[DataProvider('valid')]
    public function test_a_valid_declaration_is_accepted_everywhere(mixed $narrow): void
    {
        $this->assertSame([], PanelScreenNarrow::problems($narrow));
        $m = $this->manifest([$this->screen('things', ['narrow' => $narrow])]);
        $r = $this->registrar();
        $this->assertSame([], $r->problems($m['slots']['panel_screens'], 'Demo'));
        $this->assertNotContains('panel_narrow', $this->validatorCodes($m));
        $composed = $r->compose([], []);
        $this->assertSame([], $r->failed());
        $this->assertArrayHasKey('things', $composed['screens'], 'the screen is registered as before');
        $this->assertSame([], (new FeatureContract($this->root . '/Modules', $this->root))->inspect('Demo')['items']['panel_scope']['findings']);
        $this->assertSame(PanelScreenNarrow::read($narrow), $r->narrowing()['things']);
    }

    public static function invalid(): array
    {
        return [
            'None cased' => ['None'],
            'true' => [true],
            'null' => [null],
            'empty string' => [''],
            'list' => [['Modules\\Demo\\Models\\Thing', 'country_id']],
            'no column' => [['model' => 'Modules\\Demo\\Models\\Thing']],
            'no model' => [['column' => 'country_id']],
            'model not a class' => [['model' => 'Thing; DROP', 'column' => 'country_id']],
            'column with a quote' => [['model' => 'Modules\\Demo\\Models\\Thing', 'column' => "country_id'"]],
            'column upper' => [['model' => 'Modules\\Demo\\Models\\Thing', 'column' => 'CountryId']],
            'column not a string' => [['model' => 'Modules\\Demo\\Models\\Thing', 'column' => 5]],
            'extra key' => [['model' => 'Modules\\Demo\\Models\\Thing', 'column' => 'country_id', 'all' => true]],
            'empty object' => [[]],
        ];
    }

    #[DataProvider('invalid')]
    public function test_a_wrong_value_is_refused_by_the_registrar_the_validator_and_the_contract(mixed $narrow): void
    {
        $this->assertNotSame([], PanelScreenNarrow::problems($narrow));
        $this->assertNull(PanelScreenNarrow::read($narrow));
        $m = $this->manifest([$this->screen('things', ['narrow' => $narrow])]);
        $r = $this->registrar();

        $this->assertNotSame([], $r->problems($m['slots']['panel_screens'], 'Demo'));
        $r->compose([], []);
        $this->assertArrayHasKey('demo', $r->failed(), 'a bad declaration drops the feature screens like any bad item');
        $this->assertSame([], $r->narrowing(), 'and it is never read as a declaration');
        $this->assertContains('panel_narrow', $this->validatorCodes($m));
        $item = (new FeatureContract($this->root . '/Modules', $this->root))->inspect('Demo')['items']['panel_scope'];
        $this->assertCount(1, $item['findings']);
        $this->assertStringContainsString('invalid', $item['findings'][0]['message']);
    }

    public function test_a_screen_with_no_declaration_is_a_warning_not_a_failure(): void
    {
        $m = $this->manifest([$this->screen('declared', ['narrow' => 'none']), $this->screen('silent')]);
        $r = $this->registrar();

        $this->assertSame([], $r->problems($m['slots']['panel_screens'], 'Demo'), 'the 50 features that have not declared yet keep working');
        $composed = $r->compose([], []);
        $this->assertSame([], $r->failed());
        $this->assertArrayHasKey('silent', $composed['screens']);
        $this->assertNotContains('panel_narrow', $this->validatorCodes($m));
        $this->assertSame(['declared' => 'none'], $r->narrowing(), 'the silent screen is absent from what is declared');

        $contract = new FeatureContract($this->root . '/Modules', $this->root);
        $item = $contract->inspect('Demo')['items']['panel_scope'];
        $this->assertFalse($item['required'], 'a warning, never a failure');
        $this->assertSame('missing', $item['status']);
        $this->assertCount(1, $item['findings']);
        $this->assertStringContainsString("'silent'", $item['findings'][0]['message']);
        $this->assertStringContainsString('does not declare', $item['findings'][0]['message']);
        $this->assertGreaterThan(0, $item['findings'][0]['line']);
        $this->assertSame([], array_filter($contract->violations('Demo'), fn ($v) => str_contains($v['message'], 'narrow')), 'no violation: the install and feature:validate do not fail on it');
    }

    public function test_a_disabled_feature_declares_nothing(): void
    {
        $this->manifest([$this->screen('things', ['narrow' => 'none'])]);
        file_put_contents($this->root . '/modules_statuses.json', json_encode(['Demo' => false]));
        $this->assertSame([], $this->registrar()->narrowing());
    }
}
