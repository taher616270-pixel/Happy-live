<?php

namespace Modules\Family\Tests\Feature;

use App\Models\Admin;
use App\Models\Config;
use App\Models\User;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\AppliesPanelBans;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * A family whose price is not configured must be REFUSED, never sold for free. Absence, zero, blank, negative and
 * non-numeric are all the SAME state, "nobody has priced this feature", and that state closes the feature for users
 * and is announced to the admin. It is never a price of zero, and no default number stands for it.
 */
class FamilyPriceMustBeConfiguredTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const GROUP_CHAT_ROUTE = '/admin/update-configs';

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('This guard measures real money on the real schema; it needs the MySQL test DB.');
        }

        Cache::flush();
        Queue::fake();
    }

    protected function tearDown(): void
    {
        Cache::forget('all_configs');
        parent::tearDown();
    }

    // ----------------------------------------------------------- helpers

    private function price(?string $value): void
    {
        if ($value === null) {
            Config::query()->where('name', 'family_price')->delete();
        } else {
            Config::query()->updateOrCreate(['name' => 'family_price'], ['value' => $value]);
        }

        Cache::forget('family_price');
        Cache::forget('all_configs');
    }

    private function createFamilyAs(User $user)
    {
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Sanctum::actingAs($user->fresh());

        return $this->postJson('/api/families/create', [
            'name'      => 'guard-' . uniqid(),
            'introduce' => 'x',
            'notice'    => 'y',
        ]);
    }

    private function buyer(int $balance = 1000000): User
    {
        $user = $this->appUser();
        DB::table('users')->where('id', $user->id)->update(['coin_balance' => $balance]);

        return $user->fresh();
    }

    private function coins(int $userId): int
    {
        return (int) DB::table('users')->where('id', $userId)->value('coin_balance');
    }

    private function families(int $userId): int
    {
        return (int) DB::table('families')->where('user_id', $userId)->count();
    }

    /** These inputs are ONE state. The assertion is written per input so a failure names the input it let through. */
    private function assertFeatureIsClosed(string $label, ?string $configValue): void
    {
        $this->price($configValue);
        $buyer = $this->buyer();

        $response = $this->createFamilyAs($buyer);

        $this->assertLessThan(
            500,
            $response->getStatusCode(),
            "family_price {$label}: the request died with a server error ("
            . $response->getStatusCode() . ') instead of a clean refusal: '
            . substr($response->getContent(), 0, 200)
        );
        $this->assertSame(
            0,
            $this->families($buyer->id),
            "family_price {$label}: a family was CREATED while the feature has no price"
        );
        $this->assertSame(
            1000000,
            $this->coins($buyer->id),
            "family_price {$label}: coins moved while the feature has no price"
        );
        $this->assertFalse(
            (bool) $response->json('success'),
            "family_price {$label}: the API reported success"
        );
    }

    // ------------------------------------------------ the feature closes

    public function test_a_zero_price_does_not_sell_a_family_for_free(): void
    {
        $this->assertFeatureIsClosed('= "0"', '0');
    }

    public function test_a_blank_price_is_a_clean_refusal_not_a_500(): void
    {
        $this->assertFeatureIsClosed('= ""', '');
    }

    public function test_a_non_numeric_price_closes_the_feature(): void
    {
        $this->assertFeatureIsClosed('= "abc"', 'abc');
    }

    public function test_a_missing_price_row_closes_the_feature(): void
    {
        $this->assertFeatureIsClosed('row deleted', null);
    }

    public function test_a_negative_price_never_mints_coins(): void
    {
        $this->assertFeatureIsClosed('= "-250000"', '-250000');
    }

    // ------------------------------------------- the priced path works

    public function test_a_configured_price_is_charged_in_full(): void
    {
        $this->price('250000');
        $buyer = $this->buyer();

        $response = $this->createFamilyAs($buyer);

        $this->assertTrue((bool) $response->json('success'), $response->getContent());
        $this->assertSame(1, $this->families($buyer->id));
        $this->assertSame(750000, $this->coins($buyer->id), 'the configured price was not taken in full');
    }

    // ------------------------------- the panel cannot write a free price

    private function loginAsSettingsAdmin(): void
    {
        $adminId = (int) DB::table('admin_users')->insertGetId([
            'email'   => 'family-price-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'family-price',
            'type'       => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('family-price-role');

        // Both gates this test walks through: the writer
        // (ConfigController::updateConfigs) and the reader
        // (Admin\FamilyController::familySettings). Granting only one makes
        // Encore answer with Permission::error() -> Pjax::respond() -> exit(),
        // which kills the PHPUnit process outright instead of failing a test.
        foreach (['edit-update_setting_button', 'browse-family-setting'] as $slug) {
            $permissionId = (int) (DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?: DB::table('admin_permissions')->insertGetId([
                    'name'       => $slug,
                    'slug'       => $slug,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]));

            DB::table('admin_role_permissions')->insertOrIgnore([
                'role_id'       => $roleId,
                'permission_id' => $permissionId,
                'created_at'    => now(),
                'updated_at'    => now(),
            ]);
        }
        DB::table('admin_role_users')->insert([
            'user_id'    => $adminId,
            'role_id'    => $roleId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Auth::shouldUse('admin');
        AdminFacade::guard()->login(Admin::find($adminId));
        Cache::flush();
    }

    public static function freePrices(): array
    {
        return [
            'zero'        => ['0'],
            'blank'       => [''],
            'negative'    => ['-5'],
            'non numeric' => ['abc'],
        ];
    }

    /**
     * @dataProvider freePrices
     */
    public function test_the_settings_form_refuses_to_store_a_free_price(string $posted): void
    {
        $this->loginAsSettingsAdmin();
        $this->price('250000');

        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post(self::GROUP_CHAT_ROUTE, ['family_price' => $posted]);

        $this->assertSame(
            '250000',
            (string) DB::table('configs')->where('name', 'family_price')->value('value'),
            "the panel stored family_price='{$posted}', which prices every family at nothing"
        );
    }

    public function test_a_real_price_still_saves_from_the_panel(): void
    {
        $this->loginAsSettingsAdmin();
        $this->price('250000');

        $this->post(self::GROUP_CHAT_ROUTE, ['family_price' => '4321'])->assertStatus(302);

        $this->assertSame(
            '4321',
            (string) DB::table('configs')->where('name', 'family_price')->value('value')
        );
    }

    // ------------------- a refusal does not put the HTTP code in data

    public function test_a_refused_creation_returns_no_fake_family_id(): void
    {
        $this->price('250000');
        $buyer = $this->buyer();

        $this->createFamilyAs($buyer)->assertOk();

        // Second attempt: "already have family" - the catch block in store().
        $second = $this->createFamilyAs($buyer->fresh());

        $this->assertNull(
            $second->json('data'),
            'the failure body carries data=' . var_export($second->json('data'), true)
            . '; BaseResponse<int>.fromJson in the app returns a bare int data AS the family id '
            . '(base_response.dart: "finalT is int" -> return finalT), so an HTTP code parked in '
            . 'that slot is indistinguishable from a real family id.'
        );
    }

    // ---------------------------- the admin can SEE that it is closed

    public function test_the_settings_page_does_not_render_a_zero_price(): void
    {
        $this->loginAsSettingsAdmin();
        $this->price(null);

        $html = $this->get('/admin/families-settings')->getContent();

        $this->assertDoesNotMatchRegularExpression(
            '/name="family_price"[^>]*value="0"/s',
            $html,
            'the settings page pre-fills value="0" for an unset price; one Save stores a free price'
        );
    }

    public function test_the_admin_is_told_the_price_is_not_set(): void
    {
        $this->loginAsSettingsAdmin();
        $this->price(null);

        $html = $this->get('/admin/families-settings')->getContent();

        $this->assertStringContainsString(
            'family-price-not-set',
            $html,
            'an unpriced families feature is closed to users and silent to the admin: that turns a '
            . 'revenue leak into a dead feature nobody notices.'
        );
    }
}
