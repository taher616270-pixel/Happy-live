<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Charge King is one event: the top 3 are shown, and every user except charge
 * agencies claims the recharge tiers they reach. There are
 * no month-end rank prizes any more, so:
 *  - the "Charge King" sidebar row (winners grid + rank rewards) goes; the tiers
 *    stay under Events > Charge Tiers, the one place the event is configured;
 *  - reference install only: 2026_09_26_130000 (removed from the code) had split a
 *    `charge_king` banner type off `charge_event`. Its seeded values are folded
 *    back so every charge banner is `charge_event` and opens /charge-king-view.
 *    On a server that never ran it there is no `charge_king` row and nothing
 *    moves.
 *
 * charge_king_rewards and the charge_king_prize setting are left in place,
 * unread. Idempotent; down() only restores the sidebar row.
 */
return new class extends Migration
{
    private const SPLIT_URL = '/recharge-bonus-view';

    /** the text the split had put in the charge row, by language code (the column is desc_<code>) */
    private const SPLIT_DESC = [
        'en' => 'Recharge Bonus',
        'ar' => 'مكافأة الشحن',
        'tr' => 'Yükleme Bonusu',
        'hi' => 'रिचार्ज बोनस',
        'id' => 'Bonus Isi Ulang',
    ];

    public function up(): void
    {
        $this->removeMenuRow();
        $this->foldChargeKingType();
    }

    public function down(): void
    {
        if (!Schema::hasTable('admin_menu') || DB::table('admin_menu')->where('uri', 'charge-king')->exists()) {
            return;
        }

        $events = DB::table('admin_menu')->where('parent_id', 0)->where('title', 'Events')->whereNull('uri')->first();
        if (!$events) {
            return;
        }

        DB::table('admin_menu')->insert([
            'parent_id' => $events->id,
            'order' => (int) DB::table('admin_menu')->where('parent_id', $events->id)->max('order') + 1,
            'title' => 'Charge King',
            'icon' => '•',
            'uri' => 'charge-king',
            'permission' => 'browse-charge-king',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function removeMenuRow(): void
    {
        if (!Schema::hasTable('admin_menu')) {
            return;
        }

        $row = DB::table('admin_menu')->where('uri', 'charge-king')->first();
        if (!$row) {
            return;
        }

        if (Schema::hasTable('admin_role_menu')) {
            DB::table('admin_role_menu')->where('menu_id', $row->id)->delete();
        }
        DB::table('admin_menu')->where('id', $row->id)->delete();
    }

    private function foldChargeKingType(): void
    {
        if (!Schema::hasTable('general_roles') || !Schema::hasColumn('general_roles', 'type')) {
            return;
        }

        DB::transaction(function () {
            $king = DB::table('general_roles')->where('type', 'charge_king')->orderBy('id')->first();
            if (!$king) {
                return;
            }

            $charge = DB::table('general_roles')->where('type', 'charge_event')->orderBy('id')->first();
            if ($charge && rtrim((string) parse_url((string) $charge->url, PHP_URL_PATH), '/') === self::SPLIT_URL) {
                $restore = ['url' => $king->url, 'updated_at' => now()];
                foreach (self::SPLIT_DESC as $code => $splitText) {
                    $column = 'desc_' . $code;
                    if (Schema::hasColumn('general_roles', $column) && $charge->{$column} === $splitText) {
                        $restore[$column] = $king->{$column};
                    }
                }
                DB::table('general_roles')->where('id', $charge->id)->update($restore);
            }

            if (Schema::hasTable('home_carousels') && Schema::hasColumn('home_carousels', 'event_type')) {
                DB::table('home_carousels')->where('event_type', 'charge_king')->update(['event_type' => 'charge_event']);
            }

            DB::table('general_roles')->where('type', 'charge_king')->delete();
        });
    }
};
