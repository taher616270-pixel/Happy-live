<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * The sidebar's owner arranges it from Menu Order (auth/menu): a row he moved or edited is `arranged` (the seeders and
     * appgo:sync-menu-order leave it where he put it) and a row he removed from the sidebar is `hidden` (kept, so an update that plants
     * the row of a page again does not bring it back).
     */
    public function up(): void
    {
        require_once base_path('database/migrations/support/AddsTableColumns.php');

        \Database\Migrations\Support\AddsTableColumns::add('admin_menu', [
            'arranged' => 'tinyint(1) NOT NULL DEFAULT 0',
            'hidden' => 'tinyint(1) NOT NULL DEFAULT 0',
        ]);
    }

    public function down(): void
    {
    }
};
