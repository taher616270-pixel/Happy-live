<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Services\Earnings;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Modules\AgencyApp\Console\UpdateUserSalaries;

/**
 * The agencies' lines of the `appgo:watch-disk` report (registered as a WatchChecks entry): the salary sweep's heartbeat and the hosts
 * the salary retry gave up on.
 *
 * users:update-salaries writes user_target_earnings / credits wallets every ten minutes; it went dead once with no trace (#189) and
 * the only reason anyone knew was that a host's earnings had visibly stopped moving. appendOutputTo (Kernel.php) writes nothing if the
 * process never launches at all, and Log::critical only fires on a run that threw. The stamp says what neither says: it is written
 * after every round that actually executed, and anything older than 30 minutes means three missed cycles.
 *
 * The unsettled hosts (#210) are read from target_earning_unsettled_hosts, never the cache, and are on the report every morning until
 * `php artisan salary:settle-host` settles them (`salary:unsettled` lists them).
 */
final class SalaryWatch
{
    private const HEARTBEAT_LIMIT_MINUTES = 30;

    /** @return list<array{problem:bool,line:string}> */
    public static function rows(): array
    {
        $rows = [];
        $heartbeatAt = Cache::get(UpdateUserSalaries::HEARTBEAT_KEY);

        if ($heartbeatAt === null) {
            $rows[] = ['problem' => true, 'line' => 'users:update-salaries لسه ما بعتش ولا نبضة (أول تشغيل ولا واقف من قبل ما الكاش يتمسح)'];
        } else {
            $age = Carbon::parse($heartbeatAt)->diffInMinutes(now());
            $rows[] = $age >= self::HEARTBEAT_LIMIT_MINUTES
                ? ['problem' => true, 'line' => sprintf('users:update-salaries واقف من %d دقيقة (آخر نبضة %s)', $age, $heartbeatAt)]
                : ['problem' => false, 'line' => sprintf('users:update-salaries آخر نبضة له من %d دقيقة', $age)];
        }

        $gaveUp = TargetEarningCloseLedger::gaveUp();
        if ($gaveUp->isNotEmpty()) {
            $rows[] = ['problem' => true, 'line' => sprintf(
                'مرتبات: %d مضيف ما اتسوّوش لفترة مقفولة (php artisan salary:unsettled) - user_ids: %s',
                $gaveUp->count(),
                $gaveUp->pluck('user_id')->unique()->implode(',')
            )];
        }

        return $rows;
    }
}
