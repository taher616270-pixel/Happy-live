<?php

namespace Modules\Chat\Tests\Send;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\UsesScratchDatabase;
use Tests\TestCase;

abstract class RoomSequenceTestCase extends TestCase
{
    use UsesScratchDatabase;

    protected string $migrationPath;

    protected array $phase1Files = [
        '2026_06_01_100001_add_offline_sync_to_chat_messages_table.php',
        '2026_06_01_100002_add_sequence_to_chat_rooms_table.php',
        '2026_06_01_100003_create_chat_room_members_table.php',
        '2026_06_01_100004_create_chat_groups_table.php',
        '2026_06_01_100005_create_chat_group_audit_logs_table.php',
        '2026_06_01_100006_add_hygiene_unique_constraints.php',
        '2026_10_28_000001_rename_client_uuid_to_client_key.php',
        '2026_11_11_000100_add_pin_and_clear_to_chat_room_members.php',
        '2026_11_12_000100_move_deleted_for_me_to_chat_room_members.php',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createScratchDatabase('chat_phase1');
        \Illuminate\Support\Facades\Cache::put('app_feature_status_chat', true);
        \App\Support\FeatureSwitch::flush();

        $this->migrationPath = module_path('Chat', 'Database/Migrations') . DIRECTORY_SEPARATOR;

        $this->buildPrerequisiteSchema();
    }

    protected function tearDown(): void
    {
        $this->dropScratchDatabase();

        parent::tearDown();
    }

    protected function buildPrerequisiteSchema(): void
    {
        $this->dropAllPhase1AndPrereqTables();

        Schema::create('users', function ($table) {
            $table->id();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        Schema::create('chat_rooms', function ($table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('user_id2')->nullable();
            $table->string('pair_key', 40)->nullable();
            $table->string('type')->default('friends');
            $table->timestamps();
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade')->onUpdate('cascade');
            $table->foreign('user_id2')->references('id')->on('users')->onDelete('cascade')->onUpdate('cascade');
        });

        Schema::create('chat_messages', function ($table) {
            $table->id();
            $table->unsignedBigInteger('chat_room_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('message')->nullable();
            $table->string('type')->default('message');
            $table->string('file')->nullable();
            $table->string('status')->default('sended');
            $table->dateTime('user_1_deleted')->nullable();
            $table->dateTime('user_2_deleted')->nullable();
            $table->integer('duration')->nullable();
            $table->timestamps();
            $table->foreign('chat_room_id')->references('id')->on('chat_rooms')->onDelete('cascade')->onUpdate('cascade');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade')->onUpdate('cascade');
        });

        Schema::create('block_users', function ($table) {
            $table->id();
            $table->unsignedBigInteger('blocker_id')->nullable();
            $table->unsignedBigInteger('blocked_id')->nullable();
            $table->timestamps();
            $table->foreign('blocker_id')->references('id')->on('users')->onDelete('cascade')->onUpdate('cascade');
            $table->foreign('blocked_id')->references('id')->on('users')->onDelete('cascade')->onUpdate('cascade');
        });

        Schema::create('reacts', function ($table) {
            $table->id();
            $table->unsignedBigInteger('chat_room_id')->nullable();
            $table->unsignedBigInteger('chat_message_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('react')->nullable();
            $table->timestamps();
            $table->foreign('chat_room_id')->references('id')->on('chat_rooms')->onDelete('cascade')->onUpdate('cascade');
            $table->foreign('chat_message_id')->references('id')->on('chat_messages')->onDelete('cascade')->onUpdate('cascade');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade')->onUpdate('cascade');
        });

        Schema::create('pin_to_tops', function ($table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('chat_room_id')->nullable();
            $table->timestamps();
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade')->onUpdate('cascade');
            $table->foreign('chat_room_id')->references('id')->on('chat_rooms')->onDelete('cascade')->onUpdate('cascade');
        });
    }

    protected function dropAllPhase1AndPrereqTables(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        foreach ([
            'chat_group_audit_logs',
            'chat_groups',
            'chat_room_members',
            'pin_to_tops',
            'reacts',
            'block_users',
            'chat_messages',
            'chat_rooms',
            'users',
        ] as $table) {
            DB::statement("DROP TABLE IF EXISTS `{$table}`");
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    protected function migration(string $file): object
    {
        return require (is_file($this->migrationPath . $file) ? $this->migrationPath . $file : module_path('ChatGroups', 'Database/Migrations') . DIRECTORY_SEPARATOR . $file);
    }

    protected function migrateUpAll(): void
    {
        foreach ($this->phase1Files as $file) {
            $this->migration($file)->up();
        }
    }

    protected function migrateDownAll(): void
    {
        foreach (array_reverse($this->phase1Files) as $file) {
            $this->migration($file)->down();
        }
    }

    protected function seedUser(int $id): void
    {
        DB::table('users')->insert(['id' => $id, 'name' => "user{$id}"]);
    }
}
