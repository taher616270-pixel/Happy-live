<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tests\Support\IdentityWriteScan;

/**
 * The `vip` push hangs on the events of UserVip (saved, deleted, restored: Modules/Vip/Entities/UserVip.php) and on the switch of a privilege. A write that
 * skips the model (a query-builder update, raw SQL, an upsert, a quiet save) changes the VIP a user runs without telling the places he is seen in. This fails for
 * each such statement in the app or a feature, per column that moves what he runs. A writer that does skip the model is allowed only when it is named here with
 * the reason AND the file itself says IdentityAttributes::changed (so a new such write in the same file does not slip in silently).
 */
final class NoWriterOfAVipRowSkipsTheIdentityPushTest extends TestCase
{
    private const COLUMNS = ['is_used', 'expire', 'level', 'vip_id', 'user_id', 'deleted_at'];

    private const STARTS = ['\bUserVips?::'];

    /** path from the root => why */
    private const ALLOWED = [
        'Modules/Vip/Helpers/VipCommon.php' => 'deactivateVip: update([is_used => 0]) under the user lock, followed by IdentityAttributes::changed; removeUserVip: followed by $userVip->delete() (the deleted event)',
    ];

    /** @return list<string> */
    public static function offenders(string $code, string $column): array
    {
        return IdentityWriteScan::offenders($code, 'users_vips', $column, self::STARTS, 'UserVip');
    }

    public function test_the_scan_finds_the_ways_of_writing_a_vip_row_around_the_model(): void
    {
        foreach (self::COLUMNS as $c) {
            $this->assertNotSame([], self::offenders("UserVip::query()->where('user_id', 1)->update(['{$c}' => 0]);", $c), "the model, the builder: {$c}");
            $this->assertNotSame([], self::offenders("DB::table('users_vips')->where('id', 1)->update(['{$c}' => 0]);", $c), "the table: {$c}");
            $this->assertNotSame([], self::offenders("DB::table('users_vips')->upsert([['id' => 1, '{$c}' => 0]], ['id']);", $c), "an upsert: {$c}");
            $this->assertNotSame([], self::offenders("DB::update('update users_vips set {$c} = ? where id = ?', [0, \$id]);", $c), "raw update: {$c}");
            $this->assertNotSame([], self::offenders("use Modules\Vip\Entities\UserVip;\n\$row = UserVip::find(1);\n\$row->forceFill(['{$c}' => 0])->saveQuietly();", $c), "a save with no events: {$c}");
            $this->assertNotSame([], self::offenders("DB::table('users_vips')->where('id', 1)->update(\$data);", $c), "an array the scan cannot read: {$c}");
        }
    }

    public function test_the_scan_leaves_alone_what_is_not_a_write_that_moves_what_he_runs(): void
    {
        $this->assertSame([], self::offenders("UserVip::query()->whereKey(1)->update(['num_used' => 3]);", 'is_used'), 'another column');
        $this->assertSame([], self::offenders("\$row->is_used = 0; \$row->save();", 'is_used'), 'the model raises its event');
    }

    public function test_no_writer_in_the_app_or_a_feature_writes_a_vip_row_around_the_model(): void
    {
        $bad = [];
        foreach (self::COLUMNS as $c) {
            foreach (IdentityWriteScan::scanTree(dirname(__DIR__, 4), ['app', 'Modules'], 'users_vips', $c, self::STARTS, 'UserVip', self::ALLOWED) as $line) {
                $bad[] = "{$c}: {$line}";
            }
        }

        $this->assertSame([], $bad, "these write a VIP row without the model's events (no identity push):\n" . implode("\n", $bad));
    }

    public function test_each_allowed_file_exists_and_says_the_push_itself(): void
    {
        foreach (self::ALLOWED as $path => $why) {
            $file = dirname(__DIR__, 4) . '/' . $path;
            $this->assertFileExists($file, "{$path} left the repo: take it off the allowlist ({$why})");
            $this->assertStringContainsString('IdentityAttributes::changed', (string) file_get_contents($file), "{$path} writes around the model and must say IdentityAttributes::changed");
            $found = false;
            foreach (self::COLUMNS as $c) {
                $found = $found || self::offenders((string) file_get_contents($file), $c) !== [];
            }
            $this->assertTrue($found, "{$path} no longer needs its place on the allowlist");
        }
    }

    public function test_the_other_writers_of_the_vip_say_the_push_themselves(): void
    {
        $root = dirname(__DIR__, 4);
        foreach ([
            'Modules/Vip/Repositories/UserVipRepository.php' => 'the sweep of ended rows is one mass delete',
            'Modules/Vip/Services/EloquentPrivilegeSwitches.php' => 'the switch of a privilege is one raw upsert',
        ] as $path => $why) {
            $this->assertStringContainsString('IdentityAttributes::changed', (string) file_get_contents($root . '/' . $path), "{$path}: {$why}");
        }
        $this->assertStringContainsString('IdentityAttributes::changed', (string) file_get_contents($root . '/Modules/Vip/Entities/UserVip.php'));
    }
}
