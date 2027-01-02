<?php

use Illuminate\Database\Migrations\Migration;

/**
 * Does nothing, on up and on down. The file stays so the `migrations` row of every server that recorded it keeps
 * matching a file.
 *
 * It was meant to create three SQL views (today_family_views, week_family_views, month_family_views). Nothing reads
 * them: the family rankings are computed in PHP.
 *
 * Do not bring them back: a view of every column of `families` breaks on the next column change, and a subquery per
 * family row is slow.
 */
return new class extends Migration
{
    public function up(): void
    {
        // no-op: see the class docblock.
    }

    public function down(): void
    {
        // no-op: up() created nothing.
    }
};
