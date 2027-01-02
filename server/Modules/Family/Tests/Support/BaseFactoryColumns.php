<?php

namespace Modules\Family\Tests\Support;

use Illuminate\Support\Facades\Schema;

/**
 * The base user factory writes columns that belong to other features (users.is_host, user_settings.show_invite_code).
 * On a database with only the base and the families they are missing; this adds them to the TEST database when absent,
 * so the family tests do not need those features installed. Laravel runs setUp<TraitName> by itself.
 */
trait BaseFactoryColumns
{
    protected function setUpBaseFactoryColumns(): void
    {
        if (! Schema::hasColumn('users', 'is_host')) {
            Schema::table('users', fn ($t) => $t->unsignedTinyInteger('is_host')->default(0));
        }
        if (Schema::hasTable('user_settings') && ! Schema::hasColumn('user_settings', 'show_invite_code')) {
            Schema::table('user_settings', fn ($t) => $t->unsignedTinyInteger('show_invite_code')->default(0));
        }
    }
}
