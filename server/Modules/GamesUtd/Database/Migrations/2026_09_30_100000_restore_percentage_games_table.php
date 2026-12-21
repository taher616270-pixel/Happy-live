<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Puts `percentage_games` back where it is missing.
 * App\Models\User::gamePercentage()->percentageGame()->percentage_game is read by
 * LeaderCCgameController::userInformation() (routes/leader-cc-game.php, POST get-user-info): without the table the
 * query throws and the endpoint answers 500.
 *
 * The structure is what the last of the three migrations that built the table produces (2026_02_03_094831,
 * 2026_02_08_083533, 2026_04_29_054831): decimal(5,2) NOT NULL DEFAULT 2.00 for percentage_game. Only `id` and
 * `percentage_game` are read; title and the timestamps stay so the table has one shape everywhere.
 *
 * No data is inserted: the `?? 2.00` fallback of LeaderCCgameController covers a user with no percentage_game_users
 * row.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('percentage_games')) {
            return;
        }

        Schema::create('percentage_games', function (Blueprint $table) {
            $table->id();
            $table->string('title')->nullable();
            $table->decimal('percentage_game', 5, 2)->default(2.00);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        // Intentionally a no-op: up() only fills in a table that should
        // already exist (guarded above), and dropping it on rollback would
        // bring the 500 back.
    }
};
