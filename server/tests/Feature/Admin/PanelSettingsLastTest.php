<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Features\PanelMenuGate;
use App\Features\PanelSettingsLast;
use App\Features\PanelSlotsApplier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The owner's rule (2026-11-05): in every section of the sidebar the settings page is the last item; several settings pages stay together at the
 * end in their order; what the owner arranged in Menu Order is never moved. The base names no feature: "setting" in the title or the uri says it.
 */
final class PanelSettingsLastTest extends TestCase
{
    use DatabaseTransactions;

    private function row(int $parent, string $title, ?string $uri, int $order, int $arranged = 0): int
    {
        return (int) DB::table('admin_menu')->insertGetId(['parent_id' => $parent, 'order' => $order, 'title' => $title, 'icon' => 'fa-bars', 'uri' => $uri, 'arranged' => $arranged, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return list<string> the titles of a section, in the order the sidebar draws them */
    private function titles(int $section): array
    {
        return DB::table('admin_menu')->where('parent_id', $section)->orderBy('order')->orderBy('id')->pluck('title')->all();
    }

    private function sync(): void
    {
        Artisan::call('appgo:sync-menu-order', ['--apply' => true]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasColumn('admin_menu', 'arranged')) {
            $this->markTestSkipped('admin_menu.arranged is missing: migrate the test database.');
        }
    }

    public function test_the_sync_puts_the_settings_pages_of_a_section_last_and_keeps_their_order(): void
    {
        $s = $this->row(0, 'QA Section', null, 90);
        $this->row($s, 'QA Box Settings', 'qa-box-settings', 1);
        $this->row($s, 'QA Boxes', 'qa-boxes', 2);
        $this->row($s, 'QA Levels', 'qa-levels', 3);
        $this->row($s, 'QA Work', 'settings?tab=workSettings', 4);   // the uri says it, the title does not
        $this->row($s, 'QA Reports', 'qa-reports', 5);

        $this->sync();

        $this->assertSame(['QA Boxes', 'QA Levels', 'QA Reports', 'QA Box Settings', 'QA Work'], $this->titles($s));
    }

    public function test_a_section_that_already_ends_with_its_settings_is_left_alone(): void
    {
        $s = $this->row(0, 'QA Section', null, 90);
        $a = $this->row($s, 'QA A', 'qa-a', 10);
        $b = $this->row($s, 'QA Settings', 'qa-settings', 20);

        $this->sync();

        $this->assertSame([10, 20], [(int) DB::table('admin_menu')->where('id', $a)->value('order'), (int) DB::table('admin_menu')->where('id', $b)->value('order')]);
    }

    public function test_the_section_called_settings_keeps_its_own_order(): void
    {
        $settings = DB::table('admin_menu')->where('title', 'Settings')->whereNull('uri')->where('parent_id', 0)->value('id');
        if (! $settings) {
            $this->markTestSkipped('the test database has no Settings section');
        }
        $order = DB::table('admin_menu')->where('parent_id', $settings)->orderBy('order')->pluck('id', 'title')->all();
        PanelSettingsLast::apply();
        $this->assertSame($order, DB::table('admin_menu')->where('parent_id', $settings)->orderBy('order')->pluck('id', 'title')->all());
    }

    public function test_a_row_the_owner_arranged_is_never_moved(): void
    {
        $s = $this->row(0, 'QA Section', null, 90);
        $this->row($s, 'QA Settings', 'qa-settings', 1);
        $mine = $this->row($s, 'QA Mine', 'qa-mine', 2, 1);   // arranged: his place
        $this->row($s, 'QA Page', 'qa-page', 3);

        $this->sync();

        $this->assertSame(2, (int) DB::table('admin_menu')->where('id', $mine)->value('order'));
        $this->assertSame(['QA Page', 'QA Mine', 'QA Settings'], $this->titles($s), 'the two rows he did not arrange take the places 1 and 3 around his one: page first, settings last');
    }

    public function test_the_check_without_apply_reports_the_section_and_writes_nothing(): void
    {
        $s = $this->row(0, 'QA Section', null, 90);
        $this->row($s, 'QA Settings', 'qa-settings', 1);
        $this->row($s, 'QA Page', 'qa-page', 2);

        $code = Artisan::call('appgo:sync-menu-order');

        $this->assertSame(2, $code);
        $this->assertStringContainsString('QA Section', Artisan::output());
        $this->assertSame(['QA Settings', 'QA Page'], $this->titles($s));
    }

    public function test_a_feature_that_plants_its_settings_first_still_ends_the_section_with_them(): void
    {
        $manifest = ['contract' => '2.1', 'slug' => 'pslast', 'kind' => 'feature', 'version' => '1.0.0', 'slots' => ['panel_menu' => [[
            'title' => 'PS Last', 'icon' => 'fa-flask',
            'children' => [['title' => 'PS Last Settings', 'uri' => 'pslast/settings'], ['title' => 'PS Last Items', 'uri' => 'pslast/items'], ['title' => 'PS Last Reports', 'uri' => 'pslast/reports']],
        ]]]];

        (new PanelSlotsApplier())->apply($manifest, 'pslast');
        PanelMenuGate::forget();

        $section = (int) DB::table('admin_menu')->where('parent_id', 0)->where('title', 'PS Last')->value('id');
        $this->assertSame(['PS Last Items', 'PS Last Reports', 'PS Last Settings'], $this->titles($section));
    }

    /** the real menu of this install: the base and the rows of every feature, open or not */
    #[\PHPUnit\Framework\Attributes\Group('monorepo')]
    public function test_every_section_of_the_real_menu_ends_with_its_settings(): void
    {
        $planted = [];
        foreach (PanelMenuGate::manifests(base_path('Modules')) as $manifest) {
            if (empty($manifest['slots']['panel_menu']) || ! is_string($manifest['slug'] ?? null)) {
                continue;
            }
            try {
                (new PanelSlotsApplier())->apply($manifest, $manifest['slug']);
                $planted[] = $manifest['slug'];
            } catch (\Throwable $e) {
                // a feature the registry refuses on this database plants nothing: the rule is about the rows that are there
            }
        }
        $this->sync();

        $bad = [];
        foreach (DB::table('admin_menu')->where('parent_id', 0)->whereNull('uri')->get(['id', 'title']) as $section) {
            if (PanelSettingsLast::isSettings((string) $section->title, null)) {
                continue;
            }
            $rows = DB::table('admin_menu')->where('parent_id', $section->id)->where('arranged', 0)->orderBy('order')->orderBy('id')->get(['title', 'uri']);
            $seenSettings = false;
            foreach ($rows as $r) {
                $is = PanelSettingsLast::isSettings((string) $r->title, (string) $r->uri);
                if ($seenSettings && ! $is) {
                    $bad[] = $section->title . ': ' . $r->title . ' is after a settings page';
                }
                $seenSettings = $seenSettings || $is;
            }
        }
        $this->assertNotEmpty($planted, 'no feature planted a row: the test saw nothing');
        $this->assertSame([], $bad);
        $this->assertSame([], PanelSettingsLast::plan());
    }
}
