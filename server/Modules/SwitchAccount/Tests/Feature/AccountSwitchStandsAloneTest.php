<?php

declare(strict_types=1);

namespace Modules\SwitchAccount\Tests\Feature;

use App\Models\User;
use App\Support\FeatureCalls;
use App\Support\UserExtensions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Clean separation (10-21): account switching asks nothing of another feature. With the levels, VIP and chat features all absent
 * (no User extensions, no feature calls, the Null chat inbox) the three routes still answer, and the module's code names no other
 * module. Pins the dead column that was dropped.
 */
final class AccountSwitchStandsAloneTest extends TestCase
{
    use DatabaseTransactions;

    private function as(string $token)
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer ' . $token);
    }

    public function test_the_three_routes_work_with_every_other_feature_absent(): void
    {
        UserExtensions::flush();
        FeatureCalls::flush();
        Cache::flush();

        $me = User::factory()->create();
        $other = User::factory()->create();
        $myToken = $me->createToken('api_token')->plainTextToken;
        $otherToken = $other->createToken('api_token')->plainTextToken;

        $this->as($myToken)->postJson('/api/add-account', ['token_new_account' => $otherToken])->assertOk();

        $list = $this->as($myToken)->getJson('/api/my-accounts')->assertOk();
        $this->assertSame('', $list->json('data.current.level.receiver_img'));
        $this->assertSame('', $list->json('data.current.level.sender_img'));
        $this->assertSame('', $list->json('data.other.0.level.sender_img'));
        $this->assertSame($other->id, $list->json('data.other.0.id'));

        $key = $list->json('data.other.0.key');
        $this->as($myToken)->postJson('/api/switch-account', ['key' => $key, 'token' => $otherToken])
            ->assertOk()->assertJsonPath('data.id', $other->id);
    }

    public function test_the_module_names_no_other_module(): void
    {
        $dir = base_path('Modules/SwitchAccount');
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        $offenders = [];
        foreach ($it as $file) {
            if ($file->getExtension() !== 'php' || str_contains($file->getPathname(), DIRECTORY_SEPARATOR . 'market' . DIRECTORY_SEPARATOR) || str_contains(str_replace('\\', '/', $file->getPathname()), '/Tests/')) {
                continue;
            }
            preg_match_all('/Modules\\\\(?!SwitchAccount\\\\)\w+\\\\/', (string) file_get_contents($file->getPathname()), $m);
            if ($m[0] !== []) {
                $offenders[$file->getPathname()] = array_unique($m[0]);
            }
        }
        $this->assertSame([], $offenders, 'account switching must reach other features only through the base ports');
    }

    public function test_the_dead_is_change_column_is_gone(): void
    {
        $this->assertFalse(Schema::hasColumn('user_accounts', 'is_change'));
    }
}
