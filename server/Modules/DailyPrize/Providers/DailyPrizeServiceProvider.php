<?php

namespace Modules\DailyPrize\Providers;

use App\Admin\Support\HandleActionRegistry;
use Illuminate\Support\ServiceProvider;

class DailyPrizeServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'DailyPrize';

    protected string $moduleNameLower = 'dailyprize';

    /** the manifest asks for its name and description as `daily_prize::feature.*` (the contract: the slug is the namespace of a feature's own keys), the code as `dailyprize::`: both words reach the same files */
    private const SLUG = 'daily_prize';

    public function boot(): void
    {
        HandleActionRegistry::register('daily_prize', [
            'deletePermissions' => [
                \Modules\DailyPrize\Entities\DailyGift::class => 'daily-gift',
                \Modules\DailyPrize\Entities\DailyGiftType::class => 'daily-prize',
            ],
        ]);
        // the reward screen of this feature: whoever can edit it may open the pickers (badges) from it
        \App\Admin\Support\PanelSlots::register('reward.screen', 'daily-gift', 'daily_prize', []);
        // the coin rows of the daily prize in the user's coin report (the base owns the report and names no daily-prize class)
        \Modules\Wallet\Support\UserCoinReportSources::register('daily_prize', 'dailyprize', fn (int $userId) => \Modules\DailyPrize\Entities\DailyUserGift::where(['user_id' => $userId, 'gift_type' => 'coins']));
        // the check-in and the tasks add-on pay their prizes through the reward engine on this surface; its coins are the DAILY_GIFT ledger line
        \App\Admin\Support\PanelSlots::register('wallet.credit_reason', 'daily-gift', self::SLUG, ['type' => 'daily_gift']);
        $this->callAfterResolving(\App\Rewards\RewardSurfaces::class, fn (\App\Rewards\RewardSurfaces $surfaces) => $surfaces->register(\Modules\DailyPrize\Support\PrizeTypes::SURFACE, self::SLUG, coinReason: 'daily-gift'));
        $this->registerTranslations();
        $this->loadMigrationsFrom(module_path($this->moduleName, 'Database/Migrations'));
    }

    public function register(): void
    {
        // one way to pay a prize: the daily prize itself and the daily tasks add-on both ask for it by this name
        $this->app->bind(\Modules\DailyPrize\Contracts\GrantsPrize::class, \Modules\DailyPrize\Services\PrizeGranter::class);
        $this->app->register(RouteServiceProvider::class);
    }

    public function registerTranslations(): void
    {
        $langPath = resource_path('lang/modules/'.$this->moduleNameLower);

        if (is_dir($langPath)) {
            $this->loadTranslationsFrom($langPath, $this->moduleNameLower);
            $this->loadTranslationsFrom($langPath, self::SLUG);
            $this->loadJsonTranslationsFrom($langPath);
        } else {
            $this->loadTranslationsFrom(module_path($this->moduleName, 'Resources/lang'), $this->moduleNameLower);
            $this->loadTranslationsFrom(module_path($this->moduleName, 'Resources/lang'), self::SLUG);
            $this->loadJsonTranslationsFrom(module_path($this->moduleName, 'Resources/lang'));
        }
    }
}
