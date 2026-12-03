<?php

namespace Tests\Support;

/** Puts the user-info registrations back after a test flushed them: the static registrars of the installed features, whichever of them exist. */
final class UserInfoSectionsRegistry
{
    public static function restore(): void
    {
        foreach (\Nwidart\Modules\Facades\Module::allEnabled() as $module) {
            $name = $module->getName();
            $provider = 'Modules' . chr(92) . $name . chr(92) . 'Providers' . chr(92) . $name . 'ServiceProvider';
            if (class_exists($provider) && method_exists($provider, 'registerUserInfoSections')) {
                $provider::registerUserInfoSections();
            }
        }
    }
}
