<?php

namespace Modules\Targets\Http\Controllers\Admin;

use App\Admin\Controllers\MainController;
use App\Admin\Support\PanelActor;
use App\Support\Errors\SafeRefusal;
use Modules\AgencyApp\Services\Earnings\BdEntitlement;
use Modules\AgencyApp\Services\Earnings\TierAmounts;
use Modules\Targets\Entities\TargetGeneration;
use Modules\Targets\Support\TargetSplit;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Layout\Content;
use Modules\Targets\Entities\Target;

/**
 * The target settings (the system is chosen on its own page and the levels and the unit are set each on its own -
 * AgencyTargetSystemController, AgencyTargetLevelsController, AgencyTargetUnitsController): what the target is measured and settled
 * with - the period of the levels, the hours that make an achieved day, the diamonds/hours/days weights and what happens to the diamonds
 * above the last level reached. A level and a unit are valued at the coin's price on their own pages. The ladder's PDF and Excel export are
 * here, linked from the levels page; the old target page's URL lands on the levels.
 */
class AgencyTargetSettingsController extends MainController
{
    /** No resource-prefixed slug: the two slugs below are checked here, explicitly (EnforceResourcePermission skips an empty name). */
    public $permission_name = '';

    public const BROWSE = 'agencies.browse-target-settings';

    public const EDIT = 'agencies.edit-target-settings';

    /**
     * The columns the ladder exports (PDF and Excel), in their order: the ones that read right under the dollar amounts. A request names
     * some of them in columns[]; anything else it names is dropped, never read off the row (the view echoed any
     * attribute it was asked for).
     */
    public const EXPORT_COLUMNS = ['target_no', 'diamonds', 'value', 'host_usd', 'agency_usd', 'bd_usd', 'app_usd', 'hours', 'days'];

    /** each column's words: the agencies' for the four it always had, the target pages' for the value and the four amounts */
    public const EXPORT_LABELS = [
        'target_no' => 'agencyapp::admin.target_no',
        'diamonds' => 'agencyapp::admin.diamonds',
        'value' => 'agency_target_value',
        'host_usd' => 'agency_target_part_host',
        'agency_usd' => 'agency_target_part_agency',
        'bd_usd' => 'agency_target_part_bd',
        'app_usd' => 'agency_target_part_app',
        'hours' => 'agencyapp::admin.hours',
        'days' => 'agencyapp::admin.days',
    ];

    public function index(Content $content)
    {
        $this->requirePlatformAdmin();
        Permission::check(self::BROWSE);

        return parent::index($content
            ->title(__('agency_target_settings_title'))
            ->body(view('targets::agency_target_settings', $this->measureSettings() + [
                'unitsAreLive' => \Modules\Targets\Services\Earnings\UnitTargetSystem::isUnit(),
            ])));
    }

    /**
     * The settings the target is measured and settled with: the period, the hours that make an achieved day, the diamonds/hours/days
     * weights and what happens to the diamonds above the last level reached. Each tab posts to the writer it always posted to, which keeps
     * its own permission check.
     */
    private function measureSettings(): array
    {
        // read where the tabs' writers store them and the engine reads them (the settings table), not settings.json: from the file a saved
        // switch came back off and a saved mode as "do nothing"
        $stored = fn (string $key, $default = null) => \App\Helpers\Common::getSettingValue($key) ?? $default;

        return [
            'tab' => (string) request('firsttab', ''),
            'agencyTargetPeriod' => \Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod::type(),
            'agencyTargetPeriodMaxDays' => \Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod::MAX_DAYS,
            'hoursDays' => $stored('hours_days'),
            'weights' => [
                'hours' => $stored('hours', 0),
                'days' => $stored('days', 0),
                'diamonds' => $stored('diamonds'),
            ],
            'remainingDiamondsAction' => $stored('remaining_diamonds_action', 0),
            'remainingDiamonds' => $stored('remaining_diamonds', 'nothing'),
        ];
    }

    /** the ladder in force as a PDF (it was TargetController's): the columns asked, a level a row */
    public function downloadTargetPdf(\Illuminate\Http\Request $request)
    {
        $this->requirePlatformAdmin();
        Permission::check(self::BROWSE);

        try {
            $selectedColumns = self::exportColumns($request->input('columns'));

            // This read once held
            // every generation `targets` has ever held (missed
            // in the earlier reader pass since the grid it sits next to was
            // already scoped and the export routes are live). An admin
            // seeing 4 tiers on screen and 9 in the exported PDF, growing by
            // however many editing sessions have ever happened, is exactly
            // the frozen-on-old-history bug the ladder became insert-only to
            // stop being invisible.
            $targets = self::exportRows();

            $pdf = \PDF::loadView('targets::pdf.target_pdf', [
                'targets' => $targets,
                'selectedColumns' => $selectedColumns,
            ]);

            // a response, not mPDF's own download (header() and echo past Laravel: no middleware, no test could read it)
            return response($pdf->output(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="target_data_' . now()->format('Y_m_d') . '.pdf"',
            ]);
        } catch (\Throwable $e) {
            // the engine's words carry paths and internals: logged, and the admin reads ours
            report($e);

            return redirect()->back()->with('error', SafeRefusal::message($e) ?? __('agency_target_export_failed'));
        }
    }

    /** the same as an Excel sheet */
    public function downloadTargetExcel(\Illuminate\Http\Request $request)
    {
        $this->requirePlatformAdmin();
        Permission::check(self::BROWSE);

        $selectedColumns = self::exportColumns($request->input('columns'));

        // As in downloadTargetPdf() above: every generation ever held, not just
        // the current ladder.
        $targets = self::exportRows();

        return \Maatwebsite\Excel\Facades\Excel::download(new \Modules\Targets\Exports\TargetsExport($targets, $selectedColumns), 'target_data_' . now()->format('Y_m_d') . '.xlsx');
    }

    /**
     * The export's columns out of what a request names: the known ones only, once each, in the order asked; none known, all of them.
     *
     * @return list<string>
     */
    public static function exportColumns(mixed $asked): array
    {
        // the BD's share only with the BD add-on, as on the pages
        $columns = BdEntitlement::addonInstalled() ? self::EXPORT_COLUMNS : array_values(array_diff(self::EXPORT_COLUMNS, ['bd_usd']));
        $known = array_values(array_unique(array_filter(
            is_array($asked) ? $asked : [],
            fn ($column) => is_string($column) && in_array($column, $columns, true)
        )));

        return $known === [] ? $columns : $known;
    }

    /**
     * The ladder in force with what the export prints of each level: the host's, the agency's and the BD's dollars as saved (TierAmounts,
     * what the engine pays), the level's value at the coin's price its generation was split at, and the app's share (the value less the
     * three). A ladder typed in dollars was split at no price: its value and the app's share are not known (null). One read for the prices.
     *
     * @return \Illuminate\Support\Collection<int, Target>
     */
    public static function exportRows(): \Illuminate\Support\Collection
    {
        $targets = Target::currentLadderQuery()->orderBy('diamonds')->get();
        $rates = TargetGeneration::query()->whereIn('id', $targets->pluck('generation_id')->filter()->unique()->all())->pluck('coin_rate', 'id');
        $bd = BdEntitlement::addonInstalled();

        return $targets->map(function (Target $target) use ($rates, $bd) {
            $amounts = TierAmounts::of($target);
            if ($amounts === null) {
                // a level of the percentage model saved no amounts and pays nothing (TierAmounts): no dollars to show
                $target->export_value = $target->export_host_usd = $target->export_agency_usd = $target->export_bd_usd = $target->export_app_usd = null;

                return $target;
            }
            $rate = (int) ($rates[$target->generation_id] ?? 0);
            $value = $rate > 0 ? TargetSplit::value((string) (int) $target->diamonds, $rate) : null;
            // export_<column>: what the view prints in that column
            $target->export_host_usd = $amounts['host'];
            $target->export_agency_usd = $amounts['agency'];
            $target->export_bd_usd = $bd ? $amounts['bd'] : '0.0000';
            $target->export_value = $value;
            $target->export_app_usd = $value === null ? null
                : bcsub(bcsub(bcsub($value, $amounts['host'], 4), $amounts['agency'], 4), $target->export_bd_usd, 4);

            return $target;
        });
    }

    /** the old target page's URL (admin/targets: the grid TargetController drew before) lands on the levels */
    public function oldTargetPage()
    {
        return redirect(admin_url('agency-target-levels'));
    }

    private function requirePlatformAdmin(): void
    {
        if (! PanelActor::isPlatformAdmin()) {
            abort(403, 'Only platform administrators may read or change the target settings.');
        }
    }
}
