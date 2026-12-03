<?php

namespace Modules\SwitchAccount\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\SwitchAccount\Console\PurgeLoginLinkedAccounts;
use Modules\SwitchAccount\Services\EloquentAccountLinks;

class SwitchAccountServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $lang = module_path('SwitchAccount', 'Resources/lang');
        $this->loadTranslationsFrom($lang, 'switchaccount');
        $this->loadJsonTranslationsFrom($lang);
        $this->loadViewsFrom(module_path('SwitchAccount', 'Resources/views'), 'switchaccount');
        $this->loadMigrationsFrom(module_path('SwitchAccount', 'Database/Migrations'));

        if ($this->app->runningInConsole()) {
            $this->commands([PurgeLoginLinkedAccounts::class]);
        }
    }

    public function register(): void
    {
        // the base asks "are accounts linked" through this port; without this feature it binds the Null one
        $this->app->bind(\App\Support\Accounts\AccountLinks::class, EloquentAccountLinks::class);

        $this->app->register(RouteServiceProvider::class);
    }
}
