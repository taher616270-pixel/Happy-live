<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * See the idempotency_keys table in database/schema/mysql-schema.sql
 * and App\Http\Middleware\EnsureIdempotentRequest for the claim/replay logic.
 *
 * response_body is the raw response content, byte for byte — not decoded
 * JSON. A decode/re-encode round trip turns `{}` into `[]` and drops the
 * original encoding flags, so a replay would not be the response the client
 * already got once.
 */
class IdempotencyKey extends Model
{
    protected $table = 'idempotency_keys';

    protected $guarded = [];
}
