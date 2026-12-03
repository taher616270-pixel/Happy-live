<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Payment;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

/**
 * Owner 2026-11-16: a charging agent adds, edits, deletes and orders his OWN payment methods (a free name and a picture); the users who buy from him
 * read them on his card. One agent cannot read or change another's, and the agency is never named by the request.
 */
final class ChargeAgencyOwnPaymentMethodsTest extends AgencyRegressionTestCase
{
    private function owner(): User
    {
        return User::factory()->create(['uid' => (string) random_int(10000000, 99999999)]);
    }

    private function agency(User $owner): int
    {
        return (int) DB::table('agencies')->insertGetId([
            'type' => 2, 'owner_id' => $owner->id, 'app_owner_id' => $owner->id, 'name' => 'pm-ag', 'coins' => 10, 'status' => 1,
            'is_frozen' => 0, 'country_id' => $this->sharedCountryId(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function png(string $name = 'bank.png'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 40, 40);
    }

    public function test_the_agent_adds_edits_orders_and_deletes_his_methods(): void
    {
        Storage::fake(\App\Helpers\Common::webDisk());
        $agent = $this->owner();
        $this->agency($agent);
        Sanctum::actingAs($agent);

        $first = $this->post('/api/agencies/payment-methods', ['name' => 'بنك مصر 123', 'image' => $this->png()])->assertOk();
        $second = $this->post('/api/agencies/payment-methods', ['name' => 'Vodafone Cash', 'image' => $this->png('v.png')])->assertOk();
        $a = (int) $first->json('data.id');
        $b = (int) $second->json('data.id');
        $this->assertSame('بنك مصر 123', $first->json('data.name'), 'the name is the agent\'s own text, stored as typed');

        $this->post('/api/agencies/payment-methods/' . $a, ['name' => 'بنك مصر'])->assertOk()->assertJsonPath('data.name', 'بنك مصر');

        $this->post('/api/agencies/payment-methods/reorder', ['ids' => [$b, $a]])->assertOk();
        $this->assertSame([$b, $a], array_map('intval', array_column((array) $this->getJson('/api/agencies/payment-methods')->json('data'), 'id')));

        $this->deleteJson('/api/agencies/payment-methods/' . $a)->assertOk();
        $this->assertSame(0, DB::table('f_payment_gateways__charge_agency_payment_methods')->where('id', $a)->count());
        $this->assertSame(1, DB::table('f_payment_gateways__charge_agency_payment_methods')->count());
    }

    public function test_one_agent_cannot_read_change_or_delete_another_agents_method(): void
    {
        Storage::fake(\App\Helpers\Common::webDisk());
        $victim = $this->owner();
        $this->agency($victim);
        Sanctum::actingAs($victim);
        $id = (int) $this->post('/api/agencies/payment-methods', ['name' => 'mine', 'image' => $this->png()])->json('data.id');

        $thief = $this->owner();
        $this->agency($thief);
        Sanctum::actingAs($thief);

        $this->post('/api/agencies/payment-methods/' . $id, ['name' => 'taken'])->assertNotFound();
        $this->deleteJson('/api/agencies/payment-methods/' . $id)->assertNotFound();
        $this->post('/api/agencies/payment-methods/reorder', ['ids' => [$id]])->assertNotFound();
        $this->assertSame([], (array) $this->getJson('/api/agencies/payment-methods')->json('data'));
        $this->assertSame('mine', DB::table('f_payment_gateways__charge_agency_payment_methods')->where('id', $id)->value('name'));
    }

    public function test_a_body_naming_another_agency_changes_nothing_of_his(): void
    {
        Storage::fake(\App\Helpers\Common::webDisk());
        $victim = $this->owner();
        $victimAgency = $this->agency($victim);
        $thief = $this->owner();
        $thiefAgency = $this->agency($thief);
        Sanctum::actingAs($thief);

        $this->post('/api/agencies/payment-methods', ['name' => 'x', 'image' => $this->png(), 'agency_id' => $victimAgency])->assertOk();

        $this->assertSame(0, DB::table('f_payment_gateways__charge_agency_payment_methods')->where('agency_id', $victimAgency)->count());
        $this->assertSame(1, DB::table('f_payment_gateways__charge_agency_payment_methods')->where('agency_id', $thiefAgency)->count());
    }

    public function test_a_file_that_is_not_a_picture_and_an_empty_name_are_refused(): void
    {
        Storage::fake(\App\Helpers\Common::webDisk());
        $agent = $this->owner();
        $this->agency($agent);
        Sanctum::actingAs($agent);

        $this->postJson('/api/agencies/payment-methods', ['name' => 'x', 'image' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])->assertStatus(422);
        $this->postJson('/api/agencies/payment-methods', ['name' => '', 'image' => $this->png()])->assertStatus(422);
        $this->postJson('/api/agencies/payment-methods', ['name' => 'x', 'image' => UploadedFile::fake()->image('big.png')->size(4000)])->assertStatus(422);
        $this->assertSame(0, DB::table('f_payment_gateways__charge_agency_payment_methods')->count());
    }

    public function test_the_limit_is_twenty_methods(): void
    {
        Storage::fake(\App\Helpers\Common::webDisk());
        $agent = $this->owner();
        $agency = $this->agency($agent);
        for ($i = 1; $i <= 20; $i++) {
            DB::table('f_payment_gateways__charge_agency_payment_methods')->insert(['agency_id' => $agency, 'name' => "m{$i}", 'image' => 'x.png', 'sort' => $i, 'created_at' => now(), 'updated_at' => now()]);
        }
        Sanctum::actingAs($agent);

        $this->postJson('/api/agencies/payment-methods', ['name' => 'one more', 'image' => $this->png()])->assertStatus(422);
        $this->assertSame(20, DB::table('f_payment_gateways__charge_agency_payment_methods')->count());
    }

    public function test_a_user_who_buys_from_the_agent_reads_the_methods_on_his_card_and_the_card_has_no_countries(): void
    {
        Storage::fake(\App\Helpers\Common::webDisk());
        $agent = $this->owner();
        $id = $this->agency($agent);
        DB::table('f_payment_gateways__charge_agency_payment_methods')->insert(['agency_id' => $id, 'name' => 'Instapay', 'image' => 'agency_payment_methods/i.png', 'sort' => 1, 'created_at' => now(), 'updated_at' => now()]);

        Sanctum::actingAs($this->owner());
        $visitor = $this->getJson('/api/agencies/get-info/' . $id)->assertOk();
        $this->assertSame('Instapay', $visitor->json('data.payment_methods.0.name'));
        $this->assertSame('agency_payment_methods/i.png', $visitor->json('data.payment_methods.0.image'));

        Sanctum::actingAs($agent);
        $own = $this->getJson('/api/agencies/get-info')->assertOk();
        $this->assertSame('Instapay', $own->json('data.payment_methods.0.name'));
        $this->assertArrayNotHasKey('countries', (array) $own->json('data'));
        $this->assertArrayNotHasKey('payments', (array) $own->json('data'));
    }

    public function test_a_user_without_an_agency_has_no_methods_to_manage(): void
    {
        Storage::fake(\App\Helpers\Common::webDisk());
        Sanctum::actingAs($this->owner());

        $this->getJson('/api/agencies/payment-methods')->assertStatus(404);
        $this->postJson('/api/agencies/payment-methods', ['name' => 'x', 'image' => $this->png()])->assertStatus(404);
    }

    public function test_a_huge_id_is_not_found_not_a_server_error(): void
    {
        Storage::fake(\App\Helpers\Common::webDisk());
        $agent = $this->owner();
        $this->agency($agent);
        Sanctum::actingAs($agent);

        $this->post('/api/agencies/payment-methods/99999999999999999999', ['name' => 'x'])->assertNotFound();
        $this->deleteJson('/api/agencies/payment-methods/99999999999999999999')->assertNotFound();
    }

    public function test_the_picture_is_removed_from_the_disk_it_was_uploaded_to_when_the_method_is_deleted_or_its_picture_replaced(): void
    {
        $disk = \App\Helpers\Common::webDisk();
        Storage::fake($disk);
        $agent = $this->owner();
        $this->agency($agent);
        Sanctum::actingAs($agent);

        $id = (int) $this->post('/api/agencies/payment-methods', ['name' => 'x', 'image' => $this->png()])->json('data.id');
        $first = (string) DB::table('f_payment_gateways__charge_agency_payment_methods')->where('id', $id)->value('image');
        Storage::disk($disk)->assertExists($first);

        $this->post('/api/agencies/payment-methods/' . $id, ['image' => $this->png('b.png')])->assertOk();
        Storage::disk($disk)->assertMissing($first);
        $second = (string) DB::table('f_payment_gateways__charge_agency_payment_methods')->where('id', $id)->value('image');
        Storage::disk($disk)->assertExists($second);

        $this->deleteJson('/api/agencies/payment-methods/' . $id)->assertOk();
        Storage::disk($disk)->assertMissing($second);
    }

    public function test_the_agents_list_reads_the_methods_of_the_whole_page_in_one_query_and_has_no_country_or_panel_payment_filter(): void
    {
        Storage::fake(\App\Helpers\Common::webDisk());
        $viewer = $this->owner();
        $count = function (int $agencies) use ($viewer): array {
            for ($i = 0; $i < $agencies; $i++) {
                $owner = $this->owner();
                DB::table('users')->where('id', $owner->id)->update(['appear_charger_agency' => 1]);
                $id = $this->agency($owner);
                foreach (['a', 'b'] as $name) {
                    DB::table('f_payment_gateways__charge_agency_payment_methods')->insert(['agency_id' => $id, 'name' => $name, 'image' => 'x.png', 'sort' => 1, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
            Sanctum::actingAs($viewer);
            DB::flushQueryLog();
            DB::enableQueryLog();
            $res = $this->postJson('/api/agencies/search-agent', ['country_id' => 99999, 'payment_id' => 99999])->assertOk();
            $queries = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'charge_agency_payment_methods'))->count();
            DB::disableQueryLog();

            return [$queries, count((array) $res->json('data')), (array) ($res->json('data.0') ?? [])];
        };

        [$few, $shown1] = $count(2);
        [$many, $shown2, $card] = $count(6);

        $this->assertGreaterThan($shown1, $shown2, 'the second page lists more agents');
        $this->assertSame(1, $few, 'one read of the methods for the page');
        $this->assertSame(1, $many, 'still one read with more agents on the page');
        $this->assertArrayHasKey('payment_methods', $card);
        $this->assertArrayNotHasKey('countries', $card);
        $this->assertArrayNotHasKey('payment_getaway', $card);
    }
}
