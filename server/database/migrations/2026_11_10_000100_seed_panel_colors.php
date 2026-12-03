<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * It used to plant the 57 palette_<mode>_<role> rows. The panel owns six colours now and the rest is computed, so the
     * migration after it (reduce_panel_colors_to_six) writes the six and removes these rows; this one does nothing, on a fresh
     * database and on one that already ran it.
     */
    public function up(): void
    {
    }

    public function down(): void
    {
    }
};
