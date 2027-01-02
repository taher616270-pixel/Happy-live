<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The unit target's COUNTER and the rows it
 * pays. An earlier migration added the policy and the app-wide switch; nothing there read a
 * diamond or moved a dollar. This is where both happen.
 *
 * TWO TABLES AND ONE COLUMN.
 *
 * unit_target_counters is the open lifetime counter of the unit system: one
 * row per host, no periods at all. Every diamond the host receives raises it,
 * and it is only ever zeroed by a switch of the target system.
 *
 * unit_target_payouts is the payout record. It is NOT where the money moves -
 * that is user_sallaries, through UserEarningsObserver, exactly as the tiered
 * system pays - it is the record of WHICH POLICY VERSION priced each unit and
 * WHICH salary row carries the dollars, so a payout can be argued about and
 * reversed years later without re-deriving anything.
 *
 * SIGNED RUNNING TOTALS, DELIBERATELY. counted_diamonds and consumed_diamonds
 * are BIGINT SIGNED although neither should ever be negative. An unsigned
 * column answers a bookkeeping mistake with MySQL 1264 on every retry forever
 * (see the salary sweep's own note about exactly that); a signed column answers
 * it with a negative number an operator can read and a report can flag.
 *
 * NEXT_SEQUENCE ONLY EVER RISES. unit_sequence is handed out from it under the
 * counter's row lock, and a reversal does NOT give a sequence back. That is
 * what makes UNIQUE (user_id, epoch, unit_sequence) a real guarantee rather
 * than a hopeful one: two writers that both believe they are paying unit 7 can
 * never both insert, in any interleaving, on any isolation level.
 *
 * EPOCH, NOT A TIMESTAMP. A switch to the unit system resets the count, and
 * "nothing before the switch counts" has to survive a job that was queued
 * before the flip and runs after it. Comparing clocks makes that a question
 * about skew and about which clock; the epoch is the id of the
 * unit_target_system_changes row that opened the count, so a stale job carries
 * a number that simply does not match and is dropped.
 *
 * NO CHECK CONSTRAINTS, for the reason the policy's migration states: the databases are a MySQL 5.7/8 and MariaDB mix and 5.7 parses and ignores
 * them.
 */
return new class extends Migration
{
    private const BD_EVENT_INDEX = 'uq_bd_agency_host_sallaries_event_key';

    public function up(): void
    {
        if (! Schema::hasTable('unit_target_counters')) {
            Schema::create('unit_target_counters', function (Blueprint $table) {
                $table->bigIncrements('id');
                // One counter per host. Not per (host, agency): the rule is a lifetime counter per host, so a host who moves agency
                // carries the remainder with him and loses nothing.
                //
                // WHAT THAT COSTS THE OLD AGENCY, AND THE RULE. A host who leaves agency A carrying 7000 of a
                // 10000 unit completes it at agency B, and B takes the whole
                // agency share of a unit that was nine tenths earned at A; A
                // gets nothing for it. Raised as a decision rather than fixed,
                // because the two alternatives are worse: splitting the unit
                // means paying for part of a unit, which the whole system is
                // defined not to do, and a per-(host, agency) counter means the
                // carry is LOST on every transfer, which breaks the rule that
                // matters most. The rule: "7000 with the old agency, 3000 with
                // the new one - the unit completes and the new agent takes his
                // share; the difference is tiny." Leave it as it is.
                $table->unsignedBigInteger('user_id')->unique('uq_unit_target_counters_user');
                // unit_target_system_changes.id of the switch that opened this
                // count. 0 when the unit system is live without a recorded
                // switch (a seeded install).
                $table->unsignedBigInteger('epoch')->default(0);
                // Diamonds counted since the epoch opened, and the part of them
                // already turned into paid units. The difference is the
                // remainder carried toward the next unit.
                $table->bigInteger('counted_diamonds')->default(0);
                $table->bigInteger('consumed_diamonds')->default(0);
                $table->unsignedBigInteger('units_paid')->default(0);
                // The ordinal the NEXT unit will be paid under. Monotonic.
                $table->unsignedBigInteger('next_sequence')->default(1);
                $table->dateTime('opened_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('unit_target_payouts')) {
            Schema::create('unit_target_payouts', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('user_id');
                // The host's agency at the instant the unit completed - the one
                // whose percentage was paid. Never re-read from users later.
                $table->unsignedBigInteger('agency_id')->default(0);
                $table->unsignedBigInteger('epoch')->default(0);
                // The ordinal of the FIRST unit this row pays.
                $table->unsignedBigInteger('unit_sequence');
                // One gift can complete several units at once. They are one row
                // with a count, not a loop: unit_diamonds is only bounded below
                // (> 0), so a loop over floor(remainder / unit_diamonds) is
                // unbounded work inside a money transaction.
                $table->unsignedBigInteger('units_count')->default(1);
                // How many of those units have since been reversed.
                $table->unsignedBigInteger('reversed_units')->default(0);
                // THE PRICE, PERSISTED. The version id plus a snapshot of every
                // figure taken from it, so a later version cannot restate this.
                $table->unsignedBigInteger('unit_target_policy_id');
                $table->unsignedBigInteger('unit_diamonds');
                $table->decimal('unit_amount', 20, 4);
                $table->decimal('agency_unit_amount', 20, 4);
                $table->decimal('bd_unit_amount', 20, 4);
                // The user_sallaries row the dollars were added to - the row a
                // reversal must subtract them from again, which is never
                // "this month's row".  int unsigned: user_sallaries.id is int.
                $table->unsignedInteger('user_sallary_id')->nullable();
                // What made the counter cross. Carried so a payout can be
                // traced back to the diamonds that caused it.
                $table->string('source_type', 32)->nullable();
                $table->unsignedBigInteger('source_id')->nullable();
                $table->dateTime('reversed_at')->nullable();
                $table->string('reversal_source_type', 32)->nullable();
                $table->unsignedBigInteger('reversal_source_id')->nullable();
                $table->timestamps();

                // The idempotency key. See the class comment: next_sequence
                // never goes backwards, so this cannot collide with a reversed
                // unit's ordinal either.
                $table->unique(['user_id', 'epoch', 'unit_sequence'], 'uq_unit_target_payouts_sequence');
                // The reversal's read: the newest live payout of a host, and
                // the payouts hanging off one salary row.
                $table->index(['user_id', 'epoch', 'id'], 'idx_unit_target_payouts_user_epoch');
                $table->index('user_sallary_id', 'idx_unit_target_payouts_salary_row');
            });
        }

        // WHY THIS COLUMN EXISTS. BdAgencyHostEarningsService::shouldSkipInsert()
        // drops a new BD line whenever the last line of the same (user, agency,
        // month) carries the same amount - a heuristic against an idempotent
        // re-write of an unchanged salary row. Under the unit system every unit
        // pays the BD exactly the same figure by construction, so the second
        // unit of a month would be swallowed whole. The unit path passes an
        // event key instead and is deduplicated on THAT; the tiered path passes
        // nothing and keeps the heuristic, bit for bit.
        if (Schema::hasTable('bd_agency_host_sallaries') && ! Schema::hasColumn('bd_agency_host_sallaries', 'event_key')) {
            Schema::table('bd_agency_host_sallaries', function (Blueprint $table) {
                $table->string('event_key', 191)->nullable()->after('salary');
            });
        }

        if (Schema::hasTable('bd_agency_host_sallaries') && ! $this->indexExists('bd_agency_host_sallaries', self::BD_EVENT_INDEX)) {
            // NULL repeats freely under a UNIQUE index, so every tiered line
            // (which carries no key) is unaffected.
            Schema::table('bd_agency_host_sallaries', function (Blueprint $table) {
                $table->unique('event_key', self::BD_EVENT_INDEX);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('bd_agency_host_sallaries') && $this->indexExists('bd_agency_host_sallaries', self::BD_EVENT_INDEX)) {
            Schema::table('bd_agency_host_sallaries', function (Blueprint $table) {
                $table->dropUnique(self::BD_EVENT_INDEX);
            });
        }

        if (Schema::hasTable('bd_agency_host_sallaries') && Schema::hasColumn('bd_agency_host_sallaries', 'event_key')) {
            Schema::table('bd_agency_host_sallaries', function (Blueprint $table) {
                $table->dropColumn('event_key');
            });
        }

        Schema::dropIfExists('unit_target_payouts');
        Schema::dropIfExists('unit_target_counters');
    }

    private function indexExists(string $table, string $index): bool
    {
        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', $table)
            ->where('index_name', $index)
            ->exists();
    }
};
