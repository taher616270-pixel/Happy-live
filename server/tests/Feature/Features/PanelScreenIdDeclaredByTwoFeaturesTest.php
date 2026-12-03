<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\FeatureRegistry;
use App\Features\PanelScreensRegistrar;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Two features that declare the same panel screen id: compose() keeps the first and drops EVERY screen of the second, so the second feature's portal
 * routes vanish (a country portal went from 125 routes to 44 with every check green). The checks must now fail naming the id and both features,
 * and the drop must be logged at error level.
 */
final class PanelScreenIdDeclaredByTwoFeaturesTest extends TestCase
{
    private string $root;

    private string $basePath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->basePath = $this->app->basePath();
        $this->root = sys_get_temp_dir() . '/panel-dup-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Modules', 0777, true);
        mkdir($this->root . '/bootstrap/cache', 0777, true);
        file_put_contents($this->root . '/modules_statuses.json', '{}');
    }

    protected function tearDown(): void
    {
        $this->app->setBasePath($this->basePath);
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

    private function module(string $dir, string $slug, string $screenId, string $path): void
    {
        mkdir($this->root . "/Modules/{$dir}", 0777, true);
        file_put_contents($this->root . "/Modules/{$dir}/feature.json", json_encode([
            'contract' => '2.1', 'slug' => $slug, 'kind' => 'feature', 'version' => '1.0.0',
            'name' => ['key' => "{$slug}::feature.name"], 'description' => ['key' => "{$slug}::feature.description"],
            'app_switch' => $slug,
            'slots' => ['panel_screens' => [[
                'id' => $screenId, 'path' => $path, 'controller' => 'Modules\\' . $dir . '\\Http\\Controllers\\ThingController', 'scope' => 'global',
                'portals' => ['admin' => [['get', $path, 'index', "{$slug}.{$path}.index"]]],
            ]]],
        ]));
        $statuses = json_decode((string) file_get_contents($this->root . '/modules_statuses.json'), true);
        $statuses[$dir] = true;
        file_put_contents($this->root . '/modules_statuses.json', json_encode($statuses));
    }

    private function registrar(): PanelScreensRegistrar
    {
        return new PanelScreensRegistrar(new FeatureRegistry($this->root . '/Modules', $this->root . '/modules_statuses.json'), null, $this->root);
    }

    private function twoFeaturesOneId(): void
    {
        $this->module('ZzFirst', 'zz_first', 'zz-carousel', 'zz-first');
        $this->module('ZzSecond', 'zz_second', 'zz-carousel', 'zz-second');
    }

    public function test_the_conflict_names_the_id_and_both_features(): void
    {
        $this->twoFeaturesOneId();

        $conflicts = $this->registrar()->conflicts();

        $this->assertSame(['zz_second'], array_keys($conflicts));
        $this->assertStringContainsString("'zz-carousel'", $conflicts['zz_second']);
        $this->assertStringContainsString("'zz_first'", $conflicts['zz_second']);
        $this->assertStringContainsString("'zz_second'", $conflicts['zz_second']);
    }

    public function test_distinct_ids_are_no_conflict(): void
    {
        $this->module('ZzFirst', 'zz_first', 'zz-one', 'zz-first');
        $this->module('ZzSecond', 'zz_second', 'zz-two', 'zz-second');

        $this->assertSame([], $this->registrar()->conflicts());
    }

    public function test_the_drop_at_boot_is_logged_as_an_error_with_the_feature(): void
    {
        $this->twoFeaturesOneId();
        $messages = [];
        Log::shouldReceive('error')->andReturnUsing(function (string $m) use (&$messages) {
            $messages[] = $m;
        });

        $this->registrar()->apply($this->app['config']);

        $messages = array_values(array_filter($messages, fn (string $m) => str_contains($m, 'panel screens of feature')));
        $this->assertCount(1, $messages, 'one error line for the dropped feature');
        $this->assertStringContainsString("'zz_second'", $messages[0]);
        $this->assertStringContainsString('zz-carousel', $messages[0]);
    }

    /** the commands read the Modules folder of the application: point it at the planted tree */
    private function inPlantedTree(callable $run): void
    {
        $this->app['config']->set('modules.activators.file.explicit', $this->root . '/modules_statuses.json');
        $this->app->setBasePath($this->root);
        $run();
    }

    public function test_feature_cache_strict_fails_and_prints_the_conflict(): void
    {
        $this->twoFeaturesOneId();
        $this->inPlantedTree(function () {
            $code = Artisan::call('feature:cache', ['--strict' => true]);
            $out = Artisan::output();

            $this->assertSame(1, $code, $out);
            $this->assertStringContainsString("screen id 'zz-carousel' is declared by both 'zz_first' and 'zz_second'", $out);
        });
    }

    public function test_feature_cache_strict_passes_with_distinct_ids(): void
    {
        $this->module('ZzFirst', 'zz_first', 'zz-one', 'zz-first');
        $this->module('ZzSecond', 'zz_second', 'zz-two', 'zz-second');
        $this->inPlantedTree(function () {
            $this->assertSame(0, Artisan::call('feature:cache', ['--strict' => true]), Artisan::output());
        });
    }
    public function test_feature_contract_reports_the_conflict_in_json(): void
    {
        $this->twoFeaturesOneId();
        $this->inPlantedTree(function () {
            Artisan::call('feature:contract', ['--all' => true, '--json' => true]);
            $json = json_decode(Artisan::output(), true);

            $this->assertSame(['zz_second'], array_keys($json['screen_id_conflicts']));
            $this->assertStringContainsString("'zz-carousel'", $json['screen_id_conflicts']['zz_second']);
        });
    }

    public function test_feature_validate_lists_the_conflict_and_fails(): void
    {
        $this->twoFeaturesOneId();
        $this->inPlantedTree(function () {
            $code = Artisan::call('feature:validate', ['--all' => true, '--json' => true]);
            $json = json_decode(Artisan::output(), true);

            $this->assertSame(1, $code);
            $this->assertArrayHasKey('zz_second', $json['registry_failed']);
        });
    }
    public function test_a_feature_that_declares_an_id_the_base_already_has_is_refused_too(): void
    {
        $this->module('ZzFirst', 'zz_first', 'admin-media-type-detect', 'zz-first');

        $conflicts = $this->registrar()->conflicts();

        $this->assertSame(['zz_first'], array_keys($conflicts), 'compose() drops it (the base row is another controller), so the check sees it');
        $this->assertStringContainsString("'admin-media-type-detect'", $conflicts['zz_first']);
        $this->assertStringContainsString('base', $conflicts['zz_first']);
    }

    public function test_the_drop_is_logged_once_not_with_every_boot(): void
    {
        $this->twoFeaturesOneId();
        $count = 0;
        Log::shouldReceive('error')->andReturnUsing(function (string $m) use (&$count) {
            $count += str_contains($m, 'panel screens of feature') ? 1 : 0;
        });

        $this->registrar()->apply($this->app['config']);
        $this->registrar()->apply($this->app['config']);
        $this->registrar()->apply($this->app['config']);

        $this->assertSame(1, $count);
    }

    public function test_the_contract_exit_code_is_failure_for_a_conflict_alone(): void
    {
        $this->assertSame(1, \App\Console\Commands\FeatureContractReport::exitCode([], ['zz_second' => 'x']), 'no required gap, one dropped feature: still a failure');
        $this->assertSame(1, \App\Console\Commands\FeatureContractReport::exitCode([['dir' => 'X']], []));
        $this->assertSame(0, \App\Console\Commands\FeatureContractReport::exitCode([], []));
    }

    public function test_feature_contract_exits_with_failure_for_the_conflict_whatever_the_way_it_is_asked(): void
    {
        $this->twoFeaturesOneId();
        $this->inPlantedTree(function () {
            $this->assertSame(1, Artisan::call('feature:contract', ['--all' => true, '--json' => true]), 'all');
            $this->assertSame(1, Artisan::call('feature:contract', ['feature' => 'zz_second', '--json' => true]), 'the feature that is dropped');
            $this->assertSame(1, Artisan::call('feature:contract', ['feature' => 'zz_first', '--json' => true]), 'the feature it collides with');
        });
    }
    public function test_a_changed_dropped_set_is_logged_again(): void
    {
        $this->twoFeaturesOneId();
        $lines = [];
        Log::shouldReceive('error')->andReturnUsing(function (string $m) use (&$lines) {
            if (str_contains($m, 'panel screens of feature')) {
                $lines[] = $m;
            }
        });

        $this->registrar()->apply($this->app['config']);
        $this->assertCount(1, $lines);

        $this->module('ZzThird', 'zz_third', 'zz-carousel', 'zz-third');
        $this->registrar()->apply($this->app['config']);

        $this->assertCount(3, $lines, 'a third feature on the same id changes the dropped set: its lines are written, the first set is not repeated alone');
        $this->assertStringContainsString("'zz_third'", implode("\n", array_slice($lines, 1)));
    }
}
