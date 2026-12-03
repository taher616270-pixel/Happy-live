<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The email of a notification has its own text: a subject, a big header, a logo (a picture the admin uploads; empty = the app's logo) and the message.
 * A row that already exists starts with what its in-app text says (subject and header = the title, message = the body), so nothing changes for
 * the people who get the email today. A staff event and a dialog never send an email; their columns stay as derived and are never read.
 * Idempotent: a column that is there is not added again and a value somebody wrote is not overwritten.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('notification_templates')) {
            return;
        }
        foreach (['email_subject' => 190, 'email_header' => 190, 'email_logo' => 255] as $column => $length) {
            if (! Schema::hasColumn('notification_templates', $column)) {
                Schema::table('notification_templates', fn ($table) => $table->string($column, $length)->nullable()->after('body'));
            }
        }
        if (! Schema::hasColumn('notification_templates', 'email_body')) {
            Schema::table('notification_templates', fn ($table) => $table->text('email_body')->nullable()->after('email_logo'));
        }

        DB::table('notification_templates')->whereNull('email_subject')->update(['email_subject' => DB::raw('title')]);
        DB::table('notification_templates')->whereNull('email_header')->update(['email_header' => DB::raw('title')]);
        DB::table('notification_templates')->whereNull('email_body')->update(['email_body' => DB::raw('body')]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('notification_templates')) {
            return;
        }
        foreach (['email_subject', 'email_header', 'email_logo', 'email_body'] as $column) {
            if (Schema::hasColumn('notification_templates', $column)) {
                Schema::table('notification_templates', fn ($table) => $table->dropColumn($column));
            }
        }
    }
};
