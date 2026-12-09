<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Services\Agencies;

/** an agency's members, its owner or its BD changed between the deletion's read and its locks: the deletion starts over (AgencyDeletion) */
final class AgencyPeopleChanged extends \RuntimeException
{
    public static function bd(): self
    {
        return new self('bd', 1);
    }

    public function isTheBd(): bool
    {
        return $this->getCode() === 1;
    }
}
