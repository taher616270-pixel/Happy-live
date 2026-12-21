<?php

namespace Modules\GamesUtd\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\FailureForLog;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** The report of the orders that have more than one record in the play archive, grouped by order and player. */
class CoinGameArchiveReportController extends Controller
{
    private const PER_PAGE = 50;

    public function htmlReport(Request $request)
    {
        try {
            $page = max(1, (int) $request->query('page', 1));
            $totals = DB::query()->fromSub($this->duplicates(), 'dups')->selectRaw('
                COUNT(*) as duplicates,
                COUNT(DISTINCT order_id) as total_duplicate_orders,
                COALESCE(SUM(record_count), 0) as total_records_affected,
                COALESCE(SUM(total_deduct), 0) as total_coins_deducted,
                COALESCE(SUM(total_add), 0) as total_coins_added,
                COUNT(DISTINCT user_id) as affected_users_count
            ')->first();

            $rows = $this->duplicates()->orderByDesc('order_id')->orderBy('user_id')->forPage($page, self::PER_PAGE)->get();
            $users = DB::table('users')->whereIn('id', $rows->pluck('user_id')->unique()->all())->select('id', 'name', 'coin_balance')->get()->keyBy('id');

            $records = $rows->map(function ($row) use ($users) {
                $user = $users->get($row->user_id);
                $net = (int) $row->total_add - (int) $row->total_deduct;
                $balance = (int) ($user->coin_balance ?? 0);

                return [
                    'order_id' => $row->order_id,
                    'user_id' => $row->user_id,
                    'user_name' => $user->name ?? __('Unknown'),
                    'record_count' => (int) $row->record_count,
                    'total_deduct' => (int) $row->total_deduct,
                    'total_add' => (int) $row->total_add,
                    'net_change' => $net,
                    'current_coin_balance' => $balance,
                    'expected_coin_balance_after_changes' => $balance - $net,
                    'first_created_at' => $row->first_created_at,
                ];
            });

            return view('games::coin_game_archive_report', [
                'summary' => $totals,
                'records' => new LengthAwarePaginator($records, (int) $totals->duplicates, self::PER_PAGE, $page, ['path' => $request->url()]),
                'timestamp' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::error('CoinGameArchiveReport failed', FailureForLog::of($e));

            return response()->view('games::coin_game_archive_report_error', ['retry' => $request->fullUrl()], 500);
        }
    }

    private function duplicates(): Builder
    {
        return DB::table('coin_game_users_archive')
            ->selectRaw('
                order_id,
                user_id,
                COUNT(*) as record_count,
                SUM(CASE WHEN type = 0 THEN coins ELSE 0 END) as total_deduct,
                SUM(CASE WHEN type = 1 THEN coins ELSE 0 END) as total_add,
                MIN(created_at) as first_created_at
            ')
            ->whereNotNull('order_id')
            ->groupBy('order_id', 'user_id')
            ->havingRaw('COUNT(*) > 1');
    }
}
