<?php

declare(strict_types=1);

namespace Modules\Targets\Http\Controllers\Admin;

use App\Admin\Controllers\MainController;
use App\Admin\Support\PanelActor;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Layout\Content;
use Illuminate\Support\Facades\DB;
use Modules\Targets\Entities\Target;
use Modules\Targets\Entities\UnitTargetPolicy;
use Modules\Targets\Services\Earnings\UnitTargetSystem;

/**
 * The target system ("choose the system from one place"): the levels or the units, and nothing else - no table, no amount.
 * A switch keeps every guard it had: the hosts whose open windows close are counted and the admin confirms them, the carry runs
 * (UnitTargetSystem::switchTo), and the system switched to must be able to pay - a ladder in force for the levels, a unit price in
 * force for the units - or the switch is refused in words, pointing at the page that sets it.
 */
class AgencyTargetSystemController extends MainController
{
    use Concerns\TargetPricingPage;

    public $permission_name = '';

    /** the target pages' two permissions (checked here, explicitly) */
    public const BROWSE = 'agencies.browse-target-settings';

    public const EDIT = 'agencies.edit-target-settings';

    public const LEVELS = 'levels';

    public const UNITS = 'units';

    public const CONFIRM_SWITCH = 'confirm_switch';

    public function index(Content $content)
    {
        $this->requirePlatformAdmin();
        Permission::check(self::BROWSE);

        $live = $this->unitsAreLive() ? self::UNITS : self::LEVELS;
        $impact = UnitTargetSystem::switchImpactSummary($live === self::UNITS ? 'tiered' : 'unit');

        return parent::index($content
            ->title(__('agency_target_system_title'))
            ->body(view('targets::agency_target_system', [
                'liveSystem' => $live,
                'hostsClosedOnSwitch' => (int) ($impact['hosts_closed'] ?? 0),
                'ladderInForce' => Target::currentLadder()->isNotEmpty(),
                'unitPriceInForce' => (bool) UnitTargetPolicy::inForceAt()?->pricesUnits(),
            ])));
    }

    public function store()
    {
        $request = request();
        $this->requirePlatformAdmin();
        Permission::check(self::EDIT);

        $system = (string) $request->input('target_system', '');
        if (! in_array($system, [self::LEVELS, self::UNITS], true)) {
            return redirect(admin_url('agency-target-system'))->withErrors(['target_system' => __('agency_target_settings_pick_a_system')]);
        }

        $live = $this->unitsAreLive() ? self::UNITS : self::LEVELS;
        if ($system === $live) {
            session()->flash('agency_target_saved', __('agency_target_settings_nothing_changed'));

            return redirect(admin_url('agency-target-system'));
        }

        $toUnits = $system === self::UNITS;
        // the system switched to must pay: a ladder in force, or a unit price in force - set on its own page first
        if ($toUnits && ! UnitTargetPolicy::inForceAt()?->pricesUnits()) {
            return redirect(admin_url('agency-target-system'))->withErrors(['target_system' => __('agency_target_system_units_need_a_price')]);
        }
        if (! $toUnits && Target::currentLadder()->isEmpty()) {
            return redirect(admin_url('agency-target-system'))->withErrors(['target_system' => __('agency_target_system_levels_need_a_ladder')]);
        }

        $impact = UnitTargetSystem::switchImpactSummary($toUnits ? 'unit' : 'tiered');
        if (($impact['hosts_closed'] ?? 0) > 0 && ! $request->boolean(self::CONFIRM_SWITCH)) {
            return redirect(admin_url('agency-target-system'))
                ->withErrors([self::CONFIRM_SWITCH => __('agency_target_settings_switch_needs_confirmation', ['hosts' => $impact['hosts_closed']])])
                ->withInput();
        }

        try {
            DB::transaction(fn () => UnitTargetSystem::switchTo($toUnits ? 'unit' : 'tiered', (int) PanelActor::current()->id));
        } catch (\DomainException $refusal) {
            report($refusal);

            return redirect(admin_url('agency-target-system'))->withErrors(['form' => __('agency_target_save_refused')])->withInput();
        }

        session()->flash('agency_target_saved', __('agency_target_system_switched'));

        return redirect(admin_url('agency-target-system'));
    }
}
