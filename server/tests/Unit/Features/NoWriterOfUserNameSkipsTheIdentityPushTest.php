<?php

declare(strict_types=1);

namespace Tests\Unit\Features;

use PHPUnit\Framework\TestCase;
use Tests\Support\IdentityWriteScan;

/**
 * The name of a user is part of the identity pushed to everyone who is connected (IdentityAttributes::changed). The push hangs on the User model's `updated`
 * event, so a write that does not raise it (a query-builder update, raw SQL, an upsert, a quiet save) changes the name without telling anyone.
 * (The scan over the real app and features is NoWriterOfUserNameInAFeatureSkipsTheIdentityPushTest.) It fails for each statement that writes `name` of users that way: it must go through the model
 * (find + save/update). The reader is Tests\Support\IdentityWriteScan.
 *
 * The picture is not here: it belongs to the profile feature (its own table), whose writers call changed() themselves.
 */
final class NoWriterOfUserNameSkipsTheIdentityPushTest extends TestCase
{
    /** @return list<string> */
    public static function offenders(string $code): array
    {
        return IdentityWriteScan::offenders($code, 'users', 'name', ['\bUsers?::'], 'User');
    }

    public function test_the_scan_finds_the_nine_ways_of_writing_around_the_model(): void
    {
        // the three the first scan had
        $this->assertNotSame([], self::offenders("User::where('id', \$id)->update(['name' => \$n]);"), 'the model, the builder');
        $this->assertNotSame([], self::offenders("DB::table('users')->where('id', 1)->update(['name' => 'x']);"), 'the table');
        $this->assertNotSame([], self::offenders("DB::table(\"users\")->upsert([['id' => 1, 'name' => 'x']], ['id']);"), 'an upsert');
        // the six it let through
        $this->assertNotSame([], self::offenders("DB::update('update users set name = ? where id = ?', [\$n, \$id]);"), 'raw update');
        $this->assertNotSame([], self::offenders("DB::statement(\"UPDATE `users` u SET u.name = 'x' WHERE u.id = 1\");"), 'raw statement');
        $this->assertNotSame([], self::offenders("use App\Models\User;\n\$user = User::find(1);\n\$user->forceFill(['name' => 'x'])->saveQuietly();"), 'a save with no events');
        $this->assertNotSame([], self::offenders("\$q = DB::table('users')->where('id', 1);\n\$q->update(['name' => 'x']);"), 'a builder kept in a variable');
        $this->assertNotSame([], self::offenders("DB::table('users')->where('id', 1)->update(\$data);"), 'an array the scan cannot read');
        $this->assertNotSame([], self::offenders("DB::table('users as u')->where('u.id', 1)->update(['u.name' => 'x']);"), 'an alias of the table');
    }

    public function test_the_scan_leaves_alone_what_is_not_a_write_of_the_name(): void
    {
        $this->assertSame([], self::offenders("User::where('id', \$id)->update(['status' => 1]);"), 'another column is not the name');
        $this->assertSame([], self::offenders("\$user->name = 'x'; \$user->save();"), 'the model raises its event');
        $this->assertSame([], self::offenders("User::find(\$id)->update(['name' => 'x']);"), 'a model that was read raises its event');
        $this->assertSame([], self::offenders("DB::update('update users set status = 1 where id = ?', [\$id]);"), 'raw sql of another column');
        $this->assertSame([], self::offenders("DB::table('wares')->where('id', 1)->update(['name' => 'x']);"), 'another table');
        $this->assertSame([], self::offenders("// DB::table('users')->update(['name' => 'x']);\n\$a = 1;"), 'a comment');
        $this->assertSame([], self::offenders("\$row->update(['content' => User::query()->whereKey(1)->value('name')]);"), 'the name only read inside the arguments');
    }
}
