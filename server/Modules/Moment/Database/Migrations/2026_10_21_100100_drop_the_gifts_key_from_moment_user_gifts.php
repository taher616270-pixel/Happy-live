<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * moment_user_gifts.gift_id pointed a foreign key at `gifts`, a table of another feature: installing the moments on a server without the
 * gifts failed, and removing a gift deleted its rows under the posts. The column stays (the gifts feature answers for the gift behind the
 * id, `GiftCatalogue::findMany`); only the key goes. Rows are untouched. Safe to run any number of times.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('moment_user_gifts')) {
            return;
        }
        foreach (Schema::getForeignKeys('moment_user_gifts') as $key) {
            if ($key['columns'] === ['gift_id']) {
                Schema::table('moment_user_gifts', fn (Blueprint $t) => $t->dropForeign($key['name']));
            }
        }
    }

    /** Puts the key back when the gifts table is there and no row points at a gift that is gone. */
    public function down(): void
    {
        if (! Schema::hasTable('moment_user_gifts') || ! Schema::hasTable('gifts')) {
            return;
        }
        foreach (Schema::getForeignKeys('moment_user_gifts') as $key) {
            if ($key['columns'] === ['gift_id']) {
                return;
            }
        }
        if (\Illuminate\Support\Facades\DB::table('moment_user_gifts')->whereNotIn('gift_id', \Illuminate\Support\Facades\DB::table('gifts')->select('id'))->exists()) {
            return;
        }
        Schema::table('moment_user_gifts', fn (Blueprint $t) => $t->foreign('gift_id')->references('id')->on('gifts')->onDelete('cascade'));
    }
};
