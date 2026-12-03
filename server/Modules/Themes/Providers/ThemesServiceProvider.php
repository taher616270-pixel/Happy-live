<?php

namespace Modules\Themes\Providers;

use App\Features\ManifestSlots;
use App\Support\FeatureCalls;
use App\Support\VersionPayload;
use Illuminate\Support\ServiceProvider;
use Modules\Themes\Services\DeclaredLooks;
use Modules\Themes\Services\ThemeBook;

/**
 * The themes feature: a theme is a name and a look per page; the admin builds themes (or starts from a template) and turns one on, and
 * the config answer carries the active one. The features declare their pages and looks (`slots.theme_looks`); this feature never names a look.
 */
class ThemesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // the slot a feature.json declares its pages and looks in: the themes feature owns the concept, the base knows nothing of it
        ManifestSlots::register('themes', 'theme_looks', 'list', fn (array $items, array $m): array => DeclaredLooks::problems($items, $m));
    }

    public function boot(): void
    {
        // what the app is told (the config answer): the active theme as {id, name, looks, version} (an empty theme when none is active); and the version alone,
        // so an app that stored the answer knows when to fetch it again
        VersionPayload::register('theme', 'themes', fn (): array => ThemeBook::answer());
        VersionPayload::register('themes_version', 'themes', fn (): string => ThemeBook::version());
        // asked by the panel's colours page (the base): true while the theme in force has colours of its own, so the panel's colours do not reach the app
        FeatureCalls::register('themes.fixed_colors_active', 'themes', fn (): bool => ThemeBook::fixedColorsActive());
        $this->loadMigrationsFrom(module_path('Themes', 'Database/Migrations'));
        $this->loadViewsFrom(module_path('Themes', 'Resources/views'), 'themes');
    }
}
