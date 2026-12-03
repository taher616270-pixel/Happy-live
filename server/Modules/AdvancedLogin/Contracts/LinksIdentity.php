<?php

declare(strict_types=1);

namespace Modules\AdvancedLogin\Contracts;

use App\Models\User;

/**
 * A sign-in method that can say, about the signed-in person only, whether their account holds its identity and a masked hint of it
 * (a number's end, a provider's name never): the answer of GET account/links. It never answers for another user.
 */
interface LinksIdentity
{
    /** @return array{bound: bool, hint: ?string} */
    public function linkState(User $user): array;
}
