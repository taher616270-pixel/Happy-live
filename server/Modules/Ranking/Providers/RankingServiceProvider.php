<?php

namespace Modules\Ranking\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Ranking\Console\BackfillGameRankingCommand;
use Modules\Ranking\Console\FreezeLegacyWeekCommand;
use Modules\Ranking\Console\RankingBackfillCommand;
use Modules\Ranking\Services\RankingVisibility;
use Modules\Ranking\Support\ScoreFeed;
use Modules\Ranking\Ports\RankingFeed;
use Modules\Ranking\Ports\ScoreVisibility;

/**
 * The ranking boards (wealth, charm, lucky, games, agency): the Redis score service, the board read paths and
 * the ranking routes. It listens to the base through ports (a gift was booked, a game was played) and answers the
 * other features through the ports they declared; the base never names a class of this module.
 */
class RankingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // the base tells "a gift was booked / a game was won" through this port; without this feature it binds the Null one
        $this->app->bind(RankingFeed::class, ScoreFeed::class);

        // Request-scoped ranking visibility: decides, per row, whether an absolute score may leave the server. Scoped (not
        // singleton) because the answer is per-viewer and Octane keeps workers alive between requests - a singleton would
        // serve one user's grants to the next.
        $this->app->scoped(RankingVisibility::class, fn () => RankingVisibility::forViewer(auth()->user()));
        // and the same answer, handed to the features that draw rows through the base's port
        $this->app->scoped(ScoreVisibility::class, fn ($app) => $app->make(RankingVisibility::class));
        \App\Support\FeatureCalls::registerObject('ranking_feed', 'ranking', fn () => app(RankingFeed::class), ['add', 'addBatch', 'gamePlayed']);
        \App\Support\FeatureCalls::registerObject('score_visibility', 'ranking', fn () => app(ScoreVisibility::class), ['maySeeAgencyScore']);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([RankingBackfillCommand::class, BackfillGameRankingCommand::class, FreezeLegacyWeekCommand::class]);
        }

        // Unified ranking safety-net: rebuild the CURRENT bucket of every (section, period) Redis sorted set from the DB
        // source-of-truth, so the real-time RankingScoreService::add() path self-heals after a Redis flush/deploy and never
        // drifts for long. Atomic temp-key + RENAME per bucket (no double-count). Also covers the games section.
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('ranking:backfill')
                ->everyFifteenMinutes()
                ->withoutOverlapping()
                ->appendOutputTo(storage_path('logs/ranking-backfill.log'))
                ->runInBackground();
        });

        // the one migration of the module: the app_features switch row an existing server lacks
        $this->loadMigrationsFrom(module_path('Ranking', 'Database/Migrations'));

        $this->loadViewsFrom(module_path('Ranking', 'Resources/views'), 'ranking');

        if (! $this->app->routesAreCached()) {
            Route::prefix('api')
                ->middleware('api')
                ->group(module_path('Ranking', 'Routes/api.php'));
            // the panel page of the podium frames (Ranking > Podium frames)
            Route::middleware('web')->group(module_path('Ranking', 'Routes/web.php'));
        }
    }
}
