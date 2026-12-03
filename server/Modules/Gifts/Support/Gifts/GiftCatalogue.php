<?php

declare(strict_types=1);

namespace Modules\Gifts\Support\Gifts;

use Illuminate\Support\Collection;

/**
 * PORT GiftCatalogue - the gifts a feature points at (an event's prizes, a reward, a post a gift was sent on), without naming the gifts
 * feature. A feature that stores a gift id asks here for the gift behind it; one that relates a row to a gift asks for the model class
 * to relate to. The gifts feature binds the real one; a base without it gets {@see NullGiftCatalogue}: no gift exists, every lookup
 * answers nothing and {@see installed()} says so, so a screen can hide what only makes sense with gifts.
 *
 * A gift is the gifts feature's Eloquent row: id, name, e_name, price, type, img, show_img, show_img2, enable, vip_level, ... Read it,
 * never write it - the gifts feature owns the table and its panel screens.
 */
interface GiftCatalogue
{
    /** Is the gifts feature there? false = every answer below is empty and the class names are ''. */
    public function installed(): bool;

    /** The class of a gift row, for a relation or a panel grid ('' when the gifts are not installed). */
    public function modelClass(): string;

    /** The panel's gift picker (a Selectable), for the forms that choose gifts ('' when the gifts are not installed). */
    public function selectableClass(): string;

    /** One gift by id, or null (there is none, or the gifts are not installed). */
    public function find(int|string $id): ?object;

    /**
     * Many gifts, keyed by id; an id with no gift is absent.
     *
     * @param  iterable<int|string>  $ids
     * @return Collection<int, object>
     */
    public function findMany(iterable $ids): Collection;

    /**
     * The gifts a form can pick (the enabled ones, in the panel's order): id => name. A feature that points a rule at one gift (a medal about a
     * gift) lists them here, without naming the gift class. Empty when the gifts are not installed.
     *
     * @return array<int, string>
     */
    public function options(): array;

    /**
     * The picture of each gift {@see options()} lists: id => image url (absolute). A gift with no picture is absent.
     *
     * @return array<int, string>
     */
    public function images(): array;

    /** A query on the gifts, for the reads the methods above do not cover. Chain it like an Eloquent builder; it answers nothing without the gifts. */
    public function query(): object;
}
