<?php

namespace Modules\Vip\Tests\Feature\Center;

use App\Admin\Support\PanelSlots;
use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\AppFeature;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\Vip\Services\PrivilegeGate;
use Modules\Vip\Support\Privileges\PrivilegeKinds;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Round 4 (the coordinator): the settings the phone shows hold only what the OPEN features registered. A kind of a closed feature is not in
 * the answer, and VIP itself registers none of them.
 */
final class VipCenterRound4Test extends RegressionTestCase
{
    use DatabaseTransactions;

    private const OTHER_KIND = 95;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::fake();
        Cache::flush();
        DB::table('app_features')->update(['status' => 1]);
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
    }

    protected function tearDown(): void
    {
        PanelSlots::forget(PrivilegeKinds::PLACE, (string) self::OTHER_KIND);
        parent::tearDown();
    }

    private function types(): array
    {
        Sanctum::actingAs($this->makeUser(['phone' => '+2010' . random_int(10000000, 99999999)]));

        return array_map('intval', array_column($this->getJson('/api/vips/settings')->assertOk()->json('data.privileges'), 'type'));
    }

    private function otherFeatureSwitch(int $status): void
    {
        AppFeature::query()->updateOrCreate(['slug' => 'qa_other_feature'], ['name' => 'qa_other_feature', 'status' => $status]);
        \App\Support\FeatureSwitch::flush();
        PrivilegeGate::make()->forget();
    }

    public function test_a_kind_of_a_closed_feature_is_not_in_the_settings_and_comes_back_when_it_opens(): void
    {
        PrivilegeKinds::register(self::OTHER_KIND, 'qa_other_feature', ['mode' => 'switch', 'user_switch' => true, 'name' => 'Other kind']);

        $this->otherFeatureSwitch(1);
        $this->assertContains(self::OTHER_KIND, $this->types(), 'precondition: with the feature open the kind is listed');

        $this->otherFeatureSwitch(0);
        $this->assertNotContains(self::OTHER_KIND, $this->types(), 'the feature is closed: its kind is not offered');
    }

    public function test_the_installed_features_register_only_the_known_kinds(): void
    {
        $types = $this->types();
        // VIP's icon, the store's frames, bubble, entrance, wabble and coloured name, the profile's three, the chat's two
        // (a database where the profile or the chat is not installed lists fewer of them, never more); the four kinds 9, 15, 16, 17 and the gift banner (40) are the privileges those features register
        $this->assertContains(PrivilegeKinds::ICON, $types);
        $this->assertSame([], array_values(array_diff($types, [4, 5, 6, 9, 10, 12, 13, 15, 16, 17, 18, 19, 20, 22, 28, 29, 40])));
    }
}
