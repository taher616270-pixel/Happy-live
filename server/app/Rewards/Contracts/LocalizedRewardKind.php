<?php

namespace App\Rewards\Contracts;

/**
 * A reward kind that can name its items in the reader's language. RewardKind::labels() answers in the language the owner stores its names in
 * (the product's default-language column, Arabic); a kind that has the names in other languages implements this too, and Rewards::label()
 * hands it the language the page speaks. A kind that does not implement it is asked as before.
 *
 * It is a contract of its own and not a second argument of RewardKind::labels() because every kind that implements RewardKind in the other
 * features would stop loading the day that signature changed.
 */
interface LocalizedRewardKind extends RewardKind
{
    /**
     * @param  array<int,int|string>  $targets
     * @param  ?string  $lang  the language code of the reader; null or the owner's own language is the plain answer of labels()
     * @return array<int|string,array{name:?string,image:?string}>
     */
    public function labelsIn(array $targets, ?string $lang): array;
}
