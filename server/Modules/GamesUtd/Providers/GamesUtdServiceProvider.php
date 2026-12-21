<?php

namespace Modules\GamesUtd\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\GamesUtd\Entities\GameProviderSetting;
use Modules\GamesUtd\Entities\PercentageGameUsers;
use Modules\GamesUtd\Observers\GameProviderSettingObserver;

/**
 * The provider's side of UTD Games.
 *
 * Routes/leader-cc-game.php is mounted by the base's RouteServiceProvider, not here: a module boots later, and its
 * routes would come after the /leader-cc-game catch-all of routes/web.php.
 */
class GamesUtdServiceProvider extends ServiceProvider
{
    /** @return array{blockers?:string[]} */
    public static function retiredGamesRemoval(string $slug): array
    {
        if ($slug !== 'games') {
            return [];
        }

        return ['blockers' => ['the games are part of UTD Games since 2.3.0, so they are not removed on their own: the upgrade of games_utd switches the old games module off and keeps every table and row. To take the games away, remove games_utd (its tables and the play log stay).']];
    }

    public function register(): void
    {
        $this->mergeConfigFrom(module_path('GamesUtd', 'Config/config.php'), 'games_utd');

        // The wallet of the second studio.
        $this->app->bind(\Modules\GamesUtd\Services\Wave\WaveWallet::class, \Modules\GamesUtd\Services\Wave\WaveWalletService::class);
    }

    public function boot(): void
    {
        // `feature:remove games` would close the games tab's switch and take the games' panel rows, so it is refused
        // by name: the games are part of UTD Games.
        \App\Features\RemovalChecks::register('games_utd.retired_games', fn (string $slug, array $manifest): array => self::retiredGamesRemoval($slug));
        $this->loadTranslationsFrom(module_path('GamesUtd', 'Resources/lang'), 'games_utd');
        $this->loadMigrationsFrom(module_path('GamesUtd', 'Database/Migrations'));
        $this->loadViewsFrom(module_path('GamesUtd', 'Resources/views'), 'games_utd');

        // The provider's percentage of a user, sent by get-user-info.
        User::resolveRelationUsing('gamePercentage', fn (User $user) => $user->hasOne(PercentageGameUsers::class));

        // The first studio's card on the Third Party settings page.
        \App\Admin\Support\PanelSlots::register('settings.third_party', 'games', 'games_utd', ['label' => 'Games', 'icon' => 'fa-gamepad', 'view' => 'games_utd::admin.settings.game']);

        // The second studio's card.
        \App\Admin\Support\PanelSlots::register('settings.third_party', 'games_studio', 'games_utd', ['label' => 'Games studio', 'icon' => 'fa-dice', 'view' => 'games_utd::admin.settings.studio_second']);

        // Which studios are closed, and the name an admin sees for each.
        \Modules\GamesUtd\Support\ProviderStudios::register(
            fn (): array => \Modules\GamesUtd\Support\Studios\StudioRegistry::closedCodes(),
            fn (string $code): ?string => \Modules\GamesUtd\Support\Studios\StudioRegistry::get($code) === null ? null : \Modules\GamesUtd\Support\Studios\StudioRegistry::title($code),
        );

        // The app's studio routes: the list and the launch link.
        if (! $this->app->routesAreCached()) {
            Route::prefix('api')->middleware('api')->group(module_path('GamesUtd', 'Routes/api.php'));
        }

        // The smallest win that shows the big-win banner, on Games > Games Settings.
        \Modules\GamesUtd\Support\SettingFields::register('game_bar', 'games_utd', [
            'config' => 'game_map_win_coins',
            'default' => 10000,
            'min' => 1,
            'label' => 'Games bar: the smallest win shown',
            'hint' => 'When a player wins this amount or more in one round, the win appears in the games bar for all users.',
            'order' => 10,
        ]);

        // A win above this number is marked on the page "Wins with no matching bet" (empty or 0 = no limit).
        \Modules\GamesUtd\Support\SettingFields::register('unmatched_win_limit', 'games_utd', [
            'config' => \Modules\GamesUtd\Support\WinMarker::LIMIT_CONFIG,
            'default' => 0,
            'min' => 0,
            'label' => 'Alert limit for a win with no matching bet',
            'hint' => 'A win with no bet of the same player in the same round, above this amount, is marked and shown first on the page Wins with no matching bet. 0 means no limit.',
            'order' => 20,
        ]);

        // A make-up order above this number is told to the admins (empty or 0 = no limit).
        \Modules\GamesUtd\Support\SettingFields::register('make_up_alert_limit', 'games_utd', [
            'config' => \Modules\GamesUtd\Support\ProviderWatch::MAKE_UP_LIMIT_CONFIG,
            'default' => 0,
            'min' => 0,
            'label' => 'Alert limit for a make-up order',
            'hint' => 'A make-up order is a win the studio sends again when the first call did not arrive. One above this amount is paid as usual, and the admins get an alert. 0 means no limit. A make-up order with no bet behind it always sends an alert.',
            'order' => 30,
        ]);

        // Whether the provider is on and a key is saved, never the key itself.
        \Illuminate\Support\Facades\View::composer('games_utd::admin.settings.game', fn ($view) => $view->with('utdSettings', \Modules\GamesUtd\Support\ProviderStatus::utdProvider()));

        // A games catalogue with no active provider is reported by appgo:watch-disk.
        \App\Support\WatchChecks::register('game_providers', 'games_utd', fn (): array => \Modules\GamesUtd\Support\ProviderStatus::watchRows());

        // The generic settings saver refuses the card's fields: it would store the provider key as a plain row.
        \App\Support\SettingsGuard::register('games_utd', new \Modules\GamesUtd\Support\ProviderFormRule());

        self::registerMiddlewareAliases($this->app['router']);
        self::registerObservers();
    }

    /** Clears the caches of the provider's table. */
    public static function registerObservers(): void
    {
        GameProviderSetting::observe(GameProviderSettingObserver::class);
    }

    public static function registerMiddlewareAliases($router): void
    {
        $router->aliasMiddleware('verify.game.signature', \Modules\GamesUtd\Http\Middleware\VerifyLeaderCCMiddleWare::class);
    }
}
