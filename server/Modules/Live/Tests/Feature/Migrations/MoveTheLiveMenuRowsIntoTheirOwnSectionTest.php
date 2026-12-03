<?php

namespace Modules\Live\Tests\Feature\Migrations;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * A server that is installed has the Live pages (live-rooms, live-reports) inside the shared "Rooms & Live" section. The migration moves them,
 * by uri, into the section of Live ("Live Broadcast"), after copying them, and can run again without harm.
 */
class MoveTheLiveMenuRowsIntoTheirOwnSectionTest extends TestCase
{
    private const BACKUP = 'admin_menu_backup_live_20261110';

    private const LEAVES = ['live-rooms', 'live-reports'];

    /** @var list<array<string, mixed>> */
    private array $saved = [];

    private int $old = 0;

    protected function setUp(): void
    {
        parent::setUp();
        // the rows this test lays down are the only ones: whatever the test database holds of them is kept aside and put back
        $this->saved = DB::table('admin_menu')->where(fn ($q) => $q->whereIn('uri', self::LEAVES)->orWhere(fn ($q2) => $q2->where('parent_id', 0)->where('title', 'Live Broadcast')->whereNull('uri')))->get()->map(fn ($r) => (array) $r)->all();
        $this->wipe();
        if (Schema::hasTable(self::BACKUP)) {
            DB::table(self::BACKUP)->delete();
        }

        $this->old = (int) DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 900, 'title' => 'Rooms & Live', 'icon' => 'fa-microphone', 'uri' => null, 'created_at' => now(), 'updated_at' => now()]);
        foreach (self::LEAVES as $i => $uri) {
            DB::table('admin_menu')->insert(['parent_id' => $this->old, 'order' => $i + 1, 'title' => $uri, 'icon' => 'fa-bars', 'uri' => $uri, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    protected function tearDown(): void
    {
        $this->wipe();
        DB::table('admin_menu')->where('parent_id', $this->old)->delete();
        DB::table('admin_menu')->where('id', $this->old)->delete();
        DB::table('admin_menu')->where('title', 'Rooms & Live')->where('order', 900)->delete();
        foreach ($this->saved as $row) {
            DB::table('admin_menu')->insert($row);
        }
        if (Schema::hasTable(self::BACKUP)) {
            DB::table(self::BACKUP)->delete();
        }
        parent::tearDown();
    }

    private function wipe(): void
    {
        $ids = DB::table('admin_menu')->where(fn ($q) => $q->whereIn('uri', self::LEAVES)->orWhere(fn ($q2) => $q2->where('parent_id', 0)->where('title', 'Live Broadcast')->whereNull('uri')))->pluck('id');
        DB::table('feature_panel_rows')->where('feature_slug', 'live')->where('kind', 'menu')->where('ref_key', 'section:Live Broadcast')->delete();
        DB::table('admin_menu')->whereIn('id', $ids)->delete();
    }

    private function migration(): object
    {
        return require __DIR__ . '/../../../Database/Migrations/2026_11_10_200000_move_the_live_menu_rows_into_their_own_section.php';
    }

    private function sectionOf(string $uri): ?string
    {
        $parent = DB::table('admin_menu')->where('uri', $uri)->value('parent_id');

        return DB::table('admin_menu')->where('id', $parent)->value('title');
    }

    public function test_the_two_rows_move_into_the_live_section_after_a_copy(): void
    {
        foreach (self::LEAVES as $uri) {
            $this->assertSame('Rooms & Live', $this->sectionOf($uri));
        }

        $this->migration()->up();

        foreach (self::LEAVES as $uri) {
            $this->assertSame('Live Broadcast', $this->sectionOf($uri), $uri);
        }
        $this->assertSame(3, DB::table(self::BACKUP)->count(), 'the two rows and the old section, copied before they moved or went');
        $this->assertSame(2, DB::table(self::BACKUP)->where('parent_id', $this->old)->count(), 'the copy keeps where the rows were');
        $this->assertSame(0, DB::table('admin_menu')->where('id', $this->old)->count(), 'the old section had nothing left under it, so it is gone');
        $this->assertSame(1, DB::table('feature_panel_rows')->where(['feature_slug' => 'live', 'kind' => 'menu', 'ref_key' => 'section:Live Broadcast'])->count());
    }

    public function test_it_can_run_again_without_harm(): void
    {
        $this->migration()->up();
        $first = DB::table('admin_menu')->whereIn('uri', self::LEAVES)->orderBy('uri')->get(['id', 'parent_id', 'order'])->all();
        $sections = DB::table('admin_menu')->where('title', 'Live Broadcast')->count();

        $this->migration()->up();

        $this->assertEquals($first, DB::table('admin_menu')->whereIn('uri', self::LEAVES)->orderBy('uri')->get(['id', 'parent_id', 'order'])->all());
        $this->assertSame($sections, DB::table('admin_menu')->where('title', 'Live Broadcast')->count());
        $this->assertSame(3, DB::table(self::BACKUP)->count());
    }

    public function test_the_old_section_stays_when_a_row_of_an_admin_is_still_under_it(): void
    {
        DB::table('admin_menu')->insert(['parent_id' => $this->old, 'order' => 50, 'title' => 'Custom page', 'icon' => 'fa-bars', 'uri' => 'custom-qa-page', 'created_at' => now(), 'updated_at' => now()]);

        $this->migration()->up();

        $this->assertSame(1, DB::table('admin_menu')->where('id', $this->old)->count(), 'a section that holds a row stays');
        $this->assertSame($this->old, (int) DB::table('admin_menu')->where('uri', 'custom-qa-page')->value('parent_id'));
        foreach (self::LEAVES as $uri) {
            $this->assertSame('Live Broadcast', $this->sectionOf($uri), $uri);
        }
    }

    public function test_rows_that_are_not_under_the_old_section_are_left_where_they_are(): void
    {
        $other = (int) DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 901, 'title' => 'Somewhere else', 'icon' => 'fa-bars', 'uri' => null, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_menu')->whereIn('uri', self::LEAVES)->update(['parent_id' => $other]);

        $this->migration()->up();

        foreach (self::LEAVES as $uri) {
            $this->assertSame('Somewhere else', $this->sectionOf($uri), $uri);
        }
        DB::table('admin_menu')->where('id', $other)->delete();
    }

    public function test_a_server_with_no_live_rows_is_left_alone(): void
    {
        DB::table('admin_menu')->whereIn('uri', self::LEAVES)->delete();
        DB::table('admin_menu')->where('id', $this->old)->delete();
        $before = DB::table('admin_menu')->count();

        $this->migration()->up();

        $this->assertSame($before, DB::table('admin_menu')->count());
    }

    public function test_an_existing_live_section_is_used_not_doubled(): void
    {
        $section = (int) DB::table('admin_menu')->insertGetId(['parent_id' => 0, 'order' => 901, 'title' => 'Live Broadcast', 'icon' => 'fa-video-camera', 'uri' => null, 'created_at' => now(), 'updated_at' => now()]);

        $this->migration()->up();

        $this->assertSame(1, DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Live Broadcast')->whereNull('uri')->count());
        $this->assertSame($section, (int) DB::table('admin_menu')->where('uri', 'live-rooms')->value('parent_id'));
    }
}
