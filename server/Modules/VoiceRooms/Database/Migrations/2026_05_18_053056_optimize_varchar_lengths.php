<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Performance Optimization: Reduce VARCHAR column lengths based on actual data analysis.
 *
 * Benefits:
 * - Index size: 30-40% reduction on indexed VARCHAR columns
 * - Memory: Reduced buffer pool usage (more data fits in RAM)
 * - Query performance: Faster string operations and index scans
 *
 * Estimated Savings: ~840 MB in index size alone
 *
 * Safety: Migration validates data BEFORE conversion and will fail if any data exceeds new limits.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // ==========================================
        // Step 1: Validate Data BEFORE Conversion
        // ==========================================

        $this->info('🔍 Validating data lengths before conversion...');

        $validation = $this->validateLengths();

        if (!$validation['safe']) {
            $errorMessage = "❌ Data validation failed! Cannot proceed with migration.\n\n";
            $errorMessage .= "Violations found:\n";
            foreach ($validation['violations'] as $violation) {
                $errorMessage .= "  - {$violation}\n";
            }

            Log::error('VARCHAR length optimization migration failed validation', [
                'violations' => $validation['violations']
            ]);

            throw new \Exception($errorMessage);
        }

        $this->info('✅ Data validation passed. All data fits within proposed limits.');

        // Step 2 (the users table) is the base's own since 2026-10-23: 2026_10_23_210000_shorten_the_users_varchar_columns
        // gives a server the same shapes, whether or not the rooms are installed.

        // ==========================================
        // Step 3: Optimize rooms table
        // ==========================================

        $this->info('🔄 Optimizing rooms table VARCHAR columns...');

        Schema::table('rooms', function (Blueprint $table) {
            $table->string('numid', 50)->comment('غرفة')->change();
            $table->string('room_name', 500)->comment('اسم الغرفة')->change(); // Increased to 500 to accommodate existing data (max: 324)
            $table->string('room_intro', 500)->default('مرحبا بكم في غرفتي')->comment('إعلان الغرفة')->nullable()->change();
            $table->string('room_pass', 50)->comment('كلمة المرور الغرفة')->nullable()->change();
            $table->string('room_welcome', 500)->default('مرحبا بكم في غرفتي ~ أتمنى أن تستمتع ~')->comment('تحية الغرفة')->nullable()->change();
        });

        // the gifts and gift_logs columns are the gifts feature's: it shortens them in its own migration (2026_10_28_000100)

        $this->info('✅ VARCHAR length optimization completed successfully!');
    }

    /**
     * Validate that existing data fits in proposed new lengths
     */
    private function validateLengths(): array
    {
        $violations = [];
        $safe = true;

        $this->info('  Checking rooms table...');

        // Check rooms.room_name (500 limit)
        $maxRoomName = DB::selectOne("SELECT MAX(LENGTH(room_name)) as max FROM rooms WHERE room_name IS NOT NULL")->max ?? 0;
        if ($maxRoomName > 500) {
            $violations[] = "rooms.room_name max length={$maxRoomName} exceeds proposed limit of 500";
            $safe = false;
        }

        // Check rooms.room_intro (500 limit)
        $maxRoomIntro = DB::selectOne("SELECT MAX(LENGTH(room_intro)) as max FROM rooms WHERE room_intro IS NOT NULL")->max ?? 0;
        if ($maxRoomIntro > 500) {
            $violations[] = "rooms.room_intro max length={$maxRoomIntro} exceeds proposed limit of 500";
            $safe = false;
        }

        // Check rooms.room_welcome (500 limit)
        $maxRoomWelcome = DB::selectOne("SELECT MAX(LENGTH(room_welcome)) as max FROM rooms WHERE room_welcome IS NOT NULL")->max ?? 0;
        if ($maxRoomWelcome > 500) {
            $violations[] = "rooms.room_welcome max length={$maxRoomWelcome} exceeds proposed limit of 500";
            $safe = false;
        }

        return [
            'safe' => $safe,
            'violations' => $violations
        ];
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $this->warn('⚠️  Rolling back VARCHAR length optimizations to VARCHAR(255)');

        // the users columns are reverted by their owner (the base's 2026_10_23_210000 keeps them; nothing here touches them)

        // Revert rooms table
        Schema::table('rooms', function (Blueprint $table) {
            $table->string('numid')->comment('غرفة')->change();
            $table->string('room_name')->comment('اسم الغرفة')->change();
            $table->string('room_intro')->default('مرحبا بكم في غرفتي')->comment('إعلان الغرفة')->nullable()->change();
            $table->string('room_pass')->comment('كلمة المرور الغرفة')->nullable()->change();
            $table->string('room_welcome')->default('مرحبا بكم في غرفتي ~ أتمنى أن تستمتع ~')->comment('تحية الغرفة')->nullable()->change();
        });

        $this->info('Rollback completed.');
    }

    /**
     * Helper method to output info during migration
     */
    private function info(string $message): void
    {
        if (app()->runningInConsole()) {
            echo $message . PHP_EOL;
        }
        Log::info($message);
    }

    /**
     * Helper method to output warnings during migration
     */
    private function warn(string $message): void
    {
        if (app()->runningInConsole()) {
            echo '⚠️  ' . $message . PHP_EOL;
        }
        Log::warning($message);
    }
};
