<?php

declare(strict_types=1);

namespace App\Support\Identity;

/**
 * An identity method that can also answer a PARTIAL typed value (a search box: "contains"), not only the exact one resolve() takes.
 * IdentityMethods::search() asks the methods that implement this and whose accepts() says the typed value has their shape.
 */
interface SearchableIdentity
{
    /**
     * The people whose value contains what was typed. The method bounds its own query (a short fragment matches nobody).
     *
     * @return list<int>
     */
    public function search(string $typed): array;
}
