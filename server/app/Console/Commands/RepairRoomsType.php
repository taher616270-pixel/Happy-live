<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The rooms table on this server is missing its type column although the
 * migration that adds it is recorded as run; the room list and the profile
 * both fail on it. Add it back, idempotently. */
class RepairRoomsType extends Command
{
    protected $signature = 'rooms:repair-type';

    protected $description = 'Add the missing rooms.type column when the table has none';

    public function handle(): int
    {
        if (Schema::hasTable('rooms') && ! Schema::hasColumn('rooms', 'type')) {
            Schema::table('rooms', function (Blueprint $table) {
                $table->string('type', 20)->default('audio');
            });
            $this->info('rooms.type repaired');
        } else {
            $this->info('rooms.type already there');
        }

        return self::SUCCESS;
    }
}
