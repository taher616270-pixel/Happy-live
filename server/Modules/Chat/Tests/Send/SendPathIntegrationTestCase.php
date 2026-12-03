<?php

namespace Modules\Chat\Tests\Send;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Chat\Http\Controllers\ChatMessagesController;
use Modules\Chat\Http\Requests\ChatStoreRequest;
use Modules\Chat\Tests\Support\OneScratchDatabasePerClass;
use Tests\TestCase;

abstract class SendPathIntegrationTestCase extends TestCase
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
    ];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        self::ensureBootInfrastructure();
    }

    protected function setUp(): void
    {
        parent::setUp();

        config(['queue.default' => 'sync']);
        config(['chat.seq.driver' => 'db']);

        $this->migrationPath = module_path('Chat', 'Database/Migrations') . DIRECTORY_SEPARATOR;
        $this->openScratchOnce('chat_phase3_send', function () {
            $this->buildPrerequisiteSchema();
            $this->migrateUpAll();
        });
        \Illuminate\Support\Facades\Cache::put('app_feature_status_chat', true);
        \App\Support\FeatureSwitch::flush();

    }

    protected function tearDown(): void
    {
        parent::tearDown();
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

    protected function buildPrerequisiteSchema(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        Schema::create('users', function ($table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('uid')->nullable();
            $table->integer('sender_level')->default(0);
            $table->integer('received_level')->default(0);
            $table->tinyInteger('online')->default(0);
            $table->tinyInteger('is_logout')->default(0);
            $table->string('current_room_chat')->nullable();
            $table->string('notification_id')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('profiles', function ($table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('avatar')->nullable();
            $table->integer('gender')->nullable();
            $table->timestamps();
        });

        Schema::create('packs', function ($table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->integer('type')->nullable();
            $table->bigInteger('expire')->default(0);
            $table->tinyInteger('is_used')->default(0);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('configs', function ($table) {
            $table->increments('id');
            $table->string('name');
            $table->string('value');
            $table->timestamps();
        });

        Schema::create('chat_rooms', function ($table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('user_id2')->nullable();
            $table->string('pair_key', 40)->nullable();
            $table->string('type')->default('friends');
            $table->timestamps();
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
            $table->boolean('read_hidden')->default(false);
            $table->timestamps();
        });

        Schema::create('reacts', function ($table) {
            $table->id();
            $table->unsignedBigInteger('chat_room_id')->nullable();
            $table->unsignedBigInteger('chat_message_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('react')->nullable();
            $table->timestamps();
        });

        Schema::create('block_users', function ($table) {
            $table->id();
            $table->unsignedBigInteger('blocker_id')->nullable();
            $table->unsignedBigInteger('blocked_id')->nullable();
            $table->timestamps();
        });

        // the profile's block list, which the chat asks (access gate dm.open) before every send; a gate that cannot read its table denies
        Schema::create('social_blocks', function ($table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('from_uid');
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('pin_to_tops', function ($table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('chat_room_id')->nullable();
            $table->timestamps();
        });

        Schema::create('message_albums', function ($table) {
            $table->id();
            $table->unsignedBigInteger('chat_message_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('file')->nullable();
            $table->string('frame')->nullable();
            $table->string('type')->nullable();
            $table->timestamps();
        });

        Schema::create('f_chat__uploads', function ($table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('object_name')->unique();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('message_replays', function ($table) {
            $table->id();
            $table->unsignedBigInteger('message_id')->nullable();
            $table->unsignedBigInteger('from_message_id')->nullable();
            $table->timestamps();
        });

        Schema::create('settings', function ($table) {
            $table->id();
            $table->string('key')->unique();
            $table->longText('value')->nullable();
            $table->timestamps();
            $table->string('type')->nullable();
            $table->string('input_type')->nullable();
            $table->unsignedBigInteger('item_id')->nullable();
        });

        Schema::create('users_vips', function ($table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('vip_id')->nullable();
            $table->boolean('is_used')->default(0);
            $table->unsignedBigInteger('expire')->default(0);
            $table->softDeletes();
        });
        Schema::create('vip_prev', function ($table) {
            $table->id();
            $table->unsignedBigInteger('o_vip_id')->nullable();
            $table->unsignedBigInteger('o_vip_privilege_id')->nullable();
        });
        Schema::create('vip_privileges', function ($table) {
            $table->id();
            $table->string('type')->nullable();
            $table->string('color')->nullable();
        });

        // The publish gate (RealtimeGate::banned) reads the account's bans; none here -> nobody is banned.
        Schema::create('bans', function ($table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('uid')->nullable();
            $table->string('type')->nullable();
            $table->string('restriction')->nullable();
            $table->string('ip')->nullable();
            $table->string('device_number')->nullable();
            $table->unsignedInteger('duration')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->string('description_ar')->nullable();
            $table->string('description_en')->nullable();
            $table->unsignedBigInteger('ban_type_id')->nullable();
            $table->timestamp('lifted_at')->nullable();
            $table->unsignedBigInteger('lifted_by')->nullable();
            $table->string('lifted_reason')->nullable();
            $table->timestamps();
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


    protected function seedUser(int $id, ?string $name = null): \App\Models\User
    {
        DB::table('users')->insert([
            'id'   => $id,
            'name' => $name ?? "user{$id}",
            'uid' => "uid-{$id}",
        ]);

        return \App\Models\User::withoutProfileAppends()->find($id);
    }

    protected function makeRoom(int $userId, ?int $userId2, string $type = 'friends'): int
    {
        return DB::table('chat_rooms')->insertGetId([
            'user_id'    => $userId,
            'user_id2'   => $userId2,
            'type'       => $type,
            'last_seq'   => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function storeRequest(\App\Models\User $sender, array $body, ?string $idempotencyKey = null): ChatStoreRequest
    {
        $request = ChatStoreRequest::create('/Chat-Message', 'POST', $body);
        $request->setUserResolver(fn () => $sender);
        \Illuminate\Support\Facades\Auth::setUser($sender);

        if ($idempotencyKey !== null) {
            $request->headers->set('Idempotency-Key', $idempotencyKey);
        }

        $this->app->instance('request', $request);

        return $request;
    }

    protected function controller(): ChatMessagesController
    {
        return $this->app->make(ChatMessagesController::class);
    }
}
