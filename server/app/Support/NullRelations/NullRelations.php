<?php

declare(strict_types=1);

namespace App\Support\NullRelations;

use Illuminate\Database\Eloquent\Model;

/**
 * The relations a feature adds to a base model (Model::resolveRelationUsing from its provider) exist for the base as "nothing
 * related" while that feature is not installed, so a base screen that asks for $user->order or with('shipments') gets
 * null / an empty list instead of RelationNotFoundException. Run once, after every provider has booted: a relation a feature
 * did register is left alone.
 *
 * Each feature lists the twins of its own relations in Config/null_relations.php (model => name => one|many); the base only reads
 * the files that are on disk, it names no feature.
 */
final class NullRelations
{
    public static function register(): void
    {
        foreach (self::registry() as $class => $relations) {
            if (! class_exists($class)) {
                continue;
            }
            $probe = new $class;
            foreach ($relations as $name => $kind) {
                if ($probe->isRelation($name)) {
                    continue;
                }
                $class::resolveRelationUsing($name, fn (Model $m) => new NullRelation($m, $kind === 'many'));
            }
        }
    }

    /** @return array<class-string<Model>, array<string, 'one'|'many'>> */
    public static function registry(): array
    {
        $all = [];
        foreach (glob(base_path('Modules/*/Config/null_relations.php')) ?: [] as $file) {
            foreach (require $file as $class => $relations) {
                $all[$class] = ($all[$class] ?? []) + $relations;
            }
        }

        // The rooms list eager-loads owner.medals.achievementLevel.achievement;
        // the medals/achievements feature is not in this checkout, so no module
        // lists the twin and the whole rooms page 500s on the missing relation.
        // Answer "no medals" from the base until that feature is supplied.
        $all['App\\Models\\User'] = ($all['App\\Models\\User'] ?? []) + ['medals' => 'many'];

        return $all;
    }
}
