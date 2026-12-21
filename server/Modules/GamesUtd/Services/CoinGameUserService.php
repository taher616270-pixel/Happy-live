<?php

namespace Modules\GamesUtd\Services;

use Modules\GamesUtd\Admin\Support\GameCells;
use App\Admin\Presenters\UserPresenter;
use Modules\GamesUtd\Entities\CoinGameUserAll;
use Modules\GamesUtd\Entities\CoinGameUserArchive;
use Modules\GamesUtd\Entities\CoinGameUserDailyAggregated;
use App\Models\User;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Grid;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;


class CoinGameUserService
{

    /**
     * Adds the "From / To" filters on the given archive datetime column. $column is always a constant of this class,
     * never user input.
     */
    private function archiveDateRangeFilters(Grid\Filter $filter, string $column, ?float $columnWidth = null): void
    {
        $from = function ($filter) use ($column) {
            $filter->where(function ($query) use ($column) {
                if ($value = $this->input) {
                    $query->where($column, '>=', $value);
                }
            }, __('From'), 'from_date')->datetime();
        };

        $to = function ($filter) use ($column) {
            $filter->where(function ($query) use ($column) {
                if ($value = $this->input) {
                    $query->where($column, '<=', $value);
                }
            }, __('To'), 'to_date')->datetime();
        };

        if ($columnWidth !== null) {
            $filter->column($columnWidth, $from);
            $filter->column($columnWidth, $to);
        } else {
            $from($filter);
            $to($filter);
        }
    }

    public function applyFilters($query,  array $filters)
    {
        if (!empty($filters['user']['uid'])) {
            $userUid = $filters['user']['uid'];
            $query->whereHas('user', function ($q) use ($userUid) {
                $q->where('uid', $userUid);
            });
        }

        if (!empty($filters['game_id'])) {
            $gameId = $filters['game_id'];
            $query->Where('game_id', $gameId);
        }

        if (
            isset($filters['date']['start'], $filters['date']['end']) &&
            $filters['date']['start'] && $filters['date']['end']
        ) {

            $startInput = $filters['date']['start'];
            $endInput   = $filters['date']['end'];

            $start = Carbon::parse($startInput);
            $end   = Carbon::parse($endInput);



            $query->whereBetween('date', [$start, $end]);
        }

        return $query;
    }


    public function calculateTotals($query, $filters): object
    {

        return $query->selectRaw("
            SUM(total_played) as total_played,
            SUM(total_loss) as total_loss,
            SUM(total_win) as total_win,
            SUM(total_loss - total_win) as app_profit
        ")->first();
    }


    public function buildGrid(): Grid
    {
        $grid = new Grid(new CoinGameUserDailyAggregated());
        $grid->model()
            ->with(CoinReportGames::cardRelations())
            ->select([
                'coin_game_users_daily_aggregated.user_id',
                DB::raw('SUM(coin_game_users_daily_aggregated.total_played) as total_played'),
                DB::raw('SUM(coin_game_users_daily_aggregated.total_loss) as total_loss'),
                DB::raw('SUM(coin_game_users_daily_aggregated.total_win) as total_win'),
                DB::raw('SUM(coin_game_users_daily_aggregated.app_profit) as app_profit'),
            ])
            ->from('coin_game_users_daily_aggregated')
            ->groupBy('coin_game_users_daily_aggregated.user_id')
            ->orderByDesc(DB::raw('SUM(coin_game_users_daily_aggregated.total_played)'));


        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();
            $filter->disableIdFilter();

            $filter->where(function ($query) {
                if (!empty($this->input)) {
                    $query->whereHas('user', function ($q) {
                        $q->where('uid', 'like', "%{$this->input}%");
                    });
                }
            }, __('User UID'), 'user_uid')->placeholder('UID');

            $filter->where(function ($query) {
                if (!empty($this->input)) {
                    $query->where('coin_game_users_daily_aggregated.game_id', $this->input);
                }
            }, __('Game'), 'game_id');

            $filter->between('date', __('Created At'))
                ->date();
        });

        // This page is the GAME coin report of a user, not the "report_users" page about abuse.
        $grid->header(function () {
            return GameCells::notice('info', __('Games User Reports'), __('Per-user games coin activity (win / loss / app profit).'));
        });


        $grid->column('nameUser', __('user'))->display(function () {
            return app(UserPresenter::class)->adminUserCard($this->user);
        });


        foreach (['total_loss', 'total_win', 'app_profit'] as $field) {
            $grid->column($field, __(ucwords(str_replace('_', ' ', $field))))
                ->display(fn($v) => number_format($v))->sortable();
        }

        $grid->column('details', __('Details'))->display(function () {
            return GameCells::open(admin_url("coin-game-users/details?user_id={$this->user_id}"), __('Details'));
        });

        $grid->disableCreateButton();
        $grid->disableActions();
        $grid->disableBatchActions();
        $grid->disableExport();
        $grid->paginate(10);

        return $grid;
    }



    public function buildGrid_details($user_id): Grid
    {
        $grid = new Grid(new CoinGameUserArchive());
        $player = User::query()->with('profile')->find($user_id);
        // A deleted player is shown by his public number.
        $uid = $player === null ? (string) DB::table('users')->where('id', $user_id)->value('uid') : null;

        $grid->model()
            ->select([
                'coin_game_users_archive.user_id',
                'coin_game_users_archive.game_id',
                DB::raw('COALESCE(g.name, cg.name) as game_name'),
                DB::raw('COALESCE(g.image, cg.image) as game_image'),
                DB::raw('SUM(coin_game_users_archive.coins) as total_played'),
                DB::raw('SUM(CASE WHEN coin_game_users_archive.type = 0 THEN coin_game_users_archive.coins ELSE 0 END) as total_loss'),
                DB::raw('SUM(CASE WHEN coin_game_users_archive.type = 1 THEN coin_game_users_archive.coins ELSE 0 END) as total_win'),
                DB::raw('SUM(CASE WHEN coin_game_users_archive.type = 0 THEN coin_game_users_archive.coins ELSE 0 END)
                    - SUM(CASE WHEN coin_game_users_archive.type = 1 THEN coin_game_users_archive.coins ELSE 0 END) as app_profit'),
            ])
            ->from('coin_game_users_archive')
            // game_id in the archive may hold all_games.id OR all_games.custom_id (provider games). Both joins are
            // needed: the primary id first (g), then custom_id (cg), and COALESCE picks the matched row.
            ->leftJoin('all_games as g', 'g.id', '=', 'coin_game_users_archive.game_id')
            ->leftJoin('all_games as cg', 'cg.custom_id', '=', 'coin_game_users_archive.game_id')
            ->where('coin_game_users_archive.user_id', $user_id)
            ->whereNotNull('coin_game_users_archive.game_id')
            ->groupBy(
                'coin_game_users_archive.user_id',
                'coin_game_users_archive.game_id',
                'g.name',
                'g.image',
                'cg.name',
                'cg.image'
            )
            ->orderByDesc('total_played');

        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();
            $filter->disableIdFilter();

            $filter->where(function ($query) {
                if (!empty($this->input)) {
                    $query->where('coin_game_users_archive.game_id', $this->input);
                }
            }, __('Game'), 'game_id')->placeholder('ID');

            $this->archiveDateRangeFilters($filter, 'coin_game_users_archive.created_at', columnWidth: 1 / 2);
        });

        $grid->column('user_id', __('User'))->display(fn () => GameCells::user($player, $uid));

        $grid->column('game_id', __('Game'))->display(function () {
            $image = $this->game_image ? getImagePath($this->game_image) : null;
            return GameCells::game($this->game_name ?? (string) $this->game_id, $this->game_id, admin_url("all-games/{$this->game_id}"), $image);
        });

        $grid->column('total_loss', __('Total Loss'))->display(
            fn($v) => GameCells::amount($v, 'danger')
        )->sortable();
        $grid->column('total_win', __('Total Win'))->display(
            fn($v) => GameCells::amount($v, 'success')
        )->sortable();
        $grid->column('app_profit', __('App Profit'))->display(function ($v) {
            return GameCells::amount($v, $v >= 0 ? 'success' : 'danger');
        })->sortable();

        $grid->column('details', __('Details'))->display(function () {
            return GameCells::open(admin_url("coin-game-users/show?user_id={$this->user_id}&game_id={$this->game_id}"), __('round_details'));
        });
        $grid->tools(function ($tools) {
            $tools->append(GameCells::back(admin_url('coin-game-users-reports')));
        });
        $grid->disableCreateButton();
        $grid->disableActions();
        $grid->disableBatchActions();
        $grid->disableExport();
        $grid->paginate(10);

        return $grid;
    }



    public function buildShowAllGrid($userId, $gameId): Grid
    {
        $grid = new Grid(new CoinGameUserArchive());

        $grid->model()
            ->select([
                'coin_game_users_archive.round_id',
                'coin_game_users_archive.game_id',
                DB::raw('SUM(CASE WHEN coin_game_users_archive.type = 0 THEN coin_game_users_archive.coins ELSE 0 END) as total_loss'),
                DB::raw('SUM(CASE WHEN coin_game_users_archive.type = 1 THEN coin_game_users_archive.coins ELSE 0 END) as total_win'),
                DB::raw('MIN(coin_game_users_archive.created_at) as first_played'),
                DB::raw('MAX(coin_game_users_archive.created_at) as last_played'),
                DB::raw('COALESCE(ag.name, cg.name) as game_name'),
                DB::raw('COALESCE(ag.image, cg.image) as game_image'),
            ])
            // game_id may be all_games.id (ag) or all_games.custom_id (cg); see buildGrid_details().
            ->leftJoin('all_games as ag', 'ag.id', '=', 'coin_game_users_archive.game_id')
            ->leftJoin('all_games as cg', 'cg.custom_id', '=', 'coin_game_users_archive.game_id')
            ->where('coin_game_users_archive.user_id', $userId)
            ->where('coin_game_users_archive.game_id', $gameId)
            ->whereNotNull('coin_game_users_archive.round_id')
            ->groupBy('coin_game_users_archive.round_id', 'coin_game_users_archive.game_id', 'ag.name', 'ag.image', 'cg.name', 'cg.image')
            ->orderByDesc('last_played');

        $grid->filter(function ($filter) {
            $filter->disableIdFilter();
            $filter->expand();

            $filter->column(1 / 3, function ($filter) {
                $filter->where(function ($q) {
                    if (!empty($this->input)) {
                        $q->where('round_id', 'like', "%{$this->input}%");
                    }
                }, __('Round ID'), 'round_id')->placeholder(__('Round ID'));
            });

            $this->archiveDateRangeFilters($filter, 'coin_game_users_archive.created_at', columnWidth: 1 / 3);
        });

        $grid->header(function () {
            return GameCells::notice('warning', __('Note'), __('Today\'s data does not appear in this report. Only archived data is displayed.'));
        });

        $grid->column('game_name', __('Game'))->display(function () {
            $image = $this->game_image ? getImagePath($this->game_image) : null;
            return GameCells::game($this->game_name ?? (string) $this->game_id, $this->game_id, admin_url("all-games/{$this->game_id}"), $image);
        });
        $grid->column('round_id', __('Round ID'))->sortable();
        $grid->column('total_loss', __('Total Loss'))->display(function ($v) {
            return GameCells::amount($v, 'danger');
        })->sortable();

        $grid->column('total_win', __('Total Win'))->display(function ($v) {
            return GameCells::amount($v, 'success');
        })->sortable();
        $grid->column('first_played', __('Start Date'))->display(fn($v) => $v)->sortable();
        $grid->column('last_played', __('End Date'))->display(fn($v) => $v)->sortable();
        $grid->column('orders', __('Orders'))->display(function () use ($userId) {

            return GameCells::open(admin_url("coin-game-users/round-orders?user_id={$userId}&round_id=" . rawurlencode((string) $this->round_id)), __('Orders'));
        });

        $grid->tools(function ($tools) use ($userId) {
            $tools->append(GameCells::back(admin_url("coin-game-users/details?user_id={$userId}")));
        });
        $grid->disableCreateButton();
        $grid->disableExport();
        $grid->disableRowSelector();
        $grid->disableActions();
        $grid->paginate(10);

        return $grid;
    }

    public function buildRoundOrdersGrid($roundId, $userId): Grid
    {
        $grid = new Grid(new CoinGameUserAll());

        $grid->model()
            ->with(['user', 'game', 'customGame'])
            ->where('round_id', $roundId)
            ->where('user_id', $userId)
            ->orderByDesc('created_at');

        $grid->column('id', __('ID'))->sortable();
        $grid->column('order_id', __('Order ID'))->sortable();
        $grid->column('user_id', __('User ID'))->display(function () {
            return $this->user->name ?? $this->user_id;
        });
        $grid->column('game_name', __('Game'));
        $grid->column('coins', __('Coins'))->display(function ($v) {
            return number_format($v);
        })->sortable();
        $grid->column('type', __('Type'))->display(function ($v) {
            return $v == 0
                ? GameCells::label(__('Loss'), 'danger')
                : GameCells::label(__('Win'), 'success');
        });
        $grid->column('app_profit_coins', __('App Profit Coins'))->display(function ($v) {
            return number_format($v ?? 0);
        })->sortable();
        $grid->column('created_at', __('Created At'))->sortable();

        $grid->tools(function ($tools) use ($userId) {
            $tools->append(GameCells::back(admin_url('coin-game-users/details?user_id=' . $userId)));
        });
        $grid->disableCreateButton();
        $grid->disableExport();
        $grid->disableRowSelector();
        $grid->disableActions();
        $grid->paginate(10);

        return $grid;
    }
}
