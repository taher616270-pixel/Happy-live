<?php

namespace App\Support\I18n;

use RuntimeException;

/** A language that still has texts to translate cannot be the default: the default is what every empty text falls back to. */
final class LanguageDefaultRefused extends RuntimeException
{
    public function __construct(public readonly string $language, public readonly int $missing)
    {
        parent::__construct("language {$language} has {$missing} untranslated text(s)");
    }
}
