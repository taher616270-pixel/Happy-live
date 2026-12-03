<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\PanelMenuGate;
use App\Features\PanelSlotsApplier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Owner rule 11-27: the menu order the admin sets survives every update. What the code dropped is deleted, what it added goes below, the admin
 * arranges the rest. feature:upgrade: a page the feature.json no longer names is deleted (with its role links, and its section when empty);
 * a new page of a section the admin renamed goes into that section, not into a second one under the old name.
 */
final class FeatureUpgradeKeepsTheOwnersMenuTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        PanelMenuGate::useDefault(null);
        PanelSlotsApplier::useLegacyKeys(['permissions' => ['browse-pstest-log'], 'settings' => []]);
    }

    protected function tearDown(): void
    {
        PanelMenuGate::useDefault(null);
        PanelSlotsApplier::useLegacyKeys(null);
        parent::tearDown();
    }

    /** @param list<array<string,string>> $children */
    private function manifest(array $children, string $title = 'PS Test'): array
    {
        return ['contract' => '2.1', 'slug' => 'pstest', 'kind' => 'feature', 'version' => '1.0.0', 'slots' => [
            'panel_menu' => [['title' => $title, 'icon' => 'fa-flask', 'children' => $children]],
            'panel_permissions' => [['key' => 'browse-pstest-log', 'legacy' => true, 'category' => 'general']],
        ]];
    }

    private function page(string $name): array
    {
        return ['title' => 'PS ' . $name, 'uri' => 'pstest/' . $name, 'permission' => 'browse-pstest-log'];
    }

    private function sections(string $title): int
    {
        return DB::table('admin_menu')->where('parent_id', 0)->where('title', $title)->whereNull('uri')->count();
    }

    public function test_a_new_page_of_a_section_the_admin_renamed_goes_into_that_section_and_no_duplicate_is_made(): void
    {
        $applier = new PanelSlotsApplier();
        $applier->apply($this->manifest([$this->page('log'), $this->page('one')]), 'pstest');
        $section = (int) DB::table('admin_menu')->where('uri', 'pstest/log')->value('parent_id');
        DB::table('admin_menu')->where('id', $section)->update(['title' => 'Renamed By Admin', 'arranged' => 1]);

        $applier->apply($this->manifest([$this->page('log'), $this->page('one'), $this->page('two')]), 'pstest', true);

        $this->assertSame($section, (int) DB::table('admin_menu')->where('uri', 'pstest/two')->value('parent_id'), 'the new page sits in the renamed section');
        $this->assertSame(0, $this->sections('PS Test'), 'no second section under the old name');
        $this->assertSame(1, $this->sections('Renamed By Admin'));
        $order = DB::table('admin_menu')->where('parent_id', $section)->orderBy('order')->pluck('uri')->all();
        $this->assertSame('pstest/two', end($order), 'new goes below the admin\'s pages');
    }

    public function test_a_new_page_moved_by_the_admin_into_another_section_does_not_pull_the_old_section_back(): void
    {
        $applier = new PanelSlotsApplier();
        $applier->apply($this->manifest([$this->page('log'), $this->page('one')]), 'pstest');
        $elsewhere = (int) DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 900, 'title' => 'Elsewhere', 'icon' => 'x', 'uri' => null, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_menu')->where('uri', 'pstest/one')->update(['parent_id' => $elsewhere, 'arranged' => 1]);

        $applier->apply($this->manifest([$this->page('log'), $this->page('one'), $this->page('two')]), 'pstest', true);

        $this->assertSame(
            (int) DB::table('admin_menu')->where('uri', 'pstest/log')->value('parent_id'),
            (int) DB::table('admin_menu')->where('uri', 'pstest/two')->value('parent_id'),
            'the page the admin did not touch decides where the new one goes',
        );
        $this->assertSame(1, $this->sections('PS Test'));
    }

    public function test_a_page_the_feature_dropped_is_deleted_with_its_role_links_and_a_dry_run_deletes_nothing(): void
    {
        $applier = new PanelSlotsApplier();
        $applier->apply($this->manifest([$this->page('log'), $this->page('old')]), 'pstest');
        $old = (int) DB::table('admin_menu')->where('uri', 'pstest/old')->value('id');
        $roleId = (int) DB::table('admin_roles')->insertGetId(['name' => 'ps role', 'slug' => 'ps-role-' . bin2hex(random_bytes(3)), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_menu')->insert(['role_id' => $roleId, 'menu_id' => $old]);
        DB::table('admin_menu')->where('id', $old)->update(['arranged' => 1, 'order' => 99]); // the admin arranged it: deleted all the same
        $next = $this->manifest([$this->page('log')]);

        $dry = $applier->prune($next, 'pstest', [], false);
        $this->assertSame(['menu:pstest/old'], $dry);
        $this->assertTrue(DB::table('admin_menu')->where('id', $old)->exists(), 'dry run');

        $done = $applier->prune($next, 'pstest', [], true);
        $this->assertSame(['menu:pstest/old'], $done);
        $this->assertFalse(DB::table('admin_menu')->where('id', $old)->exists());
        $this->assertSame(0, DB::table('admin_role_menu')->where('menu_id', $old)->count());
        $this->assertFalse(DB::table('feature_panel_rows')->where(['feature_slug' => 'pstest', 'ref_key' => 'pstest/old'])->exists());
        $this->assertTrue(DB::table('admin_menu')->where('uri', 'pstest/log')->exists(), 'the page it still names stays');
        $this->assertSame([], $applier->prune($next, 'pstest', [], true), 'a second run finds nothing');
    }

    public function test_a_section_goes_when_its_last_page_goes_but_stays_while_a_page_of_another_feature_is_in_it(): void
    {
        $applier = new PanelSlotsApplier();
        $applier->apply($this->manifest([$this->page('old')]), 'pstest');
        $section = (int) DB::table('admin_menu')->where('uri', 'pstest/old')->value('parent_id');
        $empty = ['contract' => '2.1', 'slug' => 'pstest', 'kind' => 'feature', 'version' => '1.0.1', 'slots' => []];

        DB::table('admin_menu')->insert(['parent_id' => $section, 'order' => 50, 'title' => 'Stranger', 'icon' => 'x', 'uri' => 'someone/else', 'created_at' => now(), 'updated_at' => now()]);
        $applier->prune($empty, 'pstest', [], true);
        $this->assertTrue(DB::table('admin_menu')->where('id', $section)->exists(), 'a page of someone else keeps the section');
        $this->assertFalse(DB::table('admin_menu')->where('uri', 'pstest/old')->exists());

        $applier2 = new PanelSlotsApplier();
        $applier2->apply($this->manifest([$this->page('old')]), 'pstest'); // the section is still there: it is found, the old page planted again
        DB::table('admin_menu')->where('uri', 'someone/else')->delete();
        $applier2->prune($empty, 'pstest', [], true);
        $this->assertFalse(DB::table('admin_menu')->where('id', $section)->exists(), 'the last page gone, the empty section goes');
    }

    public function test_a_page_another_feature_names_or_recorded_is_not_deleted(): void
    {
        $applier = new PanelSlotsApplier();
        $applier->apply($this->manifest([$this->page('shared')]), 'pstest');
        $other = $this->manifest([$this->page('shared')]);
        $other['slug'] = 'other';
        $empty = ['contract' => '2.1', 'slug' => 'pstest', 'kind' => 'feature', 'version' => '1.0.1', 'slots' => []];

        $this->assertSame([], $applier->prune($empty, 'pstest', [$other], true));
        $this->assertTrue(DB::table('admin_menu')->where('uri', 'pstest/shared')->exists(), 'another installed feature names it');

        DB::table('feature_panel_rows')->insert(['feature_slug' => 'otherrec', 'kind' => 'menu', 'ref_key' => 'pstest/shared', 'ref_id' => null, 'created_at' => now()]);
        $this->assertSame([], $applier->prune($empty, 'pstest', [], true));
        $this->assertTrue(DB::table('admin_menu')->where('uri', 'pstest/shared')->exists(), 'another feature recorded it');
    }

    public function test_a_record_whose_id_was_reused_by_another_page_deletes_nothing(): void
    {
        $applier = new PanelSlotsApplier();
        $applier->apply($this->manifest([$this->page('old')]), 'pstest');
        $id = (int) DB::table('admin_menu')->where('uri', 'pstest/old')->value('id');
        DB::table('admin_menu')->where('id', $id)->update(['uri' => 'reused/by/another']);
        $empty = ['contract' => '2.1', 'slug' => 'pstest', 'kind' => 'feature', 'version' => '1.0.1', 'slots' => []];

        $this->assertSame([], $applier->prune($empty, 'pstest', [], true));
        $this->assertTrue(DB::table('admin_menu')->where('id', $id)->exists());
    }

    public function test_a_section_installed_after_the_admin_arranged_the_menu_goes_to_the_end_and_moves_none_of_his_rows(): void
    {
        $row = fn (string $title, int $order, int $arranged) => (int) DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => $order, 'title' => $title, 'icon' => 'x', 'uri' => null, 'arranged' => $arranged, 'created_at' => now(), 'updated_at' => now()]);
        $row('PS Anchor', 5000, 0);
        $mine = $row('PS Admin Section', 5001, 1);
        $manifest = $this->manifest([$this->page('log')]);
        $manifest['slots']['panel_menu'][0]['after'] = 'PS Anchor';

        (new PanelSlotsApplier())->apply($manifest, 'pstest');

        $this->assertSame(5001, (int) DB::table('admin_menu')->where('id', $mine)->value('order'), 'his section is not shifted');
        $new = (int) DB::table('admin_menu')->where('parent_id', 0)->where('title', 'PS Test')->value('order');
        $this->assertGreaterThan(5001, $new, 'the new section is below everything, not right after its anchor');
    }

    public function test_a_section_installed_on_a_menu_nobody_arranged_still_follows_its_anchor(): void
    {
        $row = fn (string $title, int $order) => (int) DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => $order, 'title' => $title, 'icon' => 'x', 'uri' => null, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_menu')->update(['arranged' => 0]);
        $row('PS Anchor', 5000);
        $next = $row('PS Next', 5001);
        $manifest = $this->manifest([$this->page('log')]);
        $manifest['slots']['panel_menu'][0]['after'] = 'PS Anchor';

        (new PanelSlotsApplier())->apply($manifest, 'pstest');

        $this->assertSame(5001, (int) DB::table('admin_menu')->where('parent_id', 0)->where('title', 'PS Test')->value('order'));
        $this->assertSame(5002, (int) DB::table('admin_menu')->where('id', $next)->value('order'));
    }

    public function test_the_rebuild_seeder_does_not_move_a_page_the_admin_placed_in_the_old_other_section(): void
    {
        $sec = fn (string $title) => (int) DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 6000, 'title' => $title, 'icon' => 'x', 'uri' => null, 'created_at' => now(), 'updated_at' => now()]);
        $dev = DB::table('admin_menu')->where('parent_id', 0)->where('title', 'For Developers')->whereNull('uri')->value('id') ?: $sec('For Developers');
        $other = DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Other')->whereNull('uri')->value('id') ?: $sec('Other');
        $leaf = fn (string $uri, int $arranged) => (int) DB::table('admin_menu')->insertGetId(['parent_id' => $other, 'order' => 1, 'title' => $uri, 'icon' => 'x', 'uri' => $uri, 'arranged' => $arranged, 'created_at' => now(), 'updated_at' => now()]);
        $mine = $leaf('ps-mine', 1);
        $left = $leaf('ps-left', 0);

        $m = new \ReflectionMethod(\Database\Seeders\AdminMenuRebuildSeeder::class, 'mergeLeftoverSections');
        $m->invoke(new \Database\Seeders\AdminMenuRebuildSeeder());

        $this->assertSame((int) $other, (int) DB::table('admin_menu')->where('id', $mine)->value('parent_id'), 'his page stays');
        $this->assertSame((int) $dev, (int) DB::table('admin_menu')->where('id', $left)->value('parent_id'), 'the untouched one moves');
    }
}
