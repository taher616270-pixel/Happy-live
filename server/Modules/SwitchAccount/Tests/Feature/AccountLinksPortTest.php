<?php

declare(strict_types=1);

namespace Modules\SwitchAccount\Tests\Feature;

use App\Models\User;
use App\Support\Accounts\AccountLinks;
use App\Support\Accounts\NullAccountLinks;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\SwitchAccount\Services\EloquentAccountLinks;
use Tests\TestCase;

/**
 * The base reaches account switching only through App\Support\Accounts\AccountLinks: the feature binds the real one, a base without it
 * binds the Null one, and no file of the base names the feature's classes (UserAccount, AccountHelper, the old login trait).
 */
final class AccountLinksPortTest extends TestCase
{
    use DatabaseTransactions;

    private function user(): User
    {
        return User::factory()->create(['device_token' => 'dev-' . Str::random(8)]);
    }

    private function link(int $parent, int $child, ?string $device = 'dev-x'): void
    {
        DB::table('user_accounts')->insert([
            'parent_user_id' => $parent, 'child_user_id' => $child, 'device_token' => $device, 'key' => (string) Str::uuid(),
            'expire' => 30, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_feature_binds_the_real_links_and_the_null_one_does_nothing(): void
    {
        $this->assertInstanceOf(EloquentAccountLinks::class, app(AccountLinks::class));

        $null = new NullAccountLinks();
        $null->refuseCurrentAccount(1, ['is_multi' => true]);
        $this->assertSame(['links' => [], 'users' => []], $null->linksOnDevices(['x']));
    }

    public function test_adding_the_account_that_is_already_signed_in_is_refused(): void
    {
        $me = $this->user();
        Auth::guard('sanctum')->setUser($me);

        $this->expectException(\Exception::class);
        app(AccountLinks::class)->refuseCurrentAccount((int) $me->id, ['is_multi' => true]);
    }

    public function test_another_account_a_plain_sign_in_and_an_anonymous_caller_are_not_refused(): void
    {
        $me = $this->user();
        $other = $this->user();
        $links = app(AccountLinks::class);

        Auth::guard('sanctum')->setUser($me);
        $links->refuseCurrentAccount((int) $other->id, ['is_multi' => true]);
        $links->refuseCurrentAccount((int) $me->id, []);
        $links->refuseCurrentAccount((int) $me->id, ['is_multi' => false]);

        Auth::guard('sanctum')->forgetUser();
        $links->refuseCurrentAccount((int) $me->id, ['is_multi' => true]);
        $this->assertTrue(true);
    }

    public function test_the_panel_view_lists_the_links_held_on_a_device_with_the_users_they_name(): void
    {
        [$a, $b] = [$this->user(), $this->user()];
        $device = 'panel-dev-' . Str::random(6);
        $this->link($a->id, $b->id, $device);

        $r = app(AccountLinks::class)->linksOnDevices([$device]);

        $this->assertCount(1, $r['links'][$device]);
        $this->assertEqualsCanonicalizing([$a->id, $b->id], array_keys($r['users']));
        $this->assertSame(['links' => [], 'users' => []], app(AccountLinks::class)->linksOnDevices([]));
    }

    public function test_no_file_of_the_base_names_the_features_classes(): void
    {
        $forbidden = ['use Modules\\SwitchAccount\\', '\\Modules\\SwitchAccount\\', 'App\\helper\\AccountHelper', 'SwithAccountLogin'];
        $hits = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('app'), \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if (! str_ends_with($f->getFilename(), '.php')) {
                continue;
            }
            $src = (string) file_get_contents($f->getPathname());
            foreach ($forbidden as $name) {
                if (str_contains($src, $name)) {
                    $hits[] = substr($f->getPathname(), strlen(base_path()) + 1) . ' -> ' . $name;
                }
            }
        }
        $this->assertSame([], $hits, 'the base reaches account switching through App\\Support\\Accounts\\AccountLinks only');
    }
}
