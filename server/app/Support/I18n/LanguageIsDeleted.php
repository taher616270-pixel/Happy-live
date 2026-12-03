<?php

namespace App\Support\I18n;

/** I18N-1: a language with this code was deleted and is still inside the retention window; it is restored or purged, never silently re-created. */
final class LanguageIsDeleted extends \DomainException
{
    public function __construct(public readonly string $languageCode)
    {
        parent::__construct("Language '{$languageCode}' was deleted; restore it (its translations come back) or run i18n:purge-language first.");
    }
}
