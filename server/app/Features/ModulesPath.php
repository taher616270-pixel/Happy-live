<?php

declare(strict_types=1);

namespace App\Features;

/** The folder the feature commands read the modules from: config('features.modules_path') when a test sets it, else the Modules folder of this application. */
final class ModulesPath
{
    public static function get(): string
    {
        return (string) (config('features.modules_path') ?: base_path('Modules'));
    }
}
