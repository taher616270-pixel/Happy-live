<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The effect outbox (App\Support\Outbox): what a request owes AFTER it answered (the levels, the diamonds, the boom, the frame...) is written as ONE row
 * in the request's own transaction, then run by a worker step by step. `effect_outbox` is the work, `effect_outbox_steps` is what is already done: a step
 * row is written in the same transaction as the step's own effect, so a step runs once however many times its work is picked up.
 *
 * New tables only (nothing is altered); safe on MySQL 8 and MariaDB. No foreign key: the rows are pruned by the sweeper, steps first.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('effect_outbox')) {
            Schema::create('effect_outbox', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('kind', 40);
                $table->string('batch_key', 64);
                $table->unsignedBigInteger('subject_id')->nullable();
                $table->string('queue', 40)->default('default');
                $table->text('steps');
                $table->longText('payload');
                $table->string('status', 12)->default('pending');
                $table->unsignedSmallInteger('attempts')->default(0);
                $table->timestamp('next_attempt_at')->nullable();
                $table->timestamp('lease_until')->nullable();
                $table->text('last_error')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->timestamp('done_at')->nullable();

                $table->unique(['kind', 'batch_key'], 'effect_outbox_kind_batch_unique');
                $table->index(['status', 'next_attempt_at'], 'effect_outbox_due_idx');
                $table->index(['status', 'lease_until'], 'effect_outbox_lease_idx');
            });
        }

        if (! Schema::hasTable('effect_outbox_steps')) {
            Schema::create('effect_outbox_steps', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('outbox_id');
                $table->string('step', 40);
                $table->string('status', 12)->default('done');
                $table->timestamp('created_at')->nullable();

                $table->unique(['outbox_id', 'step'], 'effect_outbox_steps_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('effect_outbox_steps');
        Schema::dropIfExists('effect_outbox');
    }
};
