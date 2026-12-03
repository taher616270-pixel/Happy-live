<?php

namespace Modules\VoiceRooms\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;
use Modules\VoiceRooms\Http\Resources\Api\V1\EnterRoomCollection;
use App\Models\Admin;
use App\Models\Setting;
use Modules\Gifts\Support\GiftComboSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The gift-combo durations moved out of the app's code and into the panel, and
 * three things about that move can silently break the product:
 *
 *  1. A client that upgrades without touching the panel must behave EXACTLY as
 *     it does today (normal 1s, lucky 3s). No seeded row, so the defaults live
 *     in code and this is the only thing that proves they are still the two
 *     numbers the app ships with.
 *
 *  2. Zero means opposite things on the two settings. On the normal combo it is
 *     the feature the owner asked for — the gift leaves on the tap. On the lucky
 *     session it closes the panel the instant a tap lands, which is not a faster
 *     combo, it is a broken one. So zero is accepted on one and refused on the
 *     other, and a row that gets a zero past the form is floored on read.
 *
 *  3. Both delivery points must hand the app the SAME shape. If app-check and
 *     room entry ever disagree, the client has to guess which one it got.
 */
class GiftComboDurationsFromPanelTest extends RegressionTestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;
    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Gifts');
        // a fresh install leaves these switches closed and the panel refuses their screens then; these tests are about the open features
        \App\Models\AppFeature::query()->updateOrCreate(['slug' => 'gifts'], ['status' => 1, 'name' => 'gifts']);
        \Illuminate\Support\Facades\Cache::forget('app_feature_status_gifts');
    }

    private function store(string $key, string $value): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget($key);
    }

    /** An admin the settings form accepts: `administrator` role with edit-settings. */
    private function makeSettingsAdmin(): Admin
    {
        $suffix = uniqid();

        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-combo-' . $suffix,
            'password'   => bcrypt('x'),
            'name'       => 'QA-COMBO',
            'type'       => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('administrator');

        DB::table('admin_role_users')->insert([
            'role_id'    => $roleId,
            'user_id'    => $adminId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name'        => 'All permission ' . $suffix,
            'slug'        => '*-' . $suffix,
            'http_method' => '',
            'http_path'   => '*',
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        DB::table('admin_role_permissions')->insert([
            'role_id'       => $roleId,
            'permission_id' => $permissionId,
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);

        return Admin::find($adminId);
    }

    /** A fresh install with nobody touching the panel behaves as the app does today. */
    public function test_unset_settings_deliver_todays_behaviour(): void
    {
        Setting::whereIn('key', [GiftComboSettings::NORMAL_KEY, GiftComboSettings::LUCKY_KEY])->delete();
        Cache::flush();

        $this->assertSame(
            ['normal_delay_ms' => 1000, 'lucky_session_ms' => 3000],
            GiftComboSettings::payload()
        );
    }

    /** What the owner types in seconds reaches the phone as whole milliseconds. */
    public function test_panel_seconds_reach_the_app_as_milliseconds(): void
    {
        $this->store(GiftComboSettings::NORMAL_KEY, '2');
        $this->store(GiftComboSettings::LUCKY_KEY, '5');

        $this->assertSame(
            ['normal_delay_ms' => 2000, 'lucky_session_ms' => 5000],
            GiftComboSettings::payload()
        );
    }

    /** Zero on the normal combo is the whole point of the request: no combo at all. */
    public function test_zero_normal_combo_is_accepted_and_means_send_on_tap(): void
    {
        $this->assertNull(
            GiftComboSettings::rejectionMessage([GiftComboSettings::NORMAL_KEY => '0'])
        );

        $this->store(GiftComboSettings::NORMAL_KEY, '0');

        $this->assertSame(0, GiftComboSettings::payload()['normal_delay_ms']);
    }

    /** Zero on the lucky session breaks the feature: refused at the form, floored on read. */
    public function test_zero_lucky_session_is_refused_and_floored(): void
    {
        $this->assertNotNull(
            GiftComboSettings::rejectionMessage([GiftComboSettings::LUCKY_KEY => '0'])
        );

        // Behind the form: the settings table has generic writers that take the
        // key from the request, so the row can still land at zero.
        $this->store(GiftComboSettings::LUCKY_KEY, '0');

        $this->assertSame(1000, GiftComboSettings::payload()['lucky_session_ms']);
    }

    /** Out of range, fractional and non-numeric never become a Duration on a phone. */
    public function test_refused_and_clamped_values(): void
    {
        foreach (['11', '-1', 'abc', '1.5', ''] as $bad) {
            $this->assertNotNull(
                GiftComboSettings::rejectionMessage([GiftComboSettings::NORMAL_KEY => $bad]),
                "normal combo accepted [{$bad}]"
            );
            $this->assertNotNull(
                GiftComboSettings::rejectionMessage([GiftComboSettings::LUCKY_KEY => $bad]),
                "lucky combo accepted [{$bad}]"
            );
        }

        $this->store(GiftComboSettings::NORMAL_KEY, '999');
        $this->store(GiftComboSettings::LUCKY_KEY, 'not-a-number');

        $this->assertSame(
            [
                'normal_delay_ms'  => GiftComboSettings::MAX_SECONDS * 1000,
                'lucky_session_ms' => GiftComboSettings::LUCKY_DEFAULT_SECONDS * 1000,
            ],
            GiftComboSettings::payload()
        );
    }

    /** A key the admin never submitted is never judged — saving another tab must not fail. */
    public function test_absent_keys_are_not_validated(): void
    {
        $this->assertNull(GiftComboSettings::rejectionMessage(['timezone' => 'UTC']));
    }

    /** The cold-start check carries the block the client caches for gift boxes outside a room. */
    public function test_app_check_delivers_the_block(): void
    {
        $this->store(GiftComboSettings::NORMAL_KEY, '4');
        $this->store(GiftComboSettings::LUCKY_KEY, '6');

        $uri = 'api/' . trim(config('app.api_prefix') . '/config/app-check', '/');

        $this->postJson($uri)
            ->assertOk()
            ->assertJsonPath('gift_combo.normal_delay_ms', 4000)
            ->assertJsonPath('gift_combo.lucky_session_ms', 6000);
    }

    /** The normal combo is on the Gift Settings page with what is stored today; the lucky one moved to the Lucky Gift Settings page (LuckyAdminActionRoutesTest). */
    public function test_settings_page_exposes_the_normal_field_only(): void
    {
        $this->store(GiftComboSettings::NORMAL_KEY, '2');
        $this->store(GiftComboSettings::LUCKY_KEY, '5');

        $html = $this->actingAs($this->makeSettingsAdmin(), 'admin')
            ->get('admin/gift-settings')
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression(
            '/name="' . preg_quote(GiftComboSettings::NORMAL_KEY, '/') . '"\s+value="2"/',
            $html,
            'the normal combo is not on the settings page with its stored value'
        );
        $this->assertStringNotContainsString('name="' . GiftComboSettings::LUCKY_KEY . '"', $html, 'the lucky combo is on the lucky gift settings page');
    }

    /** The panel form persists a legal pair and refuses an illegal one, end to end. */
    public function test_settings_form_saves_legal_values_and_refuses_illegal_ones(): void
    {
        $this->store(GiftComboSettings::NORMAL_KEY, '1');
        $this->store(GiftComboSettings::LUCKY_KEY, '3');

        $this->actingAs($this->makeSettingsAdmin(), 'admin')
            ->post('admin/app-settings/update', [
                GiftComboSettings::NORMAL_KEY => '0',
                GiftComboSettings::LUCKY_KEY  => '4',
            ]);

        // Read WITHOUT clearing the cache on purpose: a saved value that only
        // shows up after a cache rebuild is the bug this panel already had
        // once, and the API would keep serving the old duration until then.
        $this->assertSame(
            ['normal_delay_ms' => 0, 'lucky_session_ms' => 4000],
            GiftComboSettings::payload()
        );

        $this->actingAs($this->makeSettingsAdmin(), 'admin')
            ->post('admin/app-settings/update', [
                GiftComboSettings::NORMAL_KEY => '2',
                GiftComboSettings::LUCKY_KEY  => '0',
            ]);

        // Refused as a whole: not the lucky value, and not the normal one that
        // rode along in the same submission.
        $this->assertSame(
            ['normal_delay_ms' => 0, 'lucky_session_ms' => 4000],
            GiftComboSettings::payload()
        );
    }

    /**
     * The check (VersionController) no longer writes the block itself: the gifts feature registers it through VersionPayload
     * (U3), so it is judged by what a client receives, not by the controller's source. The two delivery points must hand over
     * one shape: the check's answer equals GiftComboSettings::payload() and so does what the version registry hands out.
     * Room entry (EnterRoomCollection) still builds it inline; building a whole room just to read one key is not worth it,
     * so that one stays a source check.
     */
    public function test_both_delivery_points_emit_one_shape(): void
    {
        $this->store(GiftComboSettings::NORMAL_KEY, '4');
        $this->store(GiftComboSettings::LUCKY_KEY, '6');

        $uri = 'api/' . trim(config('app.api_prefix') . '/config/app-check', '/');
        $this->postJson($uri)->assertOk()->assertJsonPath('gift_combo', GiftComboSettings::payload());
        $this->assertSame(GiftComboSettings::payload(), \App\Support\VersionPayload::value('gift_combo', (object) []));

        // Room entry (EnterRoomCollection) asks the gifts feature through FeatureCalls; the answer is the same shape.
        $this->assertSame(GiftComboSettings::payload(), \App\Support\FeatureCalls::call('gifts.combo_payload', []));
        $source = (string) file_get_contents((new \ReflectionClass(EnterRoomCollection::class))->getFileName());
        $this->assertStringContainsString("FeatureCalls::call('gifts.combo_payload', [])", $source, EnterRoomCollection::class . ' must ask the gifts feature for gift_combo');
    }
}
