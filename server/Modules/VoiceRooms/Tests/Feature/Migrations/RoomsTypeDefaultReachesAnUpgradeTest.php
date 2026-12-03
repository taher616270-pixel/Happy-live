<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Tests\Feature\Migrations;

use App\Features\FeatureInstaller;
use App\Features\FeatureInstallRefused;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 2026_11_12_100000 puts the 'audio' default back on rooms.type with an ALTER TABLE ... MODIFY. The installer counts MODIFY as destructive and refuses the module
 * (feature:install --apply --force said "destructive migration - ...: MODIFY"), so a buyer running feature:upgrade on a server that has not run it yet would be
 * refused too. The migration only restores the default (it never touches a value, and does nothing when the default is there), so it is listed in
 * slots.data.legacy_migrations like the rooms' earlier ones, which the installer trusts for the signed build only.
 * The test also fails when the module was changed and not signed again: sign it (feature:catalogue voice_rooms --sign) before reading a red here as a fault.
 */
final class RoomsTypeDefaultReachesAnUpgradeTest extends TestCase
{
    private const MIGRATION = '2026_11_12_100000_give_rooms_type_its_audio_default_back';

    private const TYPES = ['audio', 'live', 'single_live', 'multi_live'];

    private function installer(): FeatureInstaller
    {
        return new FeatureInstaller(base_path('Modules'), base_path('modules_statuses.json'));
    }

    /** @return array<string,mixed> */
    private function manifest(): array
    {
        return json_decode((string) file_get_contents(base_path('Modules/VoiceRooms/feature.json')), true);
    }

    private function default(): mixed
    {
        return DB::selectOne("SELECT /*+ MAX_EXECUTION_TIME(10000) */ COLUMN_DEFAULT AS d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rooms' AND COLUMN_NAME = 'type'")->d;
    }

    /** @return array{type:string,nullable:string,collation:string,default:?string} the shape of rooms.type as the database holds it */
    private function shape(): array
    {
        $c = DB::selectOne("SELECT /*+ MAX_EXECUTION_TIME(10000) */ COLUMN_TYPE AS t, IS_NULLABLE AS n, COLLATION_NAME AS c, COLUMN_DEFAULT AS d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rooms' AND COLUMN_NAME = 'type'");

        return ['type' => strtolower((string) $c->t), 'nullable' => (string) $c->n, 'collation' => (string) $c->c, 'default' => $c->d === null ? null : trim((string) $c->d, "'")];
    }

    private function needsMysqlRooms(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable('rooms')) {
            $this->markTestSkipped('needs the MySQL rooms table');
        }
    }

    public function test_feature_upgrade_does_not_refuse_the_migration_a_buyer_has_not_run_yet(): void
    {
        $this->needsMysqlRooms();
        $wasRan = DB::table('migrations')->where('migration', self::MIGRATION)->exists();
        DB::table('migrations')->where('migration', self::MIGRATION)->delete();
        try {
            try {
                $pending = $this->installer()->migrateInstalled('voice_rooms', $this->manifest(), false);
            } catch (FeatureInstallRefused $e) {
                $this->fail('feature:upgrade refuses the rooms type migration: ' . $e->getMessage());
            }
            $this->assertContains(self::MIGRATION, $pending);
        } finally {
            if ($wasRan) {
                DB::table('migrations')->insert(['migration' => self::MIGRATION, 'batch' => (int) DB::table('migrations')->max('batch')]);
            }
        }
    }

    public function test_feature_upgrade_restores_the_default_on_a_database_with_old_rooms_and_leaves_every_type_as_it_was(): void
    {
        $this->needsMysqlRooms();
        $wasRan = DB::table('migrations')->where('migration', self::MIGRATION)->exists();
        DB::table('migrations')->where('migration', self::MIGRATION)->delete();
        // the shape 2025_09_07_120332 left: VARCHAR(20), NOT NULL, no default, with rooms of every type already in it
        DB::statement('ALTER TABLE `rooms` MODIFY `type` VARCHAR(20) COLLATE utf8mb4_unicode_ci NOT NULL');
        $ids = [];
        foreach (self::TYPES as $i => $type) {
            $ids[$type] = DB::table('rooms')->insertGetId(['uid' => 1, 'numid' => random_int(1000000, 9000000) + $i, 'room_name' => 'QA-UPGRADE-' . $type, 'room_status' => '1', 'type' => $type, 'created_at' => now(), 'updated_at' => now()]);
        }
        try {
            $ran = $this->installer()->migrateInstalled('voice_rooms', $this->manifest(), true);

            $this->assertContains(self::MIGRATION, $ran);
            $this->assertSame('audio', trim((string) $this->default(), "'"));
            $this->assertSame(
                ['type' => 'varchar(20)', 'nullable' => 'NO', 'collation' => 'utf8mb4_unicode_ci', 'default' => 'audio'],
                $this->shape(),
                'the column keeps its type, stays NOT NULL and keeps its collation: only the default came back'
            );
            $this->assertSame(self::TYPES, array_values(DB::table('rooms')->whereIn('id', array_values($ids))->orderBy('id')->pluck('type')->all()), 'no room changed its type');
        } finally {
            DB::table('rooms')->whereIn('id', array_values($ids))->delete();
            if ($wasRan && ! DB::table('migrations')->where('migration', self::MIGRATION)->exists()) {
                DB::table('migrations')->insert(['migration' => self::MIGRATION, 'batch' => (int) DB::table('migrations')->max('batch')]);
            }
        }
    }

    public function test_only_the_signed_build_is_trusted_for_it(): void
    {
        $legacy = (array) ($this->manifest()['slots']['data']['legacy_migrations'] ?? []);
        $this->assertContains(self::MIGRATION, array_map(fn ($n) => preg_replace('/\.php$/', '', (string) $n), $legacy));
        $this->assertNull($this->installer()->signatureProblem('voice_rooms'), 'the module is signed, so its legacy list is trusted');
    }
}
