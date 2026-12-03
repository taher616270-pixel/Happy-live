<?php

use Illuminate\Database\Migrations\Migration;

/**
 * Was: reset the charge ladder (type 5) to ten levels with a fixed curve and the pictures of the demo. It wrote levels, so a fresh install came out
 * with ten of them (owner 2026-11-05: the levels come in empty, the admin adds them). It does nothing now, on up and on down; the file stays so the
 * `migrations` row of every server that already ran it keeps matching a file, and a server that ran it keeps its ladder (nothing here removes it).
 */
class ResetChargeLevelsCurveToTen extends Migration
{
    public function up(): void
    {
    }

    public function down(): void
    {
    }
}
