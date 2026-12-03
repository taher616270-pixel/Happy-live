<?php

namespace App\Support\I18n;

/** I18N-1: a language cannot be deleted because the fallback chain still needs it. */
final class LanguageDeletionRefused extends \DomainException
{
    public const IS_DEFAULT = 'is_default';

    public const LAST_ENABLED = 'last_enabled';

    public const PURGE_ONLY = 'purge_only';

    public const NOT_DELETED = 'not_deleted';

    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }

    public static function isDefault(string $code): self
    {
        return new self(self::IS_DEFAULT, "Language '{$code}' is the default language; choose another enabled default first.");
    }

    public static function notDeleted(string $code): self
    {
        return new self(self::NOT_DELETED, "Language '{$code}' is not deleted; only a deleted language can be purged.");
    }

    public static function purgeOnly(string $code): self
    {
        return new self(self::PURGE_ONLY, "Language '{$code}' can only be removed for good by i18n:purge-language (retention window and a confirmed count).");
    }

    public static function lastEnabled(string $code): self
    {
        return new self(self::LAST_ENABLED, "Language '{$code}' is the last enabled language.");
    }
}
