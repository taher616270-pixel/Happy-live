<?php

namespace App\Models\Concerns;

use App\Support\ModelExtensions;

/**
 * The hook that lets a feature add a computed attribute to a model (see App\Support\ModelExtensions::attribute). What the model
 * already has wins: a stored attribute, an accessor, a relation. The model names its area (extensionArea()), a label and not a class.
 */
trait HasModelAttributeExtensions
{
    abstract protected function extensionArea(): string;

    public function getAttribute($key)
    {
        $value = parent::getAttribute($key);

        if ($value === null
            && is_string($key)
            && ModelExtensions::hasAttribute($this->extensionArea(), $key)
            && ! array_key_exists($key, $this->attributes)
            && ! $this->hasGetMutator($key)
            && ! $this->isRelation($key)) {
            return ModelExtensions::valueOf($this->extensionArea(), $key, $this);
        }

        return $value;
    }

    protected function getArrayableAppends()
    {
        $extra = ModelExtensions::appended($this->extensionArea());
        if ($extra === []) {
            return parent::getArrayableAppends();
        }

        $names = array_values(array_unique(array_merge($this->appends, $extra)));

        return $this->getArrayableItems(array_combine($names, $names));
    }

    protected function mutateAttributeForArray($key, $value)
    {
        if (is_string($key) && ModelExtensions::hasAttribute($this->extensionArea(), $key) && ! $this->hasGetMutator($key) && ! $this->isClassCastable($key)) {
            $value = ModelExtensions::valueOf($this->extensionArea(), $key, $this);

            return $value instanceof \Illuminate\Contracts\Support\Arrayable ? $value->toArray() : $value;
        }

        return parent::mutateAttributeForArray($key, $value);
    }
}
