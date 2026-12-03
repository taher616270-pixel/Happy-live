<?php

declare(strict_types=1);

namespace Modules\AdvancedLogin\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * profile/update posts the name; the identifiers a sign-in proved (phone, email, uid, firebase_uid) are never writable through it:
 * a person must not change who the account is, or take over another's number, by naming it in the body.
 */
final class ProfileUpdateKeepsIdentityTest extends TestCase
{
    use DatabaseTransactions;

    public function test_profile_update_never_writes_phone_email_uid_or_firebase_uid(): void
    {
        $me = User::factory()->create(['is_first_login' => 0, 'phone' => '201009990001', 'email' => 'mine@example.com', 'name' => 'Before']);
        DB::table('users')->where('id', $me->id)->update(['firebase_uid' => 'fb-mine']);
        $before = (array) DB::table('users')->where('id', $me->id)->first(['phone', 'email', 'uid', 'firebase_uid']);
        Sanctum::actingAs($me);

        $res = $this->postJson('api/profile/update', [
            'name' => 'After', 'phone' => '201009990002', 'email' => 'other@example.com', 'uid' => '999999999', 'firebase_uid' => 'fb-other',
        ]);

        $res->assertOk();
        $row = DB::table('users')->where('id', $me->id)->first();
        $this->assertSame('After', $row->name, 'control: the call did write the name');
        $this->assertSame($before, (array) DB::table('users')->where('id', $me->id)->first(['phone', 'email', 'uid', 'firebase_uid']));
    }
}
