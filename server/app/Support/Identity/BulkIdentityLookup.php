<?php

declare(strict_types=1);

namespace App\Support\Identity;

/**
 * An identity method that can answer MANY typed values at once (identity.lookup): the people who carry any of the values, each with the
 * key the caller matches the answer back by (a phone book uploads a thousand numbers; the answer says which person each one is).
 */
interface BulkIdentityLookup
{
    /**
     * @param  list<string>  $typed  raw values, as the caller has them; the method ignores the ones that are not its shape
     * @return list<array{user_id:int,key:string}> key = the normalised value the person was matched by
     */
    public function lookup(array $typed): array;
}
