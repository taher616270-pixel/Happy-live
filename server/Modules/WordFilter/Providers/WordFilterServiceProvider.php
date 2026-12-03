<?php

declare(strict_types=1);

namespace Modules\WordFilter\Providers;

use App\Admin\Support\HandleActionRegistry;
use App\Admin\Support\PanelSlots;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\WordFilter\Contracts\BadWords;
use Modules\WordFilter\Entities\SensitiveWord;
use Modules\WordFilter\Http\Middleware\RejectBannedWords;
use Modules\WordFilter\Support\BadWordsList;
use Modules\WordFilter\Support\BannedText;
use Modules\WordFilter\Support\TextFields;

/**
 * The word filter: one list of words per language (the panel screen), the gate that refuses a request whose declared text field holds
 * one (422 word_filter.banned_word), and the list the app downloads. What it plugs into the base: the `text.fields` panel slot (the
 * fields a feature says carry typed text), the `text.check` slot (a form that must refuse a banned word asks it), and the api
 * middleware group.
 */
class WordFilterServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(BadWordsList::class);
        $this->app->bind(BadWords::class, BadWordsList::class);
    }

    public function boot(): void
    {
        $this->loadJsonTranslationsFrom(module_path('WordFilter', 'Resources/lang'));
        $this->loadTranslationsFrom(module_path('WordFilter', 'Resources/lang'), 'word_filter');
        $this->loadViewsFrom(module_path('WordFilter', 'Resources/views'), 'word_filter');
        $this->loadMigrationsFrom(module_path('WordFilter', 'Database/Migrations'));

        Route::prefix('api')->middleware('api')->group(module_path('WordFilter', 'Routes/api.php'));
        $this->app['router']->pushMiddlewareToGroup('api', RejectBannedWords::class);

        // the text fields of the base's own screens (a feature declares its own in the `text.fields` slot)
        $api = trim('api/' . trim((string) config('app.api_prefix'), '/'), '/');
        TextFields::register('base', [
            $api . '/profile/update' => ['name', 'bio', 'chat_id'],
            $api . '/auth/register' => ['name'],
            $api . '/auth/email/register' => ['name'],
        ]);

        // a base form that takes a name asks every `text.check` entry; this one refuses a name holding a listed word
        PanelSlots::register('text.check', 'word_filter', 'word_filter', [
            'refuses' => fn (string $text): ?string => app(BannedText::class)->in($text) ? __('This name has a word that is not allowed') : null,
        ]);

        HandleActionRegistry::register('word_filter', [
            'deletePermissions' => [SensitiveWord::class => 'sensitive-word'],
        ]);
    }
}
