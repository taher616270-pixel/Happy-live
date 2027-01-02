<?php

declare(strict_types=1);

namespace Modules\Targets\Http\Controllers\Admin;

use App\Admin\Controllers\MainController;
use App\Admin\Support\PanelActor;
use Carbon\Carbon;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Layout\Content;
use Modules\AgencyApp\Services\Earnings\BdEntitlement;
use Modules\AgencyApp\Services\Earnings\TierAmounts;
use Modules\Targets\Entities\Target;
use Modules\Targets\Entities\TargetGeneration;
use Modules\Targets\Support\TargetSplit;

/**
 * The levels of the target ("choose the system in one place and set each system inside its own"): the ladder only. Each level
 * is a host's diamonds, their dollar value at the coin price (shown, never typed) and the four percentages of it - the host, the agency,
 * the BD (with the add-on) and the app - that sum to 100; the dollars of each are worked out on save (TargetSplit) at the price of that
 * moment, kept with the generation. A save writes a new generation and nothing else: not the unit price, not the system. The page is
 * there whichever system is live, so a ladder can be prepared before the switch; with the units live it says so on top, and a save
 * touches no unit (LadderChangeSettlement closes the open tiered windows only).
 */
class AgencyTargetLevelsController extends MainController
{
    use Concerns\TargetPricingPage;

    public $permission_name = '';

    /** the target pages' two permissions (checked here, explicitly) */
    public const BROWSE = 'agencies.browse-target-settings';

    public const EDIT = 'agencies.edit-target-settings';

    public const MAX_LEVELS = 100;

    public function index(Content $content)
    {
        $this->requirePlatformAdmin();
        Permission::check(self::BROWSE);

        return parent::index($content
            ->title(__('agency_target_levels_title'))
            ->body(view('targets::agency_target_levels', $this->pageData())));
    }

    public function store()
    {
        $request = request();
        $this->requirePlatformAdmin();
        Permission::check(self::EDIT);

        $bdInstalled = BdEntitlement::addonInstalled();
        $levels = $this->postedLevels((array) $request->input('levels', []), $bdInstalled);
        $rate = TargetSplit::coinRate();

        $errors = $rate === null ? ['form' => __('agency_target_coin_price_not_set')] : $this->levelErrors($levels, $rate);
        if ($errors !== []) {
            return redirect(admin_url('agency-target-levels'))->withErrors($errors)->withInput();
        }

        if (! $this->ladderChanged($levels, $rate)) {
            session()->flash('agency_target_saved', __('agency_target_settings_nothing_changed'));

            return redirect(admin_url('agency-target-levels'));
        }

        $rows = array_map(function (array $level) use ($rate) {
            $split = TargetSplit::of($level['threshold'], $rate, $level['percents']);

            return [
                'diamonds' => (int) $level['threshold'],
                'hours' => (int) ($level['hours'] === '' ? 0 : $level['hours']),
                'days' => (int) ($level['days'] === '' ? 0 : $level['days']),
                'usd' => $level['percents']['host'],
                'agency_share' => $level['percents']['agency'],
                'db_percentage' => $level['percents']['bd'],
                'app_profit_percentage' => $level['percents']['app'],
                'host_usd' => $split['host'],
                'agency_usd' => $split['agency'],
                'bd_usd' => $split['bd'],
                'moment' => '',
                'reel' => '',
            ];
        }, $levels);
        $actorId = (int) PanelActor::current()->id;

        try {
            // the open tiered windows are settled under the ladder they ran on, then the new generation prices (as every ladder change)
            \Modules\AgencyApp\Services\Earnings\LadderChangeSettlement::settleOpenWindowsThenRun(function () use ($rows, $actorId, $rate) {
                TargetGeneration::startNew($rows, Carbon::now(), $actorId, $rate);
            });
        } catch (\Modules\AgencyApp\Services\Earnings\LadderChangeBusy $busy) {
            // the sweep or another ladder save holds the settlement: nothing was written, in the words the settlement wrote for the admin
            return redirect(admin_url('agency-target-levels'))->withErrors(['form' => __('update_start')])->withInput();
        } catch (\DomainException $refusal) {
            report($refusal);

            return redirect(admin_url('agency-target-levels'))->withErrors(['form' => __('agency_target_save_refused')])->withInput();
        }

        session()->flash('agency_target_saved', __('agency_target_settings_saved'));

        return redirect(admin_url('agency-target-levels'));
    }

    // ------------------------------------------------------------------ data

    private function pageData(): array
    {
        $bdInstalled = BdEntitlement::addonInstalled();
        $rate = TargetSplit::coinRate();
        $ladder = Target::currentLadder()->sortBy('diamonds')->values();
        $splitAt = $ladder->isEmpty() ? null : TargetGeneration::query()->whereKey($ladder->first()->generation_id)->value('coin_rate');
        $typedInDollars = $ladder->isNotEmpty() && $splitAt === null;

        $levels = $ladder->map(function ($tier) use ($typedInDollars, $rate) {
            $amounts = TierAmounts::of($tier);
            if ($typedInDollars) {
                // a ladder typed in dollars (an older form): its percentages are read off its amounts at the coin price now (none without one)
                $value = $rate === null ? '0' : TargetSplit::value((int) $tier->diamonds, $rate);
                $percents = [
                    'host' => $this->percentOf($amounts['host'] ?? '0', $value),
                    'agency' => $this->percentOf($amounts['agency'] ?? '0', $value),
                    'bd' => $this->percentOf($amounts['bd'] ?? '0', $value),
                ];
                $percents['app'] = $this->percentText(max(0, 100 - (float) $percents['host'] - (float) $percents['agency'] - (float) $percents['bd']));
            } else {
                $percents = [
                    'host' => $this->percentText($tier->usd),
                    'agency' => $this->percentText($tier->agency_share),
                    'bd' => $this->percentText($tier->db_percentage),
                    'app' => $this->percentText($tier->app_profit_percentage),
                ];
            }

            return [
                'threshold' => (int) $tier->diamonds,
                'hours' => (int) ($tier->hours ?? 0),
                'days' => (int) ($tier->days ?? 0),
                'host_percent' => $percents['host'],
                'agency_percent' => $percents['agency'],
                'bd_percent' => $percents['bd'],
                'app_percent' => $percents['app'],
                'paid' => $amounts,
            ];
        })->values()->all();

        return [
            'levels' => old('levels', $levels),
            'bdInstalled' => $bdInstalled,
            'coinRate' => $rate,
            'splitAt' => $splitAt === null ? null : (int) $splitAt,
            'typedInDollars' => $typedInDollars,
            'unitsAreLive' => $this->unitsAreLive(),
            'ladderInForce' => $ladder->isNotEmpty(),
            'maxLevels' => self::MAX_LEVELS,
        ];
    }

    // ------------------------------------------------------------ the form

    /** @return list<array{threshold: string, hours: string, days: string, percents: array{host: string, agency: string, bd: string, app: string}}> */
    private function postedLevels(array $posted, bool $bdInstalled): array
    {
        $levels = [];
        foreach (array_values($posted) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $read = fn (string $key) => is_scalar($row[$key] ?? null) ? trim((string) $row[$key]) : '';
            $level = ['threshold' => $this->digitsOf($read('threshold')), 'hours' => $read('hours'), 'days' => $read('days'), 'percents' => $this->postedPercents($row, $bdInstalled)];
            // a row the admin added and left empty is not a level
            if ($level['threshold'] . $level['hours'] . $level['days'] . $level['percents']['host'] . $level['percents']['agency'] . ($bdInstalled ? $level['percents']['bd'] : '') . $level['percents']['app'] === '') {
                continue;
            }
            $levels[] = $level;
        }

        return $levels;
    }

    private function levelErrors(array $levels, int $rate): array
    {
        if ($levels === []) {
            // the ladder in force is never emptied from here: a ladder is replaced, not removed
            return ['levels' => Target::currentLadder()->isNotEmpty() ? __('agency_target_settings_ladder_cannot_be_emptied') : __('agency_target_settings_levels_required')];
        }
        if (count($levels) > self::MAX_LEVELS) {
            return ['levels' => __('agency_target_settings_too_many_levels', ['max' => self::MAX_LEVELS])];
        }

        $errors = [];
        $previous = 0;
        foreach ($levels as $i => $level) {
            $n = $i + 1;
            if (! $this->isWholeNumber($level['threshold']) || (int) $level['threshold'] < 1) {
                $errors["levels.$i.threshold"] = __('agency_target_settings_threshold_invalid', ['level' => $n]);
            } elseif ((int) $level['threshold'] <= $previous) {
                $errors["levels.$i.threshold"] = __('agency_target_settings_threshold_must_grow', ['level' => $n]);
            }
            $previous = max($previous, (int) $level['threshold']);
            foreach (['hours', 'days'] as $key) {
                if ($level[$key] !== '' && (! $this->isWholeNumber($level[$key]) || (int) $level[$key] < 0)) {
                    $errors["levels.$i.$key"] = __('agency_target_settings_condition_invalid', ['level' => $n]);
                }
            }
            $percentErrors = $this->percentErrors($level['percents'], "levels.$i", ['level' => $n]);
            $errors += $percentErrors;
            // a level that pays the host nothing at the coin price is refused (few diamonds at a high price saved $0.00)
            if ($percentErrors === [] && ! isset($errors["levels.$i.threshold"])
                && bccomp(TargetSplit::of($level['threshold'], $rate, $level['percents'])['host'], '0', TargetSplit::HOST_SCALE) <= 0) {
                $errors["levels.$i.host_percent"] = __('agency_target_host_amount_zero', ['level' => $n, 'coins' => number_format($rate)]);
            }
        }

        return $errors;
    }

    /** the same thresholds, conditions and percentages, split at the same coin price: nothing to write */
    private function ladderChanged(array $levels, int $rate): bool
    {
        $ladder = Target::currentLadder()->sortBy('diamonds')->values();
        if ($ladder->isEmpty() || (int) TargetGeneration::query()->whereKey($ladder->first()->generation_id)->value('coin_rate') !== $rate) {
            return true;
        }
        $key = fn ($diamonds, $hours, $days, array $p) => implode('|', [(int) $diamonds, (int) $hours, (int) $days])
            . '|' . implode('|', array_map(fn ($v) => bcadd((string) ($v === '' ? '0' : $v), '0', 2), [$p['host'], $p['agency'], $p['bd'], $p['app']]));
        $current = $ladder->map(fn ($t) => $key($t->diamonds, $t->hours ?? 0, $t->days ?? 0, ['host' => (string) $t->usd, 'agency' => (string) $t->agency_share, 'bd' => (string) $t->db_percentage, 'app' => (string) $t->app_profit_percentage]))->all();
        $posted = array_map(fn ($l) => $key($l['threshold'], $l['hours'] === '' ? 0 : $l['hours'], $l['days'] === '' ? 0 : $l['days'], $l['percents']), $levels);

        return $current !== $posted;
    }
}
