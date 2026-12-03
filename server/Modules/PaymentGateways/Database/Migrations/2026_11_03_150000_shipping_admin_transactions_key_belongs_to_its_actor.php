<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An operation key (the form's uuid) used to be unique per leg type across ALL actors, so a second super admin sending the same key was
 * told "already processed" and their charge was skipped. The key now belongs to the actor that debits: unique on (operation_key, type,
 * sender_id). A table that kept the old unique already satisfies the wider rule, so only the index changes. A table that has no unique at
 * all (an old shape) may hold rows of one actor with the same key and type: none is deleted or changed in amount; the later rows of a
 * repeated key take a suffix (`#<their id>`) so the first keeps the key, and the new unique can be built.
 */
return new class extends Migration
{
    private const OLD = 'shipping_admin_tx_key_type_unique';

    private const NEW = 'shipping_admin_tx_key_type_sender_unique';

    public function up(): void
    {
        if (! Schema::hasTable('shipping_admin_transactions')) {
            return;
        }

        if (! Schema::hasIndex('shipping_admin_transactions', self::NEW)) {
            $this->keepEveryRepeatedKey();
            Schema::table('shipping_admin_transactions', function (Blueprint $table) {
                $table->unique(['operation_key', 'type', 'sender_id'], self::NEW);
            });
        }
        if (Schema::hasIndex('shipping_admin_transactions', self::OLD)) {
            Schema::table('shipping_admin_transactions', function (Blueprint $table) {
                $table->dropUnique(self::OLD);
            });
        }
    }

    private function keepEveryRepeatedKey(): void
    {
        $repeated = DB::table('shipping_admin_transactions')
            ->select('operation_key', 'type', 'sender_id')
            ->groupBy('operation_key', 'type', 'sender_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($repeated as $group) {
            $later = DB::table('shipping_admin_transactions')
                ->where('operation_key', $group->operation_key)
                ->where('type', $group->type)
                ->where('sender_id', $group->sender_id)
                ->orderBy('id')
                ->pluck('id')
                ->slice(1);

            foreach ($later as $id) {
                $suffix = '#' . $id;
                DB::table('shipping_admin_transactions')->where('id', $id)
                    ->update(['operation_key' => substr((string) $group->operation_key, 0, 64 - strlen($suffix)) . $suffix]);
            }

            Log::warning('shipping_admin_transactions: a repeated operation key kept on every row, the later rows renamed', [
                'operation_key' => $group->operation_key, 'type' => $group->type, 'sender_id' => $group->sender_id, 'renamed_ids' => $later->values()->all(),
            ]);
        }
    }

    public function down(): void
    {
        // the ledger is money history: its index is not narrowed again by a rollback (rows of two actors may already share a key)
    }
};
