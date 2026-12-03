<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\PaymentGateways\Http\Controllers\Api\ChargeAgentsController;
use Modules\PaymentGateways\Http\Controllers\Api\V1\ChargeController;
use Modules\SpecialId\Entities\SpecialIdNumber;

/**
 * Tego 2026-11-23: a charging agent types a special, custom or store-bought number and the search answers nothing. The two doors the agent's search
 * uses (POST search-user-agency, GET charges?type=user) must find the person by the plain number, the number he wears, and his own custom uid.
 */
final class ChargeAgentSearchFindsEveryNumberTest extends AgencyRegressionTestCase
{
    private function wearer(string $value, ?int $endsAt, string $source = 'buy'): User
    {
        $user = $this->makeUser(['coin_balance' => 0]);
        $number = SpecialIdNumber::create([
            'value' => $value, 'price' => 1, 'days' => 30, 'enable' => 1, 'for_sale' => 1,
            'holder_user_id' => $user->id, 'source' => $source, 'received_at' => now(), 'started_at' => time() - 86400, 'ends_at' => $endsAt,
        ]);
        DB::table('user_special_ids')->insert(['user_id' => $user->id, 'ware_id' => $number->id, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);

        return $user;
    }

    /** @return list<int> the users POST search-user-agency (type user) answers for a typed number */
    private function searchUserAgency(string $typed): array
    {
        $agent = $this->makeUser(['coin_balance' => 0]);
        $request = Request::create('/', 'POST', ['type' => 'user', 'id' => $typed]);
        app()->instance('request', $request);
        $request->setUserResolver(fn () => $agent);
        $body = json_decode(app(ChargeController::class)->getUserAgency($request)->getContent(), true);

        return array_map(fn ($row) => (int) $row['id'], $body['data']['user'] ?? []);
    }

    /** @return list<int> the users GET charges (type user) answers for a typed number */
    private function chargesPicker(string $typed): array
    {
        $request = Request::create('/', 'GET', ['type' => 'user', 'q' => $typed]);
        app()->instance('request', $request);
        $body = json_decode(app(ChargeAgentsController::class)->charges($request)->getContent(), true);

        return array_map(fn ($row) => (int) $row['id'], $body['data'] ?? []);
    }

    public static function numbers(): array
    {
        return [
            'timed store-bought' => ['TGS', time() + 3600, 'buy'],
            'timed admin-given' => ['TGA', time() + 3600, 'admin'],
            'permanent (no end)' => ['TGP', null, 'admin'],
        ];
    }

    /** @dataProvider numbers */
    public function test_search_user_agency_finds_the_wearer_of_a_special_number(string $prefix, ?int $endsAt, string $source): void
    {
        $value = $prefix . random_int(1000, 9999);
        $user = $this->wearer($value, $endsAt, $source);

        $this->assertContains((int) $user->id, $this->searchUserAgency($value), 'the exact number');
        $this->assertContains((int) $user->id, $this->searchUserAgency(strtolower($value)), 'typed in lower case');
        $this->assertContains((int) $user->id, $this->searchUserAgency(substr($value, 0, 5)), 'the start of the number');
    }

    /** @dataProvider numbers */
    public function test_the_charges_picker_finds_the_wearer_of_a_special_number(string $prefix, ?int $endsAt, string $source): void
    {
        $value = $prefix . random_int(1000, 9999);
        $user = $this->wearer($value, $endsAt, $source);

        $this->assertContains((int) $user->id, $this->chargesPicker($value));
    }

    public function test_both_doors_find_the_person_by_the_plain_id_and_by_a_custom_uid(): void
    {
        $user = $this->makeUser(['coin_balance' => 0]);
        $custom = 'CUS' . random_int(10000, 99999);
        DB::table('users')->where('id', $user->id)->update(['uid' => $custom]);

        $this->assertContains((int) $user->id, $this->searchUserAgency($custom), 'custom uid, search-user-agency');
        $this->assertContains((int) $user->id, $this->chargesPicker($custom), 'custom uid, charges picker');
        $plain = $this->makeUser(['coin_balance' => 0]);
        $shown = (string) (DB::table('users')->where('id', $plain->id)->value('uid') ?? $plain->id);
        $this->assertContains((int) $plain->id, $this->searchUserAgency($shown), 'the plain number, search-user-agency');
        $this->assertContains((int) $plain->id, $this->chargesPicker($shown), 'the plain number, charges picker');
    }
}
