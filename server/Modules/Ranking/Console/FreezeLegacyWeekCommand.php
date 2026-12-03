<?php

namespace Modules\Ranking\Console;

use App\Helpers\Common;
use App\Models\Setting;
use App\Services\SettingsService;
use App\Support\LegacyWeekSetting;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Ranking\Ports\WeeklyPrizeLedgers;
use Modules\Ranking\Services\RankingScoreService;

/**
 * One-off for the release of the fixed Sunday week, run once per server by whoever deploys it, BEFORE the retiring of the two week settings
 * (RetireWeekSettings, which refuses without this command's mark): it records the bounds of the week that is open now under the OLD week, so
 * that week runs to its old end (its Redis bucket and its payout keep their window) and the Sunday weeks start after it.
 *
 * The old week is read through LegacyWeekSetting, the one reader of it. Dry-run unless --apply (nothing is written, and no mark).
 * With --apply, in ONE transaction: the open week is recorded (never over a week already recorded, ended or not; nothing to record when the old
 * week already started on Sunday), and as the LAST step the mark `week_freeze_done_at.ranking` (the UTC time of the freeze) is written, which
 * is what lets the retiring run. A failure before it leaves neither the week nor the mark.
 *
 * It refuses (writes nothing) while the weekly prize of the week BEFORE the open one was not paid: the old schedule pays it at the start of the
 * open week, and a server that got the new code before this ran may have missed that day. Pay it first (`weekly-ranking --from --to`, named in
 * the message); `--prize-checked` says the week had no prize to pay.
 */
class FreezeLegacyWeekCommand extends Command
{
    public const MARK = 'week_freeze_done_at.ranking';

    protected $signature = 'ranking:freeze-legacy-week {--apply : write the week and the mark (without it only prints what would be written)}
        {--prize-checked : the weekly prize of the week before the open one is paid or had nothing to pay}';

    protected $description = 'Close the ranking week that is open under the old week setting on its old bounds, then mark the freeze done (one-off).';

    /** @return array{0: string, 1: string}|null the dates of the week before $open when its prize is not paid, else null */
    private function unpaidBefore(Carbon $open): ?array
    {
        if ($this->option('prize-checked')) {
            return null;
        }
        $ledgers = app(WeeklyPrizeLedgers::class);

        return $ledgers->hasWeeklyPrizes() && ! $ledgers->paidSince($open)
            ? [$open->copy()->subWeek()->toDateString(), $open->copy()->subDay()->toDateString()]
            : null;
    }

    public function handle(): int
    {
        $existing = Common::getSettingValue(RankingScoreService::LEGACY_WEEK_KEY);
        $payload = null;

        if (is_string($existing) && trim($existing) !== '') {
            $this->info("A week is already recorded, it is not changed: {$existing}");
        } else {
            $old = LegacyWeekSetting::read();
            $day = constant(Carbon::class . '::' . $old['start']);
            if ($day === Carbon::SUNDAY) {
                $this->info('The week already started on Sunday: no week to record.');
            } else {
                $start = Carbon::now()->startOfWeek($day);
                $payload = (string) json_encode([
                    'start' => $start->format('Y-m-d H:i:s.u'),
                    'end' => $start->copy()->addWeek()->subMicrosecond()->format('Y-m-d H:i:s.u'),
                ]);
                $this->line($payload);

                $unpaid = $this->unpaidBefore($start);
                if ($unpaid !== null) {
                    $this->error("Refused: the weekly prize of {$unpaid[0]} to {$unpaid[1]} is not paid (no weekly prize was paid since {$start->toDateString()}). Pay it first: php artisan weekly-ranking --from={$unpaid[0]} --to={$unpaid[1]} . Nothing was written.");

                    return self::FAILURE;
                }
            }
        }

        $marked = trim((string) DB::table('settings')->where('key', self::MARK)->value('value')) !== '';

        if (! $this->option('apply')) {
            $this->warn('Dry run: nothing written, no mark. Re-run with --apply.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($payload, $marked): void {
            Common::withGuardedKeyWrite(function () use ($payload, $marked): void {
                if ($payload !== null) {
                    Setting::updateOrCreate(['key' => RankingScoreService::LEGACY_WEEK_KEY], ['value' => $payload]);
                }
                if (! $marked) {
                    // the last step: the mark exists only if everything before it was written
                    Setting::updateOrCreate(['key' => self::MARK], ['value' => Carbon::now('UTC')->format('Y-m-d H:i:s')]);
                }
            });
        });

        foreach ([RankingScoreService::LEGACY_WEEK_KEY, self::MARK] as $key) {
            SettingsService::forgetSettingCaches($key);
        }
        Cache::forget('all_settings');
        $this->info($payload === null ? 'Marked (no week to record).' : 'Recorded and marked.');

        return self::SUCCESS;
    }
}
