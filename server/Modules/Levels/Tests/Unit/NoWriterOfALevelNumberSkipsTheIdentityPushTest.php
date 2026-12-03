<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tests\Support\IdentityWriteScan;

/**
 * The `lv` push hangs on the `updated` event of User (Modules/Levels/Providers: UserLevelChanged for sender_level, received_level and charge_level). A write that
 * skips the model (a query-builder update, raw SQL, an upsert, a quiet save) changes a level number without telling the places the user is seen in. This fails for
 * each such statement in the app or a feature. The reader is Tests\Support\IdentityWriteScan, run once per column.
 */
final class NoWriterOfALevelNumberSkipsTheIdentityPushTest extends TestCase
{
    private const COLUMNS = ['sender_level', 'received_level', 'charge_level'];

    /** a writer whose array the scan cannot read is allowed only when it is named here with the reason (path from the root => why) */
    private const ALLOWED = [
        'Modules/Gifts/Services/UpdateUserWhenSendGift.php' => 'update($updateData): the array holds only monthly_diamond_send (a counter)',
        'Modules/Wallet/Services/Diamonds/UserDiamondCredit.php' => 'update($counters): the array holds only exchange_diamonds and total_diamond_received (counters)',
    ];

    /** @return list<string> */
    public static function offenders(string $code, string $column): array
    {
        return IdentityWriteScan::offenders($code, 'users', $column, ['\bUsers?::'], 'User');
    }

    public function test_the_scan_finds_the_ways_of_writing_a_level_around_the_model(): void
    {
        foreach (self::COLUMNS as $c) {
            $this->assertNotSame([], self::offenders("User::where('id', \$id)->update(['{$c}' => 3]);", $c), "the model, the builder: {$c}");
            $this->assertNotSame([], self::offenders("DB::table('users')->where('id', 1)->update(['{$c}' => 3]);", $c), "the table: {$c}");
            $this->assertNotSame([], self::offenders("DB::table('users')->upsert([['id' => 1, '{$c}' => 3]], ['id']);", $c), "an upsert: {$c}");
            $this->assertNotSame([], self::offenders("DB::update('update users set {$c} = ? where id = ?', [3, \$id]);", $c), "raw update: {$c}");
            $this->assertNotSame([], self::offenders("use App\\Models\\User;\n\$user = User::find(1);\n\$user->forceFill(['{$c}' => 3])->saveQuietly();", $c), "a save with no events: {$c}");
            $this->assertNotSame([], self::offenders("DB::table('users')->where('id', 1)->update(\$data);", $c), "an array the scan cannot read: {$c}");
        }
    }

    public function test_the_scan_leaves_alone_what_is_not_a_write_of_a_level_number(): void
    {
        $this->assertSame([], self::offenders("User::where('id', \$id)->update(['status' => 1]);", 'sender_level'), 'another column');
        $this->assertSame([], self::offenders("\$user->sender_level = 3; \$user->save();", 'sender_level'), 'the model raises its event');
        $this->assertSame([], self::offenders("User::find(\$id)->update(['sender_level' => 3]);", 'sender_level'), 'a model that was read raises its event');
    }

    public function test_no_writer_in_the_app_or_a_feature_writes_a_level_number_around_the_model(): void
    {
        $bad = [];
        foreach (self::COLUMNS as $c) {
            foreach (IdentityWriteScan::scanTree(dirname(__DIR__, 4), ['app', 'Modules'], 'users', $c, ['\bUsers?::'], 'User', self::ALLOWED) as $line) {
                $bad[] = "{$c}: {$line}";
            }
        }

        $this->assertSame([], $bad, "these write a level number without the model's updated event (no identity push):\n" . implode("\n", $bad));
    }

    public function test_each_allowed_file_exists_and_is_still_unreadable_to_the_scan(): void
    {
        foreach (self::ALLOWED as $path => $why) {
            $file = dirname(__DIR__, 4) . '/' . $path;
            $this->assertFileExists($file, "{$path} left the repo: take it off the allowlist ({$why})");
            $this->assertNotSame([], self::offenders((string) file_get_contents($file), 'sender_level'), "{$path} no longer needs its place on the allowlist");
        }
    }
}
