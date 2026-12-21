<?php

namespace Modules\GamesUtd\Entities;

use Illuminate\Database\Eloquent\Model;

/**
 * One call to a studio's wallet and its result (applied, duplicate, held, rejected). An admin settles a held line:
 * `released` (paid) or `declined` (not paid).
 */
class StudioFlow extends Model
{
    public const UPDATED_AT = null;

    public const APPLIED = 'applied';
    public const DUPLICATE = 'duplicate';
    public const HELD = 'held';
    public const REJECTED = 'rejected';
    public const RELEASED = 'released';
    public const DECLINED = 'declined';

    /** The lines that stand for a real win or bet; a repeat or a refusal moved nothing. */
    public const COUNTED = [self::APPLIED, self::HELD, self::RELEASED, self::DECLINED];

    protected $table = 'f_games_utd__wave_flows';

    protected $guarded = [];
}
