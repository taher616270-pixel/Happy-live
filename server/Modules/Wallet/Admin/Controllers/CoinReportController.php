<?php

namespace Modules\Wallet\Admin\Controllers;

use App\Admin\Controllers\MainController;
use App\Admin\Presenters\UserPresenter;
use App\Helpers\Common;
use Modules\Wallet\Entities\Charge;
use App\Admin\Support\PanelSlots;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;

class CoinReportController extends MainController
{
    public $permission_name = 'user-coin-report';
    public function index(Content $content)
    {
        if (PanelSlots::all('coin_report.tab') === []) {
            return $content
                ->title(trans('Coin Reports'))
                ->body(view('wallet::admin.report.empty'));
        }

        return $content
            ->title(trans('Coin Reports'))
            ->row(function ($row) {
                $row->column(12, $this->gridTabs()); // <-- Tab buttons
            })
            ->row(function ($row) {
                $row->column(12, view('wallet::admin.report.coins')); // <-- Tab buttons
            })
            ->row(function ($row) {

                $row->column(12, $this->grid());
            });
    }


    protected function gridTabs()
    {
        $scope = request('name', $this->defaultTab());

        $html = \Illuminate\Support\Facades\Blade::render('<x-panel.tabs :label="$label">{!! $tabs !!}</x-panel.tabs>', ['label' => __('Coin report'), 'tabs' => $this->featureTabLinks($scope)]);

        return new \Encore\Admin\Widgets\Box(__(), $html);
    }


    private const GRIDS = ['lucky_gift', 'games'];

    /**
     * Grid dispatch is driven by ?name=, so the value is attacker-controlled.
     * GRIDS is the ONLY thing that keeps it from reaching inherited methods.
     *
     * Do not relax this into method_exists(): that lets ?name=response,
     * ?name=title, ?name=getMiddleware and ?name=grid (unbounded self-recursion
     * until memory_limit is exhausted - kills an Octane worker) through.
     *
     * !! Most importantly it blocks ?name=store. HasResourceActions::store()
     * runs $this->form()->store(), and EnforceResourcePermission binds the
     * 'create-' check to the ROUTE action, not to the method. Reaching store()
     * from inside index() therefore bypasses the permission gate entirely.
     * Today that only fatals because this controller has no form(). The day
     * someone adds a form() here, this allowlist is the only thing standing
     * between a GET request and an unauthorised create. Keep it strict.
     *
     * Strict in_array(): exact match only, so casing differences (PHP method
     * names are case-insensitive) and non-string input (?name[]=) are rejected.
     * Laravel has already percent-decoded the value, so the comparison runs on
     * the decoded form.
     */
    protected function grid()
    {
        $name = request('name');
        if ($name === null || $name === '') {
            $name = $this->defaultTab();
        }

        // is_string() first: ?name[]=users arrives as an array, and an
        // array reaching $this->{...}() is a fatal, not a 404. Malformed
        // input is refused outright rather than quietly served the
        // default, so probing shows up as 404s instead of blending in.
        abort_unless(is_string($name) && in_array($name, self::GRIDS, true), 404);

        $grid = $this->{$name}();
        $grid->disableExport(false);
        $grid->disableActions();
        $grid->disableCreateButton();
        $grid->disableColumnSelector();

        return $grid;
    }


    protected function lucky_gift()
    {
        // the lucky tab belongs to the lucky gifts add-on: a server without it has no such grid
        $tab = PanelSlots::get('coin_report.tab', 'lucky_gift');
        abort_unless($tab !== null, 404);

        return ($tab['grid'])();
    }

    /** the tab shown without ?name=: the lucky one when the add-on is there, else the first a feature registered */
    private function defaultTab(): string
    {
        return PanelSlots::get('coin_report.tab', 'lucky_gift') !== null ? 'lucky_gift' : (array_key_first(PanelSlots::all('coin_report.tab')) ?? 'lucky_gift');
    }

    /** the tabs a feature adds to the coin reports (PanelSlots coin_report.tab): the Games tab comes from the games feature */
    private function featureTabLinks(string $scope): string
    {
        $tabs = [];
        foreach (PanelSlots::all('coin_report.tab') as $key => $tab) {
            $tabs[] = ['name' => __($tab['label']), 'url' => '?name=' . $key, 'active' => $scope === $key];
        }

        return \Illuminate\Support\Facades\Blade::render('@foreach ($tabs as $tab)<x-panel.tab :href="$tab->url" :active="$tab->active">{{ $tab->name }}</x-panel.tab>@endforeach', ['tabs' => array_map(fn (array $tab) => (object) $tab, $tabs)]);
    }

    protected function games()
    {
        // the games tab belongs to the games feature: a server without it has no such grid
        $tab = PanelSlots::get('coin_report.tab', 'games');
        abort_unless($tab !== null, 404);

        return ($tab['grid'])();
    }
}
