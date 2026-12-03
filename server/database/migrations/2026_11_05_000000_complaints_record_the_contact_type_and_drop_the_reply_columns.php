<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A complaint is one way: the user files it and support answers outside the app, on the e-mail or the WhatsApp number he wrote.
 *
 * 1. How to reach him gets its own column (tickets.contact_type: email | whatsapp); the value stays in contact_num. A row filed before the
 *    column is classified once: a guest ticket and any value with an "@" is an e-mail, the rest is a number.
 * 2. The reply columns (admin_reply, admin_reply_img, replied_at, first_replied_at) belong to the customer-service add-on of the chat now.
 *    They are dropped here only when no row holds a reply; a server that still has replies keeps the columns until the add-on is installed,
 *    and its migration moves the replies into its own table and drops them (nothing is lost by updating the base first).
 * 3. The base no longer sends the reply notification: its template row goes (the add-on plants its own).
 */
return new class extends Migration
{
    private const REPLY_COLUMNS = ['admin_reply', 'admin_reply_img', 'replied_at', 'first_replied_at'];

    public function up(): void
    {
        if (! Schema::hasTable('tickets')) {
            return;
        }

        if (! Schema::hasColumn('tickets', 'contact_type')) {
            Schema::table('tickets', function (Blueprint $table) {
                $table->string('contact_type', 16)->nullable()->after('contact_num');
            });
        }
        DB::table('tickets')->whereNull('contact_type')->where(fn ($q) => $q->where('is_guest', 1)->orWhere('contact_num', 'like', '%@%'))->update(['contact_type' => 'email']);
        DB::table('tickets')->whereNull('contact_type')->whereNotNull('contact_num')->where('contact_num', '!=', '')->update(['contact_type' => 'whatsapp']);

        $present = array_values(array_filter(self::REPLY_COLUMNS, fn (string $c) => Schema::hasColumn('tickets', $c)));
        if ($present !== [] && ! $this->holdsReplies($present)) {
            Schema::table('tickets', function (Blueprint $table) use ($present) {
                $table->dropColumn($present);
            });
        }

        if (Schema::hasTable('notification_templates')) {
            DB::table('notification_templates')->where('key', 'ticket_replied')->whereNull('feature_slug')->delete();
        }
    }

    public function down(): void
    {
        // forward only: the contact type is data the old code never wrote
    }

    /** @param list<string> $columns */
    private function holdsReplies(array $columns): bool
    {
        return DB::table('tickets')->where(function ($q) use ($columns) {
            foreach (['admin_reply', 'admin_reply_img'] as $c) {
                if (in_array($c, $columns, true)) {
                    $q->orWhere(fn ($w) => $w->whereNotNull($c)->where($c, '!=', ''));
                }
            }
            foreach (['replied_at', 'first_replied_at'] as $c) {
                if (in_array($c, $columns, true)) {
                    $q->orWhereNotNull($c);
                }
            }
        })->exists();
    }
}
;
