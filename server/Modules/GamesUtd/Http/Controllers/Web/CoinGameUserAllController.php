<?php


namespace Modules\GamesUtd\Http\Controllers\Web;

use Modules\GamesUtd\Entities\CoinGameUserArchive;
use Modules\GamesUtd\Entities\CoinGameUserDailyAggregated;
use App\Models\User;
use Encore\Admin\Controllers\AdminController;
use Encore\Admin\Layout\Content;
use Illuminate\Http\Request;
use Encore\Admin\Facades\Admin;

use Modules\GamesUtd\Services\CoinGameUserService;

class CoinGameUserAllController extends AdminController
{
    protected $permission_name = 'coin-game-users-report';
    protected $service;

    public function __construct(CoinGameUserService $service)
    {
        $this->service = $service;
    }

    /** The main page: the totals and the grid. */




    public function index(Content $content)
    {

        return $content
            ->title(__('coin_game_users'))
            ->description(__('coin_game_users_description'))
            ->row(fn($row) => $row->column(12, view('games::admin.info_boxes_loader', ['target' => 'info-boxes', 'url' => admin_url('coin-game-users/ajax')])->render()))
            ->row(fn($row) => $row->column(12, $this->service->buildGrid()));
    }


    public function index_details(Content $content)
    {
        $user_id = request('user_id');
        if (!$user_id) {
            return redirect(admin_url("coin-game-users-reports"));
        }

        return $content
            ->title(__('coin_game_users'))
            ->description(__('coin_game_users_description'))
            ->row(fn($row) => $row->column(12, view('games::admin.info_boxes_loader', ['target' => 'info-boxes-details', 'url' => admin_url('coin-game-users/details-ajax')])->render()))
            ->row(fn($row) => $row->column(12, $this->service->buildGrid_details($user_id)));
    }

    /** Every round of one user in one game. */
    public function showAll(Content $content, Request $request)
    {
        $userId = $request->get('user_id');
        $gameId = $request->get('game_id');
        if(!$userId  || !$gameId){
            return redirect(admin_url("coin-game-users/details"));
        }
        $grid = $this->service->buildShowAllGrid($userId, $gameId);

        return $content
            ->title(__('round_details'))
            ->description(__('round_details') . ' | ' . __('User ID') . ": {$userId} | " . __('Game') . ": {$gameId}")
            ->body($grid);
    }


    public function ajaxDetailsTotals(Request $request)
    {
        $userId = $request->get('user_id');
        if (!$userId) {
            return response()->json(['html' => '']);
        }

        $query = CoinGameUserArchive::query()
            ->where('user_id', $userId)
            ->whereNotNull('game_id');

        $from = $request->get('from_date');
        $to = $request->get('to_date');

        if ($from) {
            $query->where('created_at', '>=', $from);
        }
        if ($to) {
            $query->where('created_at', '<=', $to);
        }

        $totals = $query->selectRaw("
            SUM(coins) as total_played,
            SUM(CASE WHEN type = 0 THEN coins ELSE 0 END) as total_loss,
            SUM(CASE WHEN type = 1 THEN coins ELSE 0 END) as total_win,
            SUM(CASE WHEN type = 0 THEN coins ELSE 0 END) - SUM(CASE WHEN type = 1 THEN coins ELSE 0 END) as app_profit
        ")->first();

        $html = view('games::admin.info_boxes', compact('totals'))->render();
        return response()->json(['html' => $html]);
    }

    public function roundOrders(Content $content, Request $request)
    {
        $roundId = $request->get('round_id');
        $userId = $request->get('user_id');
     
        if (!$roundId) {
            return redirect(admin_url('coin-game-users-reports'));
        }
        $grid = $this->service->buildRoundOrdersGrid($roundId,$userId);

        return $content
            ->title(__('round_orders'))
            ->description(__('round_orders') . ' | ' . __('Round ID') . ": {$roundId}")
            ->body($grid);
    }

    public function ajaxTotals(Request $request)
    {
        $filters = $request->all();

        $query = CoinGameUserDailyAggregated::query()
            ->whereNotNull('game_id');

        // The AJAX request passes the page's query string, which may hold Laravel-Admin's hashed filter keys;
        // applyFilters reads both kinds.
        $query = $this->service->applyFilters($query, $filters);

        $totals = $this->service->calculateTotals($query, $filters);

        $html = view('games::admin.info_boxes', compact('totals'))->render();
        return response()->json(['html' => $html]);
    }
}
