<?php

namespace App\Support\I18n;

/** I18N-4: a text was not stored because it broke a rule of TranslationGuard (or named a language that cannot hold it). */
final class TranslationRejected extends \DomainException
{
    /** @param list<string> $codes */
    public function __construct(public readonly array $codes)
    {
        parent::__construct('Translation rejected: ' . implode(', ', $codes));
    }
}
