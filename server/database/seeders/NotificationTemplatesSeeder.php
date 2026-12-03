<?php

namespace Database\Seeders;

use App\Services\Notifications\NotificationTemplates;
use Illuminate\Database\Seeder;

/**
 * The base's notification catalogue (notification_templates): insert-if-missing, so a text the admin edited is never touched. Runs after
 * LanguageSeeder: a language that did not exist when the migration planted the rows gets its text here.
 */
class NotificationTemplatesSeeder extends Seeder
{
    public function run(): void
    {
        NotificationTemplates::plantBase();
    }
}
