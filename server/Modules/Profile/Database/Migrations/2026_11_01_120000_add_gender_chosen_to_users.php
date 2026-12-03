<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Whether the person has named the gender: a new account starts with the default gender (male), so the value alone cannot tell "chosen at
 * sign-up" from "never asked". The sign-up call that names a gender raises this mark, and only then is the gender locked. Every account
 * that exists when this runs keeps its gender locked (as before), except the ones still waiting at the sign-up screen (is_first_login).
 * A server that already has the column keeps it and its marks; running this again changes nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('users', 'gender_chosen')) {
            return;
        }
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('gender_chosen')->default(0);
        });
        DB::table('users')->where(fn ($q) => $q->where('is_first_login', 0)->orWhereNull('is_first_login'))->update(['gender_chosen' => 1]);
    }

    public function down(): void
    {
        // nothing to undo: the column holds who has chosen
    }
};
