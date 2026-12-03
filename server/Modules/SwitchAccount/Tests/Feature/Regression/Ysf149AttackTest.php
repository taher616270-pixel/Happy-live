<?php

namespace Modules\SwitchAccount\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\SwitchAccount\Entities\UserAccount;

class Ysf149AttackTest extends RegressionTestCase
{
    private function mk(): User
    {
        return User::forceCreate([
            'name' => 'ysf', 'uid' => 'ysf-' . bin2hex(random_bytes(4)),
            'phone' => '+2010' . random_int(10000000, 99999999), 'password' => 'Correct-Horse-1', 'status' => 1,
        ]);
    }

    private function login(User $u, string $device): string
    {
        $r = $this->withHeaders(['X-Device-Token' => $device])->postJson('/api/auth/login', [
            'type' => 'phone_pass', 'phone' => $u->phone, 'password' => 'Correct-Horse-1', 'device_token' => $device,
        ]);
        $this->assertSame(200, $r->getStatusCode(), $r->getContent());
        return (string) $r->json('data.auth_token');
    }

    private function others(string $tok): array
    {
        $res = $this->withHeader('Authorization', 'Bearer ' . $tok)->getJson('/api/my-accounts');
        $res->assertOk();
        return collect($res->json('data.other'))->pluck('id')->all();
    }

    public function test_A_forged_header_with_victims_device_lists_victim(): void
    {
        $d = 'victim-android-' . uniqid();
        $victim = $this->mk();
        $this->login($victim, $d);
        $attacker = $this->mk();
        $tok = $this->login($attacker, $d); // attacker just sends victim's device id
        $this->assertNotContains($victim->id, $this->others($tok), 'STRANGER LISTED via forged X-Device-Token');
    }

    public function test_B_preexisting_user_accounts_rows_on_device_leak_unrelated_users(): void
    {
        $d = 'dev-' . uniqid();
        $a = $this->mk(); $b = $this->mk();
        UserAccount::create(['parent_user_id' => $a->id, 'child_user_id' => $b->id, 'device_token' => $d, 'key' => (string) \Illuminate\Support\Str::uuid(), 'expire' => 30]);
        $attacker = $this->mk();
        $tok = $this->login($attacker, $d); // a,b never signed in on d, no live session
        $o = $this->others($tok);
        $this->assertNotContains($a->id, $o, 'STRANGER LISTED via existing user_accounts rows');
        $this->assertNotContains($b->id, $o);
    }

    public function test_C_switch_with_key_but_wrong_token_refused(): void
    {
        $d = 'victim-android-' . uniqid();
        $victim = $this->mk(); $this->login($victim, $d);
        $attacker = $this->mk(); $tok = $this->login($attacker, $d);
        $row = UserAccount::where('parent_user_id', $attacker->id)->where('child_user_id', $victim->id)->first();
        if (!$row) { $this->markTestSkipped('not linked'); }
        $own = $attacker->tokens()->first();
        foreach ([$tok, $own->id . '|junk', $victim->tokens()->first()->id . '|junk', ''] as $t) {
            $r = $this->withHeader('Authorization', 'Bearer ' . $tok)->postJson('/api/switch-account', ['key' => $row->key, 'token' => $t]);
            $this->assertContains($r->getStatusCode(), [422, 403], $r->getContent());
        }
    }
}
