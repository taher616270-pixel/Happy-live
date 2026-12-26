<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\FeatureInstaller;
use App\Features\FeatureRegistry;
use App\Features\FeatureValidator;
use App\Features\FirstPartyCatalogue;
use App\Features\MissingRequirements;
use App\Features\RequiresVersions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Symfony\Component\Console\Output\BufferedOutput;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\UsesAFixtureFeature;
use Tests\Support\FeatureFixture;
use Tests\TestCase;

/**
 * `requires: ["gifts@^1.4"]` was cut at the `@` and only the name was compared, so gifts 1.4 on a voice_rooms 1.5.194 booted into a LogicException and took the
 * whole app down. Now the installer's plan and feature:upgrade refuse a NEW unmet constraint before anything is written (the known ones are a warning), and the
 * registry leaves the feature out at boot (or only says it, until config('features.enforce_requires_versions') is on): the app always boots.
 * Fixture modules live in a throw-away folder; the slugs are qa_*, so no first-party name is involved.
 */
final class RequiresVersionsAreEnforcedTest extends TestCase
{
    use DatabaseTransactions;
    use UsesAFixtureFeature;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/requires-versions-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Modules', 0777, true);
        file_put_contents($this->root . '/modules_statuses.json', '{}');
        file_put_contents($this->root . '/known.json', json_encode(['violations' => []]));
        RequiresVersions::$baselineFile = $this->root . '/known.json';
    }

    protected function tearDown(): void
    {
        RequiresVersions::$baselineFile = null;
        $this->rmTree($this->root);
        parent::tearDown();
    }

    private function rmTree(string $p): void
    {
        if (is_dir($p)) {
            foreach (scandir($p) as $f) {
                if ($f !== '.' && $f !== '..') {
                    $this->rmTree($p . '/' . $f);
                }
            }
            @rmdir($p);
        } elseif (is_file($p)) {
            @unlink($p);
        }
    }

    private function module(string $dir, string $slug, string $version, array $requires = [], bool $enabled = true, ?string $root = null): void
    {
        $root ??= $this->root;
        @mkdir("{$root}/Modules/{$dir}", 0777, true);
        file_put_contents("{$root}/Modules/{$dir}/feature.json", json_encode([
            'contract' => '2.1', 'slug' => $slug, 'kind' => 'feature', 'version' => $version,
            'name' => ['key' => "{$slug}::feature.name"], 'description' => ['key' => "{$slug}::feature.description"],
            'requires' => $requires,
        ]));
        FeatureFixture::complete("{$root}/Modules/{$dir}");
        $statuses = json_decode((string) file_get_contents("{$root}/modules_statuses.json"), true) ?: [];
        $statuses[$dir] = $enabled;
        file_put_contents("{$root}/modules_statuses.json", json_encode($statuses));
    }

    private function registry(?bool $enforce, bool $cached = false): FeatureRegistry
    {
        return new FeatureRegistry($this->root . '/Modules', $this->root . '/modules_statuses.json', $cached ? $this->root . '/cache/features.php' : null, [], FirstPartyCatalogue::none(), null, $enforce);
    }

    private function installer(?string $root = null): FeatureInstaller
    {
        $root ??= $this->root;

        return new FeatureInstaller($root . '/Modules', $root . '/modules_statuses.json', null, FirstPartyCatalogue::none());
    }

    private const SENTENCE = 'qa_gifts needs qa_rooms@^1.5.200, but qa_rooms 1.5.194 is what is on disk.';

    /** gifts 1.4.0 against voice_rooms 1.5.194, the pair that took the app down: a gifts that wants the new rooms next to the old rooms */
    private function theBrokenPair(bool $enabled = true): void
    {
        $this->module('QaRooms', 'qa_rooms', '1.5.194', [], $enabled);
        $this->module('QaGifts', 'qa_gifts', '1.4.0', ['qa_rooms@^1.5.200'], $enabled);
    }

    // ---------------------------------------------------------------- the comparison (every shape of constraint)

    /** @return array<string,array{0:string,1:string,2:bool}> */
    public static function constraints(): array
    {
        return [
            'caret met by its own floor' => ['^1.4', '1.4.0', true],
            'caret met above' => ['^1.4', '1.9.3', true],
            'caret below' => ['^1.4', '1.3.12', false],
            'caret next major' => ['^1.4', '2.0.0', false],
            'caret three parts below' => ['^1.5.200', '1.5.194', false],
            'caret three parts at' => ['^1.5.200', '1.5.200', true],
            'caret three parts above' => ['^1.5.200', '1.6.0', true],
            'tilde in' => ['~1.4.2', '1.4.9', true],
            'tilde minor bump out' => ['~1.4.2', '1.5.0', false],
            'tilde two parts takes the minor' => ['~1.4', '1.5.0', true],
            'tilde three parts below' => ['~1.4.2', '1.4.1', false],
            'greater or equal' => ['>=1.5.200', '1.5.194', false],
            'range met' => ['>=1.4 <2', '1.9.0', true],
            'range out' => ['>=1.4 <2', '2.0.0', false],
            'dash range in' => ['1.2 - 1.4', '1.3.5', true],
            'dash range out' => ['1.2 - 1.4', '1.5.0', false],
            'or met by the second' => ['^1 || ^2', '2.1.130', true],
            'caret one alone refuses a 2' => ['^1', '2.1.130', false],
            'exact' => ['1.4.0', '1.4.0', true],
            'exact other' => ['1.4.0', '1.4.1', false],
        ];
    }

    #[DataProvider('constraints')]
    public function test_every_shape_of_constraint_is_compared_the_way_semver_says(string $constraint, string $have, bool $met): void
    {
        $unmet = RequiresVersions::unmet('qa_top', ['requires' => ["qa_dep@{$constraint}"]], ['qa_dep' => $have]);

        $this->assertSame($met, $unmet === [], "{$constraint} against {$have}");
        if (! $met) {
            $this->assertSame("qa_top needs qa_dep@{$constraint}, but qa_dep {$have} is what is on disk. Update qa_dep (and everything that goes with it) in the same release.", $unmet[0]['sentence']);
        }
    }

    public function test_what_cannot_be_compared_is_never_a_violation_and_a_bad_constraint_is_a_validate_violation(): void
    {
        $m = ['requires' => ['qa_gone@^2', 'qa_dev@^1', 'qa_bad@banana', 'qa_bare', 'base:users@1']];
        $versions = ['qa_dev' => null, 'qa_bad' => '1.0.0', 'qa_bare' => '1.0.0'];

        $this->assertSame([], RequiresVersions::unmet('qa_top', $m, $versions), 'a missing dependency, a suffixed version, an unreadable constraint and a bare name load as before');
        $this->assertNull(RequiresVersions::versionOf(['version' => '1.2.3-dev']));
        $this->assertNull(RequiresVersions::versionOf(['version' => '1.2.3+build5']));
        $this->assertSame('1.2.3', RequiresVersions::versionOf(['version' => '1.2.3']));
        $this->assertNotNull(RequiresVersions::constraintProblem('banana'));

        $violations = (new FeatureValidator())->validate(['contract' => '2.1', 'slug' => 'qa_top', 'kind' => 'feature', 'version' => '1.0.0', 'requires' => ['qa_bad@banana']]);
        $this->assertContains('bad_requires_version', array_column($violations, 'code'));
        $ok = (new FeatureValidator())->validate(['contract' => '2.1', 'slug' => 'qa_top', 'kind' => 'feature', 'version' => '1.0.0', 'requires' => ['qa_bad@^1.4', 'qa_x@^1 || ^2']]);
        $this->assertNotContains('bad_requires_version', array_column($ok, 'code'));
    }

    public function test_gifts_1_4_with_voice_rooms_1_5_194_is_caught_in_both_directions_with_the_real_slugs(): void
    {
        $gifts14 = ['requires' => ['voice_rooms@^1.5.200']];
        $rooms203 = ['requires' => ['gifts@^1.4']];

        $this->assertCount(1, RequiresVersions::unmet('gifts', $gifts14, ['voice_rooms' => '1.5.194']), 'gifts 1.4.0 on an older voice_rooms');
        $this->assertCount(1, RequiresVersions::unmet('voice_rooms', $rooms203, ['gifts' => '1.3.12']), 'voice_rooms 1.5.203 on an older gifts');
        $this->assertSame([], RequiresVersions::unmet('gifts', $gifts14, ['voice_rooms' => '1.5.203']));
        $this->assertSame([], RequiresVersions::unmet('voice_rooms', $rooms203, ['gifts' => '1.4.0']));
    }

    // ---------------------------------------------------------------- boot

    public function test_at_boot_the_default_only_says_it_the_feature_still_loads_and_the_app_boots(): void
    {
        $this->theBrokenPair();

        $r = $this->registry(false);

        $this->assertSame(['qa_gifts', 'qa_rooms'], array_keys($r->all()), 'report only: both load');
        $this->assertSame([], $r->failed());
        $this->assertStringContainsString(self::SENTENCE, $r->warnings()['qa_gifts'][0]);
    }

    public function test_enforced_the_broken_feature_is_out_with_the_sentence_and_nothing_throws_and_the_other_stays(): void
    {
        $this->theBrokenPair();
        $this->module('QaOther', 'qa_other', '1.0.0');

        $r = $this->registry(true);

        $this->assertEqualsCanonicalizing(['qa_other', 'qa_rooms'], array_keys($r->all()), 'only the feature with the unmet constraint is out');
        $this->assertStringContainsString(self::SENTENCE, $r->failed()['QaGifts']);
        $this->assertStringContainsString(self::SENTENCE, $r->warnings()['qa_gifts'][0]);
    }

    public function test_enforced_what_requires_the_broken_feature_is_out_with_the_reason_and_nothing_else_is_touched(): void
    {
        $this->theBrokenPair();
        $this->module('QaTop', 'qa_top', '1.0.0', ['qa_gifts@^1']);
        $this->module('QaDeepTop', 'qa_deep_top', '1.0.0', ['qa_top@^1']);
        $this->module('QaSibling', 'qa_sibling', '1.0.0', ['qa_rooms@^1']);
        $this->module('QaOther', 'qa_other', '1.0.0');

        $r = $this->registry(true);

        $this->assertEqualsCanonicalizing(['qa_other', 'qa_rooms', 'qa_sibling'], array_keys($r->all()), 'the cascade follows requires and stops there');
        $this->assertEqualsCanonicalizing(['QaDeepTop', 'QaGifts', 'QaTop'], array_keys($r->failed()));
        $this->assertStringContainsString(self::SENTENCE, $r->failed()['QaTop'], 'the one that needs it is told why');
        $this->assertArrayHasKey('qa_top', $r->warnings(), 'the panel and watch-disk see the cascade too');
    }

    public function test_the_frozen_cache_carries_the_sentences_and_a_rebuild_after_a_version_changes_drops_them(): void
    {
        $this->theBrokenPair();
        $this->registry(false, true)->cache();
        $this->assertStringContainsString(self::SENTENCE, $this->registry(false, true)->warnings()['qa_gifts'][0], 'read from the frozen file');

        $this->module('QaRooms', 'qa_rooms', '1.5.203');
        $this->registry(false, true)->cache();

        $this->assertSame([], $this->registry(false, true)->warnings(), 'feature:cache builds the answer again: the new version meets the constraint');

        $this->module('QaRooms', 'qa_rooms', '1.5.100');
        $this->registry(false, true)->cache();
        $this->assertArrayHasKey('qa_gifts', $this->registry(false, true)->warnings(), 'and a version that goes down shows it');
    }

    public function test_a_frozen_cache_of_before_this_has_no_sentences_and_still_loads(): void
    {
        $this->theBrokenPair();
        $this->registry(false, true)->cache();
        $file = $this->root . '/cache/features.php';
        $data = include $file;
        unset($data['warnings']);
        file_put_contents($file, '<?php return ' . var_export($data, true) . ';');

        $r = $this->registry(false, true);

        $this->assertEqualsCanonicalizing(['qa_gifts', 'qa_rooms'], array_keys($r->all()));
        $this->assertSame([], $r->warnings());
    }

    // ---------------------------------------------------------------- feature:install

    public function test_the_plan_stops_on_a_new_unmet_constraint_before_anything_is_written(): void
    {
        $this->theBrokenPair(false);
        $before = file_get_contents($this->root . '/modules_statuses.json');

        $plan = $this->installer()->plan('qa_gifts');

        $this->assertContains(self::SENTENCE . ' Update qa_rooms (and everything that goes with it) in the same release.', $plan['errors']);
        try {
            $this->installer()->apply($plan);
            $this->fail('a plan with an unmet constraint was applied');
        } catch (\LogicException) {
            $this->assertSame($before, file_get_contents($this->root . '/modules_statuses.json'), 'no module was enabled');
            $this->assertSame(0, DB::table('app_features')->whereIn('slug', ['qa_gifts', 'qa_rooms'])->count());
        }
    }

    public function test_the_plan_is_clean_when_the_constraint_is_met(): void
    {
        $this->module('QaRooms', 'qa_rooms', '1.5.203', [], false);
        $this->module('QaGifts', 'qa_gifts', '1.4.0', ['qa_rooms@^1.5.200'], false);

        $plan = $this->installer()->plan('qa_gifts');

        $this->assertSame([], $plan['errors']);
        $this->assertSame([], $plan['warnings']);
    }

    public function test_a_violation_of_the_known_list_is_a_warning_in_the_plan_and_any_other_is_an_error(): void
    {
        $this->module('QaMall', 'qa_mall', '2.1.130', [], false);
        $this->module('QaEvents', 'qa_events', '1.4.25', ['qa_mall@^1'], false);
        $this->module('QaNewcomer', 'qa_newcomer', '1.0.0', ['qa_mall@^1'], false);
        file_put_contents($this->root . '/known.json', json_encode(['violations' => [['feature' => 'qa_events', 'requires' => 'qa_mall@^1', 'found' => '2.1.130']]]));

        $events = $this->installer()->plan('qa_events');
        $newcomer = $this->installer()->plan('qa_newcomer');

        $this->assertSame([], $events['errors'], 'the upgrade of events passes');
        $this->assertCount(1, $events['warnings']);
        $this->assertStringContainsString('qa_events needs qa_mall@^1', $events['warnings'][0]);
        $this->assertCount(1, $newcomer['errors'], 'the same constraint on a feature that is not on the list is new');
    }

    public function test_the_plan_reads_the_versions_of_the_folder_it_was_given_not_of_the_one_in_the_application(): void
    {
        $other = sys_get_temp_dir() . '/requires-versions-other-' . bin2hex(random_bytes(5));
        mkdir($other . '/Modules', 0777, true);
        file_put_contents($other . '/modules_statuses.json', '{}');
        try {
            $this->module('QaRooms', 'qa_rooms', '1.5.203', [], false);
            $this->module('QaGifts', 'qa_gifts', '1.4.0', ['qa_rooms@^1.5.200'], false);
            $this->module('QaRooms', 'qa_rooms', '1.5.194', [], false, $other);
            $this->module('QaGifts', 'qa_gifts', '1.4.0', ['qa_rooms@^1.5.200'], false, $other);

            $this->assertSame([], $this->installer()->plan('qa_gifts')['errors']);
            $this->assertCount(1, $this->installer($other)->plan('qa_gifts')['errors'], 'the staging tree is judged by its own versions');
        } finally {
            $this->rmTree($other);
        }
    }

    // ---------------------------------------------------------------- conflicts with a version

    private const CONFLICT = 'qa_gifts cannot be with qa_rooms@<1.5.203, and qa_rooms 1.5.194 is what is on disk.';

    /** qa_rooms installed (module on + switch row) at $roomsVersion, qa_gifts (not installed) with conflicts */
    private function conflictPair(string $roomsVersion, array $conflicts): void
    {
        $this->module('QaRooms', 'qa_rooms', $roomsVersion);
        $this->module('QaGifts', 'qa_gifts', '1.4.0', [], false);
        $this->giftsWithConflicts($conflicts);
        DB::table('app_features')->insert(['name' => 'qa_rooms', 'slug' => 'qa_rooms', 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function giftsWithConflicts(array $conflicts): void
    {
        file_put_contents($this->root . '/Modules/QaGifts/feature.json', json_encode([
            'contract' => '2.1', 'slug' => 'qa_gifts', 'kind' => 'feature', 'version' => '1.4.0',
            'name' => ['key' => 'qa_gifts::feature.name'], 'description' => ['key' => 'qa_gifts::feature.description'],
            'requires' => [], 'conflicts' => $conflicts,
        ]));
    }

    public function test_a_versioned_conflict_refuses_the_plan_when_the_installed_version_is_inside_the_constraint(): void
    {
        $this->conflictPair('1.5.194', ['qa_rooms@<1.5.203']);

        $plan = $this->installer()->plan('qa_gifts');

        $this->assertContains(self::CONFLICT . ' Update qa_rooms (and everything that goes with it) in the same release.', $plan['errors']);
    }

    public function test_the_same_conflict_passes_on_a_version_outside_the_constraint(): void
    {
        $this->conflictPair('1.5.203', ['qa_rooms@<1.5.203']);

        $this->assertSame([], $this->installer()->plan('qa_gifts')['errors']);
    }

    public function test_a_conflict_with_no_constraint_still_means_any_version(): void
    {
        $this->conflictPair('2.7.0', ['qa_rooms']);

        $this->assertContains("qa_gifts conflicts with 'qa_rooms' which is installed", $this->installer()->plan('qa_gifts')['errors']);
    }

    public function test_a_versioned_conflict_with_a_feature_that_is_not_installed_does_not_stop_the_plan(): void
    {
        $this->conflictPair('1.5.194', ['qa_rooms@<1.5.203']);
        DB::table('app_features')->where('slug', 'qa_rooms')->delete();

        $this->assertSame([], $this->installer()->plan('qa_gifts')['errors']);
    }

    public function test_at_boot_a_versioned_conflict_is_said_and_when_enforced_the_feature_is_out(): void
    {
        $this->module('QaRooms', 'qa_rooms', '1.5.194');
        $this->module('QaGifts', 'qa_gifts', '1.4.0');
        $this->giftsWithConflicts(['qa_rooms@<1.5.203']);

        $said = $this->registry(false);
        $out = $this->registry(true);

        $this->assertEqualsCanonicalizing(['qa_gifts', 'qa_rooms'], array_keys($said->all()));
        $this->assertStringContainsString(self::CONFLICT, $said->warnings()['qa_gifts'][0]);
        $this->assertSame(['qa_rooms'], array_keys($out->all()));
        $this->assertStringContainsString(self::CONFLICT, $out->failed()['QaGifts']);
    }

    public function test_upgrade_refuses_a_versioned_conflict_even_as_a_dry_run(): void
    {
        $this->installedPair('1.4.0', '1.5.194', [], [], ['qa_rooms@<1.5.203']);

        $exit = $this->upgrade(['feature' => 'qa_gifts'], $out);

        $this->assertSame(1, $exit, $out);
        $this->assertStringContainsString(self::CONFLICT, $out);
    }

    public function test_upgrade_passes_a_versioned_conflict_when_the_installed_version_is_outside_it(): void
    {
        $this->installedPair('1.4.0', '1.5.203', [], [], ['qa_rooms@<1.5.203']);

        $this->assertSame(0, $this->upgrade(['feature' => 'qa_gifts'], $out), $out);
    }

    public function test_a_versioned_conflict_is_compared_and_a_bad_constraint_is_a_validate_violation(): void
    {
        $m = ['conflicts' => ['qa_rooms@<1.5.203', 'qa_other']];

        $this->assertCount(1, RequiresVersions::conflicting('qa_gifts', $m, ['qa_rooms' => '1.5.194', 'qa_other' => '1.0.0']));
        $this->assertSame([], RequiresVersions::conflicting('qa_gifts', $m, ['qa_rooms' => '1.5.203', 'qa_other' => '1.0.0']));
        $violations = (new FeatureValidator())->validate(['contract' => '2.1', 'slug' => 'qa_gifts', 'kind' => 'feature', 'version' => '1.0.0', 'conflicts' => ['qa_rooms@banana']]);
        $this->assertContains('bad_requires_version', array_column($violations, 'code'));
    }

    // ---------------------------------------------------------------- the switch (review of hind: F1, F2, F3, F4) and the dependents question

    public function test_with_the_switch_on_a_feature_of_the_known_list_stays_and_a_new_violation_is_out(): void
    {
        $this->module('QaMall', 'qa_mall', '2.1.130');
        $this->module('QaEvents', 'qa_events', '1.4.25', ['qa_mall@^1']);
        $this->module('QaNewcomer', 'qa_newcomer', '1.0.0', ['qa_mall@^1']);
        file_put_contents($this->root . '/known.json', json_encode(['violations' => [['feature' => 'qa_events', 'requires' => 'qa_mall@^1', 'found' => '2.1.130']]]));

        $r = $this->registry(true);

        $this->assertEqualsCanonicalizing(['qa_events', 'qa_mall'], array_keys($r->all()), 'the known one is not taken out of the boot');
        $this->assertSame(['QaNewcomer'], array_keys($r->failed()), 'only the new violation is');
        $this->assertStringEndsWith(RequiresVersions::KNOWN_NOTE, $r->warnings()['qa_events'][0], 'the known one is still said, marked as known');
        $this->assertStringEndsNotWith(RequiresVersions::KNOWN_NOTE, $r->warnings()['qa_newcomer'][0]);
    }

    public function test_the_real_config_default_is_off_and_a_registry_with_no_explicit_value_follows_the_config(): void
    {
        $this->assertFalse(config('features.enforce_requires_versions'), 'the shipped default: report only');
        $this->theBrokenPair();

        $byDefault = $this->registry(null);
        $this->assertEqualsCanonicalizing(['qa_gifts', 'qa_rooms'], array_keys($byDefault->all()));

        config(['features.enforce_requires_versions' => true]);
        $flipped = $this->registry(null);
        $this->assertSame(['qa_rooms'], array_keys($flipped->all()), 'the config value is the one read');
    }

    public function test_flipping_the_switch_is_seen_by_a_registry_that_reads_a_frozen_cache_made_with_the_other_value(): void
    {
        $this->theBrokenPair();
        $this->registry(false, true)->cache();
        $this->assertEqualsCanonicalizing(['qa_gifts', 'qa_rooms'], array_keys($this->registry(false, true)->all()));

        $on = $this->registry(true, true);
        $this->assertSame(['qa_rooms'], array_keys($on->all()), 'on: the cache of off is not trusted');

        $on->cache();
        $this->assertSame(['qa_rooms'], array_keys($this->registry(true, true)->all()));
        $this->assertEqualsCanonicalizing(['qa_gifts', 'qa_rooms'], array_keys($this->registry(false, true)->all()), 'the way back: the cache of on is not trusted either');
    }

    public function test_watch_disk_says_the_known_ones_and_counts_only_a_new_violation_as_a_problem(): void
    {
        $this->module('QaMall', 'qa_mall', '2.1.130');
        $this->module('QaEvents', 'qa_events', '1.4.25', ['qa_mall@^1']);
        file_put_contents($this->root . '/known.json', json_encode(['violations' => [['feature' => 'qa_events', 'requires' => 'qa_mall@^1', 'found' => '2.1.130']]]));
        $this->app->instance(FeatureRegistry::class, $this->registry(false));

        $buffer = new BufferedOutput();
        \Illuminate\Support\Facades\Artisan::call('appgo:watch-disk', [], $buffer);
        $out = $buffer->fetch();

        $this->assertStringContainsString('qa_events needs qa_mall@^1', $out, 'said');
        $this->assertStringNotContainsString('⚠️  qa_events needs qa_mall@^1', $out, 'not as the warning that is part of the logged error line');

        $this->module('QaNewcomer', 'qa_newcomer', '1.0.0', ['qa_mall@^1']);
        $this->app->instance(FeatureRegistry::class, $this->registry(false));
        $buffer = new BufferedOutput();
        \Illuminate\Support\Facades\Artisan::call('appgo:watch-disk', [], $buffer);

        $this->assertStringContainsString('⚠️  qa_newcomer needs qa_mall@^1', $buffer->fetch(), 'a new violation is a problem');
    }

    public function test_an_optional_constraint_that_is_not_met_is_said_at_boot_and_never_takes_the_feature_out(): void
    {
        $this->module('QaMall', 'qa_mall', '1.5.0');
        $this->module('QaShop', 'qa_shop', '1.0.0');
        file_put_contents($this->root . '/Modules/QaShop/feature.json', json_encode([
            'contract' => '2.1', 'slug' => 'qa_shop', 'kind' => 'feature', 'version' => '1.0.0',
            'name' => ['key' => 'qa_shop::feature.name'], 'description' => ['key' => 'qa_shop::feature.description'],
            'requires' => [], 'optional' => ['qa_mall@^2'],
        ]));

        foreach ([false, true] as $enforce) {
            $r = $this->registry($enforce);

            $this->assertEqualsCanonicalizing(['qa_mall', 'qa_shop'], array_keys($r->all()), 'loads with the switch ' . var_export($enforce, true));
            $this->assertStringContainsString('qa_shop lists qa_mall@^2 as optional, but qa_mall 1.5.0 is what is on disk', $r->warnings()['qa_shop'][0]);
        }
        $this->assertSame([], RequiresVersions::optionalUnmet('qa_shop', ['optional' => ['qa_mall@^1', 'qa_mall', 'base:users@1', 'qa_gone@^2']], ['qa_mall' => '1.5.0']));
    }

    public function test_the_dependents_question_names_what_a_build_of_the_feature_leaves_unmet(): void
    {
        $this->installedPair('1.3.12', '1.5.203', [], ['qa_gifts@^1.4'], []);

        $p = $this->installer($this->fixtureRoot)->dependentsRequiresProblems('qa_gifts');

        $this->assertSame(['qa_rooms needs qa_gifts@^1.4, but qa_gifts 1.3.12 is what is on disk. Update qa_gifts (and everything that goes with it) in the same release.'], $p['errors']);
        $this->assertSame([], $p['warnings']);
        $this->assertSame(['errors' => [], 'warnings' => []], $this->installer($this->fixtureRoot)->dependentsRequiresProblems('qa_rooms'), 'nothing requires qa_rooms');
    }

    public function test_the_dependents_question_says_a_known_one_and_stops_on_a_conflict(): void
    {
        $this->installedPair('1.4.0', '1.5.194', [], ['qa_gifts@^2'], ['qa_rooms@<1.5.203']);
        file_put_contents($this->root . '/known.json', json_encode(['violations' => [['feature' => 'qa_rooms', 'requires' => 'qa_gifts@^2', 'found' => '1.4.0']]]));

        $gifts = $this->installer($this->fixtureRoot)->dependentsRequiresProblems('qa_gifts');
        $rooms = $this->installer($this->fixtureRoot)->dependentsRequiresProblems('qa_rooms');

        $this->assertSame([], $gifts['errors'], 'the known one is a warning');
        $this->assertCount(1, $gifts['warnings']);
        $this->assertStringEndsWith(RequiresVersions::KNOWN_NOTE, $gifts['warnings'][0]);
        $this->assertCount(1, $rooms['errors'], 'a new rooms build would meet a gifts that conflicts with it');
        $this->assertStringContainsString(self::CONFLICT, $rooms['errors'][0]);
    }

    // ---------------------------------------------------------------- feature:upgrade

    private function installedPair(string $giftsVersion, string $roomsVersion, array $giftsRequires, array $roomsRequires = [], array $giftsConflicts = []): void
    {
        $this->fixtureFeature('QaRooms', 'qa_rooms', on: true, manifest: ['version' => $roomsVersion, 'requires' => $roomsRequires]);
        $this->fixtureFeature('QaGifts', 'qa_gifts', on: true, manifest: ['version' => $giftsVersion, 'requires' => $giftsRequires, 'conflicts' => $giftsConflicts]);
        foreach (['qa_rooms', 'qa_gifts'] as $s) {
            DB::table('app_features')->insert(['name' => $s, 'slug' => $s, 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** feature:upgrade with its own output buffer (Artisan::output() is the last command's, and a command run inside the upgrade replaces it) */
    private function upgrade(array $args, ?string &$out): int
    {
        $buffer = new BufferedOutput();
        $exit = \Illuminate\Support\Facades\Artisan::call('feature:upgrade', $args, $buffer);
        $out = $buffer->fetch();

        return $exit;
    }

    public function test_upgrade_refuses_a_new_unmet_constraint_even_as_a_dry_run_and_plants_nothing(): void
    {
        $this->installedPair('1.4.0', '1.5.194', ['qa_rooms@^1.5.200']);
        $rows = fn (): int => DB::table('admin_permissions')->count();
        $before = $rows();

        foreach ([['feature' => 'qa_gifts'], ['feature' => 'qa_gifts', '--apply' => true], ['--all' => true, '--apply' => true]] as $args) {
            $exit = $this->upgrade($args, $out);

            $this->assertSame(1, $exit, json_encode($args) . $out);
            $this->assertStringContainsString('qa_gifts needs qa_rooms@^1.5.200, but qa_rooms 1.5.194 is what is on disk', $out);
        }
        $this->assertSame($before, $rows());
    }

    public function test_a_feature_named_alone_whose_required_feature_is_not_on_disk_is_refused_with_what_to_do(): void
    {
        $this->installedPair('1.4.0', '1.5.203', ['qa_gone@^1']);

        foreach ([['feature' => 'qa_gifts'], ['feature' => 'qa_gifts', '--apply' => true]] as $args) {
            $exit = $this->upgrade($args, $out);

            $this->assertSame(1, $exit, json_encode($args) . $out);
            $this->assertStringContainsString('qa_gifts needs qa_gone, which is not on this server', $out);
            $this->assertStringContainsString('php artisan feature:install qa_gone --apply', $out);
            $this->assertStringContainsString('"QaGifts": false in ' . config('modules.activators.file.statuses-file'), $out);
        }
    }

    public function test_a_feature_that_is_missing_further_down_is_found_and_one_that_is_only_switched_off_is_not_missing(): void
    {
        $disk = [
            'qa_top' => ['requires' => ['base:users@1', 'qa_mid@^1']],
            'qa_mid' => ['requires' => ['qa_gone@^2', 'qa_top']],
            'qa_child' => ['kind' => 'addon', 'parent' => 'qa_gone_parent'],
        ];

        $this->assertSame(['qa_gone'], MissingRequirements::of('qa_top', $disk));
        $this->assertSame(['qa_gone_parent'], MissingRequirements::of('qa_child', $disk));

        $this->fixtureFeature('QaRooms', 'qa_rooms', on: false);
        $this->fixtureFeature('QaGifts', 'qa_gifts', on: true, manifest: ['requires' => ['qa_rooms']]);
        DB::table('app_features')->insert(['name' => 'qa_gifts', 'slug' => 'qa_gifts', 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(0, $this->upgrade(['feature' => 'qa_gifts'], $out), $out);
    }

    public function test_upgrading_the_dependency_refuses_when_an_installed_feature_would_be_left_unmet(): void
    {
        $this->installedPair('1.3.12', '1.5.203', [], ['qa_gifts@^1.4']);

        $exit = $this->upgrade(['feature' => 'qa_gifts'], $out);

        $this->assertSame(1, $exit, $out);
        $this->assertStringContainsString('qa_rooms needs qa_gifts@^1.4, but qa_gifts 1.3.12 is what is on disk', $out);
    }

    public function test_upgrade_goes_on_when_every_constraint_is_met_and_says_a_known_violation_without_stopping(): void
    {
        $this->installedPair('1.4.0', '1.5.203', ['qa_rooms@^1.5.200'], ['qa_gifts@^1.4']);
        $this->assertSame(0, $this->upgrade(['feature' => 'qa_gifts'], $out), $out);

        $this->fixtureFeature('QaEvents', 'qa_events', on: true, manifest: ['version' => '1.0.0', 'requires' => ['qa_rooms@^2']]);
        DB::table('app_features')->insert(['name' => 'qa_events', 'slug' => 'qa_events', 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);
        file_put_contents($this->root . '/known.json', json_encode(['violations' => [['feature' => 'qa_events', 'requires' => 'qa_rooms@^2', 'found' => '1.5.203']]]));

        $exit = $this->upgrade(['feature' => 'qa_events'], $out);

        $this->assertSame(0, $exit, 'a known violation does not stop the upgrade of events: ' . $out);
        $this->assertStringContainsString('qa_events needs qa_rooms@^2', $out);
    }
}
