<?php

declare(strict_types=1);

namespace Tests\Feature\Migrations;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 2026_10_31_000000_notification_channels_are_in_app_and_email, run against a scratch database that holds the OLD shape of the two tables
 * (the shared test database is already migrated, and a test must not alter a shared table). The scratch database (named after TEST_DB_SUFFIX) is created once; each
 * test rebuilds the two tables in their old shape, plants old rows and runs up().
 *
 *  - a user event's `push` is folded into in_app and email is added, except for a dialog; a staff event is left alone;
 *  - every old lock row (it locked the whole type) becomes an in_app lock and an email lock; the in_app lock of a mandatory type is dropped;
 *  - a second run changes nothing.
 */
class NotificationChannelsMigrationTest extends TestCase
{
    private string $previous;

    /** one scratch database per test database (per agent), named after TEST_DB_SUFFIX */
    private function scratchName(): string
    {
        return 'appgo_test_' . (preg_replace('/[^a-z0-9]/', '', strtolower((string) (getenv('TEST_DB_SUFFIX') ?: 'base'))) ?: 'base') . '_chan';
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->previous = (string) config('database.default');
        $base = (array) config('database.connections.' . $this->previous);
        try {
            DB::connection()->getPdo()->exec('CREATE DATABASE IF NOT EXISTS `' . $this->scratchName() . '`');
        } catch (\Throwable $e) {
            $this->markTestSkipped('The test database user cannot create the scratch database: ' . $e->getMessage());
        }
        config(['database.connections.chan_scratch' => array_merge($base, ['database' => $this->scratchName()])]);
        DB::purge('chan_scratch');
        DB::setDefaultConnection('chan_scratch');
        Schema::clearResolvedInstance('db.schema');

        // the old shape, made fresh each time: the two tables are the scratch database's own, never the shared test database's
        Schema::dropIfExists('user_notification_prefs');
        Schema::dropIfExists('notification_templates');
        Schema::create('user_notification_prefs', function ($t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('type_key', 64);
            $t->boolean('enabled')->default(false);
            $t->timestamps();
            $t->unique(['user_id', 'type_key'], 'user_notification_prefs_user_type_unique');
            $t->index(['type_key', 'user_id'], 'user_notification_prefs_type_user_index');
        });
        Schema::create('notification_templates', function ($t) {
            $t->id();
            $t->string('key', 64)->unique();
            $t->string('audience', 8);
            $t->string('channels', 64);
            $t->string('type_key', 64)->nullable();
            $t->boolean('mandatory')->default(false);
        });
    }

    protected function tearDown(): void
    {
        DB::setDefaultConnection($this->previous);
        Schema::clearResolvedInstance('db.schema');
        parent::tearDown();
    }

    private function migration(): object
    {
        return require base_path('database/migrations/2026_10_31_000000_notification_channels_are_in_app_and_email.php');
    }

    private function template(string $key, string $audience, string $channels, ?string $type = null, bool $mandatory = false): void
    {
        DB::table('notification_templates')->insert(['key' => $key, 'audience' => $audience, 'channels' => $channels, 'type_key' => $type, 'mandatory' => $mandatory]);
    }

    private function channelsOf(string $key): string
    {
        return (string) DB::table('notification_templates')->where('key', $key)->value('channels');
    }

    private function prefs(): array
    {
        return DB::table('user_notification_prefs')->orderBy('user_id')->orderBy('type_key')->orderBy('channel')->get()
            ->map(fn ($r) => "{$r->user_id}:{$r->type_key}:{$r->channel}:" . (int) $r->enabled)->all();
    }

    public function test_push_is_folded_into_in_app_and_email_is_added_except_for_a_dialog_and_a_staff_event(): void
    {
        $this->template('a.push_and_inapp', 'user', 'push,in_app');
        $this->template('a.push_only', 'user', 'push');
        $this->template('a.inapp', 'user', 'in_app');
        $this->template('a.dialog', 'user', 'dialog');
        $this->template('a.staff', 'admin', 'panel,push');

        $this->migration()->up();

        $this->assertSame('in_app,email', $this->channelsOf('a.push_and_inapp'));
        $this->assertSame('in_app,email', $this->channelsOf('a.push_only'));
        $this->assertSame('in_app,email', $this->channelsOf('a.inapp'));
        $this->assertSame('dialog', $this->channelsOf('a.dialog'));
        $this->assertSame('panel,push', $this->channelsOf('a.staff'), 'a staff event keeps its panel and its browser push');
    }

    public function test_an_old_lock_becomes_an_in_app_and_an_email_lock_and_a_mandatory_type_keeps_only_the_email_one(): void
    {
        $this->template('s.one', 'user', 'push,in_app', 'system', true);
        $this->template('f.one', 'user', 'push,in_app', 'feat', true);
        $this->template('f.two', 'user', 'in_app', 'feat', false);
        $this->template('m.one', 'user', 'in_app', 'allmand', true);
        $now = now();
        foreach ([[1, 'support'], [1, 'system'], [2, 'feat'], [3, 'allmand']] as [$user, $type]) {
            DB::table('user_notification_prefs')->insert(['user_id' => $user, 'type_key' => $type, 'enabled' => false, 'created_at' => $now, 'updated_at' => $now]);
        }

        $this->migration()->up();

        $this->assertSame([
            '1:support:email:0', '1:support:in_app:0',
            '1:system:email:0',
            '2:feat:email:0', '2:feat:in_app:0',
            '3:allmand:email:0',
        ], $this->prefs(), 'system and a type whose every event is mandatory lose the in_app lock; a mixed type keeps it');
    }

    public function test_a_row_that_was_not_a_lock_never_opens_the_email_of_a_type_that_starts_off(): void
    {
        $now = now();
        DB::table('user_notification_prefs')->insert([
            ['user_id' => 1, 'type_key' => 'announcement', 'enabled' => true, 'created_at' => $now, 'updated_at' => $now],
            ['user_id' => 2, 'type_key' => 'announcement', 'enabled' => false, 'created_at' => $now, 'updated_at' => $now],
        ]);

        $this->migration()->up();

        $this->assertSame(['1:announcement:in_app:1', '2:announcement:email:0', '2:announcement:in_app:0'], $this->prefs(), 'only the locked row gets an email twin');
    }

    public function test_a_row_with_no_channels_stays_empty(): void
    {
        $this->template('a.empty', 'user', '');
        $this->template('a.inapp', 'user', 'in_app');

        $this->migration()->up();

        $this->assertSame('', $this->channelsOf('a.empty'));
        $this->assertSame('in_app,email', $this->channelsOf('a.inapp'));
    }

    public function test_a_second_run_changes_nothing_and_down_restores_the_single_channel_shape(): void
    {
        $this->template('a.one', 'user', 'push,in_app');
        DB::table('user_notification_prefs')->insert(['user_id' => 1, 'type_key' => 'support', 'enabled' => false]);

        $migration = $this->migration();
        $migration->up();
        $first = [$this->prefs(), $this->channelsOf('a.one')];
        $migration->up();
        $this->assertSame($first, [$this->prefs(), $this->channelsOf('a.one')]);

        $migration->down();
        $this->assertFalse(Schema::hasColumn('user_notification_prefs', 'channel'));
        $this->assertSame(1, DB::table('user_notification_prefs')->where('user_id', 1)->where('type_key', 'support')->count());
    }
}
