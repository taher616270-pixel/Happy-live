<?php

declare(strict_types=1);

namespace Modules\Gifts\Support\Gifts;

use Illuminate\Database\Eloquent\Model;

/** Stands where a gift-log row would be on a server without the gifts feature; nothing ever reads it. */
final class AbsentGiftLog extends Model
{
    protected $table = 'absent_gift_logs';
}
