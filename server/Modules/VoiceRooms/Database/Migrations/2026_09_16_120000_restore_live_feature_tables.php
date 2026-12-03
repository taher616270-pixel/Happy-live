<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * On 2026-09-14 a "dead schema" cleanup ran as hand-written SQL against the
 * demo database only: 43 tables dropped, no migration, nothing recorded. The
 * measurement afterwards was 0/43 present on demo and 43/43 present on every
 * client - so demo, the database every pre-deploy test runs on,
 * stopped describing the schema we actually deploy onto.
 *
 * Sixteen of those tables carry features the owner confirmed are live, and are
 * rebuilt here. What their absence costs today, all of it on demo only:
 *
 *   charge_winners                  GET /api/v1/home_carousels -> 500 on the
 *                                   app's home screen (HomeCarouselResource:66
 *                                   -> \App\Services\MiscHelperService::switch_events() -> Common:127;
 *                                   demo has two charge_event carousel rows).
 *   user_payment_withdraws          withdraw-methods -> 500, the whole withdraw
 *   user_payment_withdraw_fields    screen (WithdrawTypeResource:22).
 *   kick_records                    room/kick_out_of_room and
 *                                   admin/rooms/{room}/kick-visitor both fail.
 *   room_targets                    my-store, via UserService:583 ->
 *                                   RoomGameServices:32; room salaries read it.
 *   super_package_rewards           the two reward panel pages, including the
 *   package_rewards                 actions that grant gifts and currency.
 *   core_wallet_transactions        admin/wallet-transfer/submit fails outright
 *                                   (inside DB::transaction, so no money was
 *                                   lost - the transfer just never happens).
 *   game_sessions                   api/webhook/game-start and game-end, both
 *                                   inside a transaction: the round is never
 *                                   recorded and the wallet never moves.
 *   silvers                         a second currency, not switched on yet.
 *   silver_histories                Empty on all five hosts by design.
 *   streaming_room_sessions         the presence webhooks in
 *   streaming_participant_sessions  UtdStreamController:496-922. These feed the
 *   streaming_tracks                who-is-in-the-room counter shown on the
 *   streaming_analytics             room cards from outside the room - they are
 *   user_presence_sessions          not analytics-only.
 *
 * image_colors is deliberately NOT here: its replacement (the theme system and
 * /api/colors/v2) is live, and the old relation is being removed separately.
 *
 * STRUCTURE IS COPIED FROM PRODUCTION, NOT FROM THE ORIGINAL MIGRATIONS.
 * Each definition below was diffed against SHOW CREATE TABLE on a client. They
 * agree everywhere except for the foreign-key helper indexes MySQL creates by
 * itself: on kick_records, streaming_participant_sessions and streaming_tracks
 * production has no *_foreign index, because another index with the same
 * leading column already serves the constraint. Replaying the original
 * migrations would leave three redundant indexes the four clients do not have,
 * so on those three tables the indexes are created BEFORE the foreign keys and
 * InnoDB adopts them instead of adding its own. Every other table keeps the
 * auto-created *_foreign index, because the client has it.
 *
 * Every create is guarded by hasTable(): on the four clients all sixteen tables
 * are present and this migration must be, and is, an exact no-op.
 */
return new class extends Migration
{
    /**
     * The tables here that are not the rooms' own, with the module that owns each (a table not listed is the rooms' or the base's).
     * One is restored only while its owner is installed: a rooms feature installed on a base without them must not plant another
     * feature's table (and a dropped one, game_sessions, must not come back without its feature). On a build or server with every
     * module on, every owner is installed and this changes nothing.
     */
    private const OWNERS = [
        'silvers' => 'WalletSilver',
        'silver_histories' => 'WalletSilver',
        'charge_winners' => 'Wallet',
        'core_wallet_transactions' => 'Wallet',
        'user_payment_withdraws' => 'PaymentGateways',
        'user_payment_withdraw_fields' => 'PaymentGateways',
        'room_targets' => 'RoomTarget',
        'super_package_rewards' => 'AdminPositions',
        'package_rewards' => 'AdminPositions',
        'game_sessions' => 'GamesUtd',
    ];

    private function missing(string $table): bool
    {
        $owner = self::OWNERS[$table] ?? null;

        // an owner module that is not on disk any more (WalletSilver, removed 2026-11-03) counts as not installed: isEnabled() alone throws for it
        return ! Schema::hasTable($table) && ($owner === null || (is_dir(base_path('Modules/' . $owner)) && \Nwidart\Modules\Facades\Module::isEnabled($owner)));
    }

    public function up(): void
    {
        if ($this->missing('silvers')) {
            Schema::create('silvers', function (Blueprint $table) {
                $table->increments('id');
                $table->double('coin')->nullable();
                $table->double('silver')->nullable();
                $table->integer('sort')->nullable();
                $table->timestamps();
            });
        }

        if ($this->missing('silver_histories')) {
            Schema::create('silver_histories', function (Blueprint $table) {
                $table->increments('id');
                $table->double('coins')->nullable();
                $table->double('silvers')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->unsignedBigInteger('selver_id')->nullable();
                $table->unsignedBigInteger('charger_id')->nullable();
                $table->unsignedBigInteger('charger_type')->nullable();
                $table->timestamps();

                // From 2026_05_17_120001 and 2026_08_19_120000, both already
                // recorded as run everywhere, so neither will fire again.
                $table->index('user_id', 'idx_silver_histories_user_id');
                $table->index('charger_id', 'idx_silver_histories_charger_id');
            });
        }

        if ($this->missing('charge_winners')) {
            Schema::create('charge_winners', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->double('total_charge');
                $table->integer('month');
                $table->integer('year');
                $table->timestamps();

                $table->index('user_id', 'idx_charge_winners_user_id');
            });
        }

        if ($this->missing('user_payment_withdraws')) {
            Schema::create('user_payment_withdraws', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
                $table->foreignId('payment_withdraw_type_id')->constrained('payment_withdraw_types')->onDelete('cascade');
                $table->timestamps();
            });
        }

        if ($this->missing('user_payment_withdraw_fields')) {
            Schema::create('user_payment_withdraw_fields', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
                $table->foreignId('payment_withdraw_field_id')->constrained('payment_withdraw_fields')->onDelete('cascade');
                $table->string('value');
                $table->timestamps();
                // Added a day later by 2024_04_23_082545, so on every live host
                // it sits after the timestamps and carries no key of its own.
                $table->unsignedBigInteger('payment_withdraw_type_id');
            });
        }

        if ($this->missing('kick_records')) {
            Schema::create('kick_records', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('kicked_user_id')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->unsignedInteger('room_id')->nullable();
                $table->timestamps();
                // 2025_07_30_100544 dropped the kicked_user_id constraint and
                // added this column; production carries both changes.
                $table->string('type')->default('user');

                $table->index('user_id', 'idx_kick_records_user_id');
                $table->index('kicked_user_id', 'idx_kick_records_kicked_user_id');
                $table->index('room_id', 'idx_kick_records_room_id');
            });

            Schema::table('kick_records', function (Blueprint $table) {
                $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
                $table->foreign('room_id')->references('id')->on('rooms')->onDelete('set null');
            });
        }

        if ($this->missing('room_targets')) {
            Schema::create('room_targets', function (Blueprint $table) {
                $table->id();
                $table->integer('coins')->default(0);
                $table->integer('usd')->default(0);
                $table->timestamps();
            });
        }

        if ($this->missing('super_package_rewards')) {
            Schema::create('super_package_rewards', function (Blueprint $table) {
                $table->id();
                $table->string('title');
                $table->timestamps();
            });
        }

        // Must follow super_package_rewards: package_rewards points at it.
        if ($this->missing('package_rewards')) {
            Schema::create('package_rewards', function (Blueprint $table) {
                $table->id();
                $table->foreignId('super_package_id')->nullable()->constrained('super_package_rewards')->nullOnDelete();
                $table->string('type');
                $table->string('target');
                $table->unsignedTinyInteger('expire')->default(1);
                $table->integer('quantity');
                $table->timestamps();
            });
        }

        if ($this->missing('core_wallet_transactions')) {
            Schema::create('core_wallet_transactions', function (Blueprint $table) {
                $table->id();
                // The original migration chained ->constrained() onto string()
                // columns. string() returns a plain ColumnDefinition, so that
                // call only set an unused fluent attribute: no foreign key was
                // ever created, and the client has none. Kept as plain strings.
                $table->string('from_wallet');
                $table->string('to_wallet');
                $table->string('admin_id');
                $table->decimal('amount', 15, 2);
                $table->timestamps();
            });
        }

        if ($this->missing('game_sessions')) {
            Schema::create('game_sessions', function (Blueprint $table) {
                $table->id();
                $table->string('game_id')->index();
                $table->string('room_id')->index();
                $table->string('orderId')->nullable();
                $table->string('owner_uid')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('ended_at')->nullable();
                $table->string('reason')->nullable();
                $table->boolean('room_destroy')->default(false);
                $table->json('player_list')->nullable();
                $table->json('rankList')->nullable();
                $table->timestamps();
            });
        }

        // Parent of streaming_participant_sessions and streaming_tracks.
        if ($this->missing('streaming_room_sessions')) {
            Schema::create('streaming_room_sessions', function (Blueprint $table) {
                $table->id();
                $table->string('room_name')->index();
                $table->string('room_sid')->unique();
                $table->unsignedBigInteger('owner_user_id')->nullable();
                $table->timestamp('started_at');
                $table->timestamp('finished_at')->nullable();
                $table->unsignedInteger('duration_minutes')->nullable();
                $table->unsignedInteger('peak_participants')->default(0);
                $table->unsignedInteger('total_participants')->default(0);
                $table->json('metadata')->nullable();
                $table->timestamps();

                $table->index(['owner_user_id', 'started_at']);
                $table->index('finished_at');
            });
        }

        if ($this->missing('streaming_participant_sessions')) {
            Schema::create('streaming_participant_sessions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('room_session_id');
                $table->string('participant_identity')->index();
                $table->string('participant_name')->nullable();
                $table->timestamp('joined_at');
                $table->timestamp('left_at')->nullable();
                $table->unsignedInteger('duration_minutes')->nullable();
                $table->timestamps();

                $table->index(['participant_identity', 'joined_at'], 'sp_sessions_participant_joined_idx');
                $table->index(['room_session_id', 'joined_at'], 'sp_sessions_room_joined_idx');
            });

            Schema::table('streaming_participant_sessions', function (Blueprint $table) {
                $table->foreign('room_session_id')->references('id')->on('streaming_room_sessions')->cascadeOnDelete();
            });
        }

        if ($this->missing('streaming_tracks')) {
            Schema::create('streaming_tracks', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('room_session_id');
                $table->string('participant_identity')->index();
                $table->enum('track_type', ['audio', 'video'])->index();
                $table->string('video_quality')->nullable();
                $table->unsignedInteger('video_width')->nullable();
                $table->unsignedInteger('video_height')->nullable();
                $table->timestamp('published_at');
                $table->timestamp('unpublished_at')->nullable();
                $table->unsignedInteger('duration_minutes')->nullable();
                $table->timestamps();

                $table->index(['track_type', 'video_quality']);
                $table->index(['room_session_id', 'published_at']);
            });

            Schema::table('streaming_tracks', function (Blueprint $table) {
                $table->foreign('room_session_id')->references('id')->on('streaming_room_sessions')->cascadeOnDelete();
            });
        }

        if ($this->missing('streaming_analytics')) {
            Schema::create('streaming_analytics', function (Blueprint $table) {
                $table->id();
                $table->date('date')->unique();
                $table->unsignedInteger('total_sessions')->default(0);
                $table->unsignedInteger('total_session_minutes')->default(0);
                $table->unsignedInteger('peak_concurrent_rooms')->default(0);
                $table->unsignedInteger('total_participants')->default(0);
                $table->unsignedInteger('total_participant_minutes')->default(0);
                $table->unsignedInteger('unique_participants')->default(0);
                $table->unsignedInteger('tracks_sd')->default(0);
                $table->unsignedInteger('tracks_hd')->default(0);
                $table->unsignedInteger('tracks_fhd')->default(0);
                $table->unsignedInteger('tracks_2k')->default(0);
                $table->unsignedInteger('tracks_2k_plus')->default(0);
                $table->unsignedInteger('tracks_audio')->default(0);
                // 2026_05_14_070015 placed this after tracks_audio and before
                // the timestamps, which is where the client has it.
                $table->unsignedInteger('total_messages')->default(0);
                $table->timestamps();
            });
        }

        if ($this->missing('user_presence_sessions')) {
            Schema::create('user_presence_sessions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->timestamp('connected_at');
                $table->timestamp('disconnected_at')->nullable();
                $table->unsignedInteger('duration_minutes')->nullable();
                $table->string('device_type')->nullable();
                $table->string('app_version')->nullable();
                $table->timestamps();

                $table->index(['user_id', 'connected_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('streaming_analytics');
        Schema::dropIfExists('streaming_tracks');
        Schema::dropIfExists('streaming_participant_sessions');
        Schema::dropIfExists('streaming_room_sessions');
        Schema::dropIfExists('kick_records');
    }
};
