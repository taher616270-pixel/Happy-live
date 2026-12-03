<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\BaseCapabilities;
use App\Features\FeatureInstaller;
use App\Features\FeatureRegistry;
use App\Features\FirstPartyCatalogue;
use App\Services\Notifications\Notifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\FeatureFixture;
use Tests\Concerns\UsesAFixtureFeature;
use Tests\TestCase;

/**
 * `requires: ["base:<component>@<level>"]` was skipped by the registry and the installer, so a feature that needs a newer part of the base
 * (Profile and the notifier's `replace`) installed on an older base and failed the first time it used it. Now the installer's plan stops with a
 * sentence, feature:upgrade refuses it, and the registry leaves an installed one out with the same sentence in failed().
 * Fixture modules live in a throw-away folder; "an older base" is a BaseCapabilities with a lower table.
 */
final class BaseRequirementsAreComparedTest extends TestCase
{
    use DatabaseTransactions;
    use UsesAFixtureFeature;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/base-requirements-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Modules', 0777, true);
        file_put_contents($this->root . '/modules_statuses.json', '{}');
        app()->setLocale('en');
    }

    protected function tearDown(): void
    {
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

    /** a base whose notifier is still at level 1 and that has no settings store */
    private function older(): BaseCapabilities
    {
        return new BaseCapabilities(['users' => 1, 'auth' => 1, 'notifier' => 1]);
    }

    private function module(string $dir, string $slug, array $requires, bool $enabled = false, array $extra = []): void
    {
        mkdir($this->root . "/Modules/{$dir}", 0777, true);
        $manifest = array_merge([
            'contract' => '2.1', 'slug' => $slug, 'kind' => 'feature', 'version' => '1.0.0',
            'name' => ['key' => "{$slug}::feature.name"], 'description' => ['key' => "{$slug}::feature.description"],
            'requires' => $requires,
        ], $extra);
        file_put_contents($this->root . "/Modules/{$dir}/feature.json", json_encode($manifest));
        FeatureFixture::complete($this->root . "/Modules/{$dir}");
        if ($enabled) {
            $statuses = json_decode((string) file_get_contents($this->root . '/modules_statuses.json'), true);
            $statuses[$dir] = true;
            file_put_contents($this->root . '/modules_statuses.json', json_encode($statuses));
        }
    }

    private function registry(?BaseCapabilities $base, bool $cached = false): FeatureRegistry
    {
        return new FeatureRegistry(
            $this->root . '/Modules',
            $this->root . '/modules_statuses.json',
            $cached ? $this->root . '/cache/features.php' : null,
            [],
            FirstPartyCatalogue::none(),
            $base,
        );
    }

    private function installer(?BaseCapabilities $base): FeatureInstaller
    {
        return new FeatureInstaller($this->root . '/Modules', $this->root . '/modules_statuses.json', null, FirstPartyCatalogue::none(), null, $base);
    }

    private const NEEDS_NOTIFIER_2 = 'The feature jtneeds needs notifier at level 2 from the base, and this base has level 1. Update the base first.';

    // ---------------------------------------------------------------- the registry

    public function test_an_installed_feature_that_needs_a_level_this_base_does_not_offer_is_out_of_the_registry_with_the_sentence(): void
    {
        $this->module('JtNeeds', 'jtneeds', ['base:users@1', 'base:notifier@2'], true);
        $this->module('JtFine', 'jtfine', ['base:users@1'], true);

        $r = $this->registry($this->older());

        $this->assertSame(['jtfine'], array_keys($r->all()), 'the one that asks for more than the base has is not loaded');
        $this->assertSame(['JtNeeds' => self::NEEDS_NOTIFIER_2], $r->failed());
    }

    public function test_the_same_feature_loads_on_a_base_that_offers_the_level_and_on_the_real_table(): void
    {
        $this->module('JtNeeds', 'jtneeds', ['base:users@1', 'base:notifier@2'], true);

        foreach ([new BaseCapabilities(['users' => 1, 'notifier' => 2]), new BaseCapabilities(['users' => 4, 'notifier' => 9]), null] as $base) {
            $r = $this->registry($base);

            $this->assertSame(['jtneeds'], array_keys($r->all()));
            $this->assertSame([], $r->failed());
        }
    }

    public function test_a_feature_that_needs_a_refused_feature_is_out_too(): void
    {
        $this->module('JtNeeds', 'jtneeds', ['base:notifier@2'], true);
        $this->module('JtOnTop', 'jtontop', ['base:users@1', 'jtneeds@^1'], true);

        $r = $this->registry($this->older());

        $this->assertSame([], array_keys($r->all()));
        $this->assertSame(self::NEEDS_NOTIFIER_2, $r->failed()['JtNeeds']);
        $this->assertStringContainsString("requires 'jtneeds'", $r->failed()['JtOnTop']);
    }

    public function test_a_component_the_base_does_not_have_is_worded_apart_from_a_level_that_is_too_low(): void
    {
        $this->module('JtGhost', 'jtghost', ['base:ghost@1', 'base:notifier@2'], true);

        $reason = $this->registry($this->older())->failed()['JtGhost'];

        $this->assertStringContainsString('The feature jtghost needs ghost from the base, and this base has no such component. Update the base first.', $reason);
        $this->assertStringContainsString('The feature jtghost needs notifier at level 2 from the base, and this base has level 1. Update the base first.', $reason);
    }

    public function test_a_base_requirement_not_written_in_the_form_keeps_the_feature_out_with_the_reason(): void
    {
        $this->module('JtLoose', 'jtloose', ['base:notifier'], true);
        $this->module('JtZero', 'jtzero', ['base:users@0'], true);
        $this->module('JtOptional', 'jtoptional', ['base:users@1'], true, ['optional' => ['base:notifier@2']]);

        $r = $this->registry(null);

        $this->assertSame([], array_keys($r->all()));
        $this->assertStringContainsString("requires 'base:notifier' is not a base requirement", $r->failed()['JtLoose']);
        $this->assertStringContainsString("requires 'base:users@0' is not a base requirement", $r->failed()['JtZero']);
        $this->assertStringContainsString("optional lists 'base:notifier@2'", $r->failed()['JtOptional']);
    }

    public function test_the_frozen_cache_keeps_the_refusal_and_is_built_with_the_base_that_froze_it(): void
    {
        $this->module('JtNeeds', 'jtneeds', ['base:notifier@2'], true);
        $this->module('JtFine', 'jtfine', ['base:users@1'], true);

        $this->registry($this->older(), true)->cache();
        $again = $this->registry($this->older(), true);

        $this->assertFileExists($this->root . '/cache/features.php');
        $this->assertSame(['jtfine'], array_keys($again->all()));
        $this->assertSame(['JtNeeds' => self::NEEDS_NOTIFIER_2], $again->failed());
    }

    // ---------------------------------------------------------------- feature:install

    public function test_the_install_plan_stops_with_the_sentence_and_applying_it_installs_nothing(): void
    {
        $this->module('JtNeeds', 'jtneeds', ['base:users@1', 'base:notifier@2']);

        $plan = $this->installer($this->older())->plan('jtneeds');

        $this->assertSame([self::NEEDS_NOTIFIER_2], $plan['errors']);
        try {
            $this->installer($this->older())->apply($plan);
            $this->fail('a plan with a base requirement the base cannot meet was applied');
        } catch (\LogicException) {
            $this->assertSame(0, DB::table('app_features')->where('slug', 'jtneeds')->count(), 'no switch row');
            $this->assertSame('{}', file_get_contents($this->root . '/modules_statuses.json'), 'the module was not enabled');
        }
    }

    public function test_the_same_plan_is_clean_and_installs_closed_on_a_base_that_offers_the_level(): void
    {
        $this->module('JtNeeds', 'jtneeds', ['base:users@1', 'base:notifier@2']);

        foreach ([new BaseCapabilities(['users' => 1, 'notifier' => 2]), null] as $base) {
            $plan = $this->installer($base)->plan('jtneeds');

            $this->assertSame([], $plan['errors'], 'the real table has notifier at 2');
        }
        $done = $this->installer(null)->apply($this->installer(null)->plan('jtneeds'));
        $this->assertSame(['jtneeds'], $done['installed']);
        $this->assertSame(0, (int) DB::table('app_features')->where('slug', 'jtneeds')->value('status'), 'installed CLOSED');
    }

    public function test_what_a_feature_requires_is_checked_too_so_the_plan_names_the_one_that_asks_too_much(): void
    {
        $this->module('JtNeeds', 'jtneeds', ['base:notifier@2']);
        $this->module('JtTop', 'jttop', ['base:users@1', 'jtneeds@^1']);

        $plan = $this->installer($this->older())->plan('jttop');

        $this->assertSame([self::NEEDS_NOTIFIER_2], $plan['errors']);
        $this->assertSame(['jtneeds', 'jttop'], $plan['order']);
    }

    // ---------------------------------------------------------------- feature:upgrade

    public function test_upgrade_refuses_an_installed_feature_the_base_is_too_old_for_and_plants_nothing(): void
    {
        $this->fixtureFeature('QaReq', 'qareq', on: true, manifest: ['requires' => ['base:users@1']]);
        DB::table('app_features')->insert(['name' => 'qareq', 'slug' => 'qareq', 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $rows = fn (): int => DB::table('admin_permissions')->count();
        $before = $rows();
        // the fixture requires base:users@1: a base with no such component cannot take it
        $this->app->bind(FeatureInstaller::class, fn ($app, array $params) => new FeatureInstaller($params['modulesPath'], $params['statusesFile'], null, null, null, new BaseCapabilities(['auth' => 1])));

        $exit = Artisan::call('feature:upgrade', ['feature' => 'qareq', '--apply' => true]);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('The feature qareq needs users from the base, and this base has no such component. Update the base first.', Artisan::output());
        $this->assertSame($before, $rows(), 'nothing was planted for it');
    }

    public function test_upgrade_goes_on_as_before_when_the_base_offers_what_the_feature_asks(): void
    {
        $this->fixtureFeature('QaReq', 'qareq', on: true, manifest: ['requires' => ['base:users@1']]);
        DB::table('app_features')->insert(['name' => 'qareq', 'slug' => 'qareq', 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $exit = Artisan::call('feature:upgrade', ['feature' => 'qareq']);

        $this->assertSame(0, $exit, Artisan::output());
        $this->assertStringNotContainsString('from the base', Artisan::output());
    }

    // ---------------------------------------------------------------- the words

    public function test_the_refusal_is_worded_in_the_language_of_the_console(): void
    {
        $manifest = ['requires' => ['base:notifier@2', 'base:ghost@1']];

        app()->setLocale('en');
        $en = $this->older()->problems($manifest, 'profile');
        app()->setLocale('ar');
        $ar = $this->older()->problems($manifest, 'profile');

        $this->assertSame([
            'The feature profile needs notifier at level 2 from the base, and this base has level 1. Update the base first.',
            'The feature profile needs ghost from the base, and this base has no such component. Update the base first.',
        ], $en);
        $this->assertCount(2, $ar);
        foreach ($ar as $i => $sentence) {
            $this->assertNotSame($en[$i], $sentence);
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $sentence);
            $this->assertStringContainsString('profile', $sentence);
            $this->assertDoesNotMatchRegularExpression('/:(feature|component|need|have)\b/', $sentence, 'every placeholder was filled');
        }
        $this->assertStringContainsString('notifier', $ar[0]);
        $this->assertStringContainsString('2', $ar[0]);
        $this->assertStringContainsString('ghost', $ar[1]);
    }

    // ---------------------------------------------------------------- the table is not a promise the base does not keep

    public function test_the_notifier_level_the_table_claims_is_one_that_has_replace(): void
    {
        $this->assertGreaterThanOrEqual(2, (new BaseCapabilities())->level('notifier'), 'level 2 of the notifier is opts.replace');

        // the option is checked before anything else: a notifier that does not know `replace` would not throw here
        try {
            Notifier::send('no_such_event', 1, [], ['replace' => ['not_since' => 1]]);
            $this->fail('this notifier does not know opts.replace, so the table cannot claim level 2 for it');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('replace', $e->getMessage());
        }
    }
}
