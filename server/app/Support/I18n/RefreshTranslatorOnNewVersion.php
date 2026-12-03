<?php

namespace App\Support\I18n;

/**
 * I18N-2: Octane keeps the translator (and everything it has loaded) for the life of the worker, and only flushes its parsed
 * keys between requests. A version bump alone therefore never reaches a worker that is already running. On every request this
 * compares the versions the worker holds with the current ones - one cache read per language it has loaded - and drops the
 * translator's loaded lines when any moved, so the next lookup reloads them through DbBackedLoader.
 */
class RefreshTranslatorOnNewVersion
{
    public function handle($event): void
    {
        $app = $event->sandbox ?? app();

        if (! $app->resolved('translation.loader')) {
            return;
        }

        $loader = $app->make('translation.loader');
        if ($loader instanceof DbBackedLoader && $loader->holdsStaleBundle()) {
            $loader->forgetHeld();
            $app->make('translator')->setLoaded([]);
        }
    }
}
