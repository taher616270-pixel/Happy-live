<?php

declare(strict_types=1);

namespace Modules\Vip\Support\NullPorts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The stand-in for a product on a server without the store: a model whose every query answers "nothing" without touching the database
 * (there is no wares table there). A relation to it (`$row->ware`, `with('ware')`) is built on it, so it is safe and answers null.
 */
final class NoWare extends Model
{
    protected $table = 'wares';

    protected $guarded = [];

    public function newEloquentBuilder($query): Builder
    {
        return new NoWareBuilder($query);
    }
}
