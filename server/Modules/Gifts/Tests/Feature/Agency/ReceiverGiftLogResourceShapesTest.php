<?php

namespace Modules\Gifts\Tests\Feature\Agency;

use Modules\Gifts\Http\Resources\ReceiverGiftLogResource;
use Modules\Gifts\Entities\GiftLog;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * #760: ReceiverGiftLogResource is fed an Eloquent row (agency details / all-data / V2 stars: giftLog with its receiver relation and
 * a summed `exp`) AND a plain array [receiver, exp] (FilterAgencyResource's star). The array used to throw (Attempt to read property
 * "receiver" on array) and, behind the @s, would have blanked the user and the exp.
 */
class ReceiverGiftLogResourceShapesTest extends TestCase
{
    use DatabaseTransactions;

    private function receiver(): User
    {
        return User::factory()->create(['name' => 'star-760', 'uid' => (string) random_int(10000000, 99999999)]);
    }

    private function resolve(mixed $row): array
    {
        return (new ReceiverGiftLogResource($row))->resolve(request());
    }

    public function test_an_array_row_and_an_eloquent_row_answer_the_same_user_and_exp(): void
    {
        $user = $this->receiver();

        $log = new GiftLog();
        $log->setRelation('receiver', $user);
        $log->setAttribute('exp', 155);

        $fromObject = $this->resolve($log);
        $fromArray = $this->resolve(['receiver' => $user, 'exp' => 155]);

        $this->assertSame($user->id, $fromArray['id']);
        $this->assertSame('star-760', $fromArray['name']);
        $this->assertSame('155', $fromArray['exp']);
        $this->assertSame(json_encode($fromObject), json_encode($fromArray));
    }

    public function test_a_row_without_a_receiver_is_the_blank_row_not_a_500(): void
    {
        foreach ([['receiver' => null, 'exp' => 5], ['exp' => 5], new GiftLog()] as $row) {
            $out = $this->resolve($row);

            $this->assertSame(0, $out['id']);
            $this->assertSame('', $out['name']);
            $this->assertArrayHasKey('uid', $out);
        }
    }
}
