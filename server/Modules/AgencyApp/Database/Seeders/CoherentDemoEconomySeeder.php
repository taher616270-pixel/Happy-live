<?php

namespace Modules\AgencyApp\Database\Seeders;

use Modules\Wallet\Enum\UserCoinLogType;
use App\Helpers\Common;
use Modules\Wallet\Helpers\UserCoinLogHelper;
use Modules\Wallet\Support\CoinBalance;
use Modules\Wallet\Entities\Charge;
use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Services\Earnings\HostEarningsService;

/**
 * Coherent, end-to-end demo economy for the "أرباح المستخدمين" / salary pages.
 *
 * WHY THIS EXISTS
 * ---------------
 * DemoEarningsScenariosSeeder wrote user_target_earnings / agency_target_earnings rows DIRECTLY
 * (hand-picked gross figures) without ever touching the real money path. The panel
 * then showed "target = $X" while "charges = $0" — numbers with no source.
 *
 * This seeder instead DRIVES THE REAL RECORDED PATH so every target is traceable:
 *
 *   1) recorded admin charge  → charges + user_coin_logs + users.coin_balance   (chargers get coins)
 *   2) recorded gift          → gift_logs (agency_id snapshot, receiver_obtain)
 *                               + users.coin_balance down (sender) + monthly_diamond_receives (host)
 *   3) real salary engine     → HostEarningsService::calculateTarget() derives user_target_earnings
 *                               from the host's actual monthly_diamond_receives + targets tiers
 *
 * Deliberately NOT registered in DatabaseSeeder. Run by hand on a demo database:
 *
 *   php artisan db:seed --class="Modules\AgencyApp\Database\Seeders\CoherentDemoEconomySeeder" --force
 *
 * ── SAFETY MODEL (post adversarial review) ──────────────────────────────────────
 * This seeder NEVER deletes or overwrites a salary/agency row by value fingerprint.
 * For the demo hosts it targets, the live engine's updateOrCreate REPLACES their
 * existing user_target_earnings row (whatever wrote it) in place with a gift-derived value
 * — so incoherent demo rows for THOSE hosts self-heal, and no real row anywhere is
 * matched by a fragile value pattern. Cleaning up DemoEarningsScenariosSeeder's rows
 * for OTHER hosts / past months is intentionally OUT OF SCOPE here and left to a
 * separate, guarded command.
 *
 * It writes agency_target_earnings for NOTHING: aggregating that table would overwrite a
 * real agency's live row (a demo host lives in a real agency). The per-host salary
 * page is fully coherent; a coherent agency-grid demo requires dedicated demo
 * agencies (separate task). See DISCLOSURES in the delivery notes.
 *
 * Idempotent: chargers are dedicated demo accounts whose spend-counters are reset at
 * start; the seeder deletes only ITS OWN prior artifacts (demo-charger gift_logs /
 * charges / coin logs for the month) and re-derives monthly_diamond_receives from the
 * gift_logs SUM, so a re-run converges instead of doubling.
 *
 * Leaderboard (Redis) is NOT polluted: gifts go through the one live gift path,
 * SendGiftService::send(), with GiftContext::room(feedsRankings: false).
 */
class CoherentDemoEconomySeeder extends Seeder
{
    /** Demo hosts whose earnings the panel shows (owner-confirmed). */
    private const DEMO_HOST_IDS = [27, 31];

    /** Stable demo charger accounts, keyed to a demo host. Pure spenders (no agency). */
    private const CHARGERS = [
        27 => ['email' => 'demo.charger.1@meow.local', 'name' => 'Demo Charger 1'],
        31 => ['email' => 'demo.charger.2@meow.local', 'name' => 'Demo Charger 2'],
    ];

    /** Marker on the charge coin-log reason so re-runs can find & purge them. */
    private const MARKER = 'coherent-demo-economy';

    /** Fallback host monthly diamonds when no targets tiers are configured. */
    private const FALLBACK_DIAMONDS = 500000;

    public function run(): void
    {
        // ── (4) mandatory environment guard: never run on production by accident ──
        // A demo server is the intended target; if its APP_ENV is 'production', opt in
        // deliberately with ALLOW_DEMO_ECONOMY_SEED=true. A production server stays protected.
        if (!app()->environment(['local', 'demo', 'staging']) && !config('agencyapp.allow_demo_economy_seed')) {
            $this->command?->error(
                'CoherentDemoEconomySeeder refused: environment is "' . app()->environment() .
                '". Run only on local/demo/staging, or set ALLOW_DEMO_ECONOMY_SEED=true to force on a demo box.'
            );
            return;
        }

        $now   = Carbon::now();
        $month = (int) $now->month;
        $year  = (int) $now->year;

        $hosts = User::query()
            ->whereIn('id', self::DEMO_HOST_IDS)
            ->get()
            ->keyBy('id');

        foreach (self::DEMO_HOST_IDS as $hostId) {
            $host = $hosts->get($hostId);
            if (!$host) {
                $this->command?->warn("CoherentDemoEconomySeeder: demo host {$hostId} not found — skipped.");
                continue;
            }
            if ((int) ($host->agency_id ?? 0) === 0) {
                $this->command?->warn(
                    "CoherentDemoEconomySeeder: host {$hostId} is not an agency host (agency_id) — the salary engine ignores it. Skipped."
                );
                $hosts->forget($hostId);
            }
        }

        if ($hosts->isEmpty()) {
            $this->command?->warn('CoherentDemoEconomySeeder: no qualifying demo hosts — nothing seeded.');
            return;
        }

        // Purge this seeder's own prior artifacts (idempotency) — no fingerprint deletes.
        $this->cleanupOwnPriorArtifacts($month, $year);

        // the one price of the coin (owner 2026-11-11), the wallet's: no demo economy is invented without it
        try {
            $userCoins = app(\App\Contracts\CoinRate::class)->current();
        } catch (\App\Exceptions\CoinRateUnavailable) {
            $this->command?->warn('CoherentDemoEconomySeeder: the coin price is not set - nothing seeded.');
            return;
        }
        $gift      = app(\Modules\Gifts\Support\Gifts\DemoGifts::class)->pick();
        if (!$gift) {
            $this->command?->warn('CoherentDemoEconomySeeder: no usable gift (price>0, non-lucky) found — cannot drive the gift path. Aborted.');
            return;
        }

        // charger_id on Charge is a NOT-NULL admin id — resolve dynamically, don't assume 1.
        $adminChargerId = (int) (DB::table('admin_users')->orderBy('id')->value('id') ?? 0);
        if ($adminChargerId === 0) {
            $this->command?->warn('CoherentDemoEconomySeeder: no admin_users row to attribute the charge to. Aborted.');
            return;
        }

        $tiers = DB::table('targets')->orderBy('diamonds')->get(['id', 'diamonds', 'usd']);
        if ($tiers->isEmpty()) {
            $this->command?->warn('CoherentDemoEconomySeeder: no target tiers configured — hosts will achieve $0 salary. Seeding charges+gifts only.');
        }

        $hostIndex = 0;
        foreach ($hosts as $host) {
            $charger = $this->resolveCharger($host->id);

            $targetDiamonds = $this->targetDiamondsForHost($tiers, $hostIndex);
            // the host's room is the rooms feature's (its demo room is made there); a server without rooms has no room gift to record
            $room           = \App\Support\FeatureCalls::call('rooms.demo_room', null, $host);

            $giftUnitPrice = (int) $gift->price;
            $number        = max(1, (int) ceil($targetDiamonds / max(1, $giftUnitPrice)));
            $giftTotal     = $giftUnitPrice * $number;

            $dollarsToCharge = (int) ceil($giftTotal / max(1, $userCoins)) + 5;

            DB::transaction(function () use (
                $charger, $host, $room, $gift, $number, $giftTotal,
                $dollarsToCharge, $userCoins, $adminChargerId,
                $month, $year
            ) {
                // ── (1) recorded admin charge: coin log + coin_balance credit + charges row ──
                // Mirrors Modules\PaymentGateways\Admin\Actions\UsersChargeAction::handleUserCharge faithfully
                // (there is no request-free service to call; the Action is Encore/auth-bound).
                $coins = $dollarsToCharge * $userCoins;

                $balanceBefore = \Modules\AgencyApp\Services\Agencies\AgencyMembershipService::getCurrentBalance($charger->id);
                UserCoinLogHelper::logByType(
                    $charger->id,
                    $coins,
                    $balanceBefore,
                    UserCoinLogType::ADMIN_CHARGES,
                    self::MARKER,
                );

                CoinBalance::add($charger, $coins);

                Charge::create([
                    'charger_id'     => $adminChargerId,
                    'charger_type'   => 'dash',
                    'user_id'        => $charger->id,
                    'user_type'      => 'user',
                    'amount'         => $coins,
                    'amount_type'    => 2, // 2 = coins
                    'usd'            => $dollarsToCharge,
                    'balance_before' => $balanceBefore,
                ]);

                // ── (2) recorded gift: coin_balance down (sender) + gift_logs (agency snapshot), as a live gift, rankings feed off ──
                if ($room !== null) {
                    app(\Modules\Gifts\Support\Gifts\DemoGifts::class)->recordRoomGift($charger, $gift, $number, $giftTotal, $host, $room);
                }

                // ── monthly_diamond_receives = SUM(gift_logs.giftPrice) for this host/month ──
                // Authoritative & idempotent — reflects real + demo gifts, never doubles.
                // We do NOT touch the host's lifetime total_diamond_received (would drift on
                // re-run and it is not read by the salary engine, which reads this table).
                $monthlyDiamonds = (int) DB::table('gift_logs')
                    ->where('receiver_id', $host->id)
                    ->whereYear('created_at', $year)
                    ->whereMonth('created_at', $month)
                    ->sum('giftPrice');

                MonthlyDiamondReceive::updateOrCreate(
                    ['user_id' => $host->id, 'agency_id' => $host->agency_id, 'month' => $month, 'year' => $year],
                    ['monthly_diamond_received' => $monthlyDiamonds],
                );
            });

            // ── (3) real salary engine derives/reconciles user_target_earnings in place ──
            // updateOrCreate on (user_id,month,year,agency,is_finished=0) overwrites any
            // pre-existing demo row for this host with a gift-derived value — no delete.
            (new HostEarningsService($host->fresh(), month: $month, year: $year))
                ->calculateTarget($month, $year);

            $hostIndex++;
        }

        $this->command?->info(
            'CoherentDemoEconomySeeder: seeded coherent economy for hosts [' .
            $hosts->pluck('id')->implode(', ') . "] for {$month}/{$year}. " .
            'agency_target_earnings intentionally not written (see disclosures).'
        );
    }

    /**
     * Purge this seeder's own prior artifacts for the current month and reset the
     * dedicated demo chargers' spend counters, so a re-run converges instead of
     * accumulating: demo-charger gift_logs, demo-charger charges, demo-charger coin
     * logs; then coin_balance / monthly_diamond_send / total_diamond_send back to 0.
     *
     * Only dedicated demo charger accounts (our own emails) are ever touched here.
     */
    private function cleanupOwnPriorArtifacts(int $month, int $year): void
    {
        $chargerIds = User::query()
            ->whereIn('email', collect(self::CHARGERS)->pluck('email')->all())
            ->pluck('id')
            ->all();

        if (empty($chargerIds)) {
            return;
        }

        DB::transaction(function () use ($chargerIds, $month, $year) {
            DB::table('gift_logs')
                ->whereIn('sender_id', $chargerIds)
                ->whereYear('created_at', $year)
                ->whereMonth('created_at', $month)
                ->delete();

            Charge::query()
                ->whereIn('user_id', $chargerIds)
                ->where('charger_type', 'dash')
                ->whereYear('created_at', $year)
                ->whereMonth('created_at', $month)
                ->delete();

            DB::table('user_coin_logs')
                ->whereIn('user_id', $chargerIds)
                ->whereIn('type', [UserCoinLogType::ADMIN_CHARGES->value, UserCoinLogType::GIFT->value])
                ->whereYear('created_at', $year)
                ->whereMonth('created_at', $month)
                ->delete();

            // Re-derive (reset) the demo chargers' cosmetic counters so coin_balance/spend are
            // exactly this run's charge − this run's gift, not an ever-growing total.
            User::whereIn('id', $chargerIds)->update([
                'coin_balance'                   => 0,
                'monthly_diamond_send' => 0,
                'total_diamond_send'   => 0,
            ]);
        });
    }

    private function resolveCharger(int $hostId): User
    {
        $spec = self::CHARGERS[$hostId] ?? [
            'email' => "demo.charger.host{$hostId}@meow.local",
            'name'  => "Demo Charger {$hostId}",
        ];

        return User::firstOrCreate(
            ['email' => $spec['email']],
            [
                'name'      => $spec['name'],
                'password'  => bcrypt(str()->random(40)),
                'agency_id' => 0,
                'is_host'   => 0,
                'coin_balance'        => 0,
            ]
        );
    }

    /**
     * Pick a real tier the host will clear. Host index 0 aims one tier higher than 1
     * so the two demo hosts show distinct, real figures. Falls back to a fixed amount
     * when no tiers exist.
     */
    private function targetDiamondsForHost($tiers, int $hostIndex): int
    {
        if ($tiers->isEmpty()) {
            return self::FALLBACK_DIAMONDS;
        }

        $count = $tiers->count();
        $pick  = $hostIndex === 0
            ? (int) min($count - 1, (int) floor($count / 2) + 1)
            : (int) min($count - 1, (int) floor($count / 2));

        $diamonds = (int) $tiers->values()->get($pick)->diamonds;

        return $diamonds > 0 ? $diamonds : self::FALLBACK_DIAMONDS;
    }
}
