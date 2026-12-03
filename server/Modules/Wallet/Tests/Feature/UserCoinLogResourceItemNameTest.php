<?php

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Support\Facades\App;
use Modules\Wallet\Http\Resources\UserCoinLogResource;
use Tests\TestCase;

/**
 * The coin log shows `item_name` as the row stored it. Old reward rows (weekly star, levels, events…)
 * all carry the raw word "rewards"; the resource turns exactly that word into the translated generic text, and leaves
 * every other item_name, including a row that already carries an event name, untouched.
 */
class UserCoinLogResourceItemNameTest extends TestCase
{
    private function itemName(?string $stored, string $locale = 'en'): ?string
    {
        App::setLocale($locale);
        $row = (object) ['id' => 1, 'type' => 'weekly_star', 'sub_type' => 'weekly_stars', 'item_name' => $stored,
            'amount' => 50, 'amount_before' => 10, 'created_at' => '2026-10-11 10:00:00'];

        return (new UserCoinLogResource($row))->toArray(request())['item_name'];
    }

    public function test_an_old_rewards_row_shows_the_translated_generic_text_not_the_raw_word(): void
    {
        $this->assertSame('Reward', $this->itemName('rewards'));
        $this->assertSame('مكافأة', $this->itemName('rewards', 'ar'));
    }

    public function test_a_new_row_with_an_event_name_is_shown_as_stored(): void
    {
        $this->assertSame('Weekly reward: Spring Cup', $this->itemName('Weekly reward: Spring Cup'));
    }

    public function test_other_item_names_and_null_are_untouched(): void
    {
        $this->assertSame('background', $this->itemName('background'));
        $this->assertNull($this->itemName(null));
    }

    public function test_a_row_of_a_retired_type_still_shows_under_the_generic_name(): void
    {
        $row = (object) ['id' => 2, 'type' => 'huawei_pay', 'sub_type' => 'charges', 'item_name' => 'huawei_pay',
            'amount' => 500, 'amount_before' => 0, 'created_at' => '2025-01-01 10:00:00'];

        $out = (new UserCoinLogResource($row))->toArray(request());

        $this->assertSame('Wallet activity', $out['title']);
        $this->assertSame('Wallet activity', $out['item_name']);
        $this->assertSame(500, $out['amount']);
    }
}
