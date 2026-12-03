<?php

declare(strict_types=1);

namespace Modules\Gifts\Services;

use Modules\Gifts\Support\Gifts\GiftCatalogue;
use Illuminate\Support\Collection;
use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Selectables\Gifts;

/** The gifts feature's answer to the GiftCatalogue port: the gifts table, read as the Gift model. */
final class EloquentGiftCatalogue implements GiftCatalogue
{
    public function installed(): bool
    {
        return true;
    }

    public function modelClass(): string
    {
        return Gift::class;
    }

    public function selectableClass(): string
    {
        return Gifts::class;
    }

    public function find(int|string $id): ?object
    {
        return Gift::find($id);
    }

    public function findMany(iterable $ids): Collection
    {
        $ids = is_array($ids) ? $ids : iterator_to_array($ids, false);

        return Gift::whereIn('id', array_values(array_unique($ids)))->get()->keyBy('id');
    }

    public function options(): array
    {
        $options = [];
        foreach (Gift::query()->where('enable', 1)->orderBy('sort')->orderBy('type')->orderBy('id')->get(['id', 'name']) as $gift) {
            $options[(int) $gift->id] = (string) $gift->name;
        }

        return $options;
    }

    public function images(): array
    {
        $images = [];
        foreach (Gift::query()->where('enable', 1)->orderBy('sort')->orderBy('type')->orderBy('id')->get(['id', 'img']) as $gift) {
            $path = trim((string) $gift->img);
            if ($path !== '') {
                $images[(int) $gift->id] = preg_match('#^(https?:)?//#i', $path) === 1 ? $path : getImagePath($path);
            }
        }

        return $images;
    }

    public function query(): object
    {
        return \Modules\Gifts\Support\Gifts\ReadOnlyBuilder::on(Gift::class);
    }
}
