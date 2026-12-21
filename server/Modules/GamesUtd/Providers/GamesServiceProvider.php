<?php

namespace Modules\GamesUtd\Providers;

use App\Admin\Support\HandleActionRegistry;
use App\Admin\Support\PanelSlots;
use Modules\GamesUtd\Services\CoinReportGames;
use Modules\GamesUtd\Services\GamesDashboardCards;
use App\Models\User;
use Modules\Wallet\Support\ProfitSources\ProfitSources;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\GamesUtd\Console\AggregateCoinGameUsers;
use Modules\GamesUtd\Console\AggregateOldCoinGameUsers;
use Modules\GamesUtd\Console\ArchiveCoinGameUsers;
use Modules\GamesUtd\Console\BackfillGamesUnlocks;
use Modules\GamesUtd\Entities\AllGame;
use Modules\GamesUtd\Entities\CoinGameUser;
use Modules\GamesUtd\Support\CoinGameProfitSource;

/**
 * The catalogue side of UTD Games: who may see the games, the ranking and profit feeds, the play log, the app routes
 * and the panel screens. The provider's side is GamesUtdServiceProvider.
 */
class GamesServiceProvider extends ServiceProvider
{
    /**
     * Whether the separate games module of before 2.3.0 (Modules/Games) is still switched on. It registers all of
     * this itself until the upgrade task SwitchOffTheRetiredGamesModule switches it off, so this provider waits:
     * registering twice would answer every route, panel place and feature call two times.
     */
    public static function retiredModuleOn(?string $statusesFile = null, ?string $modulesPath = null): bool
    {
        if ($statusesFile !== null || $modulesPath !== null) {
            $file = $statusesFile ?? (string) config('modules.activators.file.statuses-file', base_path('modules_statuses.json'));
            $statuses = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];

            return is_array($statuses) && ($statuses['Games'] ?? false) === true
                && is_file(($modulesPath ?? base_path('Modules')) . '/Games/module.json');
        }

        // The module loader caches its list, so no file is read here.
        return self::$retiredOn ??= \Nwidart\Modules\Facades\Module::has('Games') && \Nwidart\Modules\Facades\Module::isEnabled('Games');
    }

    private static ?bool $retiredOn = null;

    /** For tests that change the module switches. */
    public static function forgetRetiredModule(): void
    {
        self::$retiredOn = null;
    }

    public function register(): void
    {
        if (self::retiredModuleOn()) {
            return;
        }
        $this->app->bind(\Modules\GamesUtd\Ports\GameTopGamers::class, \Modules\GamesUtd\Support\TopGamers::class);
        $this->app->scoped(\Modules\GamesUtd\Services\EloquentUserGameStats::class);
        // The coins won, read when the ranking rebuilds a board.
        $this->callAfterResolving(\Modules\Ranking\Ports\ScoreHistories::class, fn (\Modules\Ranking\Ports\ScoreHistories $histories) => $histories->register(new \Modules\GamesUtd\Support\GamesScoreHistory()));
    }

    public function boot(): void
    {
        if (self::retiredModuleOn()) {
            return;
        }
        $this->loadTranslationsFrom(module_path('GamesUtd', 'Resources/lang'), 'games');
        // The same rows the GameTopGamers port gives, for the home top-avatars block.
        \App\Support\FeatureCalls::register('games.top_gamers', 'games_utd', fn (): array => app(\Modules\GamesUtd\Support\TopGamers::class)->topGamers());
        // The coins BET in a window, today's rows and the archive together: one user's total, and the users over a
        // threshold page by page. See FEATURE.md, "For developers".
        \App\Support\FeatureCalls::register('games.bet_total', 'games_utd', fn (int $userId, \Carbon\CarbonInterface $from, \Carbon\CarbonInterface $to): int => app(\Modules\GamesUtd\Support\BetTotals::class)->forUser($userId, $from, $to));
        \App\Support\FeatureCalls::register('games.bettors_over', 'games_utd', fn (\Carbon\CarbonInterface $from, \Carbon\CarbonInterface $to, int $min, int $afterUserId, int $limit): array => app(\Modules\GamesUtd\Support\BetTotals::class)->usersOver($from, $to, $min, $afterUserId, $limit));
        // The enabled games as pictures for another feature's page (name, icon url, order); cached until a game
        // changes.
        \App\Support\FeatureCalls::register('games.enabled_icons', 'games_utd', fn (int $limit = \Modules\GamesUtd\Support\EnabledIcons::DEFAULT_LIMIT): array => app(\Modules\GamesUtd\Support\EnabledIcons::class)->list($limit));
        \Modules\GamesUtd\Entities\AllGame::saved(fn () => \Modules\GamesUtd\Support\EnabledIcons::forget());
        \Modules\GamesUtd\Entities\AllGame::deleted(fn () => \Modules\GamesUtd\Support\EnabledIcons::forget());
        // The activity kind daily tasks may ask for. The provider's settle call raises it.
        \App\Events\Users\UserActivity::registerKind('games.match_played', 'Play a game round', 'games_utd');
        // The columns and relations of the users list that this feature's cells read.
        \App\Admin\Support\PanelSlots::register('users.scope', 'users_list_games', 'games_utd', [
            'apply' => function (object $model): void {
                $model->addSelect(['can_play']);
            },
            'screens' => ['users'],
        ]);
        // The app sends its games-image time as `games_image_time`; the answer carries `images`.
        \App\Support\VersionPayload::register('images', 'games_utd', fn (array $ctx): bool => app(\App\Http\Controllers\VersionController::class)->isUpdated('images_updated_at', @$ctx['request']->games_image_time));
        \App\Support\VersionPayload::register('is_games_active', 'games_utd', fn (): bool => (bool) \App\Services\AppFeatureService::isEnable('games'));

        // The panel routes that are not registry screens.
        $this->loadRoutesFrom(module_path('GamesUtd', 'Routes/admin.php'));

        $this->loadMigrationsFrom(module_path('GamesUtd', 'Database/Migrations'));
        $this->loadViewsFrom(module_path('GamesUtd', 'Resources/views'), 'games');

        if (! $this->app->routesAreCached()) {
            Route::prefix('api')->middleware('api')->group(module_path('GamesUtd', 'Routes/games-api.php'));
            Route::middleware('web')->group(module_path('GamesUtd', 'Routes/web.php'));
        }

        // The relations of User this feature owns: the user's game and his coin-game rows.
        User::resolveRelationUsing('nowGame', fn (User $user) => $user->belongsTo(AllGame::class, 'game_id'));
        User::resolveRelationUsing('coinGameUser', fn (User $user) => $user->hasMany(CoinGameUser::class));

        // The flag the app reads to show the games.
        \App\Support\UserPayload::extend('my_data', 'games_utd', fn (User $user) => ['game_available' => $this->app->make(\Modules\GamesUtd\Services\GamesVisibility::class)->visible($user)]);
        \App\Support\UserPayload::extend('show_user', 'games_utd', fn (User $user) => ['game_available' => $this->app->make(\Modules\GamesUtd\Services\GamesVisibility::class)->seen($user) ? 1 : 0]);

        // The English translation of a game's name is also written to the old `name_en` column for code that still
        // reads it.
        \App\Support\I18n\TranslatableRegistry::writer('all_games', 'name', function (int $id, string $language, string $text): void {
            if ($language === 'en' && \Illuminate\Support\Facades\Schema::hasColumn('all_games', 'name_en')) {
                \Illuminate\Support\Facades\DB::table('all_games')->where('id', $id)->update(['name_en' => $text === '' ? null : $text]);
            }
        });

        // The "can play" button of the users and hosts lists.
        if (! class_exists('App\Admin\Actions\CanPlaySwitchAction', false)) {
            class_alias(\Modules\GamesUtd\Admin\Actions\CanPlaySwitchAction::class, 'App\Admin\Actions\CanPlaySwitchAction');
        }
        // The coin games' rows and cards on the user statistics screen.
        $stats = fn () => $this->app->make(\Modules\GamesUtd\Services\EloquentUserGameStats::class);
        PanelSlots::register(\App\Admin\Support\UserStatisticParts::ROW, 'coin_games.earned', 'games_utd', ['side' => 'earned', 'key' => 'coin_games', 'label' => 'coin_games', 'value' => fn (User $u) => $stats()->coinsWon($u)]);
        PanelSlots::register(\App\Admin\Support\UserStatisticParts::ROW, 'coin_games.losed', 'games_utd', ['side' => 'losed', 'key' => 'coin_games', 'label' => 'coin_games', 'value' => fn (User $u) => $stats()->coinsLost($u)]);
        PanelSlots::register(\App\Admin\Support\UserStatisticParts::CARD, 'game_winnings', 'games_utd', ['label' => 'Game Winnings', 'icon' => 'fa-gamepad', 'tone' => 'success', 'order' => 70, 'value' => fn (User $u) => (float) $stats()->coinsWon($u), 'sub' => fn (User $u) => $stats()->rounds($u) . ' ' . trans('rounds')]);
        PanelSlots::register(\App\Admin\Support\UserStatisticParts::CARD, 'game_losses', 'games_utd', ['label' => 'Game Losses', 'icon' => 'fa-gamepad', 'tone' => 'danger', 'order' => 71, 'value' => fn (User $u) => (float) $stats()->coinsLost($u)]);

        // The "can play" switch of the users' and hosts' forms.
        PanelSlots::register(\App\Admin\Support\UserFormFields::PLACE, 'can_play', 'games_utd', [
            'apply' => fn (\Encore\Admin\Form $form, string $screen) => \Modules\GamesUtd\Admin\Support\CanPlayFormField::apply($form),
            'screens' => ['shared-users', 'agency-users'],
            'order' => 30,
        ]);
        \App\Admin\Support\UserRowActions::register('can-play-switch', 'games_utd', fn ($row) => new \Modules\GamesUtd\Admin\Actions\CanPlaySwitchAction(), 'can-Play-switch', 15, null, ['users', 'hosts']);

        $this->commands([AggregateCoinGameUsers::class, AggregateOldCoinGameUsers::class, ArchiveCoinGameUsers::class, BackfillGamesUnlocks::class]);
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('coin_game:archive')
                ->dailyAt('07:00')
                ->withoutOverlapping()
                ->runInBackground();

            $schedule->command('coin-game:aggregate')
                ->dailyAt('07:00')
                ->withoutOverlapping()
                ->runInBackground();
        });

        // The pieces this feature adds to the base panel screens.
        PanelSlots::register('dashboard.tab', 'game', 'games_utd', ['label' => 'Game', 'icon' => 'fa-gamepad', 'view' => 'games::dashboard.game_tab', 'platform_profit' => true]);
        foreach ([
            'gameSummary' => ['statistics/game-summary', 'summary'],
            'gameTopGames' => ['statistics/game-top-games', 'topGames'],
            'gameTopUsers' => ['statistics/game-top-users', 'topUsers'],
        ] as $action => [$uri, $method]) {
            PanelSlots::register('dashboard.card', $action, 'games_utd', [
                'uri' => $uri,
                'handler' => fn (\Illuminate\Http\Request $r, \App\Admin\Support\DashboardCardScope $scope) => GamesDashboardCards::$method($r, $scope),
                'permission' => 'browse-games',
                'portals' => ['admin'],
            ]);
        }
        PanelSlots::register('coin_report.tab', 'games', 'games_utd', [
            'label' => 'Games',
            'grid' => fn () => CoinReportGames::grid(),
            'cards' => fn () => CoinReportGames::cards(),
        ]);
        PanelSlots::register('default_screen.option', 'game', 'games_utd', [
            'label' => 'Game',
            // The slot of the app's bottom bar.
            'nav_tab' => 2,
            'nav_label' => 'استكشاف / Explore (or Games)',
            'enabled' => fn () => (\App\Helpers\Common::getSettingValue('game_status') ?? 1) == 1,
        ]);

        // The Game board of the ranking prizes: its tab, filter and payout.
        if (class_exists(\Modules\RankingReward\Support\RewardBoards::class)) {
            \Modules\RankingReward\Support\RewardBoards::register('game', 'game', (new \Modules\GamesUtd\Support\GamesRewardBoard())->__invoke(...));
        }

        self::registerHandleActions();
        $this->app->make(ProfitSources::class)->register(new CoinGameProfitSource());
    }

    public static function registerHandleActions(): void
    {
        HandleActionRegistry::register('games', [
            'actions' => [
                \Modules\GamesUtd\Admin\Actions\CanPlaySwitchAction::class => ['models' => [User::class], 'permissions' => ['can-Play-switch-users', 'can-Play-switch-hosts']],
            ],
            'deletePermissions' => [
                AllGame::class => 'games',
                CoinGameUser::class => 'user-coin-report',
            ],
        ]);
    }
}
