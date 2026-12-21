<?php

namespace App\Admin\Controllers;

use App\Helpers\Common;
use App\Models\User;
use Encore\Admin\Layout\Content;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use Encore\Admin\Layout\Row;
use Illuminate\Http\Request;

use Carbon\CarbonPeriod;

class AllStatisticController extends MainController
{
    // Cache + bundle; a feature's cards (their own numbers) come from the dashboard.card slot.
    use \App\Admin\Controllers\Concerns\HomePortalTrait;

    public $permission_name = 'dashboard';

    protected function dashboardPortal(): string
    {
        return 'admin';
    }

    /**
     * The owner's dashboard runs the endpoint bodies it shares with the scoped homes (HomePortalTrait); the scope is the only
     * difference: the areas the owner's area filter leaves, and no limit while it is empty.
     */
    protected function statsScope(): object
    {
        return new \App\Support\Scope\AdminFilterScope();
    }

    protected function ownerParentIds(): array
    {
        return [];
    }

    protected function dashboardScopeExtra(string $method): array
    {
        return [];
    }

    /**
     * Every data endpoint of the admin dashboard asks for the permission its menu entry asks for, so a staff member
     * only reads the figures of the screens he can open. The dashboard's own statistics are gated by the dashboard's
     * permission (browse-dashboard); a feature's card by the permission it names.
     * abort_unless, not Permission::check (that one exit()s).
     *
     * @var array<string, string> action => permission
     */
    private const ENDPOINT_PERMISSIONS = [
        'comparisonUserSignUp' => 'browse-dashboard',
        'getStatsData' => 'browse-dashboard',
        'getOverviewUsers' => 'browse-dashboard',
        'onlineStats' => 'browse-dashboard',
    ];

    protected function authorizeDashboardAction(string $method): void
    {
        $permission = $this->dashboardCardPermission($method) ?? self::ENDPOINT_PERMISSIONS[$method] ?? null;

        if ($permission === null) {
            return;
        }

        $admin = \Encore\Admin\Facades\Admin::user();

        abort_unless($admin && $admin->can($permission), 403, __('admin.deny'));   // can() is true for a '*' holder too
    }

    public static function areaIds(): array
    {
        return app(\App\Contracts\AdminRecordScope::class)->filteredScopedIds();
    }

    public function index(Content $content)
    {
        return parent::index(
            $content
                ->title(__('Home'))
                ->description(__('General Statistics'))
                ->row(function (Row $row) {
                    $row->column(12, view('admin.dashboard.chart', ['statsBase' => 'admin']));
                })
        );
    }

    /**
     * The signed-in administrator's choice of the Overview's sections (which show, in what order), kept for him alone. The
     * keys are checked against the sections that exist (DashboardSections::save), so nothing but a known key is ever stored.
     */
    public function saveSections(Request $request): JsonResponse
    {
        $admin = \Encore\Admin\Facades\Admin::user();

        abort_unless($admin && $admin->can('browse-dashboard'), 403, __('admin.deny'));

        $data = $request->validate([
            'order' => 'present|array|max:50',
            'order.*' => 'string|max:64',
            'hidden' => 'present|array|max:50',
            'hidden.*' => 'string|max:64',
            'cards' => 'nullable|array|max:200',
            'cards.*' => 'array|max:100',
            'hidden_cards' => 'nullable|array|max:300',
        ]);

        \App\Admin\Support\DashboardSections::save((int) $admin->id, $data['order'], $data['hidden'], $data['cards'] ?? [], $data['hidden_cards'] ?? []);

        return response()->json(['status' => true]);
    }

    public function getStatsData(Request $request)
    {
        try {
            $scope = $this->statsScope();

            // build every query from one base query
            $userBaseQuery = $scope->constrain(User::query());

            $stats = [
                'usersCount' => (clone $userBaseQuery)->count(),
                'newSignUpsToday' => (clone $userBaseQuery)->where('created_at', '>=', today())->where('created_at', '<', today()->addDay())->count(),
                'newSignUpsThisWeek' => (clone $userBaseQuery)->whereBetween('created_at', [now()->startOfWeek(\App\helper\TimeHelper::startOfWeekConst()), now()->endOfWeek(\App\helper\TimeHelper::endOfWeekConst())])->count(),
                'newSignUpsThisMonth' => (clone $userBaseQuery)->where('created_at', '>=', now()->startOfMonth())->where('created_at', '<', now()->startOfMonth()->addMonth())->count(),
                'onlineUser' => \App\Support\OnlineNow::apply(clone $userBaseQuery)->count(),
            ];

            foreach (\App\Admin\Support\PanelSlots::all('dashboard.stat') as $name => $stat) {
                $stats[$name] = $stat['value'](fn ($q) => $scope->constrain($q));
            }

            return response()->json([
                'success' => true,
                'data' => $stats
            ]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('dashboard stats data failed', ['where' => basename($e->getFile()) . ':' . $e->getLine()] + \App\Support\FailureForLog::of($e));
            return response()->json([
                'success' => false,
                'message' => __('Error fetching statistics data')
            ], 500);
        }
    }







}
