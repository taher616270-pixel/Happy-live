<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Support;

use App\Support\FeatureCalls;
use ReflectionProperty;

/**
 * The profile asks the generic call `vip.privilege_has` (user or id, kind): true only when he holds the privilege AND his own switch is open.
 * Who answers it is another feature. A test that needs "this member holds kind K with his switch open" plants that one call itself, so it runs
 * with or without Vip installed, and puts the registry back after. `holdsOpen([ids], kind)` plants it for kind K; a member not listed (or listed
 * under another kind) answers false, which is also what a held privilege with its switch closed answers.
 */
trait HidesVisitsHolders
{
    /** @param  list<int>  $holders  visitors who hold "hide my visits" (19) with the switch open */
    private function holders(array $holders): void
    {
        $this->holdsOpen($holders, 19);
    }

    /** @param  list<int>  $holders */
    private function holdsOpen(array $holders, int $kind): void
    {
        $calls = new ReflectionProperty(FeatureCalls::class, 'calls');
        $before = $calls->getValue();
        $this->beforeApplicationDestroyed(fn () => $calls->setValue(null, $before));

        $now = $before;
        $now['vip.privilege_has'] = [
            'owner' => 'profile',
            'fn' => fn ($user, $asked) => (int) $asked === $kind
                ? in_array((int) (is_object($user) ? $user->id : $user), $holders, true)
                : false,
        ];
        $calls->setValue(null, $now);
    }
}
