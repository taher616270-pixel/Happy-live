<?php

namespace Modules\Profile\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Drops the tables no build reads or writes any more, by hand, never from a deploy or a migrate (the owner's rule: a client's data is
 * not dropped without his go-ahead). It prints the row count of every table it would drop and drops nothing unless --force is given,
 * and --force asks for a typed confirmation that a dump of those tables exists.
 *
 *   profile_user_likes    who liked whom        (the like screen; the app never calls profile/liked)
 *   profile_user_ignores  who ignored whom      (profile/ignored)
 *
 * Run on a client's database only with the owner's go-ahead and through DevOps, after a dump of the tables. --restore puts the empty
 * tables back with the structure they had.
 */
class DropDeadTables extends Command
{
    protected $signature = 'appgo:drop-dead-tables
        {--force : really drop (without it only the row counts are printed)}
        {--restore : recreate the empty tables instead of dropping}';

    protected $description = 'Drop the dead like / ignore tables of the old get-to-know-people tab, by hand and after a dump (prints counts without --force)';

    private const TABLES = ['profile_user_likes', 'profile_user_ignores'];

    public function handle(): int
    {
        if ($this->option('restore')) {
            $this->restore();
            $this->info('the two empty tables are back');

            return self::SUCCESS;
        }

        foreach (self::TABLES as $table) {
            $this->line(sprintf('%-24s %s', $table, Schema::hasTable($table) ? \Illuminate\Support\Facades\DB::table($table)->count() . ' rows' : 'not there'));
        }
        if (! $this->option('force')) {
            $this->warn('nothing dropped: run with --force after a dump of these tables and the owner\'s go-ahead');

            return self::SUCCESS;
        }
        if ($this->ask('Type DUMPED to confirm a dump of these tables exists') !== 'DUMPED') {
            $this->error('not confirmed: nothing dropped');

            return self::FAILURE;
        }
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }
        $this->info('dropped');

        return self::SUCCESS;
    }

    private function restore(): void
    {
        if (! Schema::hasTable('profile_user_likes')) {
            Schema::create('profile_user_likes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
                $table->foreignId('liked_user_id')->constrained('users')->onDelete('cascade');
                $table->integer('status')->default(0);
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('profile_user_ignores')) {
            Schema::create('profile_user_ignores', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
                $table->foreignId('ignore_user_id')->constrained('users')->onDelete('cascade');
                $table->integer('status')->default(0);
                $table->timestamps();
            });
        }
    }
}
