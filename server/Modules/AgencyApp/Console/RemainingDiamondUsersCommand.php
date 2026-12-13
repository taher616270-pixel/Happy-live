<?php

namespace Modules\AgencyApp\Console;

use App\Support\Boundaries;
use Carbon\Carbon;
use App\Helpers\Common;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Illuminate\Console\Command;
use Modules\AgencyApp\Entities\RemainingDiamond;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod;
use Modules\AgencyApp\Services\Earnings\TargetEarningCloseLedger;
use Modules\AgencyApp\Support\TargetPeriod;
use Modules\AgencyApp\Traits\Earnings\UserEarningsTrait;


class RemainingDiamondUsersCommand extends Command
{
    use UserEarningsTrait;

    protected $signature = 'remaining-diamonds';
    protected $description = 'Process remaining diamonds after 30 days';

    public function __construct()
    {
        parent::__construct();
    }

    public function handle()
    {
        try {
            // Owner 11-16: the diamonds above the last level a host reached when his period ends go one of three ways, and none is lost:
            // "nothing" - the app's profit (a burn of the agencies' pool:excess_diamonds, in coins at the user-diamond price), "coins" - the
            // host's coins at that same price, "diamonds" - carried into the next period. The switch off is "nothing".
            $setting = self::mode();

            $dt = Carbon::now();

            // A daily, weekly or fifteen-day target converts the window that has just
            // closed, not last calendar month (owner, 2026-10-11).
            if (AgencyTargetPeriod::type() !== TargetPeriod::MONTHLY) {
                $this->convertTheWindowThatJustClosed($setting, $dt);

                return;
            }

            // Previous month
            $previous = $dt->copy()->subMonth();
            $month = $previous->month;
            $year  = $previous->year;

            // 🔥 Process 100 users per chunk
            // NEVER A UNIT ROW (voice-room/meow-live-backend#154). This sweep
            // reads remaining_diamond off an OPEN row and pays it out as coins
            // or diamonds, on the understanding that an open row at month end
            // is a tiered window nobody completed, whose leftovers are gone.
            // A unit row is open FOR EVER and its remaining_diamond is the LIVE
            // carry toward the next unit: converting it here pays the host for
            // the same diamonds once in coins and again in dollars the moment
            // the carry completes. Measured: 500 carried diamonds, 500 coins
            // paid, and the unit still owed.
            UserTargetEarning::where([
                'month' => $month,
                'year' => $year,
                'is_finished' => 0
            ])
                ->where('period_type', '!=', 'unit')
                ->with('user')
                ->chunk(100, function ($userSalaries) use ($setting, $dt, $month, $year) {

                    foreach ($userSalaries as $userSalary) {

                        $user = $userSalary->user;
                        $diamonds = $userSalary->remaining_diamond ?? 0;

                        // Skip if no user or no diamonds
                        if (!$user || $diamonds <= 0) {
                            continue;
                        }

                        // Prevent double processing in same month. Cheap skip
                        // only — the binding check is the identical one taken
                        // under the user row lock inside the two processors.
                        if ($this->alreadyConverted($user->id, $dt)) {
                            continue;
                        }

                        // one host failing must not stop the rest of the month (Youssef 11-16: a single exception left every host after it unpaid);
                        // his own transaction rolled back, so the next run takes him again
                        try {
                            $this->process($setting, $user, (int) $diamonds, $dt, $month, $year, null, (int) $userSalary->user_agency_id);
                        } catch (\Throwable $e) {
                            Log::error('remaining-diamonds: a host of the month failed; the rest go on and this one is retried by the next run', [
                                'user_id' => (int) $user->id,
                                'month'   => $month,
                                'year'    => $year,
                                'error'   => $e->getMessage(),
                            ]);
                        }
                    }
                });

            $this->info('Remaining Diamonds Command Run Successfully !');
        } catch (\Exception $exception) {
            $this->error('Remaining Diamonds failed: ' . $exception->getMessage());
        }
    }


    /**
     * Sub-monthly periods: convert the remainder of the window that closed just before the
     * current one, once per (user, window), and carry it into the window that is open now.
     *
     * Waits for agencies:close-target-window to have settled that window (its row in
     * target_earning_window_closes), so the remainder it reads is the final one.
     */
    private function convertTheWindowThatJustClosed(string $setting, Carbon $dt): void
    {
        $type = AgencyTargetPeriod::type();

        [$currentStart] = TargetPeriod::bounds($type, $dt);
        $closedAt = $currentStart->copy()->subSecond();
        [$windowStart] = AgencyTargetPeriod::bounds($closedAt, $type);
        $windowKey = $windowStart->format('Y-m-d');

        if (TargetEarningCloseLedger::windowClose($type, $windowKey)?->status !== TargetEarningCloseLedger::STATUS_CLOSED) {
            $this->info('Remaining Diamonds: the window that ended has not been settled yet - left for the next run.');

            return;
        }

        [$month, $year] = AgencyTargetPeriod::filedMonth($windowStart);

        // Same exclusion as the monthly path: a unit row is the live carry toward the next unit.
        UserTargetEarning::where([
            'period_type'  => $type,
            'period_start' => $windowKey,
            'is_finished'  => 0,
        ])
            ->where('period_type', '!=', 'unit')
            ->where('remaining_diamond', '>', 0)
            ->with('user')
            ->chunk(100, function ($rows) use ($setting, $dt, $month, $year, $type, $windowKey, $currentStart) {
                foreach ($rows as $row) {
                    $user = $row->user;
                    $diamonds = (int) ($row->remaining_diamond ?? 0);

                    if (! $user || $diamonds <= 0 || $this->windowAlreadyConverted((int) $user->id, $type, $windowKey)) {
                        continue;
                    }

                    $window = ['type' => $type, 'start' => $windowKey, 'carry_at' => $currentStart];

                    // One host failing must not stop the rest of the window until the next run, ten minutes on.
                    try {
                        $this->process($setting, $user, $diamonds, $dt, $month, $year, $window, (int) $row->user_agency_id);
                    } catch (\Throwable $e) {
                        Log::error('remaining-diamonds: a host of the window failed; the rest go on and this one is retried by the next run', [
                            'user_id'      => $user->id,
                            'period_type'  => $type,
                            'period_start' => $windowKey,
                            'error'        => $e->getMessage(),
                        ]);
                    }
                }
            });

        $this->info('Remaining Diamonds Command Run Successfully !');
    }

    private function windowAlreadyConverted(int $userId, string $type, string $windowStart): bool
    {
        return RemainingDiamond::where('user_id', $userId)
            ->where('period_type', $type)
            ->where('period_start', $windowStart)
            ->exists();
    }

    /**
     * Whether this user's remainder was already converted in $dt's month. The
     * remaining_diamonds row is the ONLY thing standing between a re-run — the
     * monthly schedule, or an operator running the command by hand — and a
     * second payment of the same conversion.
     */
    private function alreadyConverted(int $userId, Carbon $dt): bool
    {
        return RemainingDiamond::where('user_id', $userId)
            ->whereBetween('created_at', Boundaries::window(Boundaries::MONTH, $dt))
            ->exists();
    }

    /** the reason the coins of the excess diamonds are credited under (wallet.credit_coins; registered by the agencies provider) */
    public const CREDIT_REASON = 'agencies-excess-diamonds';

    /** the agencies' pool whose burn books the excess diamonds the host keeps nothing of as the app's profit */
    public const PROFIT_POOL = 'pool:excess_diamonds';

    public const MODES = ['nothing', 'coins', 'diamonds'];

    /** what the admin chose for the excess diamonds; the switch off, or a value of no mode, is "nothing" (the app's profit) */
    public static function mode(): string
    {
        if (! (bool) (Common::getSettingValue('remaining_diamonds_action') ?? 0)) {
            return 'nothing';
        }
        $mode = Common::getSettingValue('remaining_diamonds') ?? 'nothing';

        return in_array($mode, self::MODES, true) ? $mode : 'nothing';
    }

    private function process(string $mode, $user, int $diamonds, Carbon $dt, $month, $year, ?array $window, int $agencyId): void
    {
        match ($mode) {
            'coins' => $this->processCoins($user, $diamonds, $dt, $month, $year, $window, $agencyId),
            'diamonds' => $this->processDiamonds($user, $diamonds, $dt, $month, $year, $window),
            default => $this->processProfit($user, $diamonds, $dt, $month, $year, $window, $agencyId),
        };
    }

    /** host-excess-diamonds:<agency>:<period>:<host>, the one key of a host's excess of one period (the ledger line and the wallet credit) */
    public static function key(int $agencyId, $month, $year, ?array $window, int $userId): string
    {
        $period = $window === null ? sprintf('monthly-%04d-%02d', (int) $year, (int) $month) : $window['type'] . '-' . $window['start'];

        return 'host-excess-diamonds:' . $agencyId . ':' . preg_replace('/[^a-z0-9_.-]+/', '-', strtolower($period)) . ':' . $userId;
    }

    /** the wallet's price of the diamonds (the user-diamond conversion); null when the admin has set none */
    private static function quote(int $diamonds): ?array
    {
        $quote = \App\Support\FeatureCalls::call('wallet.diamond_quote', null, $diamonds);

        return is_array($quote) && isset($quote['coins']) ? $quote : null;
    }

    /**
     * Process remaining diamonds as coins (owner 11-16): the host's coins at the user-diamond price of the wallet (wallet.diamond_quote), credited
     * through the wallet (wallet.credit_coins, under the one key of this excess) and kept with the guard row, in one transaction. With no price set
     * the conversion cannot be made: the excess is the app's profit, and the log says why.
     */
    private function processCoins($user, int $diamonds, Carbon $dt, $month, $year, ?array $window = null, int $agencyId = 0, bool $notify = true)
    {
        $quote = self::quote($diamonds);
        if ($quote === null) {
            Log::warning('remaining-diamonds: no user-diamond price to convert the excess at: booked as the profit of the app', [
                'user_id' => (int) $user->id, 'diamonds' => $diamonds,
            ]);
            $this->processProfit($user, $diamonds, $dt, $month, $year, $window, $agencyId);

            return;
        }
        if ((int) $quote['coins'] < 1) {
            // a price is set but these diamonds buy no coin (Salim 11-16): they are still the host's - carried, never the app's
            $this->processDiamonds($user, $diamonds, $dt, $month, $year, $window);

            return;
        }
        $coins = (int) $quote['coins'];
        // Youssef 11-16: the coins cost the diamonds the wallet's quote says (the fewest that buy them); the rest is still the host's, carried
        // into the period that is open now, never lost
        $cost = min($diamonds, max(0, (int) ($quote['cost'] ?? $diamonds)));
        $rest = $diamonds - $cost;

        // The credit and the guard row that protects it are one act, so they
        // commit together. They used to be two autocommitted writes: anything
        // throwing in between (the insert itself, a lock timeout, a killed
        // worker) left the coins sitting in a balance with no guard row, and
        // the next run paid the very same conversion again. The user row lock
        // also serializes two overlapping runs - the second blocks here, then
        // reads the committed guard row and pays nothing. The wallet's key is a
        // second guard: the same excess is never credited twice.
        $paid = DB::transaction(function () use ($user, $diamonds, $coins, $cost, $rest, $quote, $dt, $month, $year, $window, $agencyId) {
            $locked = User::whereKey($user->id)->lockForUpdate()->first();

            if (!$locked || ($window !== null
                ? $this->windowAlreadyConverted($locked->id, $window['type'], $window['start'])
                : $this->alreadyConverted($locked->id, $dt))) {
                return false;
            }

            \App\Support\FeatureCalls::require('wallet.credit_coins', $locked, $coins, self::CREDIT_REASON, self::key($agencyId, $month, $year, $window, (int) $locked->id), null);

            if ($rest > 0) {
                $this->carry($locked, $rest, $dt, $month, $year, $window);
            }

            RemainingDiamond::create([
                'user_id' => $locked->id,
                'amount' => $coins,
                'type' => 'coins',
                'remaining' => $cost,
                'rate_n' => isset($quote['rate_n']) ? (int) $quote['rate_n'] : null,
                'convert_bp' => isset($quote['bp']) ? (int) $quote['bp'] : null,
                'month' => $month,
                'year' => $year,
                'period_type' => $window['type'] ?? null,
                'period_start' => $window['start'] ?? null,
            ]);

            return true;
        });

        // Outside the transaction: a push/official-message failure must never
        // roll back money that was correctly paid.
        if ($paid && $notify) {
            app(\Modules\AgencyApp\Services\AgencyNotifier::class)->remainingDiamonds($user, 'coins', $month, $coins);
        }
    }

    /**
     * "Do nothing" (owner 11-16): the excess is the app's profit, booked in the coin ledger as the agencies' burn of pool:excess_diamonds at the
     * user-diamond price (wallet.record_feature_movement, burn_final, the one key of this excess); the guard row keeps the diamonds, the coins
     * and the price. With no price set nothing is valued: the row keeps the diamonds and 0 coins, and the log says why.
     */
    private function processProfit($user, int $diamonds, Carbon $dt, $month, $year, ?array $window = null, int $agencyId = 0): void
    {
        $quote = self::quote($diamonds);
        $coins = $quote === null ? 0 : max(0, (int) $quote['coins']);
        if ($quote === null) {
            Log::warning('remaining-diamonds: no user-diamond price: the excess is the profit of the app, booked with no coin value', ['user_id' => (int) $user->id, 'diamonds' => $diamonds]);
        }

        DB::transaction(function () use ($user, $diamonds, $coins, $quote, $dt, $month, $year, $window, $agencyId) {
            $locked = User::whereKey($user->id)->lockForUpdate()->first();

            if (!$locked || ($window !== null
                ? $this->windowAlreadyConverted($locked->id, $window['type'], $window['start'])
                : $this->alreadyConverted($locked->id, $dt))) {
                return;
            }

            if ($coins > 0) {
                \App\Support\FeatureCalls::require('wallet.record_feature_movement', 'agencies', self::PROFIT_POOL, -$coins, 'burn_final', 'burn:excess_diamonds', self::CREDIT_REASON, self::key($agencyId, $month, $year, $window, (int) $locked->id));
            }

            RemainingDiamond::create([
                'user_id' => $locked->id,
                'amount' => $coins,
                'type' => 'app_profit',
                'remaining' => $diamonds,
                'rate_n' => $quote !== null && isset($quote['rate_n']) ? (int) $quote['rate_n'] : null,
                'convert_bp' => $quote !== null && isset($quote['bp']) ? (int) $quote['bp'] : null,
                'month' => $month,
                'year' => $year,
                'period_type' => $window['type'] ?? null,
                'period_start' => $window['start'] ?? null,
            ]);
        });
    }

    /**
     * Carry diamonds into the period that is open now, for the user locked by the caller (inside its transaction): the month's counter, the
     * gift ledger's carry row and the guard row of type "diamonds" that names it (diamonds:purge-synthetic-rows finds the carry by that row).
     */
    private function carry(User $locked, int $diamonds, Carbon $dt, $month, $year, ?array $window): void
    {
        $monthDiamondReceive = MonthlyDiamondReceive::firstOrCreate(
            [
                'user_id' => $locked->id,
                'agency_id' => $locked->agency_id,
                'month'   => $dt->month,
                'year'    => $dt->year,
            ]
        );

        // DB-side arithmetic, not read-modify-write: gift traffic bumps this
        // same counter with an atomic upsert (incrementMonthlyDiamond), and
        // a gift landing between a read and a save here would be overwritten.
        $monthDiamondReceive->increment('monthly_diamond_received', $diamonds);

        // The counter and gift_logs are two views of the same "diamonds
        // received this month" (the manual recompute tool that rebuilt the
        // counter from SUM(gift_logs.giftPrice) was removed 2026-09-02, but
        // the two views are still expected to agree), so the carry-forward
        // is written to both or they immediately disagree. This is the one
        // legitimate (giftId=0, roomowner_id=0, sender_id=0) row: both
        // diamonds:purge-synthetic-rows and diamonds:shadow-compare
        // identify it by its correlated remaining_diamonds entry — written
        // below, same user, same amount, same transaction — and exclude it
        // from the ProcessTargetDiamonds artifacts they hunt.
        // Sub-monthly windows are scored from gift_logs BY AGENCY and BY DATE
        // (DiamondReadService::agencyWindowTotal), so the carry is written with the host's
        // agency and dated into the window that is open now. Without them the engine
        // never counts it (measured on a weekly client, 2026-10-11). Monthly keeps the old row.
        // One carry per receiver and period: the key is the period the conversion was made for (the same period the guard row above
        // looks for), so a replayed run writes nothing the second time.
        app(\Modules\Gifts\Support\GiftLedger\GiftLedger::class)->recordCarry(
            (int) $locked->id,
            $diamonds,
            $locked->agency_id === null ? null : (int) $locked->agency_id,
            $window === null ? null : $window['carry_at'],
            preg_replace('/[^a-z0-9:_.-]+/', '-', strtolower('remaining:' . ($window === null ? "{$year}-{$month}" : "{$window['type']}:{$window['start']}"))),
        );

        // created_at = the carry's own date for a window carry: diamonds:purge-synthetic-rows
        // identifies the legitimate synthetic gift_logs row by a remaining_diamonds row
        // within seconds of it.
        RemainingDiamond::create(array_merge([
            'user_id' => $locked->id,
            'amount' => $diamonds,
            'type' => 'diamonds',
            'remaining' => $diamonds,
            'month' => $month,
            'year' => $year,
        ], $window === null ? [] : [
            'period_type' => $window['type'],
            'period_start' => $window['start'],
            'created_at' => $window['carry_at'],
            'updated_at' => $window['carry_at'],
        ]));
    }

    /**
     * Process remaining diamonds as diamonds
     */
    private function processDiamonds($user, int $diamonds, Carbon $dt, $month, $year, ?array $window = null, bool $notify = true)
    {
        // Same pairing as processCoins: the carried-forward diamonds and the
        // guard row that keeps them from being carried forward twice belong to
        // one transaction, taken under the same user row lock.
        $credited = DB::transaction(function () use ($user, $diamonds, $dt, $month, $year, $window) {
            $locked = User::whereKey($user->id)->lockForUpdate()->first();

            if (!$locked || ($window !== null
                ? $this->windowAlreadyConverted($locked->id, $window['type'], $window['start'])
                : $this->alreadyConverted($locked->id, $dt))) {
                return false;
            }

            $this->carry($locked, $diamonds, $dt, $month, $year, $window);

            return true;
        });

        if ($credited && $notify) {
            app(\Modules\AgencyApp\Services\AgencyNotifier::class)->remainingDiamonds($user, 'diamonds', $month, $diamonds);
        }
    }
}
