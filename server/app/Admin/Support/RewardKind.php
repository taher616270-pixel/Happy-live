<?php

declare(strict_types=1);

namespace App\Admin\Support;

use Encore\Admin\Form;

/**
 * One type of item a super package can hold, as the feature that owns the item describes it
 * to the super-package screen, so the screen never names that feature. Registered through RewardKinds::register().
 */
interface RewardKind
{
    /** the value stored in package_rewards.type: lower case letters, digits, underscore */
    public function type(): string;

    /** the text of the type in the type picker (already translated) */
    public function label(): string;

    /** the position in the picker: lower first */
    public function order(): int;

    /** the form field that carries the chosen item of this type (target1 ...): the other types' fields are never read for it */
    public function field(): string;

    /**
     * @param  list<int|string>  $ids
     * @return array<int|string,array{name:?string,image:?string}>  keyed by id; an id that does not exist is absent
     */
    public function labels(array $ids): array;

    /** puts the item picker, named field(), on the form */
    public function addField(Form $form): void;
}
