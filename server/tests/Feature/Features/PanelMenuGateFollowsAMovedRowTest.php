<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\MenuRefs;
use App\Features\PanelMenuGate;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The menu rebuild of 11-20 handed the admin_menu ids out again and feature_panel_rows kept the old ones: the page of a closed feature (tribe_periods,
 * milestones, ...) stayed in the sidebar with a 404 behind it. The gate names the page by its uri, not only by the recorded id; panel:menu-refs and the
 * audit find the records that moved; the migration/command point them at the new row. Throw-away features, a modules folder and a statuses file of their own.
 */
final class PanelMenuGateFollowsAMovedRowTest extends TestCase
{
    use DatabaseTransactions;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing/pmgmv-' . uniqid());
        foreach (['PmvOff' => 'pmv_off', 'PmvOn' => 'pmv_on'] as $folder => $slug) {
            mkdir($this->dir . '/' . $folder, 0777, true);
            file_put_contents($this->dir . '/' . $folder . '/feature.json', json_encode(['slug' => $slug]));
        }
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*/feature.json') ?: [] as $f) {
            @unlink($f);
            @rmdir(dirname($f));
        }
        @unlink($this->dir . '/statuses.json');
        @rmdir($this->dir);
        PanelMenuGate::forget();
        parent::tearDown();
    }

    private function gate(bool $offIsOn = false): PanelMenuGate
    {
        file_put_contents($this->dir . '/statuses.json', json_encode(['PmvOff' => $offIsOn, 'PmvOn' => true]));

        return new PanelMenuGate($this->dir, $this->dir . '/statuses.json');
    }

    private function menuRow(int $parent, string $title, ?string $uri): int
    {
        return (int) DB::table('admin_menu')->insertGetId(['parent_id' => $parent, 'order' => 900, 'title' => $title, 'icon' => 'fa-bars', 'uri' => $uri, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function record(string $slug, string $key, ?int $id): void
    {
        DB::table('feature_panel_rows')->insert(['feature_slug' => $slug, 'kind' => 'menu', 'ref_key' => $key, 'ref_id' => $id, 'created_at' => now()]);
    }

    /** the page was recorded under an id, the menu was rebuilt, the page now sits under another id: returns [the old id, the page's id now] */
    private function rebuilt(string $slug, string $uri): array
    {
        $old = $this->menuRow(0, 'Old ' . $uri, $uri);
        $this->record($slug, $uri, $old);
        DB::table('admin_menu')->where('id', $old)->delete();
        $now = $this->menuRow(0, 'New ' . $uri, $uri);

        return [$old, $now];
    }

    private function item(int $id, string $uri): array
    {
        return ['id' => $id, 'uri' => $uri, 'title' => 'x'];
    }

    public function test_a_closed_feature_page_that_moved_to_another_id_is_hidden(): void
    {
        [$old, $now] = $this->rebuilt('pmv_off', 'pmv-moved-page');

        $gate = $this->gate();

        $this->assertArrayHasKey($now, $gate->hiddenIds(), 'the row that has the recorded uri is hidden although the recorded id is not its id');
        $this->assertTrue($gate->hides($this->item($now, 'pmv-moved-page')));
        $this->assertNotSame($old, $now);
    }

    public function test_the_same_page_of_a_feature_that_is_open_is_not_hidden(): void
    {
        [, $now] = $this->rebuilt('pmv_off', 'pmv-open-page');

        $gate = $this->gate(true);

        $this->assertArrayNotHasKey($now, $gate->hiddenIds());
        $this->assertFalse($gate->hides($this->item($now, 'pmv-open-page')));
    }

    public function test_a_page_an_open_feature_recorded_too_is_not_hidden_by_the_closed_one(): void
    {
        [, $now] = $this->rebuilt('pmv_off', 'pmv-shared-page');
        $this->record('pmv_on', 'pmv-shared-page', $now);

        $this->assertArrayNotHasKey($now, $this->gate()->hiddenIds());
    }

    public function test_a_row_of_another_page_on_the_stale_id_is_not_hidden(): void
    {
        [$old, $now] = $this->rebuilt('pmv_off', 'pmv-moved-page');
        DB::table('admin_menu')->insert(['id' => $old, 'parent_id' => 0, 'order' => 901, 'title' => 'Base page', 'icon' => 'fa-bars', 'uri' => 'pmv-base-page', 'created_at' => now(), 'updated_at' => now()]);

        $gate = $this->gate();

        $this->assertTrue($gate->hides($this->item($now, 'pmv-moved-page')));
        $this->assertFalse($gate->hides($this->item($old, 'pmv-base-page')), 'an id the base hands out again is not the closed feature\'s');
    }

    public function test_a_page_with_the_recorded_id_still_works_as_before(): void
    {
        $id = $this->menuRow(0, 'Plain', 'pmv-plain-page');
        $this->record('pmv_off', 'pmv-plain-page', $id);

        $this->assertTrue($this->gate()->hides($this->item($id, 'pmv-plain-page')));
    }

    public function test_the_records_that_moved_are_found_and_pointed_at_their_row_once(): void
    {
        [$old, $now] = $this->rebuilt('pmv_off', 'pmv-moved-page');
        $this->menuRow(0, 'Twin A', 'pmv-twin-page');
        $this->menuRow(0, 'Twin B', 'pmv-twin-page');
        $this->record('pmv_off', 'pmv-twin-page', 99999990);
        $this->record('pmv_off', 'pmv-gone-page', 99999991);

        $states = collect(MenuRefs::all())->whereIn('feature_slug', ['pmv_off'])->pluck('state', 'ref_key')->all();
        $this->assertSame(MenuRefs::MOVED, $states['pmv-moved-page']);
        $this->assertSame(MenuRefs::AMBIGUOUS, $states['pmv-twin-page']);
        $this->assertSame(MenuRefs::GONE, $states['pmv-gone-page']);

        $dry = MenuRefs::rebind(false);
        $this->assertSame($old, (int) DB::table('feature_panel_rows')->where('ref_key', 'pmv-moved-page')->value('ref_id'), 'a dry run writes nothing');
        $this->assertContains('pmv-moved-page', array_column($dry, 'ref_key'));

        MenuRefs::rebind(true);
        $this->assertSame($now, (int) DB::table('feature_panel_rows')->where('ref_key', 'pmv-moved-page')->value('ref_id'));
        $this->assertSame(99999990, (int) DB::table('feature_panel_rows')->where('ref_key', 'pmv-twin-page')->value('ref_id'), 'two rows have the uri: left alone');
        $this->assertSame(99999991, (int) DB::table('feature_panel_rows')->where('ref_key', 'pmv-gone-page')->value('ref_id'), 'no row: left alone');

        $this->assertSame([], array_values(array_filter(MenuRefs::rebind(true), fn (array $r): bool => $r['feature_slug'] === 'pmv_off')), 'the second run has nothing to do');
    }

    public function test_a_uri_two_rows_have_is_ambiguous_and_hides_nothing_until_the_record_is_settled(): void
    {
        $old = $this->menuRow(0, 'Old twin', 'pmv-twin-page');
        $this->record('pmv_off', 'pmv-twin-page', $old);
        DB::table('admin_menu')->where('id', $old)->delete();
        $a = $this->menuRow(0, 'Twin A', 'pmv-twin-page');
        $b = $this->menuRow(0, 'Twin B', 'pmv-twin-page');

        $hidden = $this->gate()->hiddenIds();

        $this->assertArrayNotHasKey($a, $hidden, 'a record with two candidate rows is not guessed');
        $this->assertArrayNotHasKey($b, $hidden);
        $this->assertSame(MenuRefs::AMBIGUOUS, collect(MenuRefs::all())->firstWhere('ref_key', 'pmv-twin-page')['state']);
    }

    public function test_a_section_whose_recorded_id_moved_is_not_followed_by_its_title_and_is_never_rebound(): void
    {
        // the base has a section with this title: the one row that has the title may be the base's, not the closed feature's
        $oldSection = $this->menuRow(0, 'PMV Section', null);
        $this->record('pmv_off', 'section:PMV Section', $oldSection);
        DB::table('admin_menu')->where('id', $oldSection)->delete();
        $baseSection = $this->menuRow(0, 'PMV Section', null);
        $child = $this->menuRow($baseSection, 'Base child', 'pmv-base-child');

        $gate = $this->gate();

        $this->assertArrayNotHasKey($baseSection, $gate->hiddenIds(), 'the base section of the same title stays');
        $this->assertFalse($gate->hides(['id' => $baseSection, 'title' => 'PMV Section', 'uri' => '']));
        $this->assertFalse($gate->hides($this->item($child, 'pmv-base-child')));
        $rec = collect(MenuRefs::all())->firstWhere('ref_key', 'section:PMV Section');
        $this->assertSame(MenuRefs::AMBIGUOUS, $rec['state']);
        MenuRefs::rebind(true);
        $this->assertSame($oldSection, (int) DB::table('feature_panel_rows')->where('ref_key', 'section:PMV Section')->value('ref_id'), 'a section record is never rewritten');
    }

    public function test_two_features_that_recorded_the_same_page_with_stale_ids_do_not_hide_it_while_one_is_open(): void
    {
        [, $now] = $this->rebuilt('pmv_off', 'pmv-shared-page');
        $gone = $this->menuRow(0, 'Gone', 'pmv-shared-page');
        DB::table('admin_menu')->where('id', $gone)->delete();
        $this->record('pmv_on', 'pmv-shared-page', $gone);

        $gate = $this->gate();

        $this->assertArrayNotHasKey($now, $gate->hiddenIds(), 'the open feature recorded the page too, with an id that moved as well');
        $this->assertFalse($gate->hides($this->item($now, 'pmv-shared-page')));
    }

    public function test_a_page_of_an_open_feature_with_a_stale_id_keeps_the_section_of_a_closed_feature_drawn(): void
    {
        $section = $this->menuRow(0, 'PMV Shared Section', null);
        $this->record('pmv_off', 'section:PMV Shared Section', $section);
        $own = $this->menuRow($section, 'Own page', 'pmv-own-page');
        $this->record('pmv_off', 'pmv-own-page', $own);
        // the open feature's page sits under that section, its record points at an id the rebuild handed out again
        $old = $this->menuRow(0, 'Old guest', 'pmv-guest-page');
        $this->record('pmv_on', 'pmv-guest-page', $old);
        DB::table('admin_menu')->where('id', $old)->delete();
        $guest = $this->menuRow($section, 'Guest page', 'pmv-guest-page');

        $hidden = $this->gate()->hiddenIds();

        $this->assertArrayNotHasKey($section, $hidden, 'the section is drawn for the open guest row although its record is stale');
        $this->assertArrayHasKey($own, $hidden);
        $this->assertArrayNotHasKey($guest, $hidden);
    }
    public function test_the_audit_lists_a_record_whose_id_is_not_its_page(): void
    {
        $this->rebuilt('pmv_off', 'pmv-moved-page');

        Artisan::call('panel:menu-audit');
        $out = Artisan::output();

        $this->assertStringContainsString('whose id is not the row of their page', $out);
        $this->assertMatchesRegularExpression('/pmv_off\s+pmv-moved-page\s+recorded id=\d+\s+moved/', $out);
    }

    public function test_the_command_reports_without_apply_and_rebinds_with_it(): void
    {
        [$old, $now] = $this->rebuilt('pmv_off', 'pmv-moved-page');

        Artisan::call('panel:menu-refs');
        $this->assertStringContainsString("pmv-moved-page  id {$old} -> {$now}", Artisan::output());
        $this->assertSame($old, (int) DB::table('feature_panel_rows')->where('ref_key', 'pmv-moved-page')->value('ref_id'));

        Artisan::call('panel:menu-refs', ['--apply' => true]);
        $this->assertSame($now, (int) DB::table('feature_panel_rows')->where('ref_key', 'pmv-moved-page')->value('ref_id'));
    }

    public function test_the_migration_does_the_same_and_can_run_again(): void
    {
        [, $now] = $this->rebuilt('pmv_off', 'pmv-moved-page');
        $migration = require base_path('database/migrations/2026_11_23_100000_rebind_the_menu_records_to_the_rows_of_their_pages.php');

        $migration->up();
        $migration->up();

        $this->assertSame($now, (int) DB::table('feature_panel_rows')->where('ref_key', 'pmv-moved-page')->value('ref_id'));
    }

    public function test_the_migration_with_plain_queries_gives_the_result_of_MenuRefs_and_touches_nothing_else(): void
    {
        // the migration is plain queries (--migrate-first ships it without the application code): same rows as MenuRefs::rebind(), run twice, ambiguous / gone / section left as they are
        [$old, $now] = $this->rebuilt('pmv_off', 'pmv-moved-page');
        $this->menuRow(0, 'Twin A', 'pmv-twin-page');
        $this->menuRow(0, 'Twin B', 'pmv-twin-page');
        $this->record('pmv_off', 'pmv-twin-page', 99999990);
        $this->record('pmv_off', 'pmv-gone-page', 99999991);
        $oldSection = $this->menuRow(0, 'PMV Section', null);
        $this->record('pmv_off', 'section:PMV Section', $oldSection);
        DB::table('admin_menu')->where('id', $oldSection)->delete();
        $this->menuRow(0, 'PMV Section', null);
        $okId = $this->menuRow(0, 'Fine', 'pmv-fine-page');
        $this->record('pmv_off', 'pmv-fine-page', $okId);
        $before = DB::table('feature_panel_rows')->where('feature_slug', 'pmv_off')->orderBy('ref_key')->get(['ref_key', 'ref_id'])->pluck('ref_id', 'ref_key')->all();
        $migration = require base_path('database/migrations/2026_11_23_100000_rebind_the_menu_records_to_the_rows_of_their_pages.php');

        $migration->up();
        $after = DB::table('feature_panel_rows')->where('feature_slug', 'pmv_off')->orderBy('ref_key')->get(['ref_key', 'ref_id'])->pluck('ref_id', 'ref_key')->all();
        $migration->up();
        $again = DB::table('feature_panel_rows')->where('feature_slug', 'pmv_off')->orderBy('ref_key')->get(['ref_key', 'ref_id'])->pluck('ref_id', 'ref_key')->all();

        $expected = $before;
        $expected['pmv-moved-page'] = $now;
        $this->assertEquals($expected, $after, 'only the page that moved changed');
        $this->assertEquals($after, $again, 'a second run changes nothing');
        $this->assertSame($old, (int) $before['pmv-moved-page']);
    }}
