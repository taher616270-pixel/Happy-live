<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Banners\Support\PlacesRestore;
use Tests\TestCase;

/**
 * Owner decision 2026-11-09: a banner shows in two list pages only. The rows of home_top, home_middle and country become rooms_list (a banner
 * that held several keeps ONE row, the one that lasts longest), discover stays as data, the requests of a country follow their place, and
 * everything that changes is in the backup tables first. DDL commits in MySQL, so nothing here runs in a transaction: tearDown deletes the rows
 * the test made and the backup tables.
 */
final class MoveTheBannerPlacesToTheListPagesTest extends TestCase
{
    private const NAME = '2026_11_09_100000_move_the_banner_places_to_the_two_list_pages';
    private const DISPLAYS_BACKUP = 'home_carousel_displays_backup_20261109';
    private const REQUESTS_BACKUP = 'superadmin_banner_requests_backup_20261109';

    private int $admin;

    private function migration(): object
    {
        return require base_path('Modules/Banners/Database/Migrations/' . self::NAME . '.php');
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable('superadmin_banner_requests')) {
            $this->markTestSkipped('needs the MySQL schema');
        }
        $this->clean();
        // the column is an ENUM on a server the migration has not run on: the test starts from that shape, so a migration that does not change it fails here
        DB::statement("ALTER TABLE `home_carousel_displays` MODIFY `display_type` ENUM('discover','home_top','home_middle','live','country','in_room') NOT NULL");
        $this->admin = (int) DB::table('admin_users')->insertGetId(['email' => 'qa-places-' . uniqid(), 'password' => 'x', 'name' => 'QA places', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        $this->clean();
        DB::statement('ALTER TABLE `home_carousel_displays` MODIFY `display_type` VARCHAR(40) NOT NULL');
        DB::table('admin_users')->where('email', 'like', 'qa-places-%')->delete();
        parent::tearDown();
    }

    private function clean(): void
    {
        $ids = DB::table('home_carousels')->where('img', 'like', 'qa-places-%')->pluck('id');
        DB::table('superadmin_banner_requests')->whereIn('home_carousel_id', $ids)->delete();
        DB::table('home_carousel_displays')->whereIn('home_carousel_id', $ids)->delete();
        DB::table('home_carousels')->whereIn('id', $ids)->delete();
        Schema::dropIfExists(self::DISPLAYS_BACKUP);
        Schema::dropIfExists(self::REQUESTS_BACKUP);
    }

    private function banner(string $name): int
    {
        return (int) DB::table('home_carousels')->insertGetId(['img' => "qa-places-{$name}.webp", 'type' => 'normal', 'input' => 0]);
    }

    private function display(int $banner, string $type, ?string $end, int $status = 1, int $duration = 5): int
    {
        return (int) DB::table('home_carousel_displays')->insertGetId([
            'home_carousel_id' => $banner, 'display_type' => $type, 'end_at' => $end, 'duration' => $duration, 'duration_unit' => 'hours',
            'status' => $status, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function request(int $banner, string $notes): int
    {
        return (int) DB::table('superadmin_banner_requests')->insertGetId([
            'user_id' => $this->admin, 'home_carousel_id' => $banner, 'coins_deducted' => 50, 'status' => 'approved', 'notes' => $notes, 'hours' => 3,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return list<string> */
    private function placesOf(int $banner): array
    {
        return DB::table('home_carousel_displays')->where('home_carousel_id', $banner)->orderBy('display_type')->pluck('display_type')->all();
    }

    public function test_the_three_old_places_become_the_list_place_and_the_longest_one_survives(): void
    {
        $merged = $this->banner('merged');
        $top = $this->display($merged, 'home_top', now()->addDays(2)->format('Y-m-d H:i:s'));
        $country = $this->display($merged, 'country', now()->addDays(9)->format('Y-m-d H:i:s'));
        $middle = $this->display($merged, 'home_middle', now()->addDay()->format('Y-m-d H:i:s'));
        $forever = $this->banner('forever');
        $this->display($forever, 'home_top', now()->addDay()->format('Y-m-d H:i:s'));
        $lifetime = $this->display($forever, 'country', null, 1, 0);
        $single = $this->banner('single');
        $oneTop = $this->display($single, 'home_middle', now()->addDay()->format('Y-m-d H:i:s'));

        $this->migration()->up();

        $this->assertSame(['rooms_list'], $this->placesOf($merged));
        $this->assertSame($country, (int) DB::table('home_carousel_displays')->where('home_carousel_id', $merged)->value('id'), 'the row that ends last is kept');
        $this->assertSame(['rooms_list'], $this->placesOf($forever));
        $this->assertSame($lifetime, (int) DB::table('home_carousel_displays')->where('home_carousel_id', $forever)->value('id'), 'a row with no end beats any end');
        $this->assertSame([$oneTop => 'rooms_list'], DB::table('home_carousel_displays')->where('home_carousel_id', $single)->pluck('display_type', 'id')->all());
        $this->assertEqualsCanonicalizing([$top, $country, $middle, $lifetime, $oneTop], array_merge(
            DB::table(self::DISPLAYS_BACKUP)->where('home_carousel_id', $merged)->pluck('id')->all(),
            DB::table(self::DISPLAYS_BACKUP)->where('home_carousel_id', $forever)->where('display_type', 'country')->pluck('id')->all(),
            DB::table(self::DISPLAYS_BACKUP)->where('home_carousel_id', $single)->pluck('id')->all(),
        ), 'every row that was moved or removed is in the backup, as it was');
        $this->assertSame('home_top', DB::table(self::DISPLAYS_BACKUP)->where('id', $top)->value('display_type'));

        $backup = DB::table(self::DISPLAYS_BACKUP)->where('id', $country)->first();
        $original = DB::table('home_carousel_displays')->where('id', $country)->first();
        $this->assertSame(['country', 5, 'hours', 1], [$backup->display_type, (int) $backup->duration, $backup->duration_unit, (int) $backup->status]);
        $this->assertSame($original->end_at, $backup->end_at, 'the end of the row is in the backup');
        $this->assertSame($original->created_at, $backup->created_at);
        $this->assertStringContainsString('decimal(65,0)', strtolower((string) DB::selectOne('SHOW COLUMNS FROM ' . self::DISPLAYS_BACKUP . " WHERE Field = 'duration'")->Type), 'the duration of the backup is as wide as the original');
    }

    public function test_a_duration_of_zero_is_a_row_with_no_end_even_when_it_has_an_end_date(): void
    {
        $banner = $this->banner('zero');
        $this->display($banner, 'home_top', now()->addDays(30)->format('Y-m-d H:i:s'), 1, 5);
        $zero = $this->display($banner, 'country', now()->addDay()->format('Y-m-d H:i:s'), 1, 0);

        $this->migration()->up();

        $this->assertSame([$zero => 'rooms_list'], DB::table('home_carousel_displays')->where('home_carousel_id', $banner)->pluck('display_type', 'id')->all());
    }

    public function test_the_old_live_place_moves_to_its_own_list_and_never_into_the_other(): void
    {
        $banner = $this->banner('live');
        $live = $this->display($banner, 'live', null, 1, 0);
        $top = $this->display($banner, 'home_top', now()->addDay()->format('Y-m-d H:i:s'));
        $liveOnly = $this->banner('liveonly');
        $only = $this->display($liveOnly, 'live', now()->addDay()->format('Y-m-d H:i:s'));
        $request = $this->request($liveOnly, 'display_live');

        $this->migration()->up();

        $this->assertEquals([$live => 'live_list', $top => 'rooms_list'], DB::table('home_carousel_displays')->where('home_carousel_id', $banner)->pluck('display_type', 'id')->all(), 'a banner of both lists keeps one row in each');
        $this->assertSame('live_list', DB::table('home_carousel_displays')->where('id', $only)->value('display_type'));
        $this->assertSame('display_live_list', DB::table('superadmin_banner_requests')->where('id', $request)->value('notes'));
    }

    public function test_the_rows_are_read_under_a_lock_so_a_decision_cannot_change_them_between_the_read_and_the_move(): void
    {
        $banner = $this->banner('lock');
        $this->display($banner, 'home_top', now()->addDay()->format('Y-m-d H:i:s'));
        $this->display($banner, 'country', now()->addDays(2)->format('Y-m-d H:i:s'));
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = strtolower($query->sql);
        });

        $this->migration()->up();

        $locked = array_filter($queries, fn (string $sql) => str_contains($sql, 'for update') && str_contains($sql, 'home_carousel_displays'));
        $this->assertNotEmpty($locked, 'the rows of a banner are selected FOR UPDATE inside the transaction that moves them');
    }

    public function test_when_the_displays_backup_cannot_hold_every_row_the_migration_stops_before_it_changes_anything(): void
    {
        $banner = $this->banner('half');
        $top = $this->display($banner, 'home_top', now()->addDay()->format('Y-m-d H:i:s'));
        $country = $this->display($banner, 'country', now()->addDays(2)->format('Y-m-d H:i:s'));
        $request = $this->request($banner, 'display_country');
        // a backup table that refuses the rows of one place: INSERT IGNORE then skips them without an error
        DB::statement('CREATE TABLE ' . self::DISPLAYS_BACKUP . " (id BIGINT UNSIGNED PRIMARY KEY, home_carousel_id INT UNSIGNED NOT NULL, display_type VARCHAR(40) NOT NULL, moved_to VARCHAR(40) NULL, end_at TIMESTAMP NULL, duration DECIMAL(65,0) NULL, duration_unit VARCHAR(20) NULL, status TINYINT NULL, created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL, CONSTRAINT qa_no_country CHECK (display_type <> 'country'))");

        try {
            $this->migration()->up();
            $this->fail('the migration went on with a backup that is not complete');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString(self::DISPLAYS_BACKUP, $e->getMessage());
        }

        $this->assertEquals([$top => 'home_top', $country => 'country'], DB::table('home_carousel_displays')->where('home_carousel_id', $banner)->pluck('display_type', 'id')->all(), 'a row that is not in the backup is not moved');
        $this->assertSame('display_country', DB::table('superadmin_banner_requests')->where('id', $request)->value('notes'));
    }

    public function test_when_the_requests_backup_cannot_hold_every_note_the_migration_stops_before_it_changes_anything(): void
    {
        $banner = $this->banner('halfnotes');
        $top = $this->display($banner, 'home_top', now()->addDay()->format('Y-m-d H:i:s'));
        $request = $this->request($banner, 'display_country');
        DB::statement('CREATE TABLE ' . self::REQUESTS_BACKUP . " (id BIGINT UNSIGNED PRIMARY KEY, notes VARCHAR(255) NULL, notes_to VARCHAR(255) NULL, CONSTRAINT qa_no_notes CHECK (notes <> 'display_country'))");

        try {
            $this->migration()->up();
            $this->fail('the migration went on with a backup that is not complete');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString(self::REQUESTS_BACKUP, $e->getMessage());
        }

        $this->assertSame('home_top', DB::table('home_carousel_displays')->where('id', $top)->value('display_type'), 'the rows are not moved either: both backups come first');
        $this->assertSame('display_country', DB::table('superadmin_banner_requests')->where('id', $request)->value('notes'));
    }

    public function test_the_restore_puts_the_rows_and_the_notes_back_from_the_backups_and_touches_nothing_else(): void
    {
        $banner = $this->banner('restore');
        $top = $this->display($banner, 'home_top', now()->addDay()->format('Y-m-d H:i:s'), 1, 4);
        $country = $this->display($banner, 'country', now()->addDays(3)->format('Y-m-d H:i:s'), 1, 7);
        $discover = $this->display($banner, 'discover', null, 1, 0);
        $request = $this->request($banner, 'display_country');
        $later = $this->banner('later');
        $laterRow = $this->display($later, 'home_top', null, 1, 0);
        $before = DB::table('home_carousel_displays')->whereIn('id', [$top, $country])->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
        $this->migration()->up();
        DB::table('home_carousel_displays')->where('id', $laterRow)->update(['duration_unit' => 'days']);
        $this->assertSame(1, DB::table('home_carousel_displays')->where('home_carousel_id', $banner)->where('id', '<>', $discover)->count(), 'the two rows were merged into one');

        $dry = PlacesRestore::run(false);
        $this->assertGreaterThan(0, $dry['displays'] + $dry['inserted']);
        $this->assertSame(1, DB::table('home_carousel_displays')->where('home_carousel_id', $banner)->where('id', '<>', $discover)->count(), 'a dry run changes nothing');

        PlacesRestore::run(true);

        $after = DB::table('home_carousel_displays')->whereIn('id', [$top, $country])->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
        $this->assertEquals($before, $after, 'both rows are back as they were, the removed one too');
        $this->assertSame('display_country', DB::table('superadmin_banner_requests')->where('id', $request)->value('notes'));
        $this->assertSame('rooms_list', DB::table('home_carousel_displays')->where('id', $laterRow)->value('display_type'), 'a row changed after the migration (its unit) is not touched');
        $again = PlacesRestore::run(true);
        $this->assertSame([0, 0, 0], [$again['displays'], $again['inserted'], $again['requests']], 'a second run changes nothing');
        $this->assertTrue(Schema::hasTable(self::DISPLAYS_BACKUP), 'the backups stay');
    }

    public function test_the_restore_does_not_cut_a_time_that_was_paid_for_after_the_migration(): void
    {
        $banner = $this->banner('ext');
        $row = $this->display($banner, 'home_top', now()->addHours(2)->format('Y-m-d H:i:s'));
        $this->migration()->up();
        $later = now()->addDays(30)->format('Y-m-d H:i:s');
        DB::table('home_carousel_displays')->where('id', $row)->update(['end_at' => $later, 'duration' => 720]);

        $done = PlacesRestore::run(true);

        $this->assertSame($later, DB::table('home_carousel_displays')->where('id', $row)->value('end_at'));
        $this->assertSame('rooms_list', DB::table('home_carousel_displays')->where('id', $row)->value('display_type'), 'a row that changed since is left where it is');
        $this->assertSame(1, $done['skipped']);
    }

    public function test_the_restore_does_not_bring_back_rows_that_were_deleted_after_the_migration(): void
    {
        $banner = $this->banner('del');
        $this->display($banner, 'home_top', now()->addDays(2)->format('Y-m-d H:i:s'));
        $this->display($banner, 'country', now()->addDays(9)->format('Y-m-d H:i:s'));
        $this->migration()->up();
        DB::table('home_carousel_displays')->where('home_carousel_id', $banner)->delete();

        $done = PlacesRestore::run(true);

        $this->assertSame(0, DB::table('home_carousel_displays')->where('home_carousel_id', $banner)->count());
        $this->assertSame(2, $done['skipped']);
        $this->assertSame(0, $done['inserted']);
    }

    public function test_the_restore_does_not_bring_back_a_merged_row_when_the_row_it_was_merged_into_changed(): void
    {
        $banner = $this->banner('mergedchanged');
        $top = $this->display($banner, 'home_top', now()->addDays(2)->format('Y-m-d H:i:s'));
        $country = $this->display($banner, 'country', now()->addDays(9)->format('Y-m-d H:i:s'));
        $this->migration()->up();
        DB::table('home_carousel_displays')->where('id', $country)->update(['status' => 0]);

        PlacesRestore::run(true);

        $this->assertNull(DB::table('home_carousel_displays')->where('id', $top)->first(), 'the removed row stays removed');
        $this->assertSame(['rooms_list', 0], [DB::table('home_carousel_displays')->where('id', $country)->value('display_type'), (int) DB::table('home_carousel_displays')->where('id', $country)->value('status')]);
    }

    public function test_the_restore_does_not_switch_on_a_row_the_admin_switched_off_after_the_migration(): void
    {
        $banner = $this->banner('off');
        $row = $this->display($banner, 'live', null, 1, 0);
        $this->migration()->up();
        DB::table('home_carousel_displays')->where('id', $row)->update(['status' => 0]);

        PlacesRestore::run(true);

        $this->assertSame([0, 'live_list'], [(int) DB::table('home_carousel_displays')->where('id', $row)->value('status'), DB::table('home_carousel_displays')->where('id', $row)->value('display_type')]);
    }

    public function test_the_restore_does_not_touch_a_row_moved_to_another_banner_or_a_request_that_changed(): void
    {
        $banner = $this->banner('moved');
        $other = $this->banner('movedto');
        $row = $this->display($banner, 'home_top', now()->addDay()->format('Y-m-d H:i:s'));
        $this->display($other, 'home_top', now()->addDays(5)->format('Y-m-d H:i:s'));
        $request = $this->request($banner, 'display_country');
        $this->migration()->up();
        DB::table('home_carousel_displays')->where('id', $row)->update(['home_carousel_id' => $other]);
        DB::table('superadmin_banner_requests')->where('id', $request)->update(['notes' => 'display_live_list']);

        $done = PlacesRestore::run(true);

        $this->assertSame([$other, 'rooms_list'], [(int) DB::table('home_carousel_displays')->where('id', $row)->value('home_carousel_id'), DB::table('home_carousel_displays')->where('id', $row)->value('display_type')]);
        $this->assertSame('display_live_list', DB::table('superadmin_banner_requests')->where('id', $request)->value('notes'));
        $this->assertSame(2, $done['skipped']);
    }

    public function test_the_restore_leaves_out_the_rows_of_a_banner_that_was_deleted_after_the_migration(): void
    {
        $banner = $this->banner('gone');
        $this->display($banner, 'home_top', now()->addDays(2)->format('Y-m-d H:i:s'));
        $this->display($banner, 'country', now()->addDays(9)->format('Y-m-d H:i:s'));
        $this->migration()->up();
        DB::table('home_carousels')->where('id', $banner)->delete();

        $done = PlacesRestore::run(true);

        $this->assertSame(0, DB::table('home_carousel_displays')->where('home_carousel_id', $banner)->count(), 'nothing is made for a banner that is gone');
        $this->assertSame([0, 2], [$done['inserted'], $done['skipped']]);
    }

    public function test_the_restore_does_not_touch_a_row_that_is_neither_where_it_was_nor_where_the_migration_put_it(): void
    {
        $banner = $this->banner('elsewhere');
        $row = $this->display($banner, 'home_top', now()->addDay()->format('Y-m-d H:i:s'));
        $this->migration()->up();
        DB::table('home_carousel_displays')->where('id', $row)->update(['display_type' => 'qa_elsewhere']);

        $done = PlacesRestore::run(true);

        $this->assertSame('qa_elsewhere', DB::table('home_carousel_displays')->where('id', $row)->value('display_type'), 'a place the admin chose since is left');
        $this->assertSame(1, $done['skipped']);
    }

    public function test_the_restore_does_not_bring_back_a_merged_row_when_the_row_it_was_merged_into_is_gone_even_if_another_banner_has_one_like_it(): void
    {
        $banner = $this->banner('mergedgone');
        $other = $this->banner('mergedother');
        $top = $this->display($banner, 'home_top', now()->addDays(2)->format('Y-m-d H:i:s'));
        $country = $this->display($banner, 'country', now()->addDays(9)->format('Y-m-d H:i:s'));
        $this->display($other, 'home_top', now()->addDays(3)->format('Y-m-d H:i:s'));
        $this->migration()->up();
        DB::table('home_carousel_displays')->where('id', $country)->delete();

        PlacesRestore::run(true);

        $this->assertNull(DB::table('home_carousel_displays')->where('id', $top)->first(), 'the removed row stays removed: the row it was merged into is not here, the row of another banner is not it');
    }

    public function test_the_restore_goes_on_when_an_id_was_taken_by_a_row_of_another_banner(): void
    {
        $banner = $this->banner('reuse');
        $other = $this->banner('reuse2');
        $a = $this->display($banner, 'home_top', now()->addDays(2)->format('Y-m-d H:i:s'));
        $c = $this->display($banner, 'country', now()->addDays(9)->format('Y-m-d H:i:s'));
        $this->migration()->up();
        $gone = $a === (int) DB::table('home_carousel_displays')->where('home_carousel_id', $banner)->value('id') ? $c : $a;
        DB::table('home_carousel_displays')->insert(['id' => $gone, 'home_carousel_id' => $other, 'display_type' => 'rooms_list', 'duration' => 1, 'duration_unit' => 'hours', 'status' => 1, 'end_at' => now()->addHour()->format('Y-m-d H:i:s'), 'created_at' => now(), 'updated_at' => now()]);

        $done = PlacesRestore::run(true);

        $this->assertSame($other, (int) DB::table('home_carousel_displays')->where('id', $gone)->value('home_carousel_id'), 'the row of the other banner is left');
        $this->assertGreaterThanOrEqual(1, $done['skipped']);
    }

    public function test_the_restore_leaves_a_row_made_after_the_migration_alone(): void
    {
        $banner = $this->banner('after');
        $this->display($banner, 'home_top', now()->addDay()->format('Y-m-d H:i:s'));
        $this->migration()->up();
        $fresh = $this->display($banner, 'live_list', null, 1, 0);

        PlacesRestore::run(true);

        $this->assertSame('live_list', DB::table('home_carousel_displays')->where('id', $fresh)->value('display_type'));
    }

    public function test_down_deletes_nothing(): void
    {
        $banner = $this->banner('down');
        $this->display($banner, 'home_top', now()->addDay()->format('Y-m-d H:i:s'));
        $this->migration()->up();
        $rows = DB::table('home_carousel_displays')->where('home_carousel_id', $banner)->count();

        $this->migration()->down();

        $this->assertSame($rows, DB::table('home_carousel_displays')->where('home_carousel_id', $banner)->count());
        $this->assertTrue(Schema::hasTable(self::DISPLAYS_BACKUP));
    }

    public function test_a_switched_off_row_never_beats_a_running_one_and_discover_is_left_alone(): void
    {
        $banner = $this->banner('mixed');
        $off = $this->display($banner, 'country', null, 0, 0);
        $running = $this->display($banner, 'home_top', now()->addDays(2)->format('Y-m-d H:i:s'));
        $discover = $this->display($banner, 'discover', null, 1, 0);
        $allOff = $this->banner('alloff');
        $stays = $this->display($allOff, 'home_top', now()->addDay()->format('Y-m-d H:i:s'), 0);

        $this->migration()->up();

        $this->assertEquals([$discover => 'discover', $running => 'rooms_list'], DB::table('home_carousel_displays')->where('home_carousel_id', $banner)->pluck('display_type', 'id')->all());
        $this->assertSame(0, (int) DB::table('home_carousel_displays')->where('id', $stays)->value('status'), 'a banner that was switched off everywhere is still switched off');
        $this->assertSame('country', DB::table(self::DISPLAYS_BACKUP)->where('id', $off)->value('display_type'));
        $this->assertNull(DB::table(self::DISPLAYS_BACKUP)->where('id', $discover)->first(), 'discover was not touched, so it is not copied');
    }

    public function test_the_requests_of_the_moved_places_follow_them_and_a_second_run_changes_nothing(): void
    {
        $banner = $this->banner('requests');
        $country = $this->request($banner, 'display_country');
        $top = $this->request($banner, 'display_home_top');
        $discover = $this->request($banner, 'display_discover');
        $this->display($banner, 'country', null, 1, 0);

        $this->migration()->up();

        $this->assertSame(['display_rooms_list', 'display_rooms_list', 'display_discover'], [
            DB::table('superadmin_banner_requests')->where('id', $country)->value('notes'),
            DB::table('superadmin_banner_requests')->where('id', $top)->value('notes'),
            DB::table('superadmin_banner_requests')->where('id', $discover)->value('notes'),
        ]);
        $this->assertSame('display_country', DB::table(self::REQUESTS_BACKUP)->where('id', $country)->value('notes'));
        $this->assertSame(2, DB::table(self::REQUESTS_BACKUP)->count());

        $before = [DB::table('home_carousel_displays')->where('home_carousel_id', $banner)->get()->all(), DB::table(self::REQUESTS_BACKUP)->count()];
        $this->migration()->up();
        $this->assertEquals($before, [DB::table('home_carousel_displays')->where('home_carousel_id', $banner)->get()->all(), DB::table(self::REQUESTS_BACKUP)->count()]);
    }

    public function test_a_server_with_nothing_to_move_makes_no_backup_table(): void
    {
        $this->migration()->up();

        $this->assertFalse(Schema::hasTable(self::DISPLAYS_BACKUP));
        $this->assertFalse(Schema::hasTable(self::REQUESTS_BACKUP));
    }
}
