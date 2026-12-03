<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Why somebody deleted their account, kept after the account is gone.
 *
 * Everything identifying is a snapshot rather than a relation: the user row is
 * deleted moments later, and a reason the panel renames or removes must not
 * rewrite what somebody actually chose.
 */
class AccountDeletionRequest extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'user_phone', 'user_name',
        'reason_id', 'reason_title', 'note', 'source',
    ];
}
