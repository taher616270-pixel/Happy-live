<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\FeatureInstallRefused;
use App\Features\PanelMenuGate;
use App\Features\PanelSlotsApplier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * S4: panel_menu / panel_permissions / panel_settings of a feature.json become admin_menu, admin_permissions and
 * settings rows on install - insert-if-missing only, and only what the feature plants is the feature's (recorded in
 * feature_panel_rows). Menu rows are hidden (never deleted) while the module that planted them is off. A refused
 * entry writes nothing.
 */
final class PanelSlotsApplierTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->root = sys_get_temp_dir() . '/panel-slots-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Modules', 0777, true);
        PanelMenuGate::useDefault(null);
        PanelSlotsApplier::useLegacyKeys(['permissions' => ['browse-pstest-log'], 'settings' => ['pstest_flag']]);
    }

    protected function tearDown(): void
    {
        PanelMenuGate::useDefault(null);
        PanelSlotsApplier::useLegacyKeys(null);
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

    private function manifest(array $slots = []): array
    {
        return ['contract' => '2.1', 'slug' => 'pstest', 'kind' => 'feature', 'version' => '1.0.0', 'slots' => array_merge([
            'panel_screens' => [['id' => 'log', 'path' => 'pstest/log', 'scope' => 'global']],
            'panel_menu' => [[
                'title' => 'PS Test', 'icon' => 'fa-flask',
                'children' => [
                    ['title' => 'PS Log', 'screen' => 'log', 'permission' => 'browse-pstest-log'],
                    ['title' => 'PS Settings', 'uri' => 'pstest/settings', 'permission' => 'pstest.settings.edit'],
                ],
            ]],
            'panel_permissions' => [
                ['key' => 'browse-pstest-log', 'legacy' => true, 'category' => 'general'],
                ['key' => 'pstest.settings.edit', 'default_positions' => ['admin']],
            ],
            'panel_settings' => [
                ['key' => 'daily_limit', 'type' => 'int', 'default' => 5],
                ['key' => 'pstest_flag', 'legacy' => true, 'default' => true],
                ['key' => 'no_default', 'type' => 'string', 'default' => null],
            ],
        ], $slots)];
    }

    private function apply(?array $m = null): array
    {
        return (new PanelSlotsApplier())->apply($m ?? $this->manifest(), 'pstest');
    }

    private function counts(): array
    {
        $permIds = DB::table('admin_permissions')->whereIn('slug', ['browse-pstest-log', 'pstest.settings.edit'])->pluck('id');

        return [
            'menu' => DB::table('admin_menu')->where('uri', 'like', 'pstest/%')->count() + DB::table('admin_menu')->where('title', 'PS Test')->count(),
            'perm' => $permIds->count(),
            'types' => DB::table('permission_types')->whereIn('permission_id', $permIds)->count(),
            'settings' => DB::table('settings')->where('key', 'like', 'feature.pstest.%')->count() + DB::table('configs')->where('name', 'pstest_flag')->count(),
            'records' => DB::table('feature_panel_rows')->where('feature_slug', 'pstest')->count(),
            'grants' => DB::table('admin_role_permissions')->whereIn('permission_id', $permIds)->count(),
        ];
    }

    public function test_with_the_test_seam_off_a_manifest_that_is_not_a_signed_module_may_not_keep_a_legacy_slug(): void
    {
        // the seam of setUp is OFF: what the production code does. The legacy names are the ones a signed first-party module declares (none here)
        PanelSlotsApplier::useLegacyKeys(null);
        $applier = new PanelSlotsApplier();
        $legacyKeys = new \ReflectionMethod($applier, 'legacyKeys');
        $legacyKeys->setAccessible(true);
        $this->assertSame(['permissions' => [], 'settings' => []], $legacyKeys->invoke($applier), 'with the seam off the answer is what was declared, and nothing was');

        $manifest = ['contract' => '2.1', 'slug' => 'pstest', 'kind' => 'feature', 'version' => '1.0.0', 'slots' => ['panel_permissions' => [['key' => 'browse-unsigned-legacy', 'legacy' => true, 'category' => 'general']]]];
        $before = DB::table('admin_permissions')->where('slug', 'browse-unsigned-legacy')->count();
        try {
            $applier->apply($manifest, 'pstest');
            $this->fail('an unsigned manifest kept a legacy slug');
        } catch (FeatureInstallRefused $e) {
            $this->assertStringContainsString('not declared by a signed first-party module', $e->getMessage());
            $this->assertStringContainsString('browse-unsigned-legacy', $e->getMessage());
        }
        $this->assertSame($before, DB::table('admin_permissions')->where('slug', 'browse-unsigned-legacy')->count(), 'nothing was planted');

        // and with the seam ON for that very name the same manifest goes through: the test above fails because of the rule, not the manifest
        PanelSlotsApplier::useLegacyKeys(['permissions' => ['browse-unsigned-legacy'], 'settings' => []]);
        (new PanelSlotsApplier())->apply($manifest, 'pstest');
        $this->assertSame($before + 1, DB::table('admin_permissions')->where('slug', 'browse-unsigned-legacy')->count());
    }

    public function test_install_twice_is_one_set_of_rows_with_the_declared_order_title_icon_and_permission(): void
    {
        $first = $this->apply();
        $after = $this->counts();
        $second = $this->apply();

        $this->assertSame(['menu' => 3, 'permissions' => 2, 'settings' => 2], $first);
        $this->assertSame(['menu' => 0, 'permissions' => 0, 'settings' => 0], $second);
        $this->assertSame($after, $this->counts());
        $this->assertSame(['menu' => 3, 'perm' => 2, 'types' => 2, 'settings' => 2, 'records' => 7], array_intersect_key($after, array_flip(['menu', 'perm', 'types', 'settings', 'records'])));

        $edit = DB::table('admin_permissions')->where('slug', 'pstest.settings.edit')->value('id');
        $this->assertSame(['admin'], DB::table('permission_types')->where('permission_id', $edit)->pluck('type')->all(), 'one type per declared position');
        $section = DB::table('admin_menu')->where('title', 'PS Test')->first();
        $this->assertSame('fa-flask', $section->icon);
        $this->assertNull($section->uri);
        $kids = DB::table('admin_menu')->where('parent_id', $section->id)->orderBy('order')->get();
        $this->assertSame(['PS Log', 'PS Settings'], $kids->pluck('title')->all());
        $this->assertSame(['pstest/log', 'pstest/settings'], $kids->pluck('uri')->all(), 'a screen id becomes the path panel_screens gives it');
        $this->assertSame(['browse-pstest-log', 'pstest.settings.edit'], $kids->pluck('permission')->all());
        $this->assertSame([1, 2], $kids->pluck('order')->map(fn ($o) => $o - $kids[0]->order + 1)->all());
    }

    /** DailyPrize and Custom Pages declare a direct item: a uri and a permission on the top level, no children. The row was planted with no permission and every admin saw it. */
    public function test_a_direct_menu_item_is_planted_with_the_permission_feature_json_gives_it(): void
    {
        $m = $this->manifest(['panel_menu' => [['title' => 'PS Direct', 'icon' => 'fa-flask', 'uri' => 'pstest/direct', 'permission' => 'pstest.settings.edit']]]);

        $this->assertSame(1, $this->apply($m)['menu']);

        $row = DB::table('admin_menu')->where('uri', 'pstest/direct')->first();
        $this->assertNotNull($row);
        $this->assertSame(0, (int) $row->parent_id);
        $this->assertSame('pstest.settings.edit', $row->permission);
    }

    public function test_a_permission_on_the_top_level_is_refused_when_it_cannot_gate_the_item_or_is_no_slug(): void
    {
        foreach ([
            'a section that holds children' => [['title' => 'PS Sec', 'uri' => 'pstest/sec', 'permission' => 'pstest.settings.edit', 'children' => [['title' => 'K', 'uri' => 'pstest/k']]]],
            'a section with no uri' => [['title' => 'PS Sec', 'permission' => 'pstest.settings.edit']],
            'a value that is no slug' => [['title' => 'PS Direct', 'uri' => 'pstest/direct', 'permission' => 'Not A Slug!']],
        ] as $why => $menu) {
            try {
                $this->apply($this->manifest(['panel_menu' => $menu]));
                $this->fail("refused: {$why}");
            } catch (FeatureInstallRefused $e) {
                $this->assertStringContainsString('slots.panel_menu.0.permission', $e->getMessage(), $why);
            }
        }
        $this->assertSame(0, DB::table('admin_menu')->whereIn('uri', ['pstest/sec', 'pstest/direct', 'pstest/k'])->count(), 'a refused entry writes nothing');
    }

    public function test_a_direct_menu_item_with_no_permission_is_refused_and_writes_nothing(): void
    {
        foreach ([null, '', '  '] as $empty) {
            $item = ['title' => 'PS Direct', 'icon' => 'fa-flask', 'uri' => 'pstest/direct'];
            try {
                $this->apply($this->manifest(['panel_menu' => [$empty === null ? $item : $item + ['permission' => $empty]]]));
                $this->fail('a direct item with no permission is refused');
            } catch (FeatureInstallRefused $e) {
                $this->assertStringContainsString('slots.panel_menu.0', $e->getMessage());
                $this->assertStringContainsString('needs a permission', $e->getMessage());
            }
        }
        $this->assertSame(0, DB::table('admin_menu')->where('uri', 'pstest/direct')->count());
        // a section with children is not a direct item: its children name their grants
        $this->assertSame(3, $this->apply()['menu']);
    }

    private function noFeatureProvidesPortals(): void
    {
        $r = new \ReflectionProperty(\App\Features\FirstPartyCatalogue::class, 'default');
        $r->setValue(null, new \App\Features\FirstPartyCatalogue([]));
    }

    #[\PHPUnit\Framework\Attributes\Group('needs-features')]
    public function test_a_menu_row_of_a_screen_whose_portal_is_not_here_waits_and_is_planted_when_the_portal_arrives(): void
    {
        $slots = [
            'panel_screens' => [
                ['id' => 'log', 'path' => 'pstest/log', 'scope' => 'global'],
                ['id' => 'rgn', 'scope' => 'region', 'portal_only' => true, 'controller' => 'X', 'portals' => ['region' => [['get', 'x', 'index', 'x.i']]]],
            ],
            'panel_menu' => [
                ['title' => 'PS Test', 'icon' => 'fa-flask', 'children' => [
                    ['title' => 'PS Log', 'screen' => 'log', 'permission' => 'browse-pstest-log'],
                    ['title' => 'PS Region', 'screen' => 'rgn', 'uri' => 'pstest/rgn', 'permission' => 'pstest.settings.edit'],
                ]],
                ['title' => 'PS Only Region', 'icon' => 'fa-flask', 'children' => [['title' => 'PS Region 2', 'screen' => 'rgn', 'uri' => 'pstest/rgn2']]],
            ],
            'panel_permissions' => [['key' => 'pstest.settings.edit', 'default_positions' => ['admin', 'region']]],
        ];
        try {
            $this->noFeatureProvidesPortals();
            $this->apply($this->manifest($slots));
            $this->assertSame(['pstest/log'], DB::table('admin_menu')->where('uri', 'like', 'pstest/%')->pluck('uri')->all(), 'no row for a screen that has no route');
            $this->assertSame(0, DB::table('admin_menu')->where('title', 'PS Only Region')->count(), 'a section left with no child is not planted');
            $id = DB::table('admin_permissions')->where('slug', 'pstest.settings.edit')->value('id');
            $this->assertSame(['admin'], DB::table('permission_types')->where('permission_id', $id)->pluck('type')->all(), 'a position nobody provides gets no type, and does not refuse');

            \App\Features\FirstPartyCatalogue::forget();
            (new PanelSlotsApplier())->apply($this->manifest($slots), 'pstest', true);
            $this->assertEqualsCanonicalizing(['pstest/log', 'pstest/rgn', 'pstest/rgn2'], DB::table('admin_menu')->where('uri', 'like', 'pstest/%')->pluck('uri')->all(), 'the portal arrived: feature:upgrade plants the rows');
            $this->assertEqualsCanonicalizing(['admin', 'region'], DB::table('permission_types')->where('permission_id', $id)->pluck('type')->all(), 'FINDING: does the region type arrive too?');
        } finally {
            \App\Features\FirstPartyCatalogue::forget();
        }
    }

    private function slotsWithNames(array $names): array
    {
        $perm = fn (string $key, array $n, array $more = []) => array_filter(['key' => $key, 'name' => $n[0], 'name_ar' => $n[1] ?? null] + $more, fn ($v) => $v !== null);

        return ['panel_permissions' => [
            $perm('browse-pstest-log', $names['log'], ['legacy' => true, 'category' => 'general']),
            $perm('pstest.settings.edit', $names['edit'], ['default_positions' => ['admin']]),
        ]];
    }

    private function permRow(string $slug): object
    {
        return DB::table('admin_permissions')->where('slug', $slug)->first();
    }

    private function upgrade(array $slots): PanelSlotsApplier
    {
        $a = new PanelSlotsApplier();
        $a->apply($this->manifest($slots), 'pstest', true);

        return $a;
    }

    public function test_an_upgrade_gives_the_permissions_it_planted_earlier_the_name_the_feature_declares_now_and_touches_nothing_else(): void
    {
        $this->apply($this->manifest($this->slotsWithNames(['log' => ['Old log name', null], 'edit' => ['Old edit name', null]])));
        $logId = (int) $this->permRow('browse-pstest-log')->id;
        $editId = (int) $this->permRow('pstest.settings.edit')->id;
        $roleId = (int) DB::table('admin_roles')->insertGetId(['name' => 'ps role', 'slug' => 'ps-role-' . bin2hex(random_bytes(3)), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $editId, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_permissions')->insert(['name' => 'Other feature perm', 'slug' => 'otherfeat.view', 'created_at' => now(), 'updated_at' => now()]);
        $before = $this->counts();

        $slots = $this->slotsWithNames(['log' => ['New log name', 'اسم السجل'], 'edit' => ['New edit name', 'اسم التعديل']]);
        $applier = $this->upgrade($slots);

        $log = $this->permRow('browse-pstest-log');
        $edit = $this->permRow('pstest.settings.edit');
        $this->assertSame(['New log name', 'اسم السجل'], [$log->name, $log->name_ar]);
        $this->assertSame(['New edit name', 'اسم التعديل'], [$edit->name, $edit->name_ar]);
        $this->assertSame([$logId, $editId], [(int) $log->id, (int) $edit->id], 'same rows, no new ones');
        $this->assertEqualsCanonicalizing(['permission:browse-pstest-log', 'permission:pstest.settings.edit'], $applier->renamed());
        $this->assertSame($before, $this->counts(), 'records, types and grants as they were');
        $this->assertSame([$roleId], DB::table('admin_role_permissions')->where('permission_id', $editId)->pluck('role_id')->map(fn ($r) => (int) $r)->all(), 'a role bound to the permission stays bound');
        $this->assertSame('Other feature perm', $this->permRow('otherfeat.view')->name);

        DB::table('admin_permissions')->whereIn('id', [$logId, $editId])->update(['updated_at' => '2001-01-01 00:00:00']);
        $second = $this->upgrade($slots);
        $this->assertSame([], $second->renamed(), 'a second run renames nothing');
        $this->assertSame(['2001-01-01 00:00:00', '2001-01-01 00:00:00'], [$this->permRow('browse-pstest-log')->updated_at, $this->permRow('pstest.settings.edit')->updated_at], 'and writes nothing');
    }

    public function test_plan_reports_the_renames_and_writes_none(): void
    {
        $this->apply($this->manifest($this->slotsWithNames(['log' => ['Old log', null], 'edit' => ['Old edit', null]])));
        $plan = (new PanelSlotsApplier())->plan($this->manifest($this->slotsWithNames(['log' => ['New log', null], 'edit' => ['Old edit', null]])), 'pstest');
        $this->assertSame(['permission:browse-pstest-log'], $plan['renamed']);
        $this->assertSame('Old log', $this->permRow('browse-pstest-log')->name, 'the dry run is rolled back');
    }

    public function test_the_arabic_name_is_updated_alone_and_never_wiped_by_a_manifest_that_does_not_declare_one(): void
    {
        $this->apply($this->manifest($this->slotsWithNames(['log' => ['Same log', 'قديم'], 'edit' => ['Old edit', 'تعديل قديم']])));

        $this->upgrade($this->slotsWithNames(['log' => ['Same log', 'جديد'], 'edit' => ['New edit', null]]));

        $this->assertSame(['Same log', 'جديد'], [$this->permRow('browse-pstest-log')->name, $this->permRow('browse-pstest-log')->name_ar], 'only name_ar changed');
        $this->assertSame(['New edit', 'تعديل قديم'], [$this->permRow('pstest.settings.edit')->name, $this->permRow('pstest.settings.edit')->name_ar], 'no declared name_ar: the old one stays');
    }

    public function test_a_name_the_manifest_does_not_declare_or_that_is_still_a_raw_key_never_overwrites_the_stored_one(): void
    {
        $this->apply($this->manifest($this->slotsWithNames(['log' => ['Pretty log', null], 'edit' => ['Pretty edit', null]])));
        $slots = $this->slotsWithNames(['log' => ['feature.permissions.pstest.log', null], 'edit' => ['x', null]]);
        unset($slots['panel_permissions'][1]['name']);

        $this->upgrade($slots);

        $this->assertSame('Pretty log', $this->permRow('browse-pstest-log')->name, 'a raw translation key is not written');
        $this->assertSame('Pretty edit', $this->permRow('pstest.settings.edit')->name, 'the name derived from the slug is not a declaration');
    }

    public function test_a_row_that_no_feature_recorded_or_two_features_record_is_not_renamed(): void
    {
        DB::table('admin_permissions')->insert(['name' => 'Held by a portal', 'slug' => 'browse-pstest-log', 'created_at' => now(), 'updated_at' => now()]);
        $heldId = (int) $this->permRow('browse-pstest-log')->id;
        DB::table('permission_types')->insert(['permission_id' => $heldId, 'type' => 'admin', 'created_at' => now(), 'updated_at' => now()]);
        $this->apply($this->manifest($this->slotsWithNames(['log' => ['Pstest log', null], 'edit' => ['Shared edit', null]])));
        $this->assertSame('Held by a portal', $this->permRow('browse-pstest-log')->name, 'held and unrecorded: the claim path refuses it, so does the rename');

        DB::table('feature_panel_rows')->insert(['feature_slug' => 'otherfeat', 'kind' => 'permission', 'ref_key' => 'pstest.settings.edit', 'ref_id' => $this->permRow('pstest.settings.edit')->id, 'created_at' => now()]);
        $this->upgrade($this->slotsWithNames(['log' => ['Pstest log 2', null], 'edit' => ['Flipped edit', null]]));
        $this->assertSame('Shared edit', $this->permRow('pstest.settings.edit')->name, 'a slug two features record keeps its name instead of flipping');
    }

    public function test_a_permission_another_feature_recorded_keeps_its_name_and_a_name_the_unique_column_refuses_is_skipped_not_fatal(): void
    {
        $this->apply($this->manifest($this->slotsWithNames(['log' => ['Old log', null], 'edit' => ['Old edit', null]])));
        $logId = (int) $this->permRow('browse-pstest-log')->id;
        DB::table('feature_panel_rows')->where(['feature_slug' => 'pstest', 'kind' => 'permission', 'ref_key' => 'browse-pstest-log'])->update(['feature_slug' => 'otherfeat']);
        // the database compares without case and trailing spaces: 'taken name ' collides with 'TAKEN NAME' although PHP says they differ
        DB::table('admin_permissions')->insert(['name' => 'taken name ', 'slug' => 'taker.view', 'created_at' => now(), 'updated_at' => now()]);

        $applier = $this->upgrade($this->slotsWithNames(['log' => ['Hijack', null], 'edit' => ['TAKEN NAME', null]]));

        $this->assertSame('Old log', DB::table('admin_permissions')->where('id', $logId)->value('name'), 'the other feature owns it');
        $this->assertSame('Old edit', $this->permRow('pstest.settings.edit')->name, 'the unique column refused it: skipped');
        $this->assertSame([], $applier->renamed());
    }

    public function test_two_permissions_that_want_the_same_new_name_get_it_one_after_the_other_without_breaking_the_upgrade(): void
    {
        $this->apply($this->manifest($this->slotsWithNames(['log' => ['Old log', null], 'edit' => ['Old edit', null]])));

        $applier = $this->upgrade($this->slotsWithNames(['log' => ['Same new name', null], 'edit' => ['same new name', null]]));

        $names = [$this->permRow('browse-pstest-log')->name, $this->permRow('pstest.settings.edit')->name];
        $this->assertSame(['Same new name', 'Old edit'], $names, 'the first takes it, the second keeps its own');
        $this->assertSame(['permission:browse-pstest-log'], $applier->renamed());
    }

    public function test_the_rename_reads_the_rows_in_a_fixed_number_of_queries_however_many_permissions_there_are(): void
    {
        $perms = [];
        for ($i = 0; $i < 12; $i++) {
            $id = (int) DB::table('admin_permissions')->insertGetId(['name' => "Old $i", 'slug' => "pstest.p$i", 'created_at' => now(), 'updated_at' => now()]);
            DB::table('feature_panel_rows')->insert(['feature_slug' => 'pstest', 'kind' => 'permission', 'ref_key' => "pstest.p$i", 'ref_id' => $id, 'created_at' => now()]);
            $perms[] = ['slug' => "pstest.p$i", 'name' => "New $i", 'name_ar' => null, 'name_declared' => true];
        }
        $selects = 0;
        DB::listen(function ($q) use (&$selects): void {
            if (stripos($q->sql, 'select') === 0) {
                $selects++;
            }
        });
        $m = new \ReflectionMethod(PanelSlotsApplier::class, 'renameDeclared');
        $m->invoke(new PanelSlotsApplier(), 'pstest', $perms);

        $this->assertSame(2, $selects, 'one read for the rows, one for who recorded them');
        $this->assertSame(12, DB::table('admin_permissions')->where('name', 'like', 'New %')->count());
    }

    private function module(string $dir, array $manifest, bool $enabled): void
    {
        mkdir($this->root . "/Modules/{$dir}", 0777, true);
        file_put_contents($this->root . "/Modules/{$dir}/feature.json", json_encode($manifest));
        $f = $this->root . '/modules_statuses.json';
        $s = is_file($f) ? json_decode((string) file_get_contents($f), true) : [];
        $s[$dir] = $enabled;
        file_put_contents($f, json_encode($s));
    }

}
