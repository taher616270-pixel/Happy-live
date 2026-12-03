<?php

use Illuminate\Database\Migrations\Migration;

/*
 * The columns of `users` that say what the user wears (Modules/Mall/Database/users-columns.json), added with the definition they end up
 * with after the whole migration history. They belonged to the store's migration while the store sold and dressed; the bag now decides what is
 * worn. A server that has them already (every one that ran the old migration) keeps them as they are: AddsUsersColumns skips a column that exists.
 */
return new class extends Migration
{
    public function up(): void
    {
        require_once base_path('database/migrations/support/AddsUsersColumns.php');
        \Database\Migrations\Support\AddsUsersColumns::add([
            'dress_1' => 'int(10) unsigned DEFAULT NULL COMMENT \'الصورة الرمزية الإطار واللباس\'',
            'dress_2' => 'int(10) unsigned DEFAULT NULL COMMENT \'صندوق الدردشه\'',
            'dress_3' => 'int(10) unsigned DEFAULT NULL COMMENT \'تأثيرات الدخول\'',
            'dress_4' => 'int(10) unsigned DEFAULT NULL COMMENT \'هالة على المايك\'',
        ]);
    }

    public function down(): void
    {
        // nothing: a column that holds data is never dropped by a rollback
    }
};
