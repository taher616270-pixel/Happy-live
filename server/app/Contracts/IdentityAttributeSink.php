<?php

declare(strict_types=1);

namespace App\Contracts;

/** A receiver of identity attributes: one client of the stream engine (one project there). */
interface IdentityAttributeSink
{
    /** The send switch of this receiver. Off unless an admin turned it on. */
    public function isEnabled(): bool;

    /**
     * Merge $attrs into the attributes of $identity wherever they are connected. A value of "" deletes that key (the merge never removes one otherwise).
     *
     * @param array<string,string> $attrs
     * @param array{delivered:bool,reason:string,status:?int}|null $outcome filled in: whether the engine took it and why not
     * @return array<string,mixed>|null the engine's answer ('rooms' = how many sessions it reached), null when there is none
     */
    public function putUserAttributes(string $identity, array $attrs, ?array &$outcome): ?array;
}
