<?php

namespace Modules\GamesUtd\Http\Controllers\Web;

use App\Admin\Controllers\MainController;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;
use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Support\WinMarker;

/**
 * Games > Wins with no matching bet: the wins the provider paid with no bet of the same player in the same round
 * (f_games_utd__game_win_marks, matched = 0). Browse only, those over the limit first.
 */
class UnmatchedWinController extends MainController
{
    public $permission_name = 'unmatched-wins';

    public const PERMISSION = 'games_utd.browse-unmatched-wins';

    public const PER_PAGE = 30;

    /**
     * The reward types the provider documents (3 to 6 have no bet before them); any other number is shown as a
     * number.
     */
    public const REWARD_TYPES = [
        3 => 'Piggy bank',
        4 => 'Daily board',
        5 => 'Weekly board',
        6 => 'Beginner task',
    ];

    public function index(Content $content)
    {
        if (! Admin::user()->can('*')) {
            Permission::check(self::PERMISSION);
        }

        $f = request()->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'user_id' => ['nullable', 'integer', 'min:1'],
            'reward_type' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'min_coins' => ['nullable', 'integer', 'min:0'],
            'max_coins' => ['nullable', 'integer', 'min:0'],
        ]);

        $marks = DB::table('f_games_utd__game_win_marks as m')
            ->leftJoin('users as u', 'u.id', '=', 'm.user_id')
            ->where('m.matched', 0)
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('m.created_at', '>=', $v . ' 00:00:00'))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('m.created_at', '<=', $v . ' 23:59:59'))
            ->when($f['user_id'] ?? null, fn ($q, $v) => $q->where('m.user_id', $v))
            ->when(($f['reward_type'] ?? null) !== null, fn ($q) => $q->where('m.reward_type', (int) $f['reward_type']))
            ->when(($f['min_coins'] ?? null) !== null, fn ($q) => $q->where('m.coins', '>=', (int) $f['min_coins']))
            ->when(($f['max_coins'] ?? null) !== null, fn ($q) => $q->where('m.coins', '<=', (int) $f['max_coins']))
            ->orderByDesc('m.over_limit')
            ->orderByDesc('m.id')
            ->select('m.id', 'm.user_id', 'm.order_id', 'm.game_id', 'm.round_id', 'm.reward_type', 'm.coins', 'm.source', 'm.over_limit', 'm.source_ip', 'm.created_at', 'u.name as user_name')
            ->paginate(self::PER_PAGE);

        return $content
            ->title(__('Wins with no matching bet'))
            ->description(__('Wins the provider paid with no bet of the same player in the same round'))
            ->view('games_utd::admin.unmatched_wins', [
                'marks' => $marks,
                'limit' => WinMarker::limit(),
                'rewardTypes' => self::REWARD_TYPES,
            ]);
    }
}
