<?php

namespace App\Providers;

use App\Support\I18n\DbBackedLoader;
use App\Features\FeatureRegistry;
use Illuminate\Contracts\Translation\Loader;
use Illuminate\Support\ServiceProvider;

/** I18N-2: puts the database layer between the translator and the language files. */
class I18nServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->extend('translation.loader', function ($files, $app) {
            $loader = new DbBackedLoader($files);

            // the translator keeps every language it has loaded; a path added after that (a feature's JSON texts, added while the
            // providers boot) must not be missing from it for the life of the process, whoever looked a text up first
            $loader->whenSourceAdded(function () use ($app): void {
                if ($app->resolved('translator')) {
                    $app->make('translator')->setLoaded([]);
                }
            });

            return $loader;
        });
    }

    /**
     * The name and the description of a feature are asked as <slug>::feature.name, but a module registers its texts under the name it likes
     * (daily_prize against 'dailyprize'), and the panel then prints the key. After every provider has booted, each installed feature that has a
     * Resources/lang and no namespace of its slug gets one. A namespace somebody registered already is never touched.
     */
    public function boot(): void
    {
        $this->app->booted(function (): void {
            $slugs = [];
            foreach (FeatureRegistry::make()->all() as $slug => $manifest) {
                $slugs[(string) $slug] = (string) ($manifest['module'] ?? '');
            }
            self::registerSlugNamespaces($this->app->make('translator')->getLoader(), $slugs);
        });
    }

    /** @param array<string,string> $slugs feature slug => module folder */
    public static function registerSlugNamespaces(Loader $loader, array $slugs): void
    {
        $known = $loader->namespaces();
        foreach ($slugs as $slug => $dir) {
            $path = base_path('Modules/'.$dir.'/Resources/lang');
            if ($dir === '' || isset($known[$slug]) || ! is_dir($path)) {
                continue;
            }
            $loader->addNamespace($slug, $path);
        }
    }
}
