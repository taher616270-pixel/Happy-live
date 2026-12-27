<?php

namespace Modules\AgencyApp\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;

class Agent extends Authenticatable
{
    // #8 (owner decision, 2026-09-29): replaces the read-side-only
    // NotDeletedAdminScope workaround (commit 5e90dc08) — six of the ten
    // models on `admin_users` already soft delete; this one, an auth
    // provider (config/auth.php, guard `agents`), now does too.
    use HasFactory, SoftDeletes;

    protected $guarded = [];

    // WARNING (2026-09-02 audit): despite the name, this writes to admin_users -- the ADMIN ACCOUNTS table, not a hosting-agency record.
    protected $table = 'admin_users';
}
