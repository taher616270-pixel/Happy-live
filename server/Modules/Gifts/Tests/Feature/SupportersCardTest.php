<?php

namespace Modules\Gifts\Tests\Feature;

use App\Models\User;
use App\Support\UserPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Modules\Gifts\Support\GiftLedger\LedgerNames;

/**
 * GET api/get-users-support: the supporters card is the gifts feature's own. The medals a supporter wears, the coloured name and the frame come
 * from other features as plain values (user payload, FeatureCalls): the card answers with each of them empty when that feature is absent.
 */
class SupportersCardTest extends TestCase
{
    use DatabaseTransactions;

    private User $receiver;

    private array $payloadParts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->payloadParts = (new \ReflectionProperty(UserPayload::class, 'parts'))->getValue();
        $this->receiver = User::factory()->create();
        Sanctum::actingAs(User::factory()->create());
    }

    protected function tearDown(): void
    {
        (new \ReflectionProperty(UserPayload::class, 'parts'))->setValue(null, $this->payloadParts);
        parent::tearDown();
    }

    private function sends(User $sender, int $price): void
    {
        DB::table('gift_logs')->insert([
            'giftId' => 1, LedgerNames::OWNER_COLUMN => $this->receiver->id, 'giftName' => 'g', 'giftNum' => 1, 'giftPrice' => $price,
            'sender_id' => $sender->id, 'receiver_id' => $this->receiver->id, LedgerNames::PLACE_COLUMN => 0, 'agency_id' => 0, 'receiver_obtain' => 0, LedgerNames::OWNER_OBTAIN_COLUMN => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function card(): array
    {
        return $this->getJson('api/get-users-support?user_id=' . $this->receiver->id)->assertOk()->json('data');
    }

    /** run $body with the payload keys in $without unregistered (the feature that owns them is "not installed") */
    private function without(array $without, \Closure $body): void
    {
        $parts = new \ReflectionProperty(UserPayload::class, 'parts');
        $kept = $parts->getValue();
        try {
            $parts->setValue(null, array_diff_key($kept, array_flip($without)));
            $body();
        } finally {
            $parts->setValue(null, $kept);
        }
    }

    public function test_the_biggest_three_senders_sit_on_top_and_the_rest_below_with_the_gap_to_the_one_above(): void
    {
        $ids = [];
        foreach ([500, 400, 300, 200] as $price) {
            $ids[$price] = User::factory()->create();
            $this->sends($ids[$price], $price);
        }

        $data = $this->card();

        $this->assertSame(4, $data['count']);
        $this->assertSame([$ids[500]->id, $ids[400]->id, $ids[300]->id], array_column($data['top'], 'id'));
        $this->assertSame([$ids[200]->id], array_column($data['other'], 'id'));
        $this->assertSame([0, 100, 100], array_column($data['top'], 'total_diff'));
    }

    public function test_the_medals_a_supporter_wears_come_from_the_medals_feature_and_are_empty_without_it(): void
    {
        $sender = User::factory()->create();
        $this->sends($sender, 50);
        $medal = ['id' => 7, 'image' => 'm.png', 'description' => 'd', 'type' => 1];
        UserPayload::register('user_achievement_levels', 'achievement', fn (User $u) => [$medal]);

        $this->assertSame([$medal], $this->card()['top'][0]['achievements']);

        $this->without(['user_achievement_levels'], function () {
            $this->assertSame([], $this->card()['top'][0]['achievements']);
        });
    }

    public function test_the_coloured_name_is_empty_when_the_bag_registered_nothing(): void
    {
        $sender = User::factory()->create();
        $this->sends($sender, 50);
        UserPayload::register('worn_pack', 'mall', fn (User $u) => ['colored_name' => '#ff0000']);
        $this->assertSame('#ff0000', $this->card()['top'][0]['colored_name']);

        $this->without(['worn_pack'], function () {
            $this->assertSame('', $this->card()['top'][0]['colored_name']);
        });
    }

    public function test_nobody_has_sent_anything_is_an_empty_card_not_an_error(): void
    {
        $this->assertSame(['top' => [], 'other' => [], 'count' => 0], $this->card());
    }
}
