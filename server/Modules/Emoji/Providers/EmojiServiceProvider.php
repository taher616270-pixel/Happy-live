<?php

namespace Modules\Emoji\Providers;

use Illuminate\Support\ServiceProvider;

class EmojiServiceProvider extends ServiceProvider
{
    /**
     * @var string $moduleName
     */
    protected $moduleName = 'Emoji';

    /**
     * @var string $moduleNameLower
     */
    protected $moduleNameLower = 'emoji';

    /**
     * Boot the application events.
     *
     * @return void
     */
    public function boot()
    {
        // the emojis grid keeps its row selector
        \App\Admin\Support\PanelSlots::register('grid.row_selector', 'emojis', 'emoji', ['path' => 'emojis']);
        // the drag-and-drop reorder of the emoji categories (the permission of its screen, and the two caches a raw reorder bypasses)
        \App\Admin\Support\SortableModels::register(\Modules\Emoji\Entities\EmojiCategory::class, 'emoji-categories', function (): void {
            \App\Support\TaggedCache::flush(['emojis']);
            \Illuminate\Support\Facades\Cache::forget('emoji_categories');
        });
        // the app-check flag "the emoji list changed since the client's copy"
        \App\Support\VersionPayload::register('cache_update.emoji', 'emoji', fn () => app(\App\Http\Controllers\VersionController::class)->isUpdated('emoji_updated_at', request()->emoji_time));
        \App\Support\Media\MediaAuditTargets::register('emojis', 'emoji', 'image_type', \App\Services\Media\MediaTypeResolver::CONTEXT_ANIMATED_WEBP, \Modules\Emoji\Entities\Emoji::class, 'rooms');
        // what the panel's shared executors may run for the emoji screens (values the base policy held before the move)
        \App\Admin\Support\HandleActionRegistry::register('rooms', [
            'actions' => [
                \Modules\Emoji\Actions\MoveEmojiCategoryAction::class => ['models' => [\Modules\Emoji\Entities\Emoji::class], 'permissions' => ['move-switch-emoji']],
                \Modules\Emoji\Actions\Grid\MoveGroupEmoji::class => ['models' => [\Modules\Emoji\Entities\Emoji::class], 'permissions' => ['move-switch-emoji']],
            ],
            'deletePermissions' => [
                \Modules\Emoji\Entities\Emoji::class => 'emoji',
                \Modules\Emoji\Entities\EmojiCategory::class => 'emoji-categories',
            ],
        ]);
        $this->registerTranslations();
        $this->registerConfig();
        // the emoji category form draws view('emoji::multi_lang_tabs') from Resources/views: without the namespace add and edit died with "No hint path defined for [emoji]"
        $this->registerViews();
        $this->loadMigrationsFrom(module_path($this->moduleName, 'Database/Migrations'));
    }

    /**
     * Register the service provider.
     *
     * @return void
     */
    public function register()
    {
        $this->app->register(RouteServiceProvider::class);
    }

    /**
     * Register config.
     *
     * @return void
     */
    protected function registerConfig()
    {
        $this->publishes([
            module_path($this->moduleName, 'Config/config.php') => config_path($this->moduleNameLower . '.php'),
        ], 'config');
        $this->mergeConfigFrom(
            module_path($this->moduleName, 'Config/config.php'), $this->moduleNameLower
        );
    }

    /**
     * Register views.
     *
     * @return void
     */
    public function registerViews()
    {
        $viewPath = resource_path('views/modules/' . $this->moduleNameLower);

        $sourcePath = module_path($this->moduleName, 'Resources/views');

        $this->publishes([
            $sourcePath => $viewPath
        ], ['views', $this->moduleNameLower . '-module-views']);

        $this->loadViewsFrom(array_merge($this->getPublishableViewPaths(), [$sourcePath]), $this->moduleNameLower);
    }

    /**
     * Register translations.
     *
     * @return void
     */
    public function registerTranslations()
    {
        $langPath = resource_path('lang/modules/' . $this->moduleNameLower);

        if (is_dir($langPath)) {
            $this->loadTranslationsFrom($langPath, $this->moduleNameLower);
        } else {
            $this->loadTranslationsFrom(module_path($this->moduleName, 'Resources/lang'), $this->moduleNameLower);
        }
    }

    /**
     * Get the services provided by the provider.
     *
     * @return array
     */
    public function provides()
    {
        return [];
    }

    private function getPublishableViewPaths(): array
    {
        $paths = [];
        foreach (\Config::get('view.paths') as $path) {
            if (is_dir($path . '/modules/' . $this->moduleNameLower)) {
                $paths[] = $path . '/modules/' . $this->moduleNameLower;
            }
        }
        return $paths;
    }
}
