<?php

namespace Modules\PaymentGateways\Tests\Feature\Agency;

use Modules\PaymentGateways\Entities\ShippingAgency;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\AgencyApp\Tests\Concerns\BuildsHostWithTargetsWorld;
use Tests\TestCase;

/**
 * #1248: a user who owns a host agency and is then given a shipping agency by the admin. Both live in `agencies`
 * (type 1 / 2); the host-agency screens must keep answering with the HOST agency.
 */
class HostAgencyWithShippingAgencyTest extends TestCase
{
    use BuildsHostWithTargetsWorld;
    use \Tests\Concerns\ProvisionsAdminRbac;
    use DatabaseTransactions;

    private array $world;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
            \App\Http\Middleware\AppFeatureEnable::class,
        ]);
        Cache::put('host_agency', 1);
        $this->world = $this->buildHostWithTargetsWorld(976001);
        DB::table('users')->where('id', $this->world['owner']->id)->update(['type_user' => 2]);
    }

    private function giveShipping(): ShippingAgency
    {
        \Illuminate\Support\Facades\Schema::disableForeignKeyConstraints();
        $s = new ShippingAgency();
        $s->forceFill([
            'name' => 'QA-1248-SHIP', 'type' => 2, 'country_id' => 0, 'app_owner_id' => $this->world['owner']->id, 'coins' => 0,
            'phone' => '5551248', 'phone_code' => '+20', 'status' => 1, 'is_frozen' => 0,
        ])->save();
        \Illuminate\Support\Facades\Schema::enableForeignKeyConstraints();

        return $s;
    }

    private function snapshot(): array
    {
        Cache::flush();
        Cache::put('host_agency', 1);
        Sanctum::actingAs($this->world['owner']->fresh());
        $id = $this->world['agency']->id;
        $mine = $this->getJson('api/my-data')->assertOk()->json('data');
        $details = $this->getJson("api/agencies/details/$id");

        return [
            'my_agency_id' => $mine['agency']['id'] ?? null,
            'agency_status' => $mine['user_agency_status'],
            'user_types' => $mine['user_types'],
            'agency_data_id' => $this->getJson('api/agency-data')->assertOk()->json('data.id'),
            'show_id' => $this->getJson('api/agencies/show')->assertOk()->json('data.id'),
            'details' => [$details->status(), $details->json('data.id')],
            'history_status' => $this->getJson("api/agencies/history/$id")->status(),
        ];
    }

    /** the admin gives the host-agency owner a shipping agency through the real panel form (POST /admin/charge-agencies) */
    public function test_giving_a_host_agency_owner_a_shipping_agency_through_the_panel_form_keeps_every_host_agency_answer(): void
    {
        $before = $this->snapshot();
        $this->assertSame(976001, $before['my_agency_id']);

        $admin = $this->adminWithAll();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
        \Illuminate\Support\Facades\Schema::disableForeignKeyConstraints();
        $this->actingAs($admin, 'admin')->post('/admin/charge-agencies', [
            'name' => 'QA-1248-FORM', 'app_owner_id' => $this->world['owner']->id, 'phone' => '1012124800', 'url' => 'https://example.test/1248', 'status' => 'on',
        ])->assertStatus(302);
        \Illuminate\Support\Facades\Schema::enableForeignKeyConstraints();

        $this->assertSame(1, DB::table('agencies')->where('type', 2)->where('app_owner_id', $this->world['owner']->id)->count(), 'the form must have created the shipping agency');

        $after = $this->snapshot();
        $this->assertSame([1, 2, 3], $after['user_types']);
        unset($before['user_types'], $after['user_types']);
        $this->assertSame($before, $after);
        $this->assertSame(976001, $after['my_agency_id']);
        $this->assertSame([200, 976001], $after['details']);
    }

    /** Snapy user 6: the shipping agency is status 0 and frozen */
    public function test_a_frozen_unapproved_shipping_agency_of_the_same_owner_changes_no_host_agency_answer(): void
    {
        $before = $this->snapshot();
        \Illuminate\Support\Facades\Schema::disableForeignKeyConstraints();
        $s = new ShippingAgency();
        $s->forceFill([
            'name' => 'QA-1248-FROZEN', 'type' => 2, 'country_id' => 0, 'app_owner_id' => $this->world['owner']->id, 'coins' => 0,
            'phone' => '5551249', 'phone_code' => '+20', 'status' => 0, 'is_frozen' => 1,
        ])->save();
        \Illuminate\Support\Facades\Schema::enableForeignKeyConstraints();
        $after = $this->snapshot();
        $this->assertSame([1, 2, 3], $after['user_types']);
        unset($before['user_types'], $after['user_types']);
        $this->assertSame($before, $after);
        $this->assertSame([200, 976001], $after['details']);
    }

    /**
     * What matters (Snapy user 6 is the other order: host id 2, shipping id 3) is that an owner lookup must not return whichever row has the
     * lower id. Here the shipping agency has the LOWER id, so an owner lookup without the host-agency scope answers it.
     */
    public function test_the_owner_lookup_answers_the_host_agency_even_when_the_shipping_agency_has_the_lower_id(): void
    {
        \Illuminate\Support\Facades\Schema::disableForeignKeyConstraints();
        DB::table('agencies')->insert([
            'id' => 975001, 'name' => 'QA-1248-SHIP-FIRST', 'type' => 2, 'country_id' => 0, 'app_owner_id' => $this->world['owner']->id, 'agency_manger_id' => $this->world['owner']->id,
            'coins' => 0, 'phone' => '5551250', 'phone_code' => '+20', 'status' => 0, 'is_frozen' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        \Illuminate\Support\Facades\Schema::enableForeignKeyConstraints();

        $owner = \App\Models\User::findOrFail($this->world['owner']->id);
        $this->assertSame(976001, (int) $owner->ownAgency->id, 'ownAgency must be the host agency, not the shipping agency with the lower id');
        $this->assertSame(975001, (int) $owner->shippingAgency->id);
        // order-independent: the owner lookup must find ONE row, the host agency (a hasOne without the scope answers whichever row the engine reads first)
        $this->assertSame(1, $owner->ownAgency()->count());
        $this->assertSame([976001], \Modules\AgencyApp\Entities\Agency::where('app_owner_id', $owner->id)->pluck('id')->map(fn ($i) => (int) $i)->all());

        $snapshot = $this->snapshot();
        $this->assertSame(976001, $snapshot['my_agency_id']);
        $this->assertSame(976001, $snapshot['agency_data_id']);
        $this->assertSame([200, 976001], $snapshot['details']);
    }

    private function adminWithAll(): \App\Models\Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-1248-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA 1248',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $role = $this->adminRoleId('administrator', ['name' => 'Administrator']);
        DB::table('admin_role_users')->insert(['role_id' => $role, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        \App\Models\Admin::flushAllCachedPermissions();

        return \App\Models\Admin::findOrFail($id);
    }
}
