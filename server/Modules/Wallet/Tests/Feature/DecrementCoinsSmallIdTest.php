<?php

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Repositories\UserCoinsRepository;
use Tests\TestCase;

/**
 * Owner rule 11-05: a debit is made on the small id (users.id, never reused), not on the shown number (uid / special id).
 * A wearing a special number 5000 and B whose id is 5000: debiting 5000 takes from B only.
 */
class DecrementCoinsSmallIdTest extends TestCase
{
    use DatabaseTransactions;

    private array $savedParts = [];

    protected function setUp(): void
    {
        parent::setUp();
        // the public-number add-on on: the shown number (users.uid) is searchable, which is what made the old lookup find the wrong person
        $this->savedParts = (new \ReflectionProperty(\App\Support\UserPayload::class, 'parts'))->getValue();
        if (! \App\Support\UserPayload::has('uid')) {
            \App\Support\UserPayload::register('uid', 'wallet', fn () => null);
        }
    }

    protected function tearDown(): void
    {
        (new \ReflectionProperty(\App\Support\UserPayload::class, 'parts'))->setValue(null, $this->savedParts);
        parent::tearDown();
    }

    private function user(array $a = []): int
    {
        return DB::table('users')->insertGetId($a + ['name' => 'sid-' . uniqid(), 'uid' => (string) random_int(70000000, 79999999), 'coin_balance' => 1000, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_decrement_hits_the_id_not_the_user_wearing_that_number(): void
    {
        // A has the lower id, so the old "shown number first" lookup (uid = N OR id = N, first row) lands on A
        $a = $this->user();
        $b = $this->user();
        DB::table('users')->where('id', $a)->update(['uid' => (string) $b]);

        (new UserCoinsRepository())->decrementCoinsById($b, 300);

        $this->assertSame(700, (int) DB::table('users')->where('id', $b)->value('coin_balance'));
        $this->assertSame(1000, (int) DB::table('users')->where('id', $a)->value('coin_balance'));
    }

    public function test_the_parameter_is_an_int_id(): void
    {
        $p = (new \ReflectionMethod(UserCoinsRepository::class, 'decrementCoinsById'))->getParameters()[0];
        $this->assertSame('userId', $p->getName());
        $this->assertSame('int', (string) $p->getType());
    }
}
