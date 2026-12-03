<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * with() of relations a FEATURE adds to a base model (Model::resolveRelationUsing from its provider): a relation the model does
 * not know raises RelationNotFoundException, so a base screen asks for the ones that exist and the rest are skipped, exactly as
 * the feature's own columns on the screen are skipped when the feature is not installed.
 *
 *   ->with(KnownRelations::of(Order::class, ['seller', 'user.address', 'shipment']))
 *
 * Both list shapes with() takes are kept: 'name' and 'name' => closure. A dotted name is judged by its first segment, and a
 * withCount alias by the relation before the 'as'.
 */
final class KnownRelations
{
    /**
     * @param  class-string<Model>|Model  $model
     * @param  array<int|string,mixed>  $relations
     * @return array<int|string,mixed>
     */
    public static function of(string|Model $model, array $relations): array
    {
        $model = is_string($model) ? new $model : $model;
        $kept = [];

        foreach ($relations as $key => $value) {
            $name = is_int($key) ? (string) $value : $key;

            if ($model->isRelation(explode('.', preg_split('/\s+as\s+/i', $name)[0], 2)[0])) {
                is_int($key) ? $kept[] = $value : $kept[$key] = $value;
            }
        }

        return $kept;
    }

    /**
     * The relations a base model's relation reaches (`user.order` -> the order's `shipment`), kept only when the model on the other end
     * knows them: a feature add-on registers them on ITS model, so the base names them without naming that model. When the relation itself
     * is not there (its feature is off, the NullRelation answers with the parent) nothing is kept.
     *
     *   ...KnownRelations::onRelated(User::class, 'order', ['shipment'], 'order.')   // ['order.shipment'] or []
     *
     * @param  class-string<Model>|Model  $model
     * @param  list<string>  $nested  relation names, with an optional ":columns" tail
     * @return list<string>
     */
    public static function onRelated(string|Model $model, string $relation, array $nested, string $prefix = ''): array
    {
        $model = is_string($model) ? new $model : $model;
        $related = $model->{$relation}()->getRelated();
        $kept = [];

        foreach ($nested as $name) {
            if ($related->isRelation(explode('.', explode(':', $name, 2)[0], 2)[0])) {
                $kept[] = $prefix . $name;
            }
        }

        return $kept;
    }
}
