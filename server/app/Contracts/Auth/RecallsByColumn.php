<?php

declare(strict_types=1);

namespace App\Contracts\Auth;

/** A sign-in method whose verified identity can restore a soft-deleted account: it names the users columns it may restore by. */
interface RecallsByColumn
{
    /** @return list<string> */
    public function recallColumns(): array;
}
