<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class DropChatBlocksMigrationTest extends TestCase
{
    private const A = 910001;
    private const B = 910002;
    private const C = 910003;
    private const D = 910004;

    private bool $madeSocialBlocks = false;

    /** The copy table of a database migrated in order exists before the test: it is put back as it was found. */
    private ?string $backupDdl = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->backupDdl = Schema::hasTable('f_chat__blocks_deleted_backup') ? (string) (((array) DB::selectOne('SHOW CREATE TABLE f_chat__blocks_deleted_backup'))['Create Table'] ?? '') : null;
        $this->madeSocialBlocks = ! Schema::hasTable('social_blocks');
        if ($this->madeSocialBlocks) {
            Schema::create('social_blocks', function ($table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('from_uid');
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamps();
                $table->unique(['user_id', 'from_uid']);
            });
        }
        Schema::dropIfExists('chat_blocks');
        Schema::dropIfExists('f_chat__blocks_deleted_backup');
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('chat_blocks');
        Schema::dropIfExists('f_chat__blocks_deleted_backup');
        if ($this->backupDdl) {
            DB::statement($this->backupDdl);
        }
        if ($this->madeSocialBlocks) {
            Schema::dropIfExists('social_blocks');
        } else {
            DB::table('social_blocks')->whereIn('user_id', [self::A, self::B, self::C, self::D])->delete();
        }
        parent::tearDown();
    }

    private function migration(string $name): object
    {
        return require module_path('Chat', "Database/Migrations/{$name}.php");
    }

    private function chatTableWith(array $rows): void
    {
        $this->migration('2026_10_25_100000_create_chat_blocks_table')->up();
        foreach ($rows as $row) {
            DB::table('chat_blocks')->insert($row + ['status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function test_the_blocks_the_profile_does_not_hold_are_given_to_it_a_copy_is_kept_and_the_table_goes(): void
    {
        $this->chatTableWith([
            ['user_id' => self::A, 'from_uid' => self::B],
            ['user_id' => self::A, 'from_uid' => self::C],
            ['user_id' => self::C, 'from_uid' => self::D, 'status' => 2],
            ['user_id' => self::D, 'from_uid' => self::D],
        ]);
        DB::table('social_blocks')->insert(['user_id' => self::A, 'from_uid' => self::C, 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->migration('2026_11_14_000400_drop_the_chat_blocks_table')->up();

        $on = DB::table('social_blocks')->whereIn('user_id', [self::A, self::C, self::D])->where('status', 1)->orderBy('user_id')->orderBy('from_uid')
            ->get(['user_id', 'from_uid'])->map(fn ($r) => [(int) $r->user_id, (int) $r->from_uid])->all();
        $this->assertSame([[self::A, self::B], [self::A, self::C]], $on, 'a block of the chat is given to the profile, a pair held OFF is turned ON, an OFF row and a self-block are not copied');
        $this->assertFalse(Schema::hasTable('chat_blocks'));
        $this->assertSame(4, DB::table('f_chat__blocks_deleted_backup')->count(), 'every row of the old table is kept');
    }

    public function test_a_run_cut_after_the_copy_table_was_made_still_keeps_every_row_before_the_drop(): void
    {
        $this->chatTableWith([['user_id' => self::A, 'from_uid' => self::B], ['user_id' => self::A, 'from_uid' => self::C]]);
        DB::statement('CREATE TABLE f_chat__blocks_deleted_backup LIKE chat_blocks');

        $this->migration('2026_11_14_000400_drop_the_chat_blocks_table')->up();

        $this->assertFalse(Schema::hasTable('chat_blocks'));
        $this->assertSame(2, DB::table('f_chat__blocks_deleted_backup')->count(), 'the empty copy left by the cut run was filled before the table went');
    }

    public function test_a_second_run_changes_nothing(): void
    {
        $this->chatTableWith([['user_id' => self::A, 'from_uid' => self::B]]);
        $m = $this->migration('2026_11_14_000400_drop_the_chat_blocks_table');
        $m->up();
        $m->up();

        $this->assertSame(1, DB::table('social_blocks')->where('user_id', self::A)->where('from_uid', self::B)->count());
        $this->assertSame(1, DB::table('f_chat__blocks_deleted_backup')->count());
    }

    public function test_with_no_profile_table_the_chat_table_stays(): void
    {
        $this->chatTableWith([['user_id' => self::A, 'from_uid' => self::B]]);
        Schema::rename('social_blocks', 'social_blocks_parked_by_test');
        try {
            $this->migration('2026_11_14_000400_drop_the_chat_blocks_table')->up();
        } finally {
            Schema::rename('social_blocks_parked_by_test', 'social_blocks');
        }

        $this->assertTrue(Schema::hasTable('chat_blocks'));
        $this->assertSame(1, DB::table('chat_blocks')->count());
        $this->assertFalse(Schema::hasTable('f_chat__blocks_deleted_backup'));
    }

    public function test_down_brings_the_table_back_with_its_rows(): void
    {
        $this->chatTableWith([['user_id' => self::A, 'from_uid' => self::B]]);
        $m = $this->migration('2026_11_14_000400_drop_the_chat_blocks_table');
        $m->up();
        $m->down();

        $this->assertSame(1, DB::table('chat_blocks')->where('user_id', self::A)->where('from_uid', self::B)->count());
        $this->assertSame(1, DB::table('social_blocks')->where('user_id', self::A)->where('from_uid', self::B)->count(), 'a rollback never lifts a block');
    }
}
