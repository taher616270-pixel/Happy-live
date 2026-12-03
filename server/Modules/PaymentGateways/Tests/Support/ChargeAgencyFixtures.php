<?php

namespace Modules\PaymentGateways\Tests\Support;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\PaymentGateways\Entities\Coin;
use Modules\PaymentGateways\Entities\PaymentCoin;

/** The rows a charging-agency test needs, with the payment gateways feature alone (no agencies feature, no withdrawal add-on). */
trait ChargeAgencyFixtures
{
    /** @return array{0: User, 1: int} the owner and the id of his live charging agency */
    protected function agencyOwner(int $coins = 0, array $agency = []): array
    {
        $owner = $this->makeUser(['coin_balance' => 0]);
        $id = DB::table('agencies')->insertGetId(array_merge([
            'name' => 'QA-CA-' . uniqid(),
            'app_owner_id' => $owner->id,
            'type' => 2,
            'status' => 1,
            'is_frozen' => 0,
            'coins' => $coins,
            'pending_coins' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ], $agency));

        return [$owner, $id];
    }

    protected function actingToken(User $user): self
    {
        $token = $user->createToken('qa')->plainTextToken;
        Cache::forget('latest_token_id_' . $user->id);

        return $this->withHeader('Authorization', 'Bearer ' . $token);
    }

    /** a manual transfer method of the charging agencies with one package: [gateway, coin] */
    protected function transferMethod(string $usd = '500', int $coins = 1000000, ?string $discount = null, int $status = 1): array
    {
        $gateway = PaymentCoin::create(['type' => 'manual_transfer', 'package_type' => 'shipping_agency', 'title' => 'Bank ' . uniqid(), 'status' => $status, 'description' => "IBAN 123\n<b>x</b>"]);
        $coin = Coin::create(['usd' => $usd, 'coin' => $coins, 'status' => 1, 'payment_gateway_id' => $gateway->id, 'discount_percent' => $discount]);

        return [$gateway, $coin];
    }

    /** the first bytes of a real PNG, then filler: what a receipt picture looks like to the magic-byte check */
    protected function receiptBytes(): string
    {
        return "\x89PNG\r\n\x1a\n" . str_repeat('x', 200);
    }

    /** a stored receipt picture (the test fakes the public disk once, in setUp) */
    protected function receipt(?string $name = null): string
    {
        $path = 'agency-topup/' . ($name ?? uniqid('r') . '.png');
        Storage::disk('public')->put($path, $this->receiptBytes());

        return $path;
    }
}
