<?php

namespace App\Models\Concerns;

use App\Support\UserExtensions;

/**
 * The hooks that let a feature add an attribute or a method to User (see App\Support\UserExtensions). Everything the
 * model already has wins: a stored attribute, an accessor, a relation, a method written on the class.
 */
trait HasUserExtensions
{
    public function getAttribute($key)
    {
        $value = parent::getAttribute($key);

        if ($value === null
            && is_string($key)
            && UserExtensions::hasAttribute($key)
            && ! array_key_exists($key, $this->attributes)
            && ! $this->hasGetMutator($key)
            && ! $this->isRelation($key)) {
            return UserExtensions::valueOf($this, $key);
        }

        return $value;
    }

    /** a feature's mutator answers when the model has no set-mutator of its own for the name */
    public function setAttribute($key, $value)
    {
        if (is_string($key) && UserExtensions::hasMutator($key) && ! $this->hasSetMutator($key)) {
            UserExtensions::mutate($this, $key, $value);

            return $this;
        }

        return parent::setAttribute($key, $value);
    }

    /** the model's own $casts win over the casts the features register */
    public function getCasts()
    {
        return array_merge(UserExtensions::casts(), parent::getCasts());
    }

    protected function getArrayableAppends()
    {
        $extra = UserExtensions::appended();
        if ($extra === []) {
            return parent::getArrayableAppends();
        }

        $names = array_values(array_unique(array_merge($this->appends, $extra)));

        return $this->getArrayableItems(array_combine($names, $names));
    }

    protected function mutateAttributeForArray($key, $value)
    {
        if (is_string($key) && UserExtensions::hasAttribute($key) && ! $this->hasGetMutator($key) && ! $this->isClassCastable($key)) {
            $value = UserExtensions::valueOf($this, $key);

            return $value instanceof \Illuminate\Contracts\Support\Arrayable ? $value->toArray() : $value;
        }

        return parent::mutateAttributeForArray($key, $value);
    }

    public function __call($method, $parameters)
    {
        if (is_string($method) && UserExtensions::hasMethod($method)) {
            return UserExtensions::call($this, $method, $parameters);
        }

        return parent::__call($method, $parameters);
    }
}
