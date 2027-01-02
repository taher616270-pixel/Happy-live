<?php

declare(strict_types=1);

namespace Modules\Targets\Http\Controllers\Admin;

use App\Admin\Controllers\MainController;
use App\Admin\Support\PanelActor;
use Carbon\Carbon;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Layout\Content;
use Modules\AgencyApp\Services\Earnings\BdEntitlement;
use Modules\Targets\Entities\UnitTargetPolicy;
use Modules\Targets\Support\TargetSplit;

/**
 * The unit of the target: how many of a host's diamonds make a unit, their dollar value at the coin price (shown) and the
 * four percentages of it - the host, the agency, the BD (with the add-on) and the app - that sum to 100. A save writes a new unit price
 * version (insert-only) with the dollars worked out at the price of that moment and that price kept with it; nothing else - not the
 * ladder, not the system. The page is there whichever system is live, so the unit can be priced before the switch.
 *
 * A version saved before (typed in dollars) keeps paying as it was saved; its percentages are shown for reading. A version
 * with no dollars at all (the percentage shapes before) prices no unit: the page says there is no unit price in force and shows
 * what that version held, for reading only - nothing is converted by itself.
 */
class AgencyTargetUnitsController extends MainController
{
    use Concerns\TargetPricingPage;

    public $permission_name = '';

    /** the target pages' two permissions (checked here, explicitly) */
    public const BROWSE = 'agencies.browse-target-settings';

    public const EDIT = 'agencies.edit-target-settings';

    public const CONFIRM_BIG_CHANGE = 'confirm_big_change';

    public function index(Content $content)
    {
        $this->requirePlatformAdmin();
        Permission::check(self::BROWSE);

        return parent::index($content
            ->title(__('agency_target_units_title'))
            ->body(view('targets::agency_target_units', $this->pageData())));
    }

    public function store()
    {
        $request = request();
        $this->requirePlatformAdmin();
        Permission::check(self::EDIT);

        $bdInstalled = BdEntitlement::addonInstalled();
        $posted = (array) $request->input('unit', []);
        $diamonds = $this->digitsOf(is_scalar($posted['diamonds'] ?? null) ? trim((string) $posted['diamonds']) : '');
        $percents = $this->postedPercents($posted, $bdInstalled);
        $rate = TargetSplit::coinRate();

        $errors = [];
        if ($rate === null) {
            $errors['form'] = __('agency_target_coin_price_not_set');
        } else {
            if (! $this->isWholeNumber($diamonds) || (int) $diamonds < 1) {
                $errors['unit.diamonds'] = __('agency_target_settings_per_diamonds_invalid');
            }
            $percentErrors = $this->percentErrors($percents, 'unit');
            $errors += $percentErrors;
            // a unit that pays the host nothing at the coin price is refused
            if ($percentErrors === [] && ! isset($errors['unit.diamonds'])
                && bccomp(TargetSplit::of($diamonds, $rate, $percents)['host'], '0', TargetSplit::HOST_SCALE) <= 0) {
                $errors['unit.host_percent'] = __('agency_target_unit_host_amount_zero', ['coins' => number_format($rate)]);
            }
        }
        if ($errors !== []) {
            return redirect(admin_url('agency-target-units'))->withErrors($errors)->withInput();
        }

        $current = UnitTargetPolicy::inForceAt();
        if (! $this->unitChanged($current, (int) $diamonds, $percents, $rate)) {
            session()->flash('agency_target_saved', __('agency_target_settings_nothing_changed'));

            return redirect(admin_url('agency-target-units'));
        }

        $split = TargetSplit::of($diamonds, $rate, $percents);
        // the same x5 guard the unit price always had: a host's unit pay that moves more than SHARP_CHANGE_FACTOR away from
        // the version in force is saved only with the confirmation ticked
        if (! $request->boolean(self::CONFIRM_BIG_CHANGE) && UnitTargetPolicy::isSharpRateChange($split['host'], (int) $diamonds, $current, (float) $rate)) {
            return redirect(admin_url('agency-target-units'))
                ->withErrors([self::CONFIRM_BIG_CHANGE => __('agency_target_units_big_change', ['factor' => UnitTargetPolicy::SHARP_CHANGE_FACTOR])])
                ->withInput();
        }

        $now = Carbon::now();
        $policy = new UnitTargetPolicy([
            'unit_diamonds' => (int) $diamonds,
            'host_percent' => $percents['host'],
            'agency_percent' => $percents['agency'],
            'bd_percent' => $percents['bd'],
            'unit_amount' => $split['host'],
            'agency_amount' => $split['agency'],
            'bd_amount' => $split['bd'],
            'coin_rate' => $rate,
            'effective_from' => $now->format('Y-m-d H:i:s'),
        ]);
        $policy->created_by = (int) PanelActor::current()->id;
        $policy->validatedAt = $now;

        try {
            $policy->save();
        } catch (\DomainException $refusal) {
            report($refusal);

            return redirect(admin_url('agency-target-units'))->withErrors(['form' => __('agency_target_save_refused')])->withInput();
        }

        session()->flash('agency_target_saved', __('agency_target_settings_saved'));

        return redirect(admin_url('agency-target-units'));
    }

    // ------------------------------------------------------------------ data

    private function pageData(): array
    {
        $bdInstalled = BdEntitlement::addonInstalled();
        $rate = TargetSplit::coinRate();
        $policy = UnitTargetPolicy::inForceAt();
        $priced = $policy !== null && $policy->pricesUnits();
        $typedInDollars = $priced && $policy->coin_rate === null;

        $unit = ['diamonds' => '', 'host_percent' => '', 'agency_percent' => '', 'bd_percent' => '', 'app_percent' => ''];
        if ($priced && ! $typedInDollars) {
            $unit = [
                'diamonds' => (int) $policy->unit_diamonds,
                'host_percent' => $this->percentText($policy->host_percent),
                'agency_percent' => $this->percentText($policy->agency_percent),
                'bd_percent' => $this->percentText($policy->bd_percent),
                'app_percent' => $this->percentText($policy->app_percent),
            ];
        } elseif ($typedInDollars) {
            // typed in dollars: its percentages read off its amounts at the coin price now (none without one), for reading
            $value = $rate === null ? '0' : TargetSplit::value((int) $policy->unit_diamonds, $rate);
            $unit = [
                'diamonds' => (int) $policy->unit_diamonds,
                'host_percent' => $this->percentOf($policy->unit_amount, $value),
                'agency_percent' => $this->percentOf($policy->agency_amount, $value),
                'bd_percent' => $this->percentOf($policy->bd_amount, $value),
            ];
            $unit['app_percent'] = $this->percentText(max(0, 100 - (float) $unit['host_percent'] - (float) $unit['agency_percent'] - (float) $unit['bd_percent']));
        }

        return [
            'unit' => old('unit', $unit),
            'paid' => $priced ? ['host' => (string) $policy->unit_amount, 'agency' => (string) $policy->agency_amount, 'bd' => (string) ($policy->bd_amount ?? '0')] : null,
            'unpricedVersion' => $policy !== null && ! $priced ? $policy : null,
            'typedInDollars' => $typedInDollars,
            'splitAt' => $priced && ! $typedInDollars ? (int) $policy->coin_rate : null,
            'bdInstalled' => $bdInstalled,
            'coinRate' => $rate,
            'unitsAreLive' => $this->unitsAreLive(),
        ];
    }

    /** the same unit, the same percentages, at the same coin price: nothing to write */
    private function unitChanged(?UnitTargetPolicy $current, int $diamonds, array $percents, int $rate): bool
    {
        if ($current === null || ! $current->pricesUnits() || (int) $current->coin_rate !== $rate || (int) $current->unit_diamonds !== $diamonds) {
            return true;
        }
        $same = fn ($stored, string $posted) => bccomp((string) ($stored ?? '0'), $posted === '' ? '0' : $posted, TargetSplit::PERCENT_SCALE) === 0;

        return ! ($same($current->host_percent, $percents['host']) && $same($current->agency_percent, $percents['agency'])
            && $same($current->bd_percent, $percents['bd']) && $same($current->app_percent, $percents['app']));
    }
}
