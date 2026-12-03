<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The UID is drawn when an account is created, so the people who existed before this add-on was installed have none. This gives each of
 * them one (the same draw a new account gets), in batches, through the query builder so no model event overwrites anyone else.
 * A person who already has a UID is never touched, so running it again changes nothing. The unique index users_uid_unique is the final
 * arbiter: a number taken between the draw and the update is drawn again. The draw is written out here (a free 7-digit number, 8 digits when
 * the short range is dense; never someone's id, never a special id already sold or listed): a migration runs with nothing but the database.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('users') || ! Schema::hasColumn('users', 'uid')) {
            return;
        }

        DB::table('users')
            ->where(fn ($q) => $q->whereNull('uid')->orWhere('uid', ''))
            ->orderBy('id')
            ->chunkById(500, function ($people): void {
                foreach ($people as $person) {
                    $this->give((int) $person->id);
                }
            });
    }

    private function give(int $id): void
    {
        for ($try = 0; $try < 5; $try++) {
            try {
                DB::table('users')
                    ->where('id', $id)
                    ->where(fn ($q) => $q->whereNull('uid')->orWhere('uid', ''))
                    ->update(['uid' => $this->draw()]);

                return;
            } catch (QueryException $e) {
                if (($e->errorInfo[1] ?? null) !== 1062) {
                    throw $e;
                }
            }
        }

        throw new \RuntimeException("unable to give user {$id} a unique UID");
    }

    private function draw(): string
    {
        return $this->free(1000000, 9999999) ?? $this->free(10000000, 99999999) ?? throw new \RuntimeException('unable to allocate a unique UID');
    }

    private function free(int $min, int $max): ?string
    {
        for ($i = 0; $i < 25; $i++) {
            $uid = (string) random_int($min, $max);

            $taken = DB::table('users')->where('uid', $uid)->exists()
                || DB::table('users')->where('id', (int) $uid)->exists()
                || (Schema::hasTable('wares') && DB::table('wares')->where('type', 25)->where('value', $uid)->exists());

            if (! $taken) {
                return $uid;
            }
        }

        return null;
    }

    public function down(): void
    {
        // nothing to undo: the column holds the people's numbers
    }
};
