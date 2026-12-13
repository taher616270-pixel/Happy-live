<?php

namespace Modules\AgencyApp\Tests\Feature\Ports;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Services\EloquentAgencyDirectory;
use Tests\TestCase;

/**
 * The three questions the charge agency add-on asks of the agencies feature instead of naming its classes (PaymentModulesStandAloneTest pins
 * the naming): the host agency behind an id (host agencies only), the card of an agency, and the average wallet of the host agencies a scope
 * narrows. The Null port (no agencies feature) answers nothing, an empty card and null.
 */
class AgencyDirectoryChargeAgencyQuestionsTest extends TestCase
{
    use DatabaseTransactions;

    private function agency(int $type, int $coins): int
    {
        return (int) DB::table('agencies')->insertGetId([
            'name' => 'QA-AD-' . uniqid(), 'type' => $type, 'coins' => $coins, 'status' => 1, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_host_agency_is_found_by_id_and_a_shipping_agency_is_not(): void
    {
        $host = $this->agency(1, 10);
        $shipping = $this->agency(2, 10);
        $directory = new EloquentAgencyDirectory();

        $this->assertInstanceOf(Model::class, $directory->hostAgencyById($host));
        $this->assertSame($host, (int) $directory->hostAgencyById($host)->getKey());
        $this->assertNull($directory->hostAgencyById($shipping), 'type 2 is not a host agency');
        $this->assertNull($directory->hostAgencyById(0));
    }

    public function test_the_average_wallet_is_over_the_host_agencies_the_scope_leaves(): void
    {
        $a = $this->agency(1, 100);
        $b = $this->agency(1, 300);
        $this->agency(2, 9000);
        $directory = new EloquentAgencyDirectory();

        $this->assertSame(200.0, $directory->averageHostAgencyCoins(fn ($q) => $q->whereIn('id', [$a, $b])));
        $this->assertSame(100.0, $directory->averageHostAgencyCoins(fn ($q) => $q->whereKey($a)));
        $this->assertNull($directory->averageHostAgencyCoins(fn ($q) => $q->whereKey(0)));
    }

    public function test_the_card_is_the_agencies_resource(): void
    {
        $model = \Modules\AgencyApp\Entities\Agency::query()->find($this->agency(1, 5));

        $this->assertInstanceOf(\Modules\AgencyApp\Transformers\Api\V1\AgencyResource::class, (new EloquentAgencyDirectory())->agencyCardResource($model));
    }

}
