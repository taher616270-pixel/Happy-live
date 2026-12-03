<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 2026-08-19: the sidebar section shipped as "Salaries" (سالري) was the
 * WITHDRAWAL system all along — the old dev mislabelled it. Nothing here is a
 * salary; every page under it is a way money leaves a wallet. This renames the
 * whole surface to entity-true "Withdrawals" naming and consolidates it:
 *
 *   section  'Salaries'                          -> 'Withdrawals'
 *   leaf uri sallaries_history                   -> withdrawals-log
 *   leaf uri requests-for-get-salary             -> withdrawal-requests
 *   leaf uri requests-for-get-salary-history     -> withdrawal-requests-log
 *            (both now served by the live Modules/UsersWallet
 *            UserWithdrawalController — pending queue + finished log over
 *            user_withdrawals; the dead RequestTakeSalary system was deleted,
 *            so their pinned permission is browse-user-withdrawal)
 *   leaf uri reset-salary                        -> reset-balance
 *   leaf     'Withdraw Types' (withdraw-types)   -> 'Withdrawal Methods', moved
 *            in from the 'Coins & Wallets' section
 *   NEW leaf 'Withdrawal Settings' (withdrawal-settings) as the first item —
 *            the methods + transfer-out switches page (any transfer out = a
 *            withdrawal, since the coin becomes real cash outside the system).
 *
 * The canonical routes now live at the new URIs (app/Admin/routes.php); the old
 * URIs 301-redirect there for bookmarks. Same admin_menu row ids throughout, so
 * admin_role_menu bindings survive; permission slugs are internal tokens and are
 * pinned explicitly (the 2026_08_16_110000 populate migration keys on the old
 * URIs, so a fresh install seeding the new URIs directly would otherwise miss
 * them). The two withdrawal methods that are not built (P2P, host-agency) get NO
 * menu surface at all — owner's explicit decision, not even "coming soon".
 *
 * Idempotent: keyed on both old and new URIs; a re-run matches the new values
 * and rewrites them to themselves. Safe for both fresh (tree()-seeded) and
 * already-rebuilt installs.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('admin_menu')) {
            return;
        }

        // 1) Rename the section header.
        DB::table('admin_menu')
            ->whereNull('uri')
            ->whereIn('title', ['Salaries', 'Withdrawals'])
            ->update(['title' => 'Withdrawals', 'icon' => 'fa-money', 'updated_at' => now()]);

        // 2) Rename the four leaves (uri + title + pinned permission slug).
        $leaves = [
            // Titled 'Admin Payments Log' (not 'Withdrawals Log') so it can't
            // be confused with 'Withdrawal Requests Log': this page is the
            // archive of payouts an admin executed MANUALLY from the salary
            // pages (salary_trxs), while the requests log is the in-app queue.
            ['from' => ['sallaries_history', 'withdrawals-log'],
             'uri' => 'withdrawals-log', 'title' => 'Admin Payments Log',
             'permission' => 'browse-salary-history'],
            ['from' => ['requests-for-get-salary', 'withdrawal-requests'],
             'uri' => 'withdrawal-requests', 'title' => 'Withdrawal Requests',
             'permission' => 'browse-user-withdrawal'],
            ['from' => ['requests-for-get-salary-history', 'withdrawal-requests-log'],
             'uri' => 'withdrawal-requests-log', 'title' => 'Withdrawal Requests Log',
             'permission' => 'browse-user-withdrawal'],
            // 'Negative Balance Fix': the page only lists users whose balance
            // went negative and zeroes them out — it's a corrective tool, not
            // a generic balance reset.
            ['from' => ['reset-salary', 'reset-balance'],
             'uri' => 'reset-balance', 'title' => 'Negative Balance Fix',
             'permission' => 'browse-reset-salary'],
        ];
        foreach ($leaves as $leaf) {
            DB::table('admin_menu')
                ->whereIn('uri', $leaf['from'])
                ->update([
                    'uri'        => $leaf['uri'],
                    'title'      => $leaf['title'],
                    'permission' => $leaf['permission'],
                    'updated_at' => now(),
                ]);
        }

        $section = DB::table('admin_menu')
            ->whereNull('uri')->where('title', 'Withdrawals')->first();

        if (!$section) {
            return;
        }

        // 3) Move 'Withdraw Types' into the section and retitle it.
        DB::table('admin_menu')
            ->where('uri', 'withdraw-types')
            ->update([
                'parent_id'  => $section->id,
                'title'      => 'Withdrawal Methods',
                'permission' => 'browse-withdraw-type',
                'updated_at' => now(),
            ]);

        // 4) Add 'Withdrawal Settings' as the first item, if missing.
        if (!DB::table('admin_menu')->where('uri', 'withdrawal-settings')->exists()) {
            DB::table('admin_menu')->insert([
                'parent_id'  => $section->id,
                'order'      => (int) DB::table('admin_menu')->max('order') + 1,
                'title'      => 'Withdrawal Settings',
                'icon'       => '•',
                'uri'        => 'withdrawal-settings',
                'permission' => 'browse-settings',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // 5) Order the children: Settings, Methods, Requests, Requests Log,
        //    Withdrawals Log, Reset Balance. Reuse the section order as base and
        //    bump each leaf so the sequence is stable regardless of insert order.
        $ordered = [
            'withdrawal-settings',
            'withdraw-types',
            'withdrawal-requests',
            'withdrawal-requests-log',
            'withdrawals-log',
            'reset-balance',
        ];
        $base = (int) DB::table('admin_menu')->where('id', $section->id)->value('order');
        foreach ($ordered as $i => $uri) {
            DB::table('admin_menu')
                ->where('parent_id', $section->id)
                ->where('uri', $uri)
                ->update(['order' => $base + 1 + $i, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('admin_menu')) {
            return;
        }

        // Remove the new settings leaf; restore the old URIs and section title.
        DB::table('admin_menu')->where('uri', 'withdrawal-settings')->delete();

        DB::table('admin_menu')->where('uri', 'withdrawals-log')
            ->update(['uri' => 'sallaries_history', 'title' => 'Salary History', 'updated_at' => now()]);
        DB::table('admin_menu')->where('uri', 'withdrawal-requests')
            ->update(['uri' => 'requests-for-get-salary', 'title' => 'Salary Requests', 'updated_at' => now()]);
        DB::table('admin_menu')->where('uri', 'withdrawal-requests-log')
            ->update(['uri' => 'requests-for-get-salary-history', 'title' => 'Salary Requests History', 'updated_at' => now()]);
        DB::table('admin_menu')->where('uri', 'reset-balance')
            ->update(['uri' => 'reset-salary', 'title' => 'Reset Salary', 'updated_at' => now()]);

        // Move Withdraw Types back to the 'Coins & Wallets' section it came from.
        $coins = DB::table('admin_menu')
            ->whereNull('uri')->where('title', 'Coins & Wallets')->first();
        DB::table('admin_menu')->where('uri', 'withdraw-types')->update(array_merge(
            ['title' => 'Withdraw Types', 'updated_at' => now()],
            $coins ? ['parent_id' => $coins->id] : []
        ));

        DB::table('admin_menu')
            ->whereNull('uri')->where('title', 'Withdrawals')
            ->update(['title' => 'Salaries', 'updated_at' => now()]);
    }
};
