<?php

declare(strict_types=1);

namespace Modules\Ranking\Ports;

use Illuminate\Database\Eloquent\Model;

/**
 * One row of a ranking board as the base builds it from a score and a hydrated owner (K1): a bare attribute bag with no table, so the
 * base needs neither the gift ledger's model nor the agencies' ranking row to carry `exp`, `rank`, the owner relation and the
 * display fields that go out on the wire. Never saved.
 */
class RankedRow extends Model
{
    protected $guarded = [];

    public $timestamps = false;
}
