<?php

declare(strict_types=1);

namespace Modules\AdvancedLogin\Services\Social;

/** Who the platform says the caller is: the id is what the platform signed or returned for OUR app's code, never a value the caller named. */
final class SocialIdentity
{
    public function __construct(
        public readonly string $id,
        public readonly ?string $name = null,
        public readonly ?string $email = null,
    ) {
    }
}
