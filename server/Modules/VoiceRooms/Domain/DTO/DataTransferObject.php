<?php

namespace Modules\VoiceRooms\Domain\DTO;

use ReflectionClass;
use ReflectionProperty;

abstract class DataTransferObject
{
    /**
     * DataTransferObject constructor.
     * @param array $parameters
     */
    public function __construct(array $parameters = [])
    {
        $class = new ReflectionClass(static::class);

        foreach ($parameters as $key => $parameter){
            $this->{$key} = $parameter;
        }
        foreach ($class->getProperties(ReflectionProperty::IS_PUBLIC) as $reflectionProperty) {
            $property = $reflectionProperty->getName();
            // A property missing from $parameters keeps whatever the first
            // loop (or the property's own declared default) already gave it,
            // instead of hard-erroring on "Undefined array key" — needed for
            // fields added after older payloads were already queued (e.g. a
            // Redis-backed job dispatched before a deploy that adds a field).
            if (array_key_exists($property, $parameters)) {
                $this->{$property} = $parameters[$property];
            }
        }
    }

    /**
     * @param $request
     * @return static
     */
    abstract public static function fromRequest($request) : self;

}
