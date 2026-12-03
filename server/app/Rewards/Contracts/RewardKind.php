<?php

declare(strict_types=1);

namespace App\Rewards\Contracts;

use App\Services\Rewards\GrantOutcome;
use App\Services\Rewards\GrantOrigin;
use App\Services\Rewards\RewardSpec;
use App\Services\Rewards\SkipReason;

/**
 * One kind of reward, registered by the feature that owns the items (or the amount): a name, the screen that picks the item, the grant, and
 * how the panel and the app show it. Rewards never names the owner: a kind that nobody registered does not exist, and a feature that pays
 * rewards asks Rewards by the kind's key.
 */
interface RewardKind
{
    /** the key a reward row stores (`target_type`): lower case, e.g. 'coins', 'ware' */
    public function key(): string;

    /** the name the admin sees in the type list (already translated) */
    public function label(): string;

    /** is the owner serving this kind on this server right now (a closed feature answers false and the kind is not offered and not paid) */
    public function available(): bool;

    /** can the admin offer this kind on this reward surface (a surface is a string the reward feature declares, e.g. 'ranking') */
    public function offeredAt(string $surface): bool;

    /** true: the target is a typed amount (coins); false: the target is an item picked with {@see selectable()} */
    public function isAmount(): bool;

    /**
     * The picker the form opens (null for an amount kind). `days` is optional and absent means true: does a prize of this kind last a number
     * of days the admin gives. `false` is the kind saying that its item carries its own duration (it lasts what the item's own record says,
     * as it does when it is bought), so a reward form draws no days field for it, asks for none, stores none and names none, and Rewards
     * hands the kind no day count (the spec carries the product default), whatever an old row still holds. Only `false` itself says so: any
     * other value is days.
     *
     * @return array{selectable: class-string, field: string, days?: bool}|null
     */
    public function selectable(): ?array;

    /** would grant() skip this spec for a reason in the spec itself (no writes, no user) */
    public function check(RewardSpec $spec): ?SkipReason;

    /** a stopped item is still granted: only a missing item or a bad amount is a skip */
    public function grant(int $userId, RewardSpec $spec, GrantOrigin $origin): GrantOutcome;

    /**
     * how the panel and the app name the targets of this kind
     *
     * @param  array<int,int|string>  $targets
     * @return array<int|string,array{name:?string,image:?string}>
     */
    public function labels(array $targets): array;
}
