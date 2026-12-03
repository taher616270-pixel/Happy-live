<?php

namespace Modules\Gifts\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Gifts\Support\GiftsMenuLayout;

/**
 * The Gifts section of the sidebar in its order, after the installer planted the feature's menu rows (feature:install runs the seeders after
 * the panel rows): see GiftsMenuLayout. Idempotent; it only moves rows.
 */
class GiftsMenuSeeder extends Seeder
{
    public function run(): void
    {
        GiftsMenuLayout::arrange();
    }
}
