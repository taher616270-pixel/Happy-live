<?php

namespace Modules\Ranking\Http\Controllers;

use App\Http\Controllers\Controller;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;
use Illuminate\Http\Request;
use Modules\Ranking\Ports\RankingSources;
use Modules\Ranking\Services\RankingService;

/**
 * Ranking > Ranking board: the boards of the app, read-only, for the people who run the platform. Every row comes from RankingService::panelBoard,
 * the same topN, hydration and row building the API answers with, so the figures here are the app's figures for the same class, period and limit.
 */
class RankingBoardController extends Controller
{
    public const PERMISSION = 'ranking.board.view';

    /** class (the API's `class`) => label key; the agency board shows only where a feature serves it */
    public const BOARDS = [2 => 'wealth', 1 => 'charm', 6 => 'games', 4 => 'lucky', 5 => 'agencies'];

    /** period (the API's `type`) => label key */
    public const PERIODS = [0 => 'hourly', 1 => 'daily', 2 => 'weekly', 3 => 'monthly'];

    public const LIMITS = [10, 30, 50];

    private function authorizeBoard(): void
    {
        $admin = Admin::user();
        abort_unless($admin && ($admin->can('*') || $admin->can(self::PERMISSION)), 403);
    }

    /** @return array<int, string> */
    private function boards(): array
    {
        return array_filter(self::BOARDS, fn ($label, $class) => $class !== 5 || app(RankingSources::class)->serves('agency'), ARRAY_FILTER_USE_BOTH);
    }

    public function index(Request $request, Content $content, RankingService $service)
    {
        $this->authorizeBoard();

        $boards = $this->boards();
        $class = (int) $request->query('class', 2);
        $class = isset($boards[$class]) ? $class : 2;
        $type = (int) $request->query('type', 1);
        $type = isset(self::PERIODS[$type]) ? $type : 1;
        $limit = (int) $request->query('limit', self::LIMITS[0]);
        $limit = in_array($limit, self::LIMITS, true) ? $limit : self::LIMITS[0];

        return $content
            ->title(__('Ranking board'))
            ->body(view('ranking::board', [
                'boards' => $boards,
                'periods' => self::PERIODS,
                'limits' => self::LIMITS,
                'class' => $class,
                'type' => $type,
                'limit' => $limit,
                'rows' => $service->panelBoard($class, $type, $limit),
            ]));
    }
}
