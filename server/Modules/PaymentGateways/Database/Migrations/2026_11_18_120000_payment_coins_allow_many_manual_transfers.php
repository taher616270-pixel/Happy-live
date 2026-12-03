<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The admin sets one manual transfer method per bank for the charging agencies (owner 2026-11-18), so (type, package_type) cannot be unique any more: several
 * rows are `manual_transfer` / `shipping_agency`. The title (already unique by the panel rule) joins the key, so two rows of one gateway with the same name are
 * still refused. No row is read or changed; a second run finds the new key and does nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('payment_coins')) {
            return;
        }

        $indexes = array_column(Schema::getIndexes('payment_coins'), null, 'name');
        if (array_key_exists('type_package_title_unique', $indexes)) {
            return;
        }

        Schema::table('payment_coins', function (Blueprint $table) use ($indexes) {
            // the new key first, so there is never a moment without a key on the pair
            $table->unique(['type', 'package_type', 'title'], 'type_package_title_unique');
            if (array_key_exists('type_package_unique', $indexes)) {
                $table->dropUnique('type_package_unique');
            }
        });
    }

    /** the old key could not be put back once two manual transfers exist: a rollback leaves the wider key, which still protects every gateway of one name */
    public function down(): void
    {
    }
};
