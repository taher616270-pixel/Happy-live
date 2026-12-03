<?php

namespace Modules\Chat\Tests\Sync;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Chat\Tests\Support\OneScratchDatabasePerClass;
use Tests\TestCase;

abstract class SyncTestCase extends TestCase
{
    use OneScratchDatabasePerClass;

    protected string $migrationPath;

    protected array $phase1Files = [
        '2026_06_01_100001_add_offline_sync_to_chat_messages_table.php',
        '2026_06_01_100002_add_sequence_to_chat_rooms_table.php',
        '2026_06_01_100003_create_chat_room_members_table.php',
        '2026_06_01_100004_create_chat_groups_table.php',
        '2026_06_01_100005_create_chat_group_audit_logs_table.php',
        '2026_06_01_100006_add_hygiene_unique_constraints.php',
        '2026_10_21_100000_drop_the_dead_chat_tables_and_columns.php',
        '2026_10_21_100000_drop_the_dead_pinned_message_column.php',
        '2026_10_28_000001_rename_client_uuid_to_client_key.php',
        '2026_11_11_000100_add_pin_and_clear_to_chat_room_members.php',
        '2026_11_12_000100_move_deleted_for_me_to_chat_room_members.php',
        '2026_11_17_000100_add_edited_at_to_chat_messages.php',
    ];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        self::ensureBootInfrastructure();
    }

    protected function setUp(): void
    {
        parent::setUp();

        app('translator')->addNamespace('chat', module_path('Chat', 'Resources/lang'));
        app()->setLocale('en');

        foreach (['group', 'channel'] as $kind) {
            \Modules\Chat\Support\RoomKinds::forget($kind);
        }
        $this->migrationPath = module_path('Chat', 'Database/Migrations') . DIRECTORY_SEPARATOR;
        $this->openScratchOnce('chat_phase2', function () {
            $this->buildPrerequisiteSchema();
            $this->migrateUpAll();
        });
        \Illuminate\Support\Facades\Cache::put('app_feature_status_chat', true);
        \App\Support\FeatureSwitch::flush();

    }

    private static function ensureBootInfrastructure(): void
    {
        $host = getenv('DB_HOST') ?: '127.0.0.1';
        $port = getenv('DB_PORT') ?: '3306';
        $db   = getenv('DB_DATABASE') ?: 'app_test_phase1';
        $user = getenv('DB_USERNAME') ?: 'root';
        $pass = getenv('DB_PASSWORD') ?: '';

        try {
            $pdo = new \PDO(
                "mysql:host={$host};port={$port};dbname={$db}",
                $user,
                $pass,
                [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
            );
        } catch (\Throwable $e) {
            return;
        }

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS settings ('
            . 'id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, '
            . '`key` VARCHAR(191) NOT NULL, `value` LONGTEXT NULL, '
            . 'created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS languages ('
            . 'id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, '
            . 'name VARCHAR(191) NOT NULL, code VARCHAR(191) NOT NULL UNIQUE, '
            . "direction ENUM('LTR','RTL') NOT NULL DEFAULT 'LTR', "
            . 'is_enabled TINYINT(1) NOT NULL DEFAULT 1, '
            . 'created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        $pdo->exec(
            "INSERT IGNORE INTO languages (name, code, direction, is_enabled, created_at, updated_at) "
            . "VALUES ('English','en','LTR',1,NOW(),NOW()), ('Arabic','ar','RTL',1,NOW(),NOW())"
        );
    }

    protected function tearDown(): void
    {
        parent::tearDown();
    }

    protected function buildPrerequisiteSchema(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        // the sync of a room tells the minutes an edit may wait, which the panel keeps in settings
        Schema::create('settings', function ($table) {
            $table->id();
            $table->string('key', 191);
            $table->longText('value')->nullable();
            $table->timestamps();
        });

        Schema::create('users', function ($table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('notification_id')->nullable();
            $table->boolean('online')->default(false);
            $table->string('lan')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('profiles', function ($table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('avatar')->nullable();
            $table->integer('gender')->nullable();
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

        Schema::create('message_albums', function ($table) {
            $table->id();
            $table->unsignedBigInteger('chat_room_id')->nullable();
            $table->unsignedBigInteger('chat_message_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('file')->nullable();
            $table->string('frame')->nullable();
            $table->string('type')->nullable();
            $table->timestamps();
        });

        Schema::create('message_replays', function ($table) {
            $table->id();
            $table->unsignedBigInteger('message_id')->nullable();
            $table->unsignedBigInteger('from_message_id')->nullable();
            $table->timestamps();
        });

        Schema::create('pin_to_tops', function ($table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('chat_room_id')->nullable();
            $table->timestamps();
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade')->onUpdate('cascade');
            $table->foreign('chat_room_id')->references('id')->on('chat_rooms')->onDelete('cascade')->onUpdate('cascade');
        });

        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    protected function migration(string $file): object
    {
        return require (is_file($this->migrationPath . $file) ? $this->migrationPath . $file : module_path('ChatGroups', 'Database/Migrations') . DIRECTORY_SEPARATOR . $file);
    }

    protected function migrateUpAll(): void
    {
        $createdTables = [
            '2026_06_01_100003_create_chat_room_members_table.php'      => 'chat_room_members',
            '2026_06_01_100004_create_chat_groups_table.php'           => 'chat_groups',
            '2026_06_01_100005_create_chat_group_audit_logs_table.php' => 'chat_group_audit_logs',
        ];

        foreach ($this->phase1Files as $file) {
            if (isset($createdTables[$file])) {
                DB::statement('SET FOREIGN_KEY_CHECKS=0');
                DB::statement("DROP TABLE IF EXISTS `{$createdTables[$file]}`");
                DB::statement('SET FOREIGN_KEY_CHECKS=1');
            }
            $this->migration($file)->up();
        }
    }


    protected function seedUser(int $id, ?string $name = null): void
    {
        DB::table('users')->insert(['id' => $id, 'name' => $name ?? "user{$id}"]);
    }

    protected function makeRoom(int $userId, ?int $userId2 = null, string $type = 'friends', array $extra = []): int
    {
        return DB::table('chat_rooms')->insertGetId(array_merge([
            'user_id'  => $userId,
            'user_id2' => $userId2,
            'type'     => $type,
            'last_seq' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ], $extra));
    }

    protected function addMember(int $roomId, int $userId, array $extra = []): void
    {
        DB::table('chat_room_members')->insert(array_merge([
            'chat_room_id'       => $roomId,
            'user_id'            => $userId,
            'role'               => 'member',
            'status'             => 'active',
            'last_read_seq'      => 0,
            'joined_at'          => now(),
            'created_at'         => now(),
            'updated_at'         => now(),
        ], $extra));
    }

    protected function addMessage(int $roomId, int $userId, string $body, array $extra = []): array
    {
        DB::update('UPDATE chat_rooms SET last_seq = last_seq + 1 WHERE id = ?', [$roomId]);
        $seq = (int) DB::table('chat_rooms')->where('id', $roomId)->value('last_seq');

        $id = DB::table('chat_messages')->insertGetId(array_merge([
            'chat_room_id' => $roomId,
            'user_id'      => $userId,
            'message'      => $body,
            'server_seq'   => $seq,
            'kind'         => 'user',
            'type'         => 'message',
            'status'       => 'sended',
            'created_at'   => now(),
            'updated_at'   => now(),
        ], $extra));

        DB::table('chat_rooms')->where('id', $roomId)->update([
            'last_message_id' => $id,
            'last_message_at' => now(),
        ]);

        return ['id' => $id, 'server_seq' => $seq];
    }

    protected function requestAs(int $userId, array $query = []): Request
    {
        $request = Request::create('/', 'GET', $query);

        $this->app->instance('request', $request);

        $request->setUserResolver(fn () => new class($userId) {
            public int $id;
            public function __construct(int $id) { $this->id = $id; }
        });

        return $request;
    }

    protected function decode($response): array
    {
        return json_decode($response->getContent(), true);
    }
}
