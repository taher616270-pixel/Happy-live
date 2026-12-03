<?php

namespace Modules\PaymentGateways\Tests\Feature\Payment;

use Modules\PaymentGateways\Tests\Support\RequiresFeatures;
use Modules\PaymentGateways\Entities\PaymentGateway;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** The charging side registers User::paymentGateways itself, so the base can drop PaymentGetWayTrait from User; both must answer the same */
class ChargerPaymentMethodsExtensionTest extends TestCase
{
    use RequiresFeatures;

    /** @var list<string> the features whose tables and screens these tests read */
    protected array $needsFeatures = ['PaymentGateways'];

    use DatabaseTransactions;

    private function resolver(): ?\Closure
    {
        return (new User)->relationResolver(User::class, 'paymentGateways');
    }

    public function test_the_payment_provider_registers_the_relation_resolver_on_user(): void
    {
        $this->assertInstanceOf(\Closure::class, $this->resolver(), 'the base cannot drop the trait until the feature registers the relation');
    }

    public function test_the_resolver_builds_the_same_pivot_as_the_trait(): void
    {
        $user = new User(['id' => 5]);
        $user->id = 5;

        $viaResolver = ($this->resolver())($user);
        $viaTrait = $user->paymentGateways();

        $this->assertInstanceOf(BelongsToMany::class, $viaResolver);
        $this->assertSame($viaTrait->getTable(), $viaResolver->getTable());
        $this->assertSame($viaTrait->getForeignPivotKeyName(), $viaResolver->getForeignPivotKeyName());
        $this->assertSame($viaTrait->getRelatedPivotKeyName(), $viaResolver->getRelatedPivotKeyName());
        $this->assertSame($viaTrait->getPivotColumns(), $viaResolver->getPivotColumns());
        $this->assertSame(
            'select * from `payment_gateways` inner join `user_payment_gateways` on `payment_gateways`.`id` = `user_payment_gateways`.`payment_gateway_id` where `user_payment_gateways`.`user_id` = ?',
            $viaResolver->toSql(),
            'fixed SQL, so the check survives the trait leaving User'
        );
    }

    public function test_the_resolver_relation_writes_and_reads_the_pivot_rows(): void
    {
        $user = User::factory()->create(['uid' => (string) random_int(10000000, 99999999)]);
        $gateway = PaymentGateway::query()->create(['title' => 'method-' . random_int(1000, 9999), 'photo' => 'x.png']);

        ($this->resolver())($user)->sync([$gateway->id]);

        $this->assertSame([$gateway->id], $user->paymentGateways()->pluck('payment_gateways.id')->all());
        $this->assertDatabaseHas('user_payment_gateways', ['user_id' => $user->id, 'payment_gateway_id' => $gateway->id]);
    }
}
