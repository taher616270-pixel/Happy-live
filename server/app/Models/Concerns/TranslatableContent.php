<?php

namespace App\Models\Concerns;

use App\Support\I18n\ContentKeys;
use Illuminate\Support\Facades\DB;

/**
 * I18N-4: put this on a model whose text fields an admin writes and the app shows in several languages (an item's name, a
 * category...). The model declares them:
 *
 *     protected function translatableFields(): array { return ['name' => ['max_length' => 80]]; }
 *
 * The column keeps the DEFAULT language's text - one box in every admin form, and every old reader of that column keeps working.
 * Creating the row, or changing that column, writes the key the other languages are translated against, in the same
 * transaction as the save; deleting retires it (its translations stay). Other languages are read with Translated::of().
 *
 * Rows written by Builder::update()/insert()/upsert() or a seeder fire no model events; i18n:sync fills the keys they missed.
 */
trait TranslatableContent
{
    /** @return array<string, array{max_length?: int}> column => rules */
    abstract protected function translatableFields(): array;

    public static function bootTranslatableContent(): void
    {
        // `created` and `updated`, not `saved`: Eloquent leaves wasRecentlyCreated true on the instance for the rest of its life, so a
        // `saved` handler would rewrite the keys on every later save of an instance that was created in the same request.
        $write = function ($model, array $columns) {
            if ($columns === []) {
                return;
            }
            if ($model->getKeyName() !== 'id') {
                throw new \LogicException(static::class . ' must use "id" as its primary key to be translatable.');
            }

            DB::transaction(function () use ($model, $columns) {
                foreach ($columns as $column) {
                    // read under a lock from the table, not from $model: a concurrent save may have committed after this one wrote
                    $text = DB::table($model->getTable())->where('id', $model->getKey())->lockForUpdate()->value($column);
                    if ($text === null || trim((string) $text) === '') {
                        continue;
                    }
                    ContentKeys::ensure($model->getTable(), $model->getKey(), $column, (string) $text);
                }
            });
        };

        static::created(fn ($model) => $write($model, array_keys($model->translatableFields())));
        static::updated(fn ($model) => $write($model, array_values(array_filter(array_keys($model->translatableFields()), fn ($column) => $model->wasChanged($column)))));
        static::deleted(fn ($model) => ContentKeys::retire($model->getTable(), $model->getKey()));

        if (method_exists(static::class, 'restored')) {
            static::restored(fn ($model) => ContentKeys::reactivate($model->getTable(), $model->getKey()));
        }
    }
}
