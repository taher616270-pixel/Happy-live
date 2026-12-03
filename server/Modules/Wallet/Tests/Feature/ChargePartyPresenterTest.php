<?php

namespace Modules\Wallet\Tests\Feature;

use Modules\Wallet\Entities\Charge;
use Modules\Wallet\Services\Charges\ChargePartyPresenter;
use Tests\TestCase;

/**
 * The name, image, id and link of each party of a charge row, for every type token a writer stores: the same nine keys for every
 * type, the empty shape for a token nobody knows.
 */
class ChargePartyPresenterTest extends TestCase
{
    private const EMPTY = ['name' => '', 'image' => '', 'uid' => '', 'id' => '', 'type' => '', 'url' => '#', 'image_color' => null, 'id_image' => '', 'colored_name' => ''];

    private function account(int $id, string $name, string $avatar = 'a.png'): object
    {
        return (object) ['id' => $id, 'name' => $name, 'avatar' => $avatar, 'email' => ''];
    }

    private function charge(array $attributes, array $relations = []): Charge
    {
        $charge = new Charge($attributes);
        foreach ($relations as $name => $related) {
            $charge->setRelation($name, $related);
        }

        return $charge;
    }

    public function test_the_accounts_of_the_panel_are_dash_parties_linked_to_their_account_page(): void
    {
        $cases = [
            ['dash', 'admin', 'admin/auth/users/7'],
            ['region', 'regionAccount', 'admin/auth/users/7'],
            ['sub_region', 'subRegionAccount', 'admin/auth/users/7'],
            ['sub_country', 'subCountryAccount', 'admin/auth/users/7'],
        ];
        foreach ($cases as [$token, $relation, $path]) {
            $out = ChargePartyPresenter::getChargerInfo($this->charge(['charger_type' => $token], [$relation => $this->account(7, 'Ann')]));
            $this->assertSame(array_merge(self::EMPTY, ['name' => 'Ann', 'image' => 'a.png', 'uid' => 7, 'id' => 7, 'type' => 'dash', 'url' => url($path)]), $out, $token);

            $none = ChargePartyPresenter::getChargerInfo($this->charge(['charger_type' => $token], [$relation => null]));
            $this->assertSame(array_merge(self::EMPTY, ['type' => 'dash']), $none, $token . ' without an account');
        }
    }

    public function test_the_bd_party_is_named_by_its_name_or_its_email(): void
    {
        $bd = (object) ['id' => 4, 'name' => '', 'email' => 'bd@x.test', 'avatar' => 'b.png'];
        $out = ChargePartyPresenter::getChargerInfo($this->charge(['charger_type' => 'bd'], ['bd' => $bd]));

        $this->assertSame(array_merge(self::EMPTY, ['name' => 'bd@x.test', 'image' => 'b.png', 'uid' => 4, 'id' => 4, 'type' => 'bd', 'url' => url('admin/usersBd/4')]), $out);
    }

    public function test_an_unknown_token_is_the_empty_party_on_both_sides(): void
    {
        $this->assertEquals(array_merge(self::EMPTY, ['type_name' => '']), ChargePartyPresenter::getChargerInfo($this->charge(['charger_type' => 'zzz'])));
        $this->assertSame(self::EMPTY, ChargePartyPresenter::getReceiverInfo($this->charge(['user_type' => 'zzz'])));
    }

    public function test_the_receiver_accounts_are_linked_to_their_profile_page(): void
    {
        $cases = [
            ['sub_region', 'receiverSubRegion', 'sub_area_manager', 'admin/shipping-agencies/profile/9'],
            ['sub_country', 'receiverSubCountry', 'sub_super_admin', 'admin/users/profile/9'],
            ['country', 'receiverCountryAccount', 'super_admin', 'admin/shipping-agencies/profile/9'],
        ];
        foreach ($cases as [$token, $relation, $type, $path]) {
            $account = $this->account(9, 'Bob');
            $account->owner = null;
            $out = ChargePartyPresenter::getReceiverInfo($this->charge(['user_type' => $token], [$relation => $account]));
            $this->assertSame('Bob', $out['name'], $token);
            $this->assertSame('a.png', $out['image'], $token);
            $this->assertSame(9, $out['id'], $token);
            $this->assertSame($type, $out['type'], $token);
            $this->assertSame(url($path), $out['url'], $token);
            $this->assertSame('', $out['colored_name'], $token);
            $this->assertSame([], array_diff(['name', 'image', 'uid', 'id', 'type', 'url', 'colored_name'], array_keys($out)), $token . ' keeps its keys');
        }
    }

    public function test_the_receiver_agency_without_a_row_is_an_unlinked_agency(): void
    {
        $out = ChargePartyPresenter::getReceiverInfo($this->charge(['user_type' => 'agency'], ['receiveragency' => null]));

        $this->assertSame('agency', $out['type']);
        $this->assertSame('#', $out['url']);
        $this->assertSame('', $out['name']);
    }
}
