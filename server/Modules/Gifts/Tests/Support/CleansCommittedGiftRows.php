<?php

declare(strict_types=1);

namespace Modules\Gifts\Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * For the gift tests that cannot run inside a rolled-back transaction: they need a REAL top-level commit (that is what fires the
 * after-commit callbacks they test), so every row they write stays in the test database and breaks the tests that run after them
 * (whatever table another test reads).
 *
 * Before the test, the highest id of each table a committed gift send writes to is remembered; after it, exactly the rows above that mark
 * are deleted (the ids this test created, nothing older, no table-wide wipe), and the `settings` keys the test pinned go back to what
 * they were. Laravel calls the two hooks by the trait's name (setUpCleansCommittedGiftRows / tearDownCleansCommittedGiftRows).
 *
 * Safe ONLY while a single phpunit runs on the database: any row someone else writes after the mark is deleted too.
 * CleansCommittedGiftRowsTest pins its behaviour.
 */
trait CleansCommittedGiftRows
{
    /** tells tests/TestCase it need not snapshot the database around a class that uses this trait: the trait puts its own rows back */
    public static function cleansItsOwnCommittedRows(): bool
    {
        return true;
    }

    /** every table a committed gift send (and the jobs/counters it fires) was seen to write to */
    private const COMMITTED_GIFT_TABLES = [
        'all_user_logs', 'coin_log_dispatch_claims', 'gift_logs', 'gifts', 'increase_diamond_dispatch_claims', 'moment',
        'moment_user_gifts', 'monthly_diamond_receives', 'official_messages', 'pk_battles', 'pks', 'profiles', 'reals',
        'real_user_gifts', 'user_coin_logs',
        'user_diamond_logs', 'user_gifts', 'user_settings', 'users', 'users_vips', 'processed_jobs', 'effect_outbox', 'effect_outbox_steps',
    ];

    /** the settings rows these tests pin */
    private const PINNED_SETTING_KEYS = ['close_open_gifts', 'timezone', 'total_gift_price'];

    /** @var array<string,int> */
    private array $committedGiftMarks = [];

    /** @var array<string,string|null> */
    private array $pinnedSettingsBefore = [];

    protected function setUpCleansCommittedGiftRows(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }
        foreach (self::COMMITTED_GIFT_TABLES as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            if (! Schema::hasColumn($table, 'id')) {
                throw new \LogicException("{$table} has no id to cut the test's rows by");
            }
            $this->committedGiftMarks[$table] = (int) DB::table($table)->max('id');
        }
        foreach (self::PINNED_SETTING_KEYS as $key) {
            $this->pinnedSettingsBefore[$key] = DB::table('settings')->where('key', $key)->value('value');
        }
    }

    protected function tearDownCleansCommittedGiftRows(): void
    {
        if ($this->committedGiftMarks === []) {
            return;
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            foreach ($this->committedGiftMarks as $table => $mark) {
                DB::table($table)->where('id', '>', $mark)->delete();
            }
            foreach ($this->pinnedSettingsBefore as $key => $value) {
                $row = DB::table('settings')->where('key', $key);
                $value === null ? $row->delete() : $row->update(['value' => $value]);
            }
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }
    }
}
