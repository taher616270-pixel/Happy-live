<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Social;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The migration that makes a visitor and a visited profile one row: the doubled pairs are merged (the oldest row stays with the newest
 * stamps, the others are copied whole to the backup table first), a second run changes nothing, down() puts the rows back, and a table
 * with thousands of doubled pairs is merged in a few statements (it used to take five queries and a transaction per pair). The table
 * has no foreign key, so the rows use ids of people that do not exist; DDL ends a transaction, so they are removed by hand.
 */
final class OneVisitRowPerPairMigrationTest extends TestCase
{
    private const INDEX = 'profile_visitors_pair_unique';

    private const BACKUP = 'f_profile__profile_visitors_duplicates_backup';

    private const FROM = 9_100_000;

    private function migration()
    {
        return require base_path('Modules/Profile/Database/Migrations/2026_11_04_100000_one_visit_row_per_pair.php');
    }

    private function withoutTheKey(): void
    {
        if (Schema::hasIndex('profile_visitors', self::INDEX)) {
            Schema::table('profile_visitors', fn ($table) => $table->dropUnique(self::INDEX));
        }
    }

    protected function tearDown(): void
    {
        DB::table('profile_visitors')->where('user_id', '>=', self::FROM)->delete();
        if (Schema::hasTable(self::BACKUP)) {
            DB::table(self::BACKUP)->where('user_id', '>=', self::FROM)->delete();
        }
        if (! Schema::hasIndex('profile_visitors', self::INDEX)) {
            $this->migration()->up();
        }
        parent::tearDown();
    }

    private function row(int $owner, int $visitor, ?string $created, ?string $updated): int
    {
        return (int) DB::table('profile_visitors')->insertGetId(['user_id' => $owner, 'visitor_id' => $visitor, 'created_at' => $created, 'updated_at' => $updated]);
    }

    /** @return array{0:int,1:int,2:int} the three rows of a tripled pair, oldest first */
    private function tripled(int $owner, int $visitor): array
    {
        return [
            $this->row($owner, $visitor, '2026-06-01 10:00:00', '2026-06-02 10:00:00'),
            $this->row($owner, $visitor, '2026-07-01 10:00:00', '2026-07-05 10:00:00'),
            $this->row($owner, $visitor, '2026-06-15 10:00:00', '2026-07-02 10:00:00'),
        ];
    }

    private function pairRows(int $owner, int $visitor): array
    {
        return DB::table('profile_visitors')->where('user_id', $owner)->where('visitor_id', $visitor)->orderBy('id')->get(['id', 'created_at', 'updated_at'])->all();
    }

    public function test_up_keeps_the_oldest_row_with_the_newest_stamps_copies_the_others_whole_and_adds_the_key(): void
    {
        $this->withoutTheKey();
        [$a, $b, $c] = [self::FROM + 1, self::FROM + 2, self::FROM + 3];
        [$r1, $r2, $r3] = $this->tripled($a, $b);
        $n1 = $this->row($a, $c, null, null);
        $n2 = $this->row($a, $c, '2026-06-10 10:00:00', '2026-06-11 10:00:00');
        $this->row($b, $c, '2026-05-01 10:00:00', '2026-05-02 10:00:00');
        $this->row($b, $a, '2026-05-05 10:00:00', '2026-05-06 10:00:00');

        $this->migration()->up();

        $tripled = $this->pairRows($a, $b);
        $this->assertCount(1, $tripled);
        $this->assertSame($r1, (int) $tripled[0]->id, 'the oldest row stays');
        $this->assertSame('2026-07-01 10:00:00', $tripled[0]->created_at, 'with the newest day it counts from');
        $this->assertSame('2026-07-05 10:00:00', $tripled[0]->updated_at, 'and the newest visit');

        $nulls = $this->pairRows($a, $c);
        $this->assertCount(1, $nulls);
        $this->assertSame($n1, (int) $nulls[0]->id);
        $this->assertSame('2026-06-10 10:00:00', $nulls[0]->created_at, 'a row with no stamps takes the stamps of the other');
        $this->assertSame('2026-06-11 10:00:00', $nulls[0]->updated_at);

        $single = $this->pairRows($b, $c);
        $this->assertCount(1, $single);
        $this->assertSame('2026-05-01 10:00:00', $single[0]->created_at, 'a pair with one row is not touched');
        $this->assertCount(1, $this->pairRows($b, $a), 'looking at her and her looking at him are two pairs');

        $copied = DB::table(self::BACKUP)->where('user_id', '>=', self::FROM)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertSame([$r2, $r3, $n2], $copied, 'the rows that went are kept whole');
        $this->assertSame('2026-07-05 10:00:00', DB::table(self::BACKUP)->where('id', $r2)->value('updated_at'));

        $this->assertTrue(Schema::hasIndex('profile_visitors', self::INDEX));
        $this->expectException(UniqueConstraintViolationException::class);
        $this->row($a, $b, '2026-08-01 10:00:00', '2026-08-01 10:00:00');
    }

    public function test_a_second_run_changes_nothing(): void
    {
        $this->withoutTheKey();
        [$a, $b] = [self::FROM + 1, self::FROM + 2];
        $this->tripled($a, $b);
        $this->migration()->up();
        $rows = DB::table('profile_visitors')->where('user_id', '>=', self::FROM)->orderBy('id')->get()->all();
        $copies = DB::table(self::BACKUP)->where('user_id', '>=', self::FROM)->orderBy('id')->get()->all();

        $this->migration()->up();

        $this->assertEquals($rows, DB::table('profile_visitors')->where('user_id', '>=', self::FROM)->orderBy('id')->get()->all());
        $this->assertEquals($copies, DB::table(self::BACKUP)->where('user_id', '>=', self::FROM)->orderBy('id')->get()->all());
    }

    public function test_down_puts_the_rows_back_by_id_and_takes_the_key_and_the_copy_away(): void
    {
        $this->withoutTheKey();
        [$a, $b] = [self::FROM + 1, self::FROM + 2];
        $ids = $this->tripled($a, $b);
        $this->migration()->up();

        $this->migration()->down();

        $this->assertSame($ids, array_map(fn ($row) => (int) $row->id, $this->pairRows($a, $b)), 'the three rows are back under their ids');
        $this->assertFalse(Schema::hasIndex('profile_visitors', self::INDEX));
        $this->assertFalse(Schema::hasTable(self::BACKUP));
    }

    public function test_thousands_of_doubled_pairs_are_merged_in_a_few_statements(): void
    {
        $this->withoutTheKey();
        $pairs = 5100;
        $rows = [];
        for ($i = 1; $i <= $pairs; $i++) {
            foreach (['2026-06-01 10:00:00', '2026-07-01 10:00:00'] as $day) {
                $rows[] = ['user_id' => self::FROM + 1000 + $i, 'visitor_id' => 1, 'created_at' => $day, 'updated_at' => $day];
            }
        }
        foreach (array_chunk($rows, 1000) as $chunk) {
            DB::table('profile_visitors')->insert($chunk);
        }
        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });

        $this->migration()->up();

        $this->assertSame($pairs, DB::table('profile_visitors')->where('user_id', '>', self::FROM + 1000)->count(), 'one row per pair');
        $this->assertSame($pairs, DB::table(self::BACKUP)->where('user_id', '>', self::FROM + 1000)->count());
        $this->assertSame('2026-07-01 10:00:00', DB::table('profile_visitors')->where('user_id', self::FROM + 1001)->value('updated_at'));
        $this->assertLessThan(60, $queries, 'two batches of three statements, not five queries per pair');
    }
}
