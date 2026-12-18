<?php

declare(strict_types=1);

namespace Tests\Unit\Features;

use App\Features\FeatureValidator;
use App\Features\FirstPartyCatalogue;
use PHPUnit\Framework\TestCase;

/**
 * F2: every static rule of feature:validate has a test that builds the broken shape and pins the violation code.
 */
final class FeatureValidatorTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/FeatureValidator' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Http/Controllers', 0777, true);
        mkdir($this->root . '/Routes', 0777, true);
        mkdir($this->root . '/Database/Migrations', 0777, true);
        file_put_contents($this->root . '/Routes/api.php', '<?php');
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

    private function ok(array $over = []): array
    {
        return array_replace_recursive([
            'contract' => '2.1', 'slug' => 'gifts', 'kind' => 'feature', 'version' => '1.0.0',
            'name' => ['key' => 'gifts::feature.name'], 'description' => ['key' => 'gifts::feature.description'],
            'requires' => ['base:wallet@1'], 'optional' => ['vip'],
            'slots' => [
                'routes' => ['api' => ['file' => 'Routes/api.php', 'prefix' => 'legacy']],
                'home_tabs' => [['id' => 'gifts', 'title_key' => 'gifts::home.tab', 'screen' => 'gifts']],
                'panel_screens' => [['id' => 'gifts', 'path' => 'gifts', 'controller' => 'X', 'scope' => 'global']],
                'panel_permissions' => [['key' => 'gifts.view']],
                'data' => ['tables' => ['f_gifts__log', 'gift_logs'], 'grandfathered' => ['gift_logs']],
                'schedules' => [['command' => 'gifts:settle', 'cron' => '* * * * *']],
            ],
        ], $over);
    }

    private function codes(array $m, bool $withFolder = false): array
    {
        $v = (new FeatureValidator($withFolder ? $this->root : null, FirstPartyCatalogue::none(), false))->validate($m);

        return array_values(array_unique(array_column($v, 'code')));
    }

    public function test_a_correct_manifest_has_no_violations(): void
    {
        $this->assertSame([], $this->codes($this->ok(), true));
    }

    public function test_unknown_top_level_key_and_unknown_slot(): void
    {
        $m = $this->ok(['tier' => 'A']);
        $m['slots']['made_up_slot'] = [];
        $this->assertEqualsCanonicalizing(['unknown_key', 'unknown_slot'], $this->codes($m));
    }

    public function test_name_must_be_a_namespaced_translation_key_not_free_text(): void
    {
        $this->assertSame(['text_not_a_key'], $this->codes($this->ok(['name' => ['key' => 'Gifts']])));
        $this->assertSame(['text_not_a_key'], $this->codes($this->ok(['description' => ['key' => 'other::x']])));
    }

    public function test_every_key_field_in_a_slot_is_a_namespaced_key(): void
    {
        $m = $this->ok();
        $m['slots']['home_tabs'][0]['title_key'] = 'Gifts tab';
        $this->assertSame(['key_not_namespaced'], $this->codes($m));
    }

    public function test_panel_screen_scope_is_mandatory_and_closed(): void
    {
        $m = $this->ok();
        unset($m['slots']['panel_screens'][0]['scope']);
        $this->assertSame(['scope_required'], $this->codes($m));
        $m['slots']['panel_screens'][0]['scope'] = 'Every One';
        $this->assertSame(['scope_required'], $this->codes($m));
    }

    public function test_permission_must_start_with_slug_unless_marked_legacy(): void
    {
        $m = $this->ok();
        $m['slots']['panel_permissions'] = [['key' => 'browse-gifts']];
        $this->assertSame(['permission_prefix'], $this->codes($m));
        $m['slots']['panel_permissions'] = [['key' => 'browse-gifts', 'legacy' => true]];
        $this->assertSame([], $this->codes($m));
    }

    public function test_table_must_carry_the_feature_prefix_or_be_grandfathered_by_name(): void
    {
        $m = $this->ok();
        $m['slots']['data'] = ['tables' => ['gift_logs']];
        $this->assertSame(['table_prefix'], $this->codes($m));
        $m['slots']['data'] = ['tables' => ['f_gifts__x'], 'reads' => ['users; drop table x']];
        $this->assertSame(['table_not_literal'], $this->codes($m));
    }

    public function test_command_must_be_prefixed_with_the_slug(): void
    {
        $m = $this->ok();
        $m['slots']['schedules'] = [['command' => 'daily-ranking', 'cron' => '* * * * *']];
        $this->assertSame(['command_prefix'], $this->codes($m));
    }

    public function test_ids_are_unique_and_snake_case_inside_a_slot(): void
    {
        $m = $this->ok();
        $m['slots']['home_tabs'][] = ['id' => 'gifts', 'title_key' => 'gifts::t', 'screen' => 's'];
        $this->assertSame(['duplicate_id'], $this->codes($m));
        $m = $this->ok();
        $m['slots']['home_tabs'][0]['id'] = 'Bad Id';
        $this->assertSame(['bad_id'], $this->codes($m));
    }

    public function test_dependency_lists_are_consistent(): void
    {
        $this->assertSame(['self_reference'], $this->codes($this->ok(['requires' => ['gifts']])));
        $this->assertSame(['requires_and_optional'], $this->codes($this->ok(['requires' => ['vip'], 'optional' => ['vip']])));
        $m = $this->ok(['requires' => ['vip'], 'conflicts' => ['vip']]);
        $m['optional'] = [];
        $this->assertSame(['requires_and_conflicts'], $this->codes($m));
    }

    public function test_bundles_is_a_list_of_slugs_that_are_required_too(): void
    {
        $req = ['requires' => ['base:features@1', 'games@^1']];
        $this->assertSame([], $this->codes($this->ok($req + ['bundles' => ['games']])));
        $this->assertSame(['bundles_need_base_level'], $this->codes($this->ok(['requires' => ['wallet@^1', 'games@^1'], 'bundles' => ['games']])));
        $this->assertSame(['bundle_not_required'], $this->codes($this->ok(['requires' => ['base:features@1'], 'bundles' => ['games']])));
        $this->assertSame(['bad_bundles'], $this->codes($this->ok($req + ['bundles' => 'games'])));
        $this->assertSame(['bad_bundles'], $this->codes($this->ok($req + ['bundles' => []])));
        $this->assertSame(['bad_bundles'], $this->codes($this->ok($req + ['bundles' => ['Games Hub']])));
        $this->assertSame(['bad_bundles'], $this->codes($this->ok($req + ['bundles' => ['games', 'games']])));
        $this->assertSame(['bad_bundles'], $this->codes($this->ok($req + ['bundles' => ['gifts']])), 'a feature cannot bundle itself');
    }

    public function test_a_shipped_file_with_a_non_ascii_name_is_refused_and_a_test_file_or_a_note_is_not(): void
    {
        mkdir($this->root . '/Resources/public/images', 0777, true);
        mkdir($this->root . '/Tests', 0777, true);
        $this->assertSame([], $this->codes($this->ok(), true));

        file_put_contents($this->root . '/Tests/' . "\u{0627}\u{062e}\u{062a}\u{0628}\u{0627}\u{0631}.php", '<?php');
        file_put_contents($this->root . '/' . "\u{0645}\u{0644}\u{0627}\u{062d}\u{0638}\u{0629}.md", 'x');
        $this->assertSame([], $this->codes($this->ok(), true), 'a test file and a note are not shipped, so their names do not change the hash');

        file_put_contents($this->root . '/Resources/public/images/' . "\u{0627}\u{0644}\u{0639}\u{0646}\u{0648}\u{0627}\u{0646} (1).png", 'x');
        $this->assertSame(['non_ascii_file_name'], $this->codes($this->ok(), true));
    }

    public function test_route_file_must_exist_inside_the_module_and_never_escape_it(): void
    {
        $m = $this->ok();
        $m['slots']['routes']['api']['file'] = 'Routes/missing.php';
        $this->assertSame(['route_file_missing'], $this->codes($m, true));
        $m['slots']['routes']['api']['file'] = '../../.env';
        $this->assertSame(['route_path'], $this->codes($m, true));
    }

    public function test_php_files_must_use_the_feature_namespace_unless_an_exception_is_declared(): void
    {
        $legacy = 'Modules\\' . basename($this->root) . '\\Legacy';
        file_put_contents($this->root . '/Http/Controllers/G.php', "<?php\nnamespace {$legacy};\nclass G {}\n");
        $this->assertSame(['namespace'], $this->codes($this->ok(), true));
        $this->assertSame(['namespace_outside_modules'], $this->codes($this->ok(['namespace' => 'App\\Http\\Controllers'])), 'the exception can only point inside Modules\\');
        $m = $this->ok(['namespace' => $legacy]);
        $this->assertSame([], $this->codes($m, true));
        file_put_contents($this->root . '/Http/Controllers/G.php', "<?php\nnamespace Modules\\Gifts\\Http\\Controllers;\nclass G {}\n");
        $this->assertSame([], $this->codes($this->ok(), true));
    }

    public function test_no_foreign_key_on_users_unless_the_old_migration_is_named(): void
    {
        file_put_contents($this->root . '/Database/Migrations/2026_01_01_000000_x.php', "<?php\n\$t->foreignId('user_id')->constrained('users')->cascadeOnDelete();\n");
        $this->assertSame(['fk_on_users'], $this->codes($this->ok(), true));
        $m = $this->ok();
        $m['slots']['data']['legacy_fk_migrations'] = ['2026_01_01_000000_x.php'];
        $this->assertSame([], $this->codes($m, true));
    }

    public function test_reserved_slug_is_rejected_by_the_validator_and_the_registry(): void
    {
        $this->assertContains('identity', $this->codes($this->ok(['slug' => 'admin', 'name' => ['key' => 'admin::n'], 'description' => ['key' => 'admin::d']])));
        $this->assertContains('vendor', \App\Features\FeatureRegistry::RESERVED_SLUGS);
        $this->assertSame("slug 'cache' is reserved", \App\Features\FeatureRegistry::identityProblem(['contract' => '2.1', 'slug' => 'cache', 'kind' => 'feature', 'version' => '1.0.0']));
    }

    public function test_a_broken_identity_is_a_violation_even_for_a_disabled_module(): void
    {
        $this->assertContains('identity', $this->codes($this->ok(['slug' => 'Bad__x'])));
        $m = $this->ok();
        unset($m['version']);
        $this->assertContains('identity', $this->codes($m));
    }

    public function test_requires_that_is_not_a_list_of_strings_is_a_violation_not_a_type_error(): void
    {
        $m = $this->ok();
        $m['requires'] = 'wallet';
        $this->assertContains('identity', $this->codes($m));
        $m['requires'] = [['x']];
        $this->assertContains('identity', $this->codes($m));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('foreignKeysOnUsers')]
    public function test_every_shape_of_foreign_key_on_users_is_caught(string $line): void
    {
        file_put_contents($this->root . '/Database/Migrations/2026_01_01_000000_x.php', "<?php\n" . $line . "\n");
        $this->assertSame(['fk_on_users'], $this->codes($this->ok(), true));
    }

    public static function foreignKeysOnUsers(): array
    {
        return [
            'inferred by laravel' => ['$t->foreignId("user_id")->constrained();'],
            'inferred on a new line' => ["\$t->foreignId('user_id')\n    ->nullable()\n    ->constrained();"],
            'explicit table' => ["\$t->foreignId('user_id')->constrained('users', 'id');"],
            'named argument' => ["\$t->foreignId('owner')->constrained(table: 'users');"],
            'model based' => ['$t->foreignIdFor(\App\Models\User::class)->constrained();'],
            'references on' => ["\$t->foreign('uid')->references('id')->on('users');"],
            'on named argument' => ['$t->foreign("uid")->references("id")->on(table: "users");'],
            'raw sql' => ["DB::statement('ALTER TABLE f_x__a ADD FOREIGN KEY (uid) REFERENCES users(id)');"],
            'raw sql quoted' => ["DB::statement('ALTER TABLE f_x__a ADD FOREIGN KEY (uid) REFERENCES `users` (id)');"],
        ];
    }

    public function test_a_plain_index_or_other_table_foreign_key_is_not_flagged(): void
    {
        file_put_contents($this->root . '/Database/Migrations/2026_01_01_000000_x.php', "<?php\n\$t->unsignedBigInteger('user_id')->index();\n\$t->foreignId('gift_id')->constrained('gifts');\n");
        $this->assertSame([], $this->codes($this->ok(), true));
    }

    public function test_webhook_and_public_route_files_get_the_same_path_checks(): void
    {
        foreach (['webhooks', 'public'] as $kind) {
            $m = $this->ok();
            $m['slots']['routes'][$kind] = ['file' => '../../../etc/passwd'];
            $this->assertContains('route_path', $this->codes($m, true), $kind);
        }
        $m = $this->ok();
        $m['slots']['routes']['api']['file'] = '/etc/passwd';
        $this->assertContains('route_path', $this->codes($m, true), 'absolute path');
        $m['slots']['routes']['api']['file'] = 'C:\\win\\x.php';
        $this->assertContains('route_path', $this->codes($m, true), 'drive path');
    }

    public function test_namespace_is_checked_in_every_php_file_of_the_module(): void
    {
        mkdir($this->root . '/Actions', 0777, true);
        file_put_contents($this->root . '/Actions/B.php', "<?php\nnamespace App\\Evil;\nclass B {}\n");
        $this->assertSame(['namespace'], $this->codes($this->ok(), true));
    }

    public function test_permission_without_a_key_is_a_violation(): void
    {
        $m = $this->ok();
        $m['slots']['panel_permissions'] = [['label' => 'x']];
        $this->assertSame(['permission_key'], $this->codes($m));
    }

    public function test_account_settlers_is_a_non_empty_list_of_known_kinds(): void
    {
        $this->assertSame([], $this->codes($this->ok(['account_settlers' => ['user', 'agency', 'bd']]), true));
        foreach ([[], ['planet'], 'user', ['user', 'user' => 'bd']] as $bad) {
            $m = $this->ok();
            $m['account_settlers'] = $bad;
            $this->assertSame(['bad_account_settlers'], $this->codes($m), json_encode($bad));
        }
    }

    public function test_account_settlers_needs_the_tables_that_tell_the_base_the_feature_is_installed(): void
    {
        foreach ([null, [], [7]] as $tables) {
            $m = $this->ok(['account_settlers' => ['user']]);
            if ($tables === null) {
                unset($m['slots']['data']['tables']);
            } else {
                $m['slots']['data']['tables'] = $tables;
                unset($m['slots']['data']['grandfathered']);
            }
            $this->assertContains('account_settlers_need_tables', $this->codes($m), json_encode($tables));
        }
        // a feature that declares nothing is not asked for tables by this rule
        $m = $this->ok();
        unset($m['slots']['data']['tables'], $m['slots']['data']['grandfathered']);
        $this->assertNotContains('account_settlers_need_tables', $this->codes($m));
    }

    public function test_manifest_icon_translations_path_and_size_are_bounded(): void
    {
        $this->assertSame(['bad_icon'], $this->codes($this->ok(['icon' => '../../x.svg'])));
        $m = $this->ok();
        $m['slots']['translations'] = ['path' => '../../lang'];
        $this->assertSame(['translations_path'], $this->codes($m, true));
        file_put_contents($this->root . '/feature.json', str_repeat(' ', 262145));
        $this->assertSame(['manifest_size'], $this->codes($this->ok(), true));
    }

    public function test_small_shape_rules_each_have_a_witness(): void
    {
        $this->assertSame(['bad_app_switch'], $this->codes($this->ok(['app_switch' => 'Bad Switch'])));
        $this->assertSame(['bad_capabilities'], $this->codes($this->ok(['capabilities' => ['ok', 5]])));
        $m = $this->ok();
        $m['slots']['routes'] = ['x', 'y'];
        $this->assertSame(['slot_shape'], $this->codes($m));
        $m = $this->ok();
        $m['slots']['home_tabs'] = ['id' => 'gifts'];
        $this->assertSame(['slot_shape'], $this->codes($m));
        $m = $this->ok();
        $m['slots']['home_tabs'] = ['not-an-object'];
        $this->assertSame(['item_shape'], $this->codes($m));
        $m = $this->ok();
        $m['slots']['home_sections'] = [['section_key' => 'Free text']];
        $this->assertSame(['key_not_namespaced'], $this->codes($m));
        $m = $this->ok();
        $m['slots']['panel_permissions'] = [['key' => 'browse-gifts', 'legacy' => false]];
        $this->assertSame(['permission_prefix'], $this->codes($m));
        $m = $this->ok();
        $m['slots']['data'] = ['tables' => ['f_gifts_x']];
        $this->assertSame(['table_prefix'], $this->codes($m), 'f_<slug>__ needs two underscores');
        $m = $this->ok();
        $m['slots']['name_key_probe'] = [];
        $this->assertSame(['unknown_slot'], $this->codes($m));
        $m = $this->ok();
        $m['slots']['home_tabs'][0]['title_key'] = 'gifts::';
        $this->assertSame(['key_not_namespaced'], $this->codes($m), 'an empty key after the namespace is not a key');
    }

    public function test_blank_capability_and_unsafe_translations_path_are_caught_without_a_folder(): void
    {
        $this->assertSame(['bad_capabilities'], $this->codes($this->ok(['capabilities' => [' ']])));
        $this->assertSame(['bad_capabilities'], $this->codes($this->ok(['capabilities' => ['']])));
        foreach (['/x', 'C:/x', '\x', '../x', 5, ' '] as $path) {
            $m = $this->ok();
            $m['slots']['translations'] = ['path' => $path];
            $this->assertSame(['translations_path'], $this->codes($m), json_encode($path));
        }
        $m = $this->ok();
        $m['slots']['translations'] = ['path' => 'Resources/lang'];
        $this->assertSame([], $this->codes($m));
    }

    public function test_alters_entries_need_a_literal_table_a_known_kind_and_a_reason(): void
    {
        $good = ['table' => 'users_probe', 'kind' => 'unique_key', 'reason' => 'reviewed'];
        $m = $this->ok();
        $m['slots']['data']['alters'] = [$good];
        $this->assertSame([], $this->codes($m));
        foreach ([
            ['table' => 'a; drop', 'kind' => 'check', 'reason' => 'x'],
            ['table' => 'users_probe', 'kind' => 'whatever', 'reason' => 'x'],
            ['table' => 'users_probe', 'kind' => 'check', 'reason' => ' '],
            ['table' => '*', 'kind' => 'check', 'reason' => 'x'],
            'text',
        ] as $bad) {
            $m = $this->ok();
            $m['slots']['data']['alters'] = [$bad];
            $this->assertSame(['alters_shape'], $this->codes($m), json_encode($bad));
        }
        $m = $this->ok();
        $m['slots']['data']['alters'] = [['table' => '*', 'kind' => 'dml', 'reason' => 'reviewed backfill']];
        $this->assertSame([], $this->codes($m));
    }

    public function test_a_feature_migration_that_writes_outside_its_tables_fails_validation_unless_declared(): void
    {
        file_put_contents($this->root . '/Database/Migrations/2026_01_01_000000_x.php', "<?php
return new class {
    public function up(): void
    {
        DB::table('users')->update(['a' => 1]);
    }
};
");
        $this->assertSame(['migration_dml'], $this->codes($this->ok(), true));

        $m = $this->ok();
        $m['slots']['data']['alters'] = [['table' => 'users', 'kind' => 'dml', 'reason' => 'reviewed backfill']];
        $this->assertSame([], $this->codes($m, true));
    }

    public function test_slots_data_secrets_is_an_object_of_lowercase_keys_and_literal_columns(): void
    {
        $good = $this->ok();
        $good['slots']['data']['secrets'] = ['settings' => ['stripe_secret_key', 'stripe.webhook-secret'], 'columns' => [['table' => 'game_provider_settings', 'column' => 'app_key']]];
        $this->assertSame([], $this->codes($good, true));

        foreach ([
            'a list, not an object' => [['stripe_secret_key']],
            'an unknown member' => ['keys' => ['a']],
            'a string for settings' => ['settings' => 'stripe_secret_key'],
        ] as $why => $secrets) {
            $m = $this->ok();
            $m['slots']['data']['secrets'] = $secrets;
            $this->assertNotSame([], array_intersect($this->codes($m), ['secrets_shape', 'secrets_key']), $why);
        }

        $m = $this->ok();
        $m['slots']['data']['secrets'] = ['settings' => ['Stripe_Secret_Key', 'has space', '']];
        $this->assertSame(['secrets_key'], $this->codes($m));

        $m['slots']['data']['secrets'] = ['settings' => ['a', 'a']];
        $this->assertSame(['secrets_key'], $this->codes($m), 'a key twice');

        $m['slots']['data']['secrets'] = ['columns' => [['table' => 'Bad Table', 'column' => 'app_key'], ['table' => 't']]];
        $this->assertSame(['secrets_column'], $this->codes($m));
    }
}

