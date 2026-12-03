<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The nickname repeated the name, so it is gone: the name is the one thing a person is called.
 * A user with no name takes the nickname as the name first, once, so nobody ends up unnamed; the rest of the nicknames go with the column.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'nickname')) {
            return;
        }

        // in steps by id, the ids just read are the ones written: a range lock over the users table would stop sign-ups
        $lastId = 0;
        do {
            $rows = DB::table('users')->where('id', '>', $lastId)->whereNotNull('nickname')->where('nickname', '!=', '')
                ->where(fn ($q) => $q->whereNull('name')->orWhere('name', ''))
                ->orderBy('id')->limit(1000)->get(['id', 'nickname']);
            foreach ($rows as $row) {
                DB::table('users')->where('id', $row->id)->where(fn ($q) => $q->whereNull('name')->orWhere('name', ''))->update(['name' => $row->nickname]);
                $lastId = (int) $row->id;
            }
        } while ($rows->count() === 1000);

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('nickname');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('users', 'nickname')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('nickname', 100)->nullable();
            });
        }
    }
};
