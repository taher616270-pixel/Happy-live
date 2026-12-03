<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * official_messages.kind / .data: the event a notification was sent for (the key given to Notifier::send, e.g. profile.friend_request) and the data
 * it carried (the ids of the thing it is about), so the app can act on a row of the bell (Accept / Decline) the way it does on the push.
 * A row written before this has neither (null): the app shows it as a plain line.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('official_messages')) {
            return;
        }
        Schema::table('official_messages', function (Blueprint $table) {
            if (! Schema::hasColumn('official_messages', 'kind')) {
                $table->string('kind', 100)->nullable();
            }
            if (! Schema::hasColumn('official_messages', 'data')) {
                $table->json('data')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('official_messages')) {
            return;
        }
        Schema::table('official_messages', function (Blueprint $table) {
            foreach (['kind', 'data'] as $column) {
                if (Schema::hasColumn('official_messages', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
