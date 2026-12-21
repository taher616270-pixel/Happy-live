<?php

namespace Modules\GamesUtd\Services;

use App\Admin\Presenters\UserPresenter;
use App\Helpers\Common;
use App\Models\User;
use Carbon\Carbon;
use Encore\Admin\Grid;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Entities\CoinGameUser;
use Modules\GamesUtd\Support\PlayTotals;

/** The "Games" tab of the coin reports: what each player lost and won in each game, and the totals above it. */
final class CoinReportGames
{
    /** The days shown while no date is picked. */
    private const DAYS = 7;

    public static function grid(): Grid
    {
        $grid = new Grid(new CoinGameUser());
        $grid->disableRowSelector();

        // The rows of PlayTotals take the place of the table, under its name, so the filters and the user relation
        // below read them as they read the table.
        $grid->model()
            ->fromSub(self::rows(), 'coin_game_users')
            ->with(self::cardRelations())
            ->selectRaw('
                MIN(coin_game_users.created_at) as earliest_created_at,
                coin_game_users.user_id,
                coin_game_users.game_id,
                COALESCE(MAX(g.name), MAX(cg.name)) as game_name,
                SUM(coin_game_users.win) as total_coins_win,
                SUM(coin_game_users.lose) as total_coins_lose
            ')
            // game_id may hold all_games.id or all_games.custom_id.
            ->leftJoin('all_games as g', 'g.id', '=', 'coin_game_users.game_id')
            ->leftJoin('all_games as cg', 'cg.custom_id', '=', 'coin_game_users.game_id')
            ->groupBy('coin_game_users.user_id', 'coin_game_users.game_id')
            ->orderByDesc('earliest_created_at');

        $grid->filter(function ($filter) {
            $filter->expand();

            // rows() already reads the two dates; here they are only the filter's boxes.
            $filter->column(1 / 2, function ($filter) {
                $filter->where(function ($query) {
                }, __('from_date'), 'from_date')->date();
            });
            $filter->column(1 / 2, function ($filter) {
                $filter->where(function ($query) {
                }, __('to_date'), 'to_date')->date();
            });
            $filter->column(1 / 2, function ($filter) {
                $filter->equal('user_id', __('user'))->select()->ajax('/api/search/users2', 'id', 'name');
            });
        });

        $grid->column('name', __('user'))->display(function () {
            return app(UserPresenter::class)->adminUserCard($this->user);
        });

        $grid->column('game_name', __('game name'))->display(fn ($name) => e($name ?? ('#' . $this->game_id)));
        $grid->column('total_coins_lose', __('loser'));
        $grid->column('total_coins_win', __('win'));
        $grid->column('earliest_created_at', __('created at'))->display(fn ($at) => Carbon::parse($at)->toDateString());

        return $grid;
    }

    /** The three totals above the grid, over the same days, countries and player as the grid. */
    public static function cards(): array
    {
        $total = DB::query()->fromSub(self::rows(), 'plays')->selectRaw('sum(lose) as lose, sum(win) as win')->first();
        $lose = (int) ($total->lose ?? 0);
        $win = (int) ($total->win ?? 0);

        return ['total_lose' => $lose, 'total_win' => $win, 'difference' => $lose - $win];
    }

    private static function rows(): Builder
    {
        $from = PlayTotals::day(request('from_date'));
        $to = PlayTotals::day(request('to_date'));
        if ($from === null && $to === null) {
            $from = now()->subDays(self::DAYS);
        }
        $countries = Common::filteredAreaIds();
        $player = request('user_id');
        $uid = request('Uid');

        return PlayTotals::rows($from, $to, function (Builder $part) use ($countries, $player, $uid): void {
            if (is_numeric($player)) {
                $part->where('user_id', (int) $player);
            }
            if ($countries || filled($uid)) {
                $part->whereIn('user_id', DB::table('users')->select('id')
                    ->when($countries, fn ($users) => $users->whereIn('country_id', $countries)->whereNull('deleted_at'))
                    ->when(filled($uid), fn ($users) => $users->where('uid', $uid)));
            }
        });
    }

    /** What the user card reads, of the relations this server's features gave to User. */
    public static function cardRelations(): array
    {
        $user = new User();
        $there = array_filter(['profile', 'country', 'senderLevel', 'receiverLevel'], fn (string $relation) => $user->isRelation($relation));

        return array_merge(['user'], array_map(fn (string $relation) => 'user.' . $relation, array_values($there)));
    }
}
