<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The ledger of the rewards the reward engine gave: one row per item actually given, never one for a skip. `ledger_key` is the name of the
     * payment (the paying feature's claim) and is UNIQUE, so a payment asked twice, or by twenty workers at once, is given once; items given
     * without a name leave it NULL (MySQL lets a unique index hold any number of NULLs). There is no foreign key on user_id on purpose: this is a
     * history, it stays when the account goes. cost_coins is what the prize cost in coins when it was given (0: the item has no value in coins) and rate_n the exchange rate then (NULL: the platform had none), so a
     * report prices a prize as it was and not as it is today. granted_at and revoked_at are datetime on purpose: the first NOT NULL timestamp of a table is
     * given an automatic ON UPDATE by MariaDB.
     */
    public function up(): void
    {
        if (Schema::hasTable('reward_grants')) {
            return;
        }

        Schema::create('reward_grants', function (Blueprint $table) {
            $table->id();
            $table->string('surface', 48);
            $table->string('kind', 32);
            $table->unsignedBigInteger('user_id');
            $table->string('target', 64);
            $table->unsignedInteger('duration_days')->nullable();
            $table->string('ledger_key', 120)->nullable();
            $table->string('origin', 64);
            $table->json('payload')->nullable();
            $table->unsignedBigInteger('cost_coins')->nullable()->default(0);
            $table->decimal('rate_n', 20, 6)->nullable();
            $table->dateTime('granted_at');
            $table->dateTime('revoked_at')->nullable();
            $table->unique('ledger_key', 'reward_grants_ledger_key_unique');
            $table->index(['user_id', 'granted_at'], 'reward_grants_user_granted_index');
            $table->index(['surface', 'kind'], 'reward_grants_surface_kind_index');
            $table->index(['user_id', 'origin'], 'reward_grants_user_origin_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reward_grants');
    }
};
