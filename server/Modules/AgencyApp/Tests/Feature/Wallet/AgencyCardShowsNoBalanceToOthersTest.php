<?php

namespace Modules\AgencyApp\Tests\Feature\Wallet;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Adam's review of agencies 1.7.26: the balance on an agency's card (its wallet, 60.00 - 10.10 cut - 7.00 held = 42.90) reaches its owner
 * only. A member of the agency, a stranger and the owner of another agency get no balance through either route that answers with the card
 * (POST api/agencies/update-info and GET api/agencies/get-info/{id}), whatever id they send. This is the visitor coverage the removed
 * AgencyGetInfoTransferBalanceTest carried.
 */
class AgencyCardShowsNoBalanceToOthersTest extends TestCase
{
    use DatabaseTransactions;

    private const A = 977801;

    private User $owner;
    private User $member;
    private User $stranger;
    private User $otherOwner;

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

        $this->owner = User::factory()->create();
        $this->member = User::factory()->create();
        $this->stranger = User::factory()->create();
        $this->otherOwner = User::factory()->create();

        Schema::disableForeignKeyConstraints();
        foreach ([self::A => $this->owner, self::A + 1 => $this->otherOwner] as $id => $owner) {
            DB::table('agencies')->insert([
                'id' => $id, 'name' => 'QA-CARD-' . $id, 'type' => 1, 'country_id' => 0, 'app_owner_id' => $owner->id, 'coins' => 0,
                'phone' => '7000' . $id, 'phone_code' => '+20', 'status' => 1, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Schema::enableForeignKeyConstraints();
        DB::table('users')->where('id', $this->member->id)->update(['agency_id' => self::A]);
        DB::table('agency_wallets')->insert([
            'agency_id' => self::A, 'balance' => '60.00', 'cut_amount' => '10.10', 'pending_amount' => '7.00', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function carriesTheBalance(string $body): bool
    {
        return str_contains($body, 'salaryTransfer') || str_contains($body, 'earning_transfer_balance_usd') || str_contains($body, '42.9');
    }

    public function test_the_owner_gets_the_balance_on_update_info(): void
    {
        Sanctum::actingAs($this->owner);
        $response = $this->postJson('api/agencies/update-info', ['agency_id' => self::A])->assertOk();

        $this->assertSame(42, $response->json('data.salaryTransfer'), 'the twin of the refusals below: the door does answer the owner');
    }

    public function test_nobody_else_gets_the_balance_on_update_info(): void
    {
        foreach (['member' => $this->member, 'stranger' => $this->stranger, 'otherOwner' => $this->otherOwner] as $who => $user) {
            Sanctum::actingAs($user);
            $response = $this->postJson('api/agencies/update-info', ['agency_id' => self::A]);

            $this->assertSame(403, $response->getStatusCode(), "{$who}: not the owner");
            $this->assertFalse($this->carriesTheBalance($response->getContent()), "{$who} sees the balance");
        }
    }

    public function test_get_info_of_a_host_agency_id_never_carries_its_balance(): void
    {
        foreach (['member' => $this->member, 'stranger' => $this->stranger, 'owner' => $this->owner] as $who => $user) {
            Sanctum::actingAs($user);
            $response = $this->getJson('api/agencies/get-info/' . self::A);

            $this->assertNotSame(500, $response->getStatusCode(), $who);
            $this->assertFalse(str_contains($response->getContent(), '42.9'), "{$who}: get-info reads charge agencies only");
        }
    }

    public function test_an_id_with_a_numeric_prefix_is_still_refused(): void
    {
        Sanctum::actingAs($this->stranger);
        $response = $this->postJson('api/agencies/update-info', ['agency_id' => self::A . 'abc']);

        $this->assertNotSame(200, $response->getStatusCode(), 'never the card of agency ' . self::A);
        $this->assertFalse($this->carriesTheBalance($response->getContent()));
    }
}
