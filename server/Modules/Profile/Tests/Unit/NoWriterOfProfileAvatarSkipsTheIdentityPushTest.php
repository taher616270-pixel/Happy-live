<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tests\Support\IdentityWriteScan;

/**
 * The picture push hangs on the `updated` event of Profile (Entities/Profile.php), so a write that skips the model (a query-builder update, raw SQL,
 * an upsert, a quiet save, an update through the relation's query) changes `profiles.avatar` without telling anyone who is connected. This fails for each
 * such statement in the app or a feature. The reader is Tests\Support\IdentityWriteScan.
 */
final class NoWriterOfProfileAvatarSkipsTheIdentityPushTest extends TestCase
{
    private const STARTS = ['\bProfile::', '->profiles?\(\)'];

    /** a write the scan cannot clear is allowed only when it is named here with the reason (path from the root => why) */
    private const ALLOWED = [
        'Modules/Profile/Services/ProfilePicture.php' => 'ensureLetter: the first letter picture of a user created a moment ago is written quietly on purpose (a new user is connected nowhere, creating a user schedules no push); any later letter goes through update()',
    ];

    /** @return list<string> */
    public static function offenders(string $code): array
    {
        return IdentityWriteScan::offenders($code, 'profiles', 'avatar', self::STARTS, 'Profile');
    }

    public function test_the_scan_finds_the_ways_of_writing_around_the_model(): void
    {
        $this->assertNotSame([], self::offenders("Profile::where('user_id', 1)->update(['avatar' => 'x']);"), 'the model, the builder');
        $this->assertNotSame([], self::offenders("DB::table('profiles')->where('id', 1)->update(['avatar' => 'x']);"), 'the table');
        $this->assertNotSame([], self::offenders("\$user->profile()->update(['avatar' => \$p]);"), 'the relation');
        $this->assertNotSame([], self::offenders("DB::table('profiles')->upsert([['user_id' => 1, 'avatar' => 'x']], ['user_id']);"), 'an upsert');
        $this->assertNotSame([], self::offenders("DB::update('update profiles set avatar = ? where user_id = ?', [\$p, \$id]);"), 'raw update');
        $this->assertNotSame([], self::offenders("DB::statement(\"UPDATE profiles p SET p.avatar = NULL\");"), 'raw statement');
        $this->assertNotSame([], self::offenders("use Modules\Profile\Entities\Profile;\n\$profile = Profile::first();\n\$profile->forceFill(['avatar' => 'x'])->saveQuietly();"), 'a save with no events');
        $this->assertNotSame([], self::offenders("\$q = DB::table('profiles')->where('user_id', 1);\n\$q->update(['avatar' => 'x']);"), 'a builder kept in a variable');
        $this->assertNotSame([], self::offenders("\$user->profile()->update(\$data);"), 'an array the scan cannot read');
        $this->assertNotSame([], self::offenders("DB::table('profiles as p')->where('p.user_id', 1)->update(['p.avatar' => 'x']);"), 'an alias of the table');
    }

    public function test_the_scan_leaves_alone_what_is_not_a_write_of_the_picture(): void
    {
        $this->assertSame([], self::offenders("Profile::where('user_id', 1)->update(['bio' => 'x']);"), 'another column');
        $this->assertSame([], self::offenders("\$profile->update(['avatar' => 'x']);"), 'the model raises its event');
        $this->assertSame([], self::offenders("Profile::where('user_id', 1)->first()->update(['avatar' => 'x']);"), 'a model that was read raises its event');
        $this->assertSame([], self::offenders("DB::table('users')->where('id', 1)->update(['avatar' => 'x']);"), 'another table');
        $this->assertSame([], self::offenders("// \$user->profile()->update(['avatar' => 'x']);\n\$a = 1;"), 'a comment');
    }

    public function test_no_writer_in_the_app_or_a_feature_writes_the_picture_around_the_model(): void
    {
        $bad = IdentityWriteScan::scanTree(dirname(__DIR__, 4), ['app', 'Modules'], 'profiles', 'avatar', self::STARTS, 'Profile', self::ALLOWED);

        $this->assertSame([], $bad, "these write profiles.avatar without the model's updated event (no identity push):\n" . implode("\n", $bad));
    }

    public function test_each_allowed_file_exists_and_still_needs_its_place(): void
    {
        foreach (self::ALLOWED as $path => $why) {
            $file = dirname(__DIR__, 4) . '/' . $path;
            $this->assertFileExists($file, "{$path} left the repo: take it off the allowlist");
            $this->assertNotSame([], self::offenders((string) file_get_contents($file)), "{$path} no longer needs its place on the allowlist ({$why})");
        }
    }
}
