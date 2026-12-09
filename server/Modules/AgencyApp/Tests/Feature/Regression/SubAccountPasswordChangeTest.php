<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Models\Admin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Finder\Finder;

/**
 * #428: updateSubAccount() (country and region portals) read
 * `if (Hash::check($plain, $hash)) Hash::make(...)` - the condition was inverted, so a NEW
 * password was never stored. Fixing it turned a dead route into a live password writer, so it now
 * carries what its twin update() has: the edit permission, the portal scope (type,
 * not an agency owner), never id 1 / admin / developer, a session + remember_token wipe after a
 * real change, a string-only password, and an eligibility rule on the app user it links.
 *
 * Also: the app-user show pages no longer print the password hash (`$show->field('password')`).
 */
class SubAccountPasswordChangeTest extends RegressionTestCase
{
    private const OLD = 'old-pass-428';

    // every e-mail is a real address: since admin_users.username was dropped (9789b9fde7) a panel account signs in with its e-mail, and the
    // form refuses one that is not (AccountEmail: email:rfc) - a fixture e-mail without an @ made every save a validation refusal

    /** @return array<string, array{0:string,1:string,2:string}> portal url, parent type, sub type */
    public static function portals(): array
    {
        return [
            'country portal' => ['/country/update-sub-country', 'country', 'sub_country'],
            'region portal' => ['/region/update-sub-region', 'region', 'sub_region'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('portals')]
    public function test_a_new_sub_account_password_wants_eight_characters(string $url, string $parentType, string $subType): void
    {
        [$parent, $sub] = $this->fixture($parentType, $subType);
        $before = DB::table('admin_users')->where('id', $sub)->value('password');

        $this->submit($parent, $url, $sub, ['password' => '1234567'], null);
        $this->assertSame($before, DB::table('admin_users')->where('id', $sub)->value('password'), 'a 7-character password was accepted');

        $this->submit($parent, $url, $sub, ['password' => '12345678']);
        $this->assertTrue(Hash::check('12345678', DB::table('admin_users')->where('id', $sub)->value('password')));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('portals')]
    public function test_a_new_password_is_stored_and_the_old_sessions_and_remember_token_die(string $url, string $parentType, string $subType): void
    {
        [$parent, $sub] = $this->fixture($parentType, $subType);
        $this->plantSession($sub);

        $this->submit($parent, $url, $sub, ['password' => 'brand-new-428']);

        $row = DB::table('admin_users')->where('id', $sub)->first();
        $this->assertTrue(Hash::check('brand-new-428', $row->password), 'the new password was not stored');
        $this->assertFalse(Hash::check(self::OLD, $row->password));
        $this->assertNull($row->remember_token, 'remember_token survived a password change');
        $this->assertSame(0, DB::table('sessions')->where('user_id', $sub)->count(), 'sessions survived a password change');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('portals')]
    public function test_saving_without_a_new_password_leaves_it_and_the_sessions_untouched(string $url, string $parentType, string $subType): void
    {
        [$parent, $sub] = $this->fixture($parentType, $subType);
        $this->plantSession($sub);
        $before = DB::table('admin_users')->where('id', $sub)->value('password');

        foreach ([null, '', \App\Admin\Fields\Password::PLACEHOLDER, $before] as $untouched) {
            $this->submit($parent, $url, $sub, $untouched === null ? [] : ['password' => $untouched]);
            $this->assertSame($before, DB::table('admin_users')->where('id', $sub)->value('password'), 'an untouched password box rewrote the password');
        }
        $this->assertTrue(Hash::check(self::OLD, $before));
        $this->assertSame('rt-428', DB::table('admin_users')->where('id', $sub)->value('remember_token'));
        $this->assertSame(1, DB::table('sessions')->where('user_id', $sub)->count());
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('portals')]
    public function test_an_account_without_the_edit_permission_cannot_change_a_password(string $url, string $parentType, string $subType): void
    {
        [$parent, $sub] = $this->fixture($parentType, $subType, withPermission: false);

        $this->submit($parent, $url, $sub, ['password' => 'takeover-428'], 403);

        $this->assertTrue(Hash::check(self::OLD, DB::table('admin_users')->where('id', $sub)->value('password')));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('portals')]
    public function test_a_sub_account_with_no_permissions_cannot_change_its_brothers_password(string $url, string $parentType, string $subType): void
    {
        [$parent, $brother] = $this->fixture($parentType, $subType);
        $intruder = $this->sibling($parent->id, $subType);

        $this->submit($intruder, $url, $brother, ['password' => 'takeover-428'], 403);

        $this->assertTrue(Hash::check(self::OLD, DB::table('admin_users')->where('id', $brother)->value('password')));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('portals')]
    public function test_an_agency_owner_is_out_of_reach(string $url, string $parentType, string $subType): void
    {
        [$parent2, $owner] = $this->fixture($parentType, $subType);
        $roleId = $this->adminRoleId('agency-owner', ['name' => 'Agency owner']);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $owner, 'created_at' => now(), 'updated_at' => now()]);

        $this->submit($parent2, $url, $owner, ['password' => 'takeover-428'], 404);

        $this->assertTrue(Hash::check(self::OLD, DB::table('admin_users')->where('id', $owner)->value('password')));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('portals')]
    public function test_a_sub_account_that_holds_the_admin_role_is_never_editable_from_a_portal(string $url, string $parentType, string $subType): void
    {
        [$parent, $sub] = $this->fixture($parentType, $subType);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('admin', ['name' => 'Admin']), 'user_id' => $sub, 'created_at' => now(), 'updated_at' => now()]);

        $this->submit($parent, $url, $sub, ['password' => 'takeover-428'], 403);

        $this->assertTrue(Hash::check(self::OLD, DB::table('admin_users')->where('id', $sub)->value('password')));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('portals')]
    public function test_another_tenants_sub_account_and_the_platform_account_are_not_reachable(string $url, string $parentType, string $subType): void
    {
        [$parent] = $this->fixture($parentType, $subType);
        [, $foreignSub] = $this->fixture($parentType, $subType);
        $platform = (string) DB::table('admin_users')->where('id', 1)->value('password');

        $this->submit($parent, $url, $foreignSub, ['password' => 'takeover-428'], 404);
        $this->submit($parent, $url, 1, ['password' => 'takeover-428'], 404);

        $this->assertTrue(Hash::check(self::OLD, DB::table('admin_users')->where('id', $foreignSub)->value('password')));
        $this->assertSame($platform, (string) DB::table('admin_users')->where('id', 1)->value('password'));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('portals')]
    public function test_a_password_list_is_a_validation_error_not_a_500(string $url, string $parentType, string $subType): void
    {
        [$parent, $sub] = $this->fixture($parentType, $subType);

        $response = $this->postAs($url, ['id' => $sub, 'name' => 'x', 'email' => 'qa428s' . $sub . '@example.test', 'password' => ['a', 'b']], $parent);

        $this->assertNotSame(500, $response->getStatusCode());
        $this->assertTrue(Hash::check(self::OLD, DB::table('admin_users')->where('id', $sub)->value('password')));
    }

    /** @return array<string, array{0:string}> */
    public static function ineligibleUsers(): array
    {
        return ['a BD' => ['bd'], 'a user of another country' => ['foreign'], 'a missing id' => ['missing'], 'a list' => ['array']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('ineligibleUsers')]
    public function test_the_linked_app_user_must_be_eligible(string $kind): void
    {
        foreach (self::portals() as [$url, $parentType, $subType]) {
            [$parent, $sub, $countryId] = $this->fixture($parentType, $subType, withCountry: true);
            $flag = $parentType === 'country' ? 'is_sub_super_admin' : 'sub_area_manger';
            $victim = match ($kind) {
                'bd' => $this->makeUser(['country_id' => $countryId, 'is_bd' => 1]),
                'foreign' => $this->makeUser(['country_id' => $this->makeCountry()]),
                default => null,
            };
            $value = match ($kind) {
                'missing' => (int) DB::table('users')->max('id') + 100000,
                'array' => [1, 2],
                default => $victim->id,
            };

            $this->submit($parent, $url, $sub, ['user_id' => $value], null);

            $this->assertNull(DB::table('admin_users')->where('id', $sub)->value('app_id'), "{$kind} ({$parentType}): the link was saved");
            if ($victim) {
                $this->assertSame(0, (int) DB::table('users')->where('id', $victim->id)->value($flag), "{$kind} ({$parentType}): the user was promoted");
            }
        }
    }

    public function test_an_eligible_user_of_the_country_is_linked_and_promoted(): void
    {
        foreach (self::portals() as [$url, $parentType, $subType]) {
            [$parent, $sub, $countryId] = $this->fixture($parentType, $subType, withCountry: true);
            $flag = $parentType === 'country' ? 'is_sub_super_admin' : 'sub_area_manger';
            $user = $this->makeUser(['country_id' => $countryId]);

            $this->submit($parent, $url, $sub, ['user_id' => $user->id]);

            $this->assertSame((string) $user->id, (string) DB::table('admin_users')->where('id', $sub)->value('app_id'), $parentType);
            $this->assertSame(1, (int) DB::table('users')->where('id', $user->id)->value($flag), $parentType);
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('portals')]
    public function test_a_email_change_alone_revokes_the_sessions_like_update_does(string $url, string $parentType, string $subType): void
    {
        [$parent, $sub] = $this->fixture($parentType, $subType);
        $this->plantSession($sub);
        $before = DB::table('admin_users')->where('id', $sub)->value('password');

        $this->submit($parent, $url, $sub, ['email' => 'qa428renamed' . $sub . '@example.test']);

        $row = DB::table('admin_users')->where('id', $sub)->first();
        $this->assertSame('qa428renamed' . $sub . '@example.test', $row->email);
        $this->assertSame($before, $row->password, 'the password must not move');
        $this->assertNull($row->remember_token, 'remember_token survived an e-mail change');
        $this->assertSame(0, DB::table('sessions')->where('user_id', $sub)->count(), 'sessions survived an e-mail change');
    }

    public function test_a_partial_post_without_user_id_keeps_the_link_and_the_flag(): void
    {
        foreach (self::portals() as [$url, $parentType, $subType]) {
            [$parent, $sub, $countryId] = $this->fixture($parentType, $subType, withCountry: true);
            $flag = $parentType === 'country' ? 'is_sub_super_admin' : 'sub_area_manger';
            $holder = $this->makeUser(['country_id' => $countryId, $flag => 1]);
            DB::table('admin_users')->where('id', $sub)->update(['app_id' => (string) $holder->id]);

            $this->submit($parent, $url, $sub, ['name' => 'QA-428-RENAMED']);

            $this->assertSame('QA-428-RENAMED', DB::table('admin_users')->where('id', $sub)->value('name'), $parentType);
            $this->assertSame((string) $holder->id, (string) DB::table('admin_users')->where('id', $sub)->value('app_id'), "{$parentType}: a post without user_id unlinked the holder");
            $this->assertSame(1, (int) DB::table('users')->where('id', $holder->id)->value($flag), "{$parentType}: a post without user_id demoted the holder");
        }
    }

    /**
     * Every show page of the panel, not a list of four files: the list named the Balance Correction screen
     * (UserSettingController), which the owner removed on 11-14, and a list of paths breaks on a deleted file and
     * misses a new one.
     */
    public function test_no_show_page_prints_a_password_field(): void
    {
        $scanned = 0;
        $printing = [];
        foreach ((new Finder())->files()->name('*.php')->in([base_path('app'), base_path('Modules')])->exclude(['Tests', 'tests', 'vendor', 'node_modules']) as $file) {
            $source = $file->getContents();
            if (! str_contains($source, '$show->field(')) {
                continue;
            }
            $scanned++;
            if (preg_match('/\$show->field\(\s*[\'"]password[\'"]/', $source) === 1) {
                $printing[] = $file->getPathname();
            }
        }

        $this->assertGreaterThan(0, $scanned, 'no show page found, so this guard proved nothing');
        $this->assertSame([], $printing, 'a show page prints the password hash');
    }

    private function makeCountry(): int
    {
        return (int) DB::table('countries')->insertGetId([
            'name' => 'QA-428-' . uniqid(), 'e_name' => 'QA-428-EN-' . uniqid(), 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return array{0:Admin,1:int,2:int} the logged parent, its sub account id, the parent's country */
    private function fixture(string $parentType, string $subType, bool $withPermission = true, bool $withCountry = false): array
    {
        $countryId = $this->makeCountry();
        $parentId = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa428p' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA-428-PARENT', 'type' => $parentType,
            'country_id' => $parentType === 'country' ? $countryId : null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($parentType === 'region') {
            $regionId = (int) DB::table('regions')->insertGetId(['name' => 'QA-428-R-' . uniqid(), 'manager_id' => $parentId, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('region_countries')->insert(['region_id' => $regionId, 'country_id' => $countryId, 'created_at' => now(), 'updated_at' => now()]);
        }
        $subId = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa428s' . uniqid() . '@example.test', 'password' => bcrypt(self::OLD), 'name' => 'QA-428-SUB', 'type' => $subType,
            'parent_id' => $parentId, 'remember_token' => 'rt-428', 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($withPermission) {
            $this->grant($parentId, 'edit-auth-users');
        }

        return [Admin::findOrFail($parentId), $subId, $countryId];
    }

    /** A sub account of the same parent holding no permission at all. */
    private function sibling(int $parentId, string $subType): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa428i' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'name' => 'QA-428-INTRUDER', 'type' => $subType,
            'parent_id' => $parentId, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Admin::findOrFail($id);
    }

    private function grant(int $adminId, string $slug): void
    {
        $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
            ?? DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_user_permissions')->insert(['user_id' => $adminId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();
    }

    private function plantSession(int $adminId): void
    {
        DB::table('sessions')->insert(['id' => 'qa428-' . uniqid(), 'user_id' => $adminId, 'ip_address' => '127.0.0.1', 'user_agent' => 'qa', 'payload' => 'x', 'last_activity' => time()]);
    }

    /** @param int|null $expect null = do not assert the status */
    private function submit(Admin $actor, string $url, int $subId, array $extra, ?int $expect = 302): void
    {
        $response = $this->postAs($url, array_merge(['id' => $subId, 'name' => 'QA-428-SUB', 'email' => DB::table('admin_users')->where('id', $subId)->value('email') ?? 'qa428x' . $subId . '@example.test'], $extra), $actor);

        if ($expect !== null) {
            $this->assertSame($expect, $response->getStatusCode(), 'update-sub-account answered ' . $response->getStatusCode());
        }
    }

    private function postAs($uri, array $data, Admin $actor): \Illuminate\Testing\TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->actingAs($actor, 'admin');

        return $this->post($uri, $data);
    }
}
